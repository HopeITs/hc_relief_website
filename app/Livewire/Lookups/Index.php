<?php

namespace App\Livewire\Lookups;

use App\Services\AccountAccess;
use App\Services\Attachments\AttachmentStore;
use App\Services\Lookups\LookupCatalog;
use App\Services\Lookups\LookupEditor;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    #[Url]
    public string $table = 'programs';

    public int $centerId = 0;

    public string $search = '';

    #[Locked]
    public ?int $editingId = null;

    #[Locked]
    public bool $editing = false;

    #[Locked]
    public array $editingContext = [];

    public array $form = [];

    public function mount(): void
    {
        $this->centerId = (int) app(AccountAccess::class)->centers(auth()->user(), 'lookups.manage')->first()?->id;
        $this->service()->authorize(auth()->user(), $this->centerId);
    }

    private function service(): LookupEditor
    {
        return app(LookupEditor::class);
    }

    public function updatedTable(): void
    {
        app(LookupCatalog::class)->definition($this->table);
        $this->cancel();
        $this->resetPage();
    }

    public function updatedCenterId(): void
    {
        $this->service()->authorize(auth()->user(), $this->centerId);
        $this->cancel();
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function create(): void
    {
        $this->service()->authorize(auth()->user(), $this->centerId);
        $this->cancel();
        $this->form = app(LookupCatalog::class)->defaults($this->table);
        $this->editingContext = [$this->table, $this->centerId];
        $this->editing = true;
    }

    public function edit(int $id): void
    {
        $row = (array) $this->service()->find(auth()->user(), $this->centerId, $this->table, $id);
        $this->cancel();
        $this->form = array_intersect_key($row, app(LookupCatalog::class)->defaults($this->table));
        $this->editingId = $id;
        $this->editingContext = [$this->table, $this->centerId];
        $this->editing = true;
    }

    public function cancel(): void
    {
        $this->reset('editingId', 'editing', 'editingContext', 'form');
        $this->resetValidation();
    }

    public function save(): void
    {
        abort_unless($this->editing, 422);
        abort_unless($this->editingContext === [$this->table, $this->centerId], 422);
        $this->service()->save(auth()->user(), $this->centerId, $this->table, $this->editingId, $this->form);
        $this->cancel();
        session()->flash('lookup_status', __('lookups.saved'));
    }

    public function delete(int $id): void
    {
        $this->resetValidation();
        $this->service()->delete(auth()->user(), $this->centerId, $this->table, $id);
        $this->cancel();
        $this->resetPage();
        session()->flash('lookup_status', __('lookups.deleted'));
    }

    /** The attachments drawer added or removed a program file: refresh the counts. */
    #[On('attachments-changed')]
    public function attachmentsChanged(): void {}

    public function render(): mixed
    {
        $catalog = app(LookupCatalog::class);
        $rows = $this->service()->rows(auth()->user(), $this->centerId, $this->table, $this->search);

        return view('livewire.lookups.index', [
            'rows' => $rows, 'tables' => $catalog->tables(), 'fields' => $catalog->fields($this->table),
            'scoped' => $catalog->definition($this->table)['scope'] === 'center_lookup',
            'centers' => app(AccountAccess::class)->centers(auth()->user(), 'lookups.manage'),
            'attachmentCounts' => $this->table === 'programs'
                ? app(AttachmentStore::class)->counts(auth()->user(), $this->centerId, 'program', collect($rows->items())->pluck('id')->all()) : [],
            'categories' => $this->table === 'diseases' ? DB::table('disease_categories')->orderBy('sort_order')->get() : collect(),
        ])->layout('components.layouts.hc', ['title' => __('lookups.title')]);
    }
}
