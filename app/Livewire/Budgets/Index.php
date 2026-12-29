<?php

namespace App\Livewire\Budgets;

use App\Livewire\Concerns\AsksFilters;
use App\Livewire\Concerns\KeepsOthersEdits;
use App\Services\AccountAccess;
use App\Services\Budgets\Budgets;
use App\Support\Cities;
use App\Support\DataScope;
use App\Support\Filters\Multi;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Schema v8: the budgets of a center, one budget with its distributions, and the form. Rules and figures live in Budgets. */
class Index extends Component
{
    use AsksFilters, KeepsOthersEdits;

    #[Url(as: 'center', except: 0)]
    public int $centerId = 0;

    /** @var list<string>|string one value or several; always read through Multi */
    #[Url]
    public $year = [];

    /** @var list<string>|string */
    #[Url]
    public $currency = [];

    /** @var list<string>|string */
    #[Url]
    public $program = [];

    /** @var list<string>|string */
    #[Url]
    public $kind = [];

    /** @var list<string>|string */
    #[Url]
    public $city = [];

    #[Locked]
    #[Url(as: 'budget')]
    public ?int $budgetId = null;

    #[Locked]
    public bool $editing = false;

    public array $form = [];

    public string $distribution = '';

    /** The "add a budget" button of a page that needs one opens the form. */
    #[Url(except: false)]
    public bool $new = false;

    public function mount(): void
    {
        $this->centerId = $this->centerId ?: (int) app(AccountAccess::class)->centers(auth()->user(), 'balances.view')->first()?->id;
        $this->service()->authorize(auth()->user(), $this->centerId);
        if ($this->new && $this->budgetId === null && $this->service()->canManage(auth()->user(), $this->centerId)) {
            $this->create();
        }
    }

    private function service(): Budgets
    {
        return app(Budgets::class);
    }

    /** @return array<string, array<string, mixed>> */
    protected function askFields(): array
    {
        $this->service()->authorize(auth()->user(), $this->centerId);
        // every year a budget's period touches; an open end runs to this year
        $years = DB::table('budgets')->where('center_id', $this->centerId)->whereNull('deleted_at')->get(['starts_on', 'ends_on'])
            ->flatMap(fn ($b) => range((int) substr($b->starts_on, 0, 4), max((int) substr($b->starts_on, 0, 4), (int) substr($b->ends_on ?? now()->toDateString(), 0, 4))))
            ->unique()->sortDesc()->values();

        return [
            'program' => ['model' => 'program', 'label' => __('budgets.fields.funder'), 'chosen' => $this->program,
                'options' => DB::table('programs')->orderBy('sort_order')->get(['id', 'code', 'name_ar'])->mapWithKeys(fn ($p) => [$p->id => $p->code.' — '.$p->name_ar])->all()],
            'kind' => ['model' => 'kind', 'label' => __('budgets.fields.kind'), 'chosen' => $this->kind, 'options' => collect(Budgets::KINDS)->mapWithKeys(fn ($k) => [$k => __('distributions.kinds.'.$k)])->all()],
            'city' => ['model' => 'city', 'label' => __('distributions.fields.city_id'), 'chosen' => $this->city, 'options' => Cities::options()],
            'year' => ['model' => 'year', 'label' => __('distributions.year'), 'chosen' => $this->year, 'options' => $years->mapWithKeys(fn ($y) => [$y => (string) $y])->all()],
            'currency' => ['model' => 'currency', 'label' => __('budgets.fields.currency'), 'chosen' => $this->currency,
                'options' => collect(Budgets::CURRENCIES)->mapWithKeys(fn ($c) => [$c => __('budgets.currencies.'.$c)])->all()],
        ];
    }

    public function updated(string $property): void
    {
        if ($property === 'centerId') {
            $this->service()->authorize(auth()->user(), $this->centerId);
            $this->back();
        }
    }

    public function back(): void
    {
        $this->reset('budgetId', 'editing', 'form', 'distribution', 'new', 'seen', 'clashes', 'clashBy');
        $this->resetValidation();
    }

