<?php

namespace App\Livewire\Distributions\Setup;

use App\Livewire\Concerns\AsksFilters;
use App\Services\AccountAccess;
use App\Services\Attachments\AttachmentStore;
use App\Services\Budgets\Budgets;
use App\Services\Distributions\Contents\Catalogue;
use App\Services\Distributions\Contents\Entitlement;
use App\Services\Distributions\DistributionSteps;
use App\Services\Distributions\Setup\DistributionSetup;
use App\Services\Distributions\Targets;
use App\Support\Cities;
use App\Support\Filters\Multi;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** T15: distributions of a center, their kind, scale or items, partners and slots. All checks live in DistributionSetup. */
class Index extends Component
{
    use AsksFilters;
    use WithPagination;

    #[Url(as: 'center', except: 0)]
    public int $centerId = 0;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    /** @var list<string>|string one value or several; always read through Multi */
    #[Url]
    public $kind = [];

    /** @var list<string>|string */
    #[Url]
    public $program = [];

    /** @var list<string>|string */
    #[Url]
    public $year = [];

    /** @var list<string>|string */
    #[Url]
    public $city = [];

    #[Locked]
    #[Url(as: 'distribution')]
    public ?int $editingId = null;

    #[Locked]
    #[Url(as: 'new', except: false)]
    public bool $creating = false;

    #[Locked]
    public bool $open = false;

    /** The budget a new distribution starts from (the "new distribution" button of a budget). */
    #[Url(as: 'budget', except: '')]
    public string $fromBudget = '';

    /** Which half of a distribution's page shows: its setup, or its lists. */
    #[Url(except: '')]
    public string $stage = '';

    /** R17: the finished distribution whose missing receipts are shown in a window. */
    #[Locked]
    public ?int $missedId = null;

    public array $form = [];

    public string $newPartner = '';

    /** @var array<int, array{slot_date: string, slot_time: string}> new slot inputs keyed by distribution_partner id */
    public array $slotInputs = [];

    /** @var array<string, mixed> the criteria filters of a distribution with chosen families */
    public array $filters = [];

    public string $codes = '';

    public string $targetSearch = '';

    #[Locked]
    public ?int $previewCount = null;

    /** Schema v9: "what does a family of N get?" for the contents on the form. */
    public string $previewMembers = '5';

    public string $pickKit = '';

    public string $pickItem = '';

    public function mount(): void
    {
        $this->centerId = $this->centerId ?: (int) app(AccountAccess::class)->centers(auth()->user(), 'distributions.view')->first()?->id;
        $this->service()->authorize(auth()->user(), $this->centerId);
        if ($this->editingId !== null) {
            $stage = $this->stage;
            $this->edit($this->editingId);
            $this->stage = in_array($stage, ['setup', 'lists'], true) ? $stage : $this->stage;
        } elseif ($this->creating) {
            $this->create($this->fromBudget);
        }
    }

    private function service(): DistributionSetup
    {
        return app(DistributionSetup::class);
    }

    /** @return array<string, array<string, mixed>> */
    protected function askFields(): array
    {
        $name = fn ($row) => app()->getLocale() === 'ar' ? $row->name_ar : ($row->name_en ?: $row->name_ar);

        return [
            'kind' => ['model' => 'kind', 'label' => __('distributions.fields.kind'), 'chosen' => $this->kind, 'options' => ['cash' => __('distributions.kinds.cash'), 'in_kind' => __('distributions.kinds.in_kind')],
                'words' => ['cash' => ['نقدي', 'نقدية', 'مالي', 'مالية', 'cash'], 'in_kind' => ['عيني', 'عينية', 'in kind']]],
            'program' => ['model' => 'program', 'label' => __('distributions.fields.program_id'), 'chosen' => $this->program,
                'options' => DB::table('programs')->orderBy('sort_order')->get(['id', 'code', 'name_ar', 'name_en'])->mapWithKeys(fn ($p) => [$p->id => $p->code.' — '.$name($p)])->all()],
            'city' => ['model' => 'city', 'label' => __('distributions.fields.city_id'), 'chosen' => $this->city, 'options' => Cities::options()],
            'year' => ['model' => 'year', 'label' => __('distributions.year'), 'chosen' => $this->year,
                'options' => $this->service()->years(auth()->user(), $this->centerId)->mapWithKeys(fn ($y) => [$y => (string) $y])->all()],
        ];
    }

