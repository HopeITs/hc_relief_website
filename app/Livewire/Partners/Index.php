<?php

namespace App\Livewire\Partners;

use App\Services\AccountAccess;
use App\Services\Attachments\AttachmentStore;
use App\Services\Partners\PartnerDirectory;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** T09: partners of a center, their group, logo and program links. All checks live in PartnerDirectory. */
class Index extends Component
{
    use WithPagination;

    #[Url(as: 'center', except: 0)]
    public int $centerId = 0;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $group = '';

    #[Url(except: '')]
    public string $program = '';

    #[Url(except: 'active')]
    public string $status = 'active';

    #[Locked]
    #[Url(as: 'partner')]
    public ?int $editingId = null;

    #[Locked]
    public bool $open = false;

    public array $form = [];

    public string $newProgram = '';

    public function mount(): void
    {
        $this->centerId = $this->centerId ?: (int) app(AccountAccess::class)->centers(auth()->user(), 'partners.view')->first()?->id;
        $this->service()->authorize(auth()->user(), $this->centerId);
        if ($this->editingId !== null) {
            $this->edit($this->editingId);
        }
    }

    private function service(): PartnerDirectory
    {
        return app(PartnerDirectory::class);
    }

    public function updated(string $property): void
    {
        if ($property === 'centerId') {
            $this->service()->authorize(auth()->user(), $this->centerId);
            $this->close();
        }
        if (in_array($property, ['centerId', 'search', 'group', 'program', 'status'], true)) {
            $this->resetPage();
        }
    }

    public function create(): void
    {
        $this->service()->authorize(auth()->user(), $this->centerId, 'partners.manage');
        $this->close();
        $this->form = ['name_ar' => '', 'name_en' => '', 'partner_group_id' => '', 'is_active' => true];
        $this->open = true;
    }

    public function edit(int $id): void
    {
        $row = $this->service()->find(auth()->user(), $this->centerId, $id);
        $this->close();
        $this->form = ['name_ar' => $row->name_ar, 'name_en' => (string) $row->name_en, 'partner_group_id' => (string) $row->partner_group_id, 'is_active' => (bool) $row->is_active];
        $this->editingId = $id;
        $this->open = true;
    }

    public function close(): void
    {
        $this->reset('editingId', 'open', 'form', 'newProgram');
        $this->resetValidation();
    }

    public function save(): void
    {
        abort_unless($this->open, 422);
        $created = $this->editingId === null;
        $this->editingId = $this->service()->save(auth()->user(), $this->centerId, $this->editingId, $this->form);
        session()->flash('partners_status', __($created ? 'partners.created' : 'partners.saved'));
        // A new partner stays open so its logo and programs can be added straight away.
        if (! $created) {
            $this->close();
        }
    }

    public function delete(int $id): void
    {
        $this->resetValidation();
        $this->service()->delete(auth()->user(), $this->centerId, $id);
        $this->close();
        session()->flash('partners_status', __('partners.deleted'));
    }

    public function link(): void
    {
        abort_unless($this->editingId !== null, 422);
        $this->resetValidation();
        $this->service()->link(auth()->user(), $this->centerId, $this->editingId, $this->newProgram === '' ? null : $this->newProgram);
        $this->newProgram = '';
    }

    public function toggleLink(int $link, bool $active): void
    {
        $this->resetValidation();
        $this->service()->setLinkActive(auth()->user(), $this->centerId, $link, $active);
    }

    public function unlink(int $link): void
    {
        $this->resetValidation();
        $this->service()->unlink(auth()->user(), $this->centerId, $link);
    }

    /** The attachments drawer added or removed a file: refresh the counts. */
    #[On('attachments-changed')]
    public function attachmentsChanged(): void {}

    public function render(): mixed
    {
        $user = auth()->user();
        $service = $this->service();
        $editing = $this->editingId ? $service->find($user, $this->centerId, $this->editingId) : null;

        $rows = $service->list($user, $this->centerId, ['search' => $this->search, 'group' => $this->group, 'program' => $this->program, 'status' => $this->status]);

        return view('livewire.partners.index', [
            'rows' => $rows,
            'attachmentCounts' => app(AttachmentStore::class)->counts($user, $this->centerId, 'partner', collect($rows->items())->pluck('id')->all()),
            'canManage' => $service->canManage($user, $this->centerId),
            'canLists' => app(AccountAccess::class)->check($user, $this->centerId, 'distributions.view'),
            'canBalances' => app(AccountAccess::class)->check($user, $this->centerId, 'balances.view'),
            'centers' => app(AccountAccess::class)->centers($user, 'partners.view'),
            'groups' => DB::table('partner_groups')->orderBy('sort_order')->orderBy('id')->get(['id', 'name_ar', 'name_en', 'is_active']),
            'programs' => DB::table('programs')->orderBy('sort_order')->orderBy('id')->get(['id', 'code', 'name_ar', 'name_en']),
            'editing' => $editing,
            'available' => $editing ? $service->availablePrograms($editing->id) : collect(),
        ])->layout('components.layouts.hc', ['title' => __('partners.title')]);
    }
}
