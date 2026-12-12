<?php

namespace App\Livewire\Budgets;

use App\Services\AccountAccess;
use App\Services\Budgets\Budgets;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Schema v8: the budgets of a center, one budget with its distributions, and the form. Rules and figures live in Budgets. */
class Index extends Component
{
    #[Url(as: 'center', except: 0)]
    public int $centerId = 0;

    #[Url(except: '')]
    public string $year = '';

    #[Url(except: '')]
    public string $currency = '';

    #[Locked]
    #[Url(as: 'budget')]
    public ?int $budgetId = null;

    #[Locked]
    public bool $editing = false;

    public array $form = [];

    public string $distribution = '';

    public function mount(): void
    {
        $this->centerId = $this->centerId ?: (int) app(AccountAccess::class)->centers(auth()->user(), 'balances.view')->first()?->id;
        $this->service()->list(auth()->user(), $this->centerId);
    }

    private function service(): Budgets
    {
        return app(Budgets::class);
    }

    public function updated(string $property): void
    {
        if ($property === 'centerId') {
            $this->service()->list(auth()->user(), $this->centerId);
            $this->back();
        }
    }

    public function back(): void
    {
        $this->reset('budgetId', 'editing', 'form', 'distribution');
        $this->resetValidation();
    }

    public function create(): void
    {
        abort_unless($this->service()->canManage(auth()->user(), $this->centerId), 403);
        $this->back();
        $this->editing = true;
        $this->form = ['name' => '', 'funder_partner_id' => '', 'funder_name' => '', 'amount' => '', 'currency' => 'SYP', 'starts_on' => now()->toDateString(), 'ends_on' => '', 'notes' => ''];
    }

    public function edit(): void
    {
        abort_unless($this->budgetId !== null && $this->service()->canManage(auth()->user(), $this->centerId), 403);
        $b = $this->service()->find(auth()->user(), $this->centerId, $this->budgetId);
        $this->resetValidation();
        $this->editing = true;
        $this->form = ['name' => $b->name, 'funder_partner_id' => (string) $b->funder_partner_id, 'funder_name' => (string) $b->funder_name, 'amount' => (string) $b->amount,
            'currency' => $b->currency, 'starts_on' => substr($b->starts_on, 0, 10), 'ends_on' => $b->ends_on ? substr($b->ends_on, 0, 10) : '', 'notes' => (string) $b->notes];
    }

    public function cancel(): void
    {
        $this->reset('editing', 'form');
        $this->resetValidation();
    }

    public function save(): void
    {
        abort_unless($this->editing, 422);
        $this->resetValidation();
        $this->budgetId = $this->service()->save(auth()->user(), $this->centerId, $this->budgetId, $this->form);
        $this->cancel();
        session()->flash('budgets_status', __('budgets.saved'));
    }

    public function delete(): void
    {
        abort_unless($this->budgetId !== null, 422);
        $this->resetValidation();
        $this->service()->delete(auth()->user(), $this->centerId, $this->budgetId);
        $this->back();
        session()->flash('budgets_status', __('budgets.deleted'));
    }

    public function link(): void
    {
        abort_unless($this->budgetId !== null, 422);
        $this->resetValidation();
        $this->service()->link(auth()->user(), $this->centerId, $this->budgetId, (int) $this->distribution);
        $this->distribution = '';
        session()->flash('budgets_status', __('budgets.linked'));
    }

    public function unlink(int $distribution): void
    {
        abort_unless($this->budgetId !== null, 422);
        $this->resetValidation();
        $this->service()->unlink(auth()->user(), $this->centerId, $this->budgetId, $distribution);
        session()->flash('budgets_status', __('budgets.unlinked'));
    }

    public function render(): mixed
    {
        $user = auth()->user();
        $service = $this->service();
        $budget = $this->budgetId !== null ? $service->find($user, $this->centerId, $this->budgetId) : null;
        $canManage = $service->canManage($user, $this->centerId);

        return view('livewire.budgets.index', [
            'budget' => $budget,
            'rows' => $budget || $this->editing ? collect() : $service->list($user, $this->centerId, ['year' => $this->year, 'currency' => $this->currency]),
            'canManage' => $canManage,
            'canExport' => app(AccountAccess::class)->check($user, $this->centerId, 'reports.export'),
            'centers' => app(AccountAccess::class)->centers($user, 'balances.view'),
            'funders' => $this->editing ? $service->funders($user, $this->centerId) : collect(),
            'unlinked' => $budget && $canManage ? $service->unlinked($user, $this->centerId) : collect(),
        ])->layout('components.layouts.hc', ['title' => __('budgets.title')]);
    }
}