    protected function searchProperty(): ?string
    {
        return 'search';
    }

    public function updated(string $property): void
    {
        if ($property === 'centerId') {
            $this->service()->authorize(auth()->user(), $this->centerId);
            $this->close();
        }
        if (in_array($property, ['centerId', 'search', 'kind', 'program', 'year', 'city'], true)) {
            $this->resetPage();
            $this->resetPage('finished');
        }
        if ($property === 'targetSearch') {
            $this->resetPage('targets');
        }
        if (str_starts_with($property, 'filters.')) {
            $this->previewCount = null;
        }
        if (in_array($property, ['form.program_id', 'form.audience'], true) && $this->open && $this->editingId === null) {
            $this->pickLinks();
        }
        if ($property === 'form.budget_id') {
            // The cost is written in the budget's currency, so it does not survive a change of currency.
            $currencies = $this->service()->budgetOptions($this->centerId)->pluck('currency', 'id');
            $currency = $currencies[(int) ($this->form['budget_id'] ?? 0)] ?? null;
            if ($currency !== ($this->form['cost_currency'] ?? null)) {
                $this->form['in_kind_cost'] = '';
            }
            $this->form['cost_currency'] = $currency;
            if ($this->open && $this->editingId === null) {
                $this->startFromBudget();
            }
        }
        if ($property === 'form.kind') {
            // Cash and in-kind are kept apart: switching clears what belongs to the other kind.
            $this->form['payout_scale_id'] = '';
            $this->form['exchange_rate'] = '';
            $this->form['items'] = ($this->form['kind'] ?? '') === 'in_kind' ? [$this->blankItem()] : [];
            $this->form['kits'] = [];
        }
        if (preg_match('/\Aform\.((items|kits\.\d+\.lines)\.\d+)\.item_name\z/', $property, $m) === 1) {
            $this->fillFromCatalogue($m[1]);
        }
    }

    /** A typed name the catalogue knows brings its unit and category, without overwriting what is already filled. */
    private function fillFromCatalogue(string $path): void
    {
        $row = data_get($this->form, $path);
        $item = app(Catalogue::class)->activeItems($this->centerId)->firstWhere('name', trim((string) ($row['item_name'] ?? '')));
        if ($item === null || filled($row['unit'] ?? null)) {
            return;
        }
        data_set($this->form, $path.'.unit', $item->unit);
        data_set($this->form, $path.'.category_id', (string) $item->category_id);
    }

    private function blankItem(): array
    {
        return ['id' => null, 'item_name' => '', 'unit' => '', 'category_id' => '', 'quantity' => '', 'basis' => 'per_family', 'tiers' => [['from' => '1', 'qty' => '']]];
    }

    private function blankKit(): array
    {
        return ['id' => null, 'kit_id' => null, 'name' => '', 'basis' => 'per_family', 'quantity' => '1', 'tiers' => [['from' => '1', 'qty' => '1']], 'lines' => [$this->blankLine()]];
    }

    private function blankLine(): array
    {
        return ['id' => null, 'item_name' => '', 'unit' => '', 'category_id' => '', 'quantity' => ''];
    }

    /** Stored rule → the rows the form edits. */
    private function formTiers(mixed $rule): array
    {
        $tiers = collect(Entitlement::tiers($rule))->map(fn ($t) => ['from' => (string) $t['from'], 'qty' => Entitlement::trim($t['qty'])])->all();

        return $tiers ?: [['from' => '1', 'qty' => '1']];
    }

    private function editingContents(): void
    {
        abort_unless($this->open && ($this->form['kind'] ?? '') === 'in_kind', 422);
    }

