<?php

namespace App\Livewire\Distributions\Setup;

use App\Services\AccountAccess;
use App\Services\Attachments\AttachmentStore;
use App\Services\Distributions\Setup\DistributionSetup;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** T15: distributions of a center, their kind, scale or items, partners and slots. All checks live in DistributionSetup. */
class Index extends Component
{
    use WithPagination;

    #[Url(as: 'center', except: 0)]
    public int $centerId = 0;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $kind = '';

    #[Url(except: '')]
    public string $program = '';

    #[Url(except: '')]
    public string $year = '';

    #[Locked]
    #[Url(as: 'distribution')]
    public ?int $editingId = null;

    #[Locked]
    #[Url(as: 'new', except: false)]
    public bool $creating = false;

    #[Locked]
    public bool $open = false;

    public array $form = [];

    public string $newPartner = '';

    /** @var array<int, array{slot_date: string, slot_time: string}> new slot inputs keyed by distribution_partner id */
    public array $slotInputs = [];

    public function mount(): void
    {
        $this->centerId = $this->centerId ?: (int) app(AccountAccess::class)->centers(auth()->user(), 'distributions.view')->first()?->id;
        $this->service()->authorize(auth()->user(), $this->centerId);
        if ($this->editingId !== null) {
            $this->edit($this->editingId);
        } elseif ($this->creating) {
            $this->create();
        }
    }

    private function service(): DistributionSetup
    {
        return app(DistributionSetup::class);
    }

    public function updated(string $property): void
    {
        if ($property === 'centerId') {
            $this->service()->authorize(auth()->user(), $this->centerId);
            $this->close();
        }
        if (in_array($property, ['centerId', 'search', 'kind', 'program', 'year'], true)) {
            $this->resetPage();
        }
        if ($property === 'form.kind') {
            // Cash and in-kind are kept apart: switching clears what belongs to the other kind.
            $this->form['payout_scale_id'] = '';
            $this->form['exchange_rate'] = '';
            $this->form['items'] = ($this->form['kind'] ?? '') === 'in_kind' ? [$this->blankItem()] : [];
        }
    }

    private function blankItem(): array
    {
        return ['id' => null, 'item_name' => '', 'unit' => '', 'quantity' => '', 'basis' => 'per_family'];
    }

    public function create(): void
    {
        $this->service()->authorize(auth()->user(), $this->centerId, 'distributions.manage');
        $this->close();
        $default = $this->service()->scales($this->centerId)->firstWhere('is_default', true);
        $this->form = ['name' => '', 'kind' => 'cash', 'program_id' => (string) DB::table('programs')->where('is_active', true)->orderBy('sort_order')->orderBy('id')->value('id'),
            'distributed_on' => '', 'exchange_rate' => '', 'payout_scale_id' => $default ? (string) $default->id : '', 'notes' => '', 'items' => []];
        $this->open = true;
        $this->creating = true;
    }

    public function edit(int $id): void
    {
        $row = $this->service()->find(auth()->user(), $this->centerId, $id);
        $this->close();
        $this->form = ['name' => $row->name, 'kind' => $row->kind, 'program_id' => (string) $row->program_id, 'distributed_on' => (string) ($row->distributed_on ? substr($row->distributed_on, 0, 10) : ''),
            'exchange_rate' => $row->exchange_rate === null ? '' : rtrim(rtrim((string) $row->exchange_rate, '0'), '.'), 'payout_scale_id' => (string) $row->payout_scale_id, 'notes' => (string) $row->notes,
            'items' => $row->items->map(fn ($i) => ['id' => $i->id, 'item_name' => $i->item_name, 'unit' => $i->unit, 'quantity' => (string) $i->quantity, 'basis' => $i->basis])->all()];
        $this->editingId = $id;
        $this->open = true;
    }

    public function close(): void
    {
        $this->reset('editingId', 'creating', 'open', 'form', 'newPartner', 'slotInputs');
        $this->resetValidation();
    }

    public function addItem(): void
    {
        abort_unless($this->open && ($this->form['kind'] ?? '') === 'in_kind', 422);
        $this->form['items'][] = $this->blankItem();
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
        $this->editingId = $this->service()->save(auth()->user(), $this->centerId, $this->editingId, $this->form);
        session()->flash('distributions_status', __($created ? 'distributions.created' : 'distributions.saved'));
        $this->edit($this->editingId); // reload: new item ids, normalised numbers; a new distribution stays open for its partners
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
        $rows = $service->list($user, $this->centerId, ['search' => $this->search, 'kind' => $this->kind, 'program' => $this->program, 'year' => $this->year]);

        return view('livewire.distributions.setup.index', [
            'rows' => $rows,
            'attachmentCounts' => app(AttachmentStore::class)->counts($user, $this->centerId, 'distribution', collect($rows->items())->pluck('id')->all()),
            'canManage' => $service->canManage($user, $this->centerId),
            'canPartners' => app(AccountAccess::class)->check($user, $this->centerId, 'partners.view'),
            'centers' => app(AccountAccess::class)->centers($user, 'distributions.view'),
            'programs' => DB::table('programs')->orderBy('sort_order')->orderBy('id')->get(['id', 'code', 'name_ar', 'name_en', 'is_active']),
            'years' => $service->years($user, $this->centerId),
            'scales' => $service->scales($this->centerId),
            'editing' => $editing,
            'available' => $editing ? $service->availableLinks($this->centerId, $editing->id) : collect(),
        ])->layout('components.layouts.hc', ['title' => __('distributions.title')]);
    }
}