    public function create(): void
    {
        abort_unless($this->service()->canManage(auth()->user(), $this->centerId), 403);
        $this->back();
        $this->editing = true;
        // From a funder's page, or a list showing one funder, the budget is of that funder.
        $one = Multi::ids($this->program);
        $this->form = ['name' => '', 'program_id' => (string) DB::table('programs')->where('is_active', true)->when(count($one) === 1, fn ($q) => $q->orderByRaw('id = ? desc', $one))->orderBy('sort_order')->orderBy('id')->value('id'), 'kind' => 'cash', 'city_id' => '',
            'payout_scale_id' => (string) DB::table('payout_scales')->where('center_id', $this->centerId)->whereNull('deleted_at')->where('is_default', true)->value('id'), 'kit_id' => '', 'funder_partner_id' => '', 'funder_name' => '', 'amount' => '', 'currency' => 'SYP', 'starts_on' => now()->toDateString(), 'ends_on' => '', 'notes' => ''];
    }

    public function edit(): void
    {
        abort_unless($this->budgetId !== null && $this->service()->canManage(auth()->user(), $this->centerId), 403);
        $this->resetValidation();
        $this->clashes = [];
        $this->form = $this->seen = $this->storedForm();
        $this->editing = true;
    }

    protected function storedForm(): array
    {
        $b = $this->service()->find(auth()->user(), $this->centerId, $this->budgetId);

        return ['name' => $b->name, 'program_id' => (string) $b->program_id, 'kind' => (string) $b->kind, 'city_id' => (string) $b->city_id, 'payout_scale_id' => (string) $b->payout_scale_id, 'kit_id' => (string) $b->kit_id, 'funder_partner_id' => (string) $b->funder_partner_id, 'funder_name' => (string) $b->funder_name, 'amount' => (string) $b->amount,
            'currency' => $b->currency, 'starts_on' => substr($b->starts_on, 0, 10), 'ends_on' => $b->ends_on ? substr($b->ends_on, 0, 10) : '', 'notes' => (string) $b->notes];
    }

    protected function typedForm(): array
    {
        return $this->form;
    }

    protected function putForm(array $form): void
    {
        $this->form = $form;
    }

    protected function editedRecord(): array
    {
        return ['locks' => ['budgets' => $this->budgetId], 'subject' => ['budgets', (int) $this->budgetId]];
    }

    protected function clashLabel(string $path): string
    {
        return match ($path) {
            'program_id' => __('budgets.fields.funder'), 'funder_partner_id' => __('budgets.fields.funder_partner'), 'city_id' => __('distributions.fields.city_id'), default => __('budgets.fields.'.$path),
        };
    }

    public function cancel(): void
    {
        $this->reset('editing', 'form', 'new', 'seen', 'clashes', 'clashBy');
        $this->resetValidation();
    }

    public function save(): void
    {
        abort_unless($this->editing, 422);
        abort_unless($this->service()->canManage(auth()->user(), $this->centerId), 403);
        $this->resetValidation();
        $write = function (): void {
            // A program is the funder: what was typed before choosing it does not count.
            if (filled($this->form['program_id'] ?? null)) {
                $this->form = ['funder_partner_id' => '', 'funder_name' => ''] + $this->form;
            }
            $this->budgetId = $this->service()->save(auth()->user(), $this->centerId, $this->budgetId, $this->form);
        };
        if ($this->budgetId === null) {
            $write();
        } elseif (! $this->saveOver($write)) {
            return;
        }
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
            'clashRows' => $this->clashRows(),
            'limited' => DataScope::current() !== null,
            'fields' => $budget || $this->editing ? [] : $this->askFields(),
            'rows' => $budget || $this->editing ? collect() : $service->list($user, $this->centerId, ['year' => $this->year, 'currency' => $this->currency, 'program' => $this->program, 'kind' => $this->kind, 'city' => $this->city]),
            'canManage' => $canManage,
            'canExport' => app(AccountAccess::class)->check($user, $this->centerId, 'reports.export'),
            'centers' => app(AccountAccess::class)->centers($user, 'balances.view'),
            'programs' => $this->editing ? DB::table('programs')->orderBy('sort_order')->orderBy('id')->get(['id', 'code', 'name_ar', 'name_en', 'is_active']) : collect(),
            'scales' => $this->editing ? DB::table('payout_scales')->where('center_id', $this->centerId)->whereNull('deleted_at')->orderBy('name')->get(['id', 'name']) : collect(),
            'kits' => $this->editing ? DB::table('kits')->where('center_id', $this->centerId)->whereNull('deleted_at')->where('is_active', true)->orderBy('name')->get(['id', 'name']) : collect(),
            'funders' => $this->editing ? $service->funders($user, $this->centerId) : collect(),
            'unlinked' => $budget && $canManage ? $service->unlinked($user, $this->centerId, $budget) : collect(),
        ])->layout('components.layouts.hc', ['title' => __('budgets.title')]);
    }
}