    /** A new partner distribution starts with every partner of the program that has families. */
    private function pickLinks(): void
    {
        $program = (int) ($this->form['program_id'] ?? 0);
        $this->form['links'] = ($this->form['audience'] ?? '') === 'program_partners' && $program > 0
            ? $this->service()->linkOptions($this->centerId, $program)->where('families', '>', 0)->map(fn ($l) => (string) $l->id)->values()->all() : [];
    }

    /** What the budget already knows is filled in: funder, kind, scale or ready-made basket, partners, and a suggested name. */
    private function startFromBudget(): void
    {
        $budget = $this->service()->budgetOptions($this->centerId)->firstWhere('id', (int) ($this->form['budget_id'] ?? 0));
        if ($budget === null) {
            return;
        }
        $kind = $budget->kind ?? $this->form['kind'];
        $scales = $this->service()->scales($this->centerId);
        $scale = $scales->firstWhere('id', $budget->payout_scale_id) ?? $scales->firstWhere('is_default', true);
        $this->form = ['kind' => $kind, 'program_id' => (string) $budget->program_id, 'payout_scale_id' => $kind === 'cash' ? (string) $scale?->id : '', 'exchange_rate' => '', 'kits' => [],
            'items' => $kind === 'in_kind' ? [$this->blankItem()] : [],
            // A funder that is not one of our programs has no partners of its own.
            'audience' => $budget->program_id === null ? 'manual' : 'program_partners'] + ($budget->city_id === null ? [] : ['city_id' => (string) $budget->city_id]) + $this->form;
        if ($kind === 'in_kind' && $budget->kit_id !== null && app(Catalogue::class)->kits(auth()->user(), $this->centerId)->where('is_active', true)->contains('id', $budget->kit_id)) {
            $this->pickKit = (string) $budget->kit_id;
            $this->addKit();
        }
        $this->pickLinks();
    }

    public function create(int|string $budget = ''): void
    {
        $this->service()->authorize(auth()->user(), $this->centerId, 'distributions.manage');
        $this->close();
        $default = $this->service()->scales($this->centerId)->firstWhere('is_default', true);
        $this->form = ['name' => '', 'kind' => 'cash', 'program_id' => (string) DB::table('programs')->where('is_active', true)->orderBy('sort_order')->orderBy('id')->value('id'),
            'distributed_on' => '', 'exchange_rate' => '', 'payout_scale_id' => $default ? (string) $default->id : '', 'notes' => '', 'city_id' => (string) DB::table('cities')->where('is_active', true)->orderBy('id')->value('id'), 'location' => '', 'items' => [], 'kits' => [],
            'audience' => 'program_partners', 'budget_id' => '', 'in_kind_cost' => '', 'cost_currency' => null, 'links' => []];
        $this->open = true;
        $this->creating = true;
        // One budget only: there is nothing to choose.
        $budgets = app(AccountAccess::class)->check(auth()->user(), $this->centerId, 'balances.view') ? $this->service()->budgetOptions($this->centerId) : collect();
        $pick = $budgets->firstWhere('id', (int) $budget) ?? ($budgets->count() === 1 ? $budgets->first() : null);
        if ($pick !== null) {
            $this->form = ['budget_id' => (string) $pick->id, 'cost_currency' => $pick->currency] + $this->form;
            $this->startFromBudget();
        }
    }

