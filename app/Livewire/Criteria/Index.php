<?php

namespace App\Livewire\Criteria;

use App\Services\AccountAccess;
use App\Services\Eligibility\CriteriaEditor;
use App\Services\Eligibility\EligibilityEvaluator;
use App\Services\Eligibility\EligibilityFields;
use App\Services\Reports\ReportCache;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** T21: the eligibility criteria editor (fixed field templates, editable values) with a check box that explains a family's result. Rules are in CriteriaEditor and EligibilityEvaluator. */
class Index extends Component
{
    #[Locked]
    public ?int $editing = null;

    public bool $open = false;

    public array $form = [];

    public array $conditions = [];

    public string $checkCode = '';

    public int $checkCenter = 0;

    public ?array $check = null;

    /** @var array<int, int>|null null until counted, after the page is open; criterion id => families of this account's centers that meet it now */
    #[Locked]
    public ?array $matches = null;

    public function mount(): void
    {
        abort_unless(app(CriteriaEditor::class)->can(auth()->user()), 403);
        $this->checkCenter = (int) app(AccountAccess::class)->centers(auth()->user(), 'families.view')->first()?->id;
    }

    /** Reads every family, so the page asks for it once it is on screen (wire:init) and the answer is kept until something changes. */
    public function countFamilies(): void
    {
        $centers = app(AccountAccess::class)->centers(auth()->user(), 'families.view')->pluck('id')->map(fn ($i) => (int) $i)->all();
        $this->matches = ReportCache::remember(['criteria-matches', $centers], fn () => array_count_values(app(EligibilityEvaluator::class)->matchedCriteria(auth()->user(), $centers)))['data'];
    }

    private function editor(): CriteriaEditor
    {
        return app(CriteriaEditor::class);
    }

    private function blankForm(): array
    {
        return ['name_ar' => '', 'name_en' => '', 'valid_from' => now()->startOfYear()->toDateString(), 'valid_to' => now()->endOfYear()->toDateString(), 'program_id' => '', 'sort_order' => '0', 'is_active' => true];
    }

    private function blankCondition(): array
    {
        return ['field' => EligibilityFields::keys()[0], 'operator' => EligibilityFields::operators(EligibilityFields::keys()[0])[0], 'value' => '', 'is_exclusion' => false, 'note' => ''];
    }

    public function create(): void
    {
        $this->editor()->all(auth()->user());
        $this->resetValidation();
        $this->editing = null;
        $this->form = $this->blankForm();
        $this->conditions = [$this->blankCondition()];
        $this->open = true;
    }

    public function edit(int $id): void
    {
        $criterion = $this->editor()->all(auth()->user())->firstWhere('id', $id);
        abort_if($criterion === null, 404);
        $this->resetValidation();
        $this->editing = $id;
        $this->form = ['name_ar' => $criterion->name_ar, 'name_en' => (string) $criterion->name_en, 'valid_from' => (string) ($criterion->valid_from ?? $criterion->year.'-01-01'), 'valid_to' => (string) ($criterion->valid_to ?? $criterion->year.'-12-31'), 'program_id' => (string) ($criterion->program_id ?? ''),
            'sort_order' => (string) $criterion->sort_order, 'is_active' => (bool) $criterion->is_active];
        $this->conditions = $criterion->conditions->map(fn ($k) => ['field' => $k->field, 'operator' => $k->operator, 'value' => $k->value ?? '', 'is_exclusion' => (bool) $k->is_exclusion, 'note' => (string) $k->note])->all();
        $this->open = true;
    }

    public function cancel(): void
    {
        $this->reset('open', 'editing', 'form', 'conditions');
        $this->resetValidation();
    }

    public function addCondition(): void
    {
        abort_unless($this->open && count($this->conditions) < 20, 422);
        $this->conditions[] = $this->blankCondition();
    }

    public function removeCondition(int $i): void
    {
        unset($this->conditions[$i]);
        $this->conditions = array_values($this->conditions);
    }

    /** A new field or operator starts from a valid operator and an empty value of the right shape. */
    public function updated(string $property): void
    {
        if (preg_match('/^conditions\.(\d+)\.(field|operator)$/', $property, $m) !== 1 || ! isset($this->conditions[(int) $m[1]])) {
            return;
        }
        $i = (int) $m[1];
        $c = &$this->conditions[$i];
        if ($m[2] === 'field' && ! in_array($c['operator'], EligibilityFields::operators((string) $c['field']), true)) {
            $c['operator'] = EligibilityFields::operators((string) $c['field'])[0] ?? 'eq';
        }
        $c['value'] = in_array($c['operator'], ['in', 'not_in'], true) ? [] : ($c['operator'] === 'between' ? ['', ''] : '');
    }

    public function save(): void
    {
        $this->resetValidation();
        $this->editor()->save(auth()->user(), $this->editing, $this->form, $this->conditions);
        session()->flash('criteria_status', __('eligibility.saved'));
        $this->cancel();
        $this->matches = null;
    }

    public function toggle(int $id): void
    {
        $row = DB::table('eligibility_criteria')->where('id', $id)->first();
        abort_if($row === null, 404);
        $this->editor()->setActive(auth()->user(), $id, ! $row->is_active);
        $this->matches = null;
    }

    public function remove(int $id): void
    {
        $this->editor()->delete(auth()->user(), $id);
        $this->matches = null;
        session()->flash('criteria_status', __('eligibility.deleted'));
        if ($this->editing === $id) {
            $this->cancel();
        }
    }

    public function runCheck(): void
    {
        $code = trim($this->checkCode);
        $family = $code === '' ? null : DB::table('families')->where('center_id', $this->checkCenter)->where('code', $code)->whereNull('deleted_at')->first(['id', 'code']);
        if ($family === null) {
            $this->check = null;
            $this->addError('checkCode', __('eligibility.check_not_found'));

            return;
        }
        $this->resetErrorBag('checkCode');
        $this->check = app(EligibilityEvaluator::class)->explain(auth()->user(), $this->checkCenter, (int) $family->id) + ['code' => $family->code];
    }

    public function render(): mixed
    {
        $user = auth()->user();
        $fields = collect(EligibilityFields::keys())->mapWithKeys(fn ($f) => [$f => ['type' => EligibilityFields::type($f), 'operators' => EligibilityFields::operators($f), 'options' => EligibilityFields::options($f)]]);

        return view('livewire.criteria.index', [
            'criteria' => $this->editor()->all($user),
            'currentYear' => app(EligibilityEvaluator::class)->currentYear(),
            'canFamilies' => app(AccountAccess::class)->centers($user, 'families.view')->isNotEmpty(),
            'fields' => $fields,
            'programs' => DB::table('programs')->orderBy('sort_order')->get(['id', 'code', 'name_ar', 'name_en']),
            'centers' => app(AccountAccess::class)->centers($user, 'families.view'),
        ])->layout('components.layouts.hc', ['title' => __('eligibility.title')]);
    }
}
