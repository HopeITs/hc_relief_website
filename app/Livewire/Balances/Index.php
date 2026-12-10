<?php

namespace App\Livewire\Balances;

use App\Services\AccountAccess;
use App\Services\Budgets\PartnerBalances;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/** T19: partner balances per fiscal year, with the figures of each list, manual adjustments and the year closing. All rules live in PartnerBalances. */
class Index extends Component
{
    #[Url(as: 'center', except: 0)]
    public int $centerId = 0;

    #[Url]
    public int $year = 0;

    #[Locked]
    #[Url(as: 'partner')]
    public ?int $partnerId = null;

    public array $figures = [];

    #[Locked]
    public string $tab = 'distributions';

    #[Locked]
    public ?int $editingId = null;

    public array $adjust = ['amount' => '', 'reason' => ''];

    public array $close = ['carry' => '', 'note' => ''];

    public function mount(): void
    {
        $this->centerId = $this->centerId ?: (int) app(AccountAccess::class)->centers(auth()->user(), 'balances.view')->first()?->id;
        $this->service()->years(auth()->user(), $this->centerId);
        $this->year = $this->year >= 2000 ? $this->year : (int) now()->year;
        if ($this->partnerId !== null) {
            $this->loadFigures();
        }
    }

    private function service(): PartnerBalances
    {
        return app(PartnerBalances::class);
    }

    public function updated(string $property): void
    {
        if ($property === 'centerId') {
            $this->service()->years(auth()->user(), $this->centerId);
            $this->closeDetails();
        }
        if ($property === 'year') {
            $this->closeDetails();
        }
    }

    public function select(int $partnerId): void
    {
        $this->service()->year(auth()->user(), $this->centerId, $partnerId, $this->year);
        $this->partnerId = $partnerId;
        $this->tab = 'distributions';
        $this->loadFigures();
    }

    private function loadFigures(): void
    {
        $this->resetValidation();
        $this->editingId = null;
        $this->figures = [];
        $this->adjust = ['amount' => '', 'reason' => ''];
        $this->close = ['carry' => '', 'note' => ''];
        foreach ($this->service()->year(auth()->user(), $this->centerId, (int) $this->partnerId, $this->year)['lines'] as $l) {
            $this->figures[$l->id] = ['received_amount' => $l->received_amount === null ? '' : (string) $l->received_amount, 'admin_cost' => $l->admin_cost === null ? '' : (string) $l->admin_cost];
        }
    }

    public function closeDetails(): void
    {
        $this->reset('partnerId', 'figures', 'tab', 'editingId', 'adjust', 'close');
        $this->resetValidation();
    }

    public function selectTab(string $tab): void
    {
        abort_unless(in_array($tab, ['distributions', 'adjustments', 'closing'], true), 422);
        abort_unless($this->partnerId !== null, 404);
        $this->service()->year(auth()->user(), $this->centerId, $this->partnerId, $this->year);
        abort_if($tab === 'closing' && ! $this->service()->can(auth()->user(), $this->centerId, 'balances.close_year'), 403);
        if ($tab !== $this->tab) {
            $this->loadFigures();
            $this->tab = $tab;
        }
    }

    private function selectedLine(int $id): object
    {
        abort_if($this->partnerId === null, 404);
        $detail = $this->service()->year(auth()->user(), $this->centerId, $this->partnerId, $this->year);
        $line = $detail['lines']->firstWhere('id', $id);
        abort_if($line === null, 404);

        return $line;
    }

    public function startEdit(int $id): void
    {
        abort_unless($this->service()->can(auth()->user(), $this->centerId, 'distributions.manage'), 403);
        $this->selectedLine($id);
        $this->tab = 'distributions';
        if ($this->service()->isClosedFor($this->centerId, $id)) {
            throw ValidationException::withMessages(['year' => __('balances.errors.closed')]);
        }
        $this->loadFigures();
        $this->editingId = $id;
    }

    public function cancelEdit(): void
    {
        abort_if($this->partnerId === null, 404);
        $this->loadFigures();
    }

    public function saveFigures(int $distributionPartnerId): void
    {
        abort_unless($this->partnerId !== null && isset($this->figures[$distributionPartnerId]), 422);
        $this->tab = 'distributions';
        $this->resetValidation();
        $this->selectedLine($distributionPartnerId);
        $this->service()->setFigures(auth()->user(), $this->centerId, $distributionPartnerId, $this->figures[$distributionPartnerId]);
        session()->flash('balances_status', __('balances.figures_saved'));
        $this->loadFigures();
    }

    public function addAdjustment(): void
    {
        abort_unless($this->partnerId !== null, 422);
        $this->tab = 'adjustments';
        $this->resetValidation();
        $this->service()->adjust(auth()->user(), $this->centerId, $this->partnerId, $this->year, $this->adjust['amount'], $this->adjust['reason']);
        session()->flash('balances_status', __('balances.adjusted'));
        $this->loadFigures();
    }

    public function closeYear(): void
    {
        abort_unless($this->partnerId !== null, 422);
        $this->tab = 'closing';
        $this->resetValidation();
        $this->service()->closeYear(auth()->user(), $this->centerId, $this->partnerId, $this->year, $this->close['carry'], $this->close['note']);
        session()->flash('balances_status', __('balances.year_closed'));
        $this->loadFigures();
    }

    public function render(): mixed
    {
        $user = auth()->user();
        $s = $this->service();
        $detail = $this->partnerId === null ? null : $s->year($user, $this->centerId, $this->partnerId, $this->year);

        return view('livewire.balances.index', [
            'rows' => $detail === null ? $s->overview($user, $this->centerId, $this->year) : collect(),
            'years' => $s->years($user, $this->centerId)->push($this->year)->unique()->sortDesc()->values(),
            'centers' => app(AccountAccess::class)->centers($user, 'balances.view'),
            'detail' => $detail,
            'partnerName' => $detail ? DB::table('partners')->where('id', $this->partnerId)->value(app()->getLocale() === 'ar' ? 'name_ar' : 'name_en') ?: DB::table('partners')->where('id', $this->partnerId)->value('name_ar') : null,
            'canFigures' => $s->can($user, $this->centerId, 'distributions.manage'),
            'canClose' => $s->can($user, $this->centerId, 'balances.close_year'),
            'editing' => $detail && $this->editingId !== null ? $detail['lines']->firstWhere('id', $this->editingId) : null,
        ])->layout('components.layouts.hc', ['title' => __('balances.title')]);
    }
}