    public function edit(int $id): void
    {
        $row = $this->service()->find(auth()->user(), $this->centerId, $id);
        $this->close();
        $this->form = ['name' => $row->name, 'kind' => $row->kind, 'program_id' => (string) $row->program_id, 'distributed_on' => (string) ($row->distributed_on ? substr($row->distributed_on, 0, 7) : ''),
            'exchange_rate' => $row->exchange_rate === null ? '' : rtrim(rtrim((string) $row->exchange_rate, '0'), '.'), 'payout_scale_id' => (string) $row->payout_scale_id, 'notes' => (string) $row->notes, 'city_id' => (string) $row->city_id, 'location' => (string) $row->location,
            'items' => $row->items->whereNull('distribution_kit_id')->values()->map(fn ($i) => ['id' => $i->id, 'item_name' => $i->item_name, 'unit' => $i->unit, 'category_id' => (string) $i->category_id,
                'quantity' => $i->basis === 'tiers' ? '' : Entitlement::trim($i->quantity), 'basis' => $i->basis, 'tiers' => $this->formTiers($i->rule)])->all(),
            'kits' => $row->kits->map(fn ($k) => ['id' => $k->id, 'kit_id' => $k->kit_id, 'name' => $k->name, 'basis' => $k->basis, 'quantity' => $k->basis === 'tiers' ? '' : Entitlement::trim($k->quantity), 'tiers' => $this->formTiers($k->rule),
                'lines' => $row->items->where('distribution_kit_id', $k->id)->values()->map(fn ($i) => ['id' => $i->id, 'item_name' => $i->item_name, 'unit' => $i->unit, 'category_id' => (string) $i->category_id, 'quantity' => Entitlement::trim($i->quantity)])->all()])->all(),
            'audience' => $row->audience, 'budget_id' => (string) $row->budget_id, 'in_kind_cost' => (string) $row->in_kind_cost,
            'cost_currency' => $row->budget_id ? DB::table('budgets')->where('id', $row->budget_id)->value('currency') : null];
        $saved = $row->criteria;
        $this->filters = ['criterion_id' => (string) ($saved['criterion_id'] ?? ''), 'areas' => array_map('strval', $saved['areas'] ?? []), 'members_min' => (string) ($saved['members_min'] ?? ''),
            'members_max' => (string) ($saved['members_max'] ?? ''), 'funding' => (string) ($saved['funding'] ?? ''), 'exclude' => array_map('strval', $saved['exclude'] ?? []), 'split' => $saved['split'] ?? 'single'];
        $this->editingId = $id;
        $this->open = true;
        $this->stage = $row->partners->isEmpty() ? 'setup' : 'lists';
    }

    public function openMissed(int $id): void
    {
        $this->service()->find(auth()->user(), $this->centerId, $id);
        $this->resetPage('missed');
        $this->missedId = $id;
    }

    public function closeMissed(): void
    {
        $this->missedId = null;
    }

    public function show(string $stage): void
    {
        abort_unless($this->open && in_array($stage, ['setup', 'lists'], true), 422);
        $this->stage = $stage;
    }

    /** The lists table changed something: the stage bar and the lock are read again. */
    #[On('lists-changed')]
    #[On('names-changed')]
    public function listsChanged(): void {}

    public function close(): void
    {
        $this->reset('editingId', 'creating', 'open', 'form', 'newPartner', 'slotInputs', 'filters', 'codes', 'targetSearch', 'previewCount', 'pickKit', 'pickItem', 'fromBudget', 'stage', 'missedId');
        $this->resetPage('targets');
        $this->resetValidation();
    }

    public function addItem(): void
    {
        $this->editingContents();
        $item = app(Catalogue::class)->activeItems($this->centerId)->firstWhere('id', (int) $this->pickItem);
        $this->form['items'][] = ($item ? ['item_name' => $item->name, 'unit' => $item->unit, 'category_id' => (string) $item->category_id] : []) + $this->blankItem();
        $this->pickItem = '';
    }

    /** A new empty basket, or a copy of the chosen ready-made one. */
    public function addKit(): void
    {
        $this->editingContents();
        $kit = $this->pickKit === '' ? null : app(Catalogue::class)->findKit(auth()->user(), $this->centerId, (int) $this->pickKit);
        $this->form['kits'][] = $kit === null ? $this->blankKit() : ['kit_id' => $kit->id, 'name' => $kit->name,
            'lines' => $kit->lines->map(fn ($l) => ['id' => null, 'item_name' => $l->name, 'unit' => $l->unit, 'category_id' => (string) $l->category_id, 'quantity' => Entitlement::trim($l->quantity)])->values()->all()] + $this->blankKit();
        $this->pickKit = '';
        // The blank item row a new in-kind distribution starts with is not needed once there is a basket.
        $this->form['items'] = array_values(array_filter($this->form['items'] ?? [], fn ($i) => filled($i['item_name'] ?? null) || filled($i['quantity'] ?? null)));
    }

    public function removeKit(int $index): void
    {
        $this->editingContents();
        unset($this->form['kits'][$index]);
        $this->form['kits'] = array_values($this->form['kits']);
    }

    public function addLine(int $kit): void
    {
        $this->editingContents();
        abort_unless(isset($this->form['kits'][$kit]), 422);
        $this->form['kits'][$kit]['lines'][] = $this->blankLine();
    }

    public function removeLine(int $kit, int $line): void
    {
        $this->editingContents();
        abort_unless(isset($this->form['kits'][$kit]), 422);
        unset($this->form['kits'][$kit]['lines'][$line]);
        $this->form['kits'][$kit]['lines'] = array_values($this->form['kits'][$kit]['lines']);
    }

    /** @param string $path  "items.0" or "kits.1" */
    public function addTier(string $path): void
    {
        $this->editingContents();
        abort_unless(preg_match('/\A(items|kits)\.\d+\z/', $path) === 1 && data_get($this->form, $path) !== null, 422);
        $tiers = data_get($this->form, $path.'.tiers', []);
        $last = $tiers === [] ? 0 : (int) (end($tiers)['from'] ?: 1);
        $tiers[] = ['from' => (string) ($last + 3), 'qty' => ''];
        data_set($this->form, $path.'.tiers', $tiers);
    }

    public function removeTier(string $path, int $index): void
    {
        $this->editingContents();
        abort_unless(preg_match('/\A(items|kits)\.\d+\z/', $path) === 1 && $index > 0, 422);
        $tiers = data_get($this->form, $path.'.tiers', []);
        unset($tiers[$index]);
        data_set($this->form, $path.'.tiers', array_values($tiers));
    }

    /** What a family of the typed size would get from the contents as they are on the form now, saved or not. */
    private function preview(): ?array
    {
        $members = (int) $this->previewMembers;
        if (! $this->open || ($this->form['kind'] ?? '') !== 'in_kind' || $members < 1 || $members > 999) {
            return null;
        }
        $rule = fn (array $r) => ['tiers' => array_values($r['tiers'] ?? [])];
        $row = fn (array $r, ?int $kit) => (object) ['item_name' => trim((string) ($r['item_name'] ?? '')), 'unit' => trim((string) ($r['unit'] ?? '')), 'quantity' => (float) ($r['quantity'] ?? 0),
            'basis' => $kit === null ? ($r['basis'] ?? '') : 'per_family', 'rule' => $rule($r), 'distribution_kit_id' => $kit];
        $items = [];
        $kits = [];
        foreach ($this->form['items'] ?? [] as $i) {
            $items[] = $row($i, null);
        }
        foreach ($this->form['kits'] ?? [] as $n => $k) {
            $kits[] = (object) ['id' => $n + 1, 'name' => (string) ($k['name'] ?: __('distributions.basket')), 'quantity' => (float) ($k['quantity'] ?? 0), 'basis' => $k['basis'] ?? '', 'rule' => $rule($k)];
            foreach ($k['lines'] ?? [] as $line) {
                $items[] = $row($line, $n + 1);
            }
        }

        return Entitlement::lines(array_filter($items, fn ($i) => $i->item_name !== ''), $kits, $members);
    }

    public function removeItem(int $index): void
    {
        abort_unless($this->open, 422);
        unset($this->form['items'][$index]);
        $this->form['items'] = array_values($this->form['items'] ?? []);
    }

    public function save(): void
    {
        abort_unless($this->open, 422);
        $this->resetValidation();
        $created = $this->editingId === null;
        $input = $this->form;
        if (($input['kind'] ?? '') === 'in_kind' && ! filled($input['budget_id'] ?? null)) {
            $input['exchange_rate'] = '';
        }
        $this->editingId = $this->service()->save(auth()->user(), $this->centerId, $this->editingId, $input);
        session()->flash('distributions_status', __($created ? 'distributions.created' : 'distributions.saved'));
        $this->edit($this->editingId); // reload: new item ids, normalised numbers
        // A new distribution goes straight on to its lists; a correction stays where it was made.
        $this->stage = $created && $this->stage === 'lists' ? 'lists' : 'setup';
    }

    public function delete(int $id): void
    {
        $this->resetValidation();
        $this->service()->delete(auth()->user(), $this->centerId, $id);
        $this->close();
        session()->flash('distributions_status', __('distributions.deleted'));
    }

    public function addPartner(): void
    {
        abort_unless($this->editingId !== null, 422);
        $this->resetValidation();
        $this->service()->addPartner(auth()->user(), $this->centerId, $this->editingId, $this->newPartner === '' ? null : $this->newPartner);
        $this->newPartner = '';
    }

    public function removePartner(int $id): void
    {
        $this->resetValidation();
        $this->service()->removePartner(auth()->user(), $this->centerId, $id);
    }

    public function addMissing(): void
    {
        abort_unless($this->editingId !== null, 422);
        $this->resetValidation();
        $count = $this->service()->addMissingPartners(auth()->user(), $this->centerId, $this->editingId);
        session()->flash('distributions_status', __('distributions.missing_added', ['count' => $count]));
    }

    public function previewTargets(): void
    {
        abort_unless($this->editingId !== null, 422);
        $this->resetValidation();
        $this->previewCount = app(Targets::class)->preview(auth()->user(), $this->centerId, $this->editingId, $this->filters);
    }

    public function applyTargets(): void
    {
        abort_unless($this->editingId !== null, 422);
        $this->resetValidation();
        $result = app(Targets::class)->apply(auth()->user(), $this->centerId, $this->editingId, $this->filters);
        $this->previewCount = null;
        $this->resetPage('targets');
        session()->flash('targets_status', __('distributions.applied', $result));
    }

    public function addCodes(): void
    {
        abort_unless($this->editingId !== null, 422);
        $this->resetValidation();
        $result = app(Targets::class)->addCodes(auth()->user(), $this->centerId, $this->editingId, $this->codes, $this->filters['split'] ?? null);
        // Codes that were not found stay in the box to be corrected.
        $this->codes = implode(' ', $result['unknown']);
        session()->flash('targets_status', __('distributions.codes_added', ['added' => $result['added']])
            .($result['unknown'] === [] ? '' : ' '.__('distributions.codes_unknown', ['codes' => implode('، ', $result['unknown'])])));
    }

    public function removeTarget(int $family): void
    {
        abort_unless($this->editingId !== null, 422);
        $this->resetValidation();
        app(Targets::class)->remove(auth()->user(), $this->centerId, $this->editingId, $family);
    }

    public function addSlot(int $partner): void
    {
        $this->resetValidation();
        $input = $this->slotInputs[$partner] ?? [];
        $this->service()->saveSlot(auth()->user(), $this->centerId, $partner, null, ['slot_date' => $input['slot_date'] ?? '', 'slot_time' => $input['slot_time'] ?? '']);
        unset($this->slotInputs[$partner]);
    }

    public function removeSlot(int $partner, int $slot): void
    {
        $this->resetValidation();
        $this->service()->deleteSlot(auth()->user(), $this->centerId, $partner, $slot);
    }

    /** The attachments drawer added or removed a file: refresh the counts. */
    #[On('attachments-changed')]
    public function attachmentsChanged(): void {}

    public function render(): mixed
    {
        $user = auth()->user();
        $service = $this->service();
        $editing = $this->editingId ? $service->find($user, $this->centerId, $this->editingId) : null;
        $filters = ['search' => $this->search, 'kind' => $this->kind, 'program' => $this->program, 'year' => $this->year, 'city' => $this->city];
        $rows = $this->open ? null : $service->list($user, $this->centerId, $filters + ['finished' => false]);
        $finished = $this->open ? null : $service->list($user, $this->centerId, $filters + ['finished' => true]);
        $listed = collect($rows?->items())->concat($finished?->items() ?? [])->pluck('id')->map(fn ($id) => (int) $id)->all();
        $shown = $editing ? [(int) $editing->id] : $listed;
        $byPartner = in_array($editing->audience ?? '', DistributionSetup::PARTNER_AUDIENCES, true);
        $chosen = in_array($editing->audience ?? '', Targets::AUDIENCES, true);
        $canBudget = app(AccountAccess::class)->check($user, $this->centerId, 'balances.view');
        $newByPartner = $this->open && ! $editing && in_array($this->form['audience'] ?? '', DistributionSetup::PARTNER_AUDIENCES, true);

        return view('livewire.distributions.setup.index', [
            'fields' => $this->askFields(),
            'rows' => $rows,
            'finished' => $finished,
            'steps' => app(DistributionSteps::class)->many($this->centerId, $shown, app()->getLocale()),
            'missed' => $this->missedId && ! $this->open ? $service->missed($user, $this->centerId, $this->missedId) : null,
            'missedName' => $this->missedId ? $service->find($user, $this->centerId, $this->missedId)->name : '',
            'canFamilies' => app(AccountAccess::class)->check($user, $this->centerId, 'families.view'),
            'budgetLeft' => $this->open && $canBudget && $service->budgetOptions($this->centerId)->contains('id', (int) ($this->form['budget_id'] ?? 0)) ? app(Budgets::class)->find($user, $this->centerId, (int) $this->form['budget_id'])->unallocated : null,
            'attachmentCounts' => app(AttachmentStore::class)->counts($user, $this->centerId, 'distribution', $shown),
            'canManage' => $service->canManage($user, $this->centerId),
            'canPartners' => app(AccountAccess::class)->check($user, $this->centerId, 'partners.view'),
            'centers' => app(AccountAccess::class)->centers($user, 'distributions.view'),
            'programs' => DB::table('programs')->orderBy('sort_order')->orderBy('id')->get(['id', 'code', 'name_ar', 'name_en', 'is_active']),
            'years' => $service->years($user, $this->centerId),
            'scales' => $service->scales($this->centerId),
            'editing' => $editing,
            'categories' => $this->open ? app(Catalogue::class)->categories() : collect(),
            'catalogue' => $this->open ? app(Catalogue::class)->activeItems($this->centerId) : collect(),
            'kitOptions' => $this->open ? app(Catalogue::class)->kits($user, $this->centerId)->where('is_active', true)->filter(fn ($k) => $k->lines->isNotEmpty()) : collect(),
            'previewLines' => $this->preview(),
            'available' => $byPartner ? $service->availableLinks($this->centerId, $editing->id) : collect(),
            'byPartner' => $byPartner,
            'chosen' => $chosen,
            'missing' => $byPartner ? $service->missingLinks($this->centerId, $editing->id) : collect(),
            'linkOptions' => $newByPartner && (int) ($this->form['program_id'] ?? 0) > 0 ? $service->linkOptions($this->centerId, (int) $this->form['program_id']) : collect(),
            'laterMonths' => $this->open && ($editing || $newByPartner) ? $service->laterMonths($this->centerId, $editing?->id, (string) ($this->form['distributed_on'] ?? ''), (array) ($this->form['links'] ?? [])) : collect(),
            'canBudget' => $canBudget,
            // A distribution can move to another budget of the same funder and kind.
            'budgets' => $this->open && $canBudget ? $service->budgetOptions($this->centerId)
                ->filter(fn ($b) => ! $editing || (int) $editing->budget_id === (int) $b->id || Budgets::mismatch($b, $editing->kind, $editing->program_id) === null)->values() : collect(),
            'targets' => $chosen ? app(Targets::class)->page($user, $this->centerId, $editing->id, $this->targetSearch) : null,
            'criteria' => $chosen && $editing->audience === 'criteria' ? app(Targets::class)->savedCriteria() : collect(),
            'areas' => $chosen && $editing->audience === 'criteria' ? DB::table('areas')->where('center_id', $this->centerId)->orderBy('sort_order')->orderBy('name_ar')->get(['id', 'name_ar', 'name_en']) : collect(),
            'others' => $chosen && $editing->audience === 'criteria' ? DB::table('distributions')->where('center_id', $this->centerId)->where('id', '!=', $editing->id)->whereNull('deleted_at')
                ->orderByRaw('distributed_on IS NULL')->orderByDesc('distributed_on')->orderByDesc('id')->limit(40)->get(['id', 'name']) : collect(),
        ])->layout('components.layouts.hc', ['title' => __('distributions.title')]);
    }
}
