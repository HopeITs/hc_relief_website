<?php

namespace App\Livewire\Funders;

use App\Services\Budgets\Budgets;
use App\Services\Budgets\Funders;
use App\Services\Lookups\LookupCatalog;
use App\Services\Lookups\LookupEditor;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;

/** R16: the funders, each with its budgets and partners. Adding and changing one opens a window; the rules are those of the helper lists. */
class Index extends Component
{
    #[Url(as: 'center', except: 0)]
    public int $centerId = 0;

    #[Locked]
    public ?int $editingId = null;

    #[Locked]
    public bool $editing = false;

    public array $form = [];

    public function mount(): void
    {
        $this->centerId = $this->centerId ?: (int) $this->service()->centers(auth()->user())->first()?->id;
        $this->service()->authorize(auth()->user(), $this->centerId);
    }

    private function service(): Funders
    {
        return app(Funders::class);
    }

    private function editor(): LookupEditor
    {
        return app(LookupEditor::class);
    }

    public function updatedCenterId(): void
    {
        $this->service()->authorize(auth()->user(), $this->centerId);
        $this->close();
    }

    public function create(): void
    {
        $this->editor()->authorize(auth()->user(), $this->centerId);
        $this->close();
        $this->form = app(LookupCatalog::class)->defaults('programs');
        $this->editing = true;
    }

    public function edit(int $id): void
    {
        $row = (array) $this->editor()->find(auth()->user(), $this->centerId, 'programs', $id);
        $this->close();
        $this->form = array_intersect_key($row, app(LookupCatalog::class)->defaults('programs'));
        $this->form['is_active'] = (bool) $this->form['is_active'];
        $this->editingId = $id;
        $this->editing = true;
    }

    public function close(): void
    {
        $this->reset('editing', 'editingId', 'form');
        $this->resetValidation();
    }

    public function save(): void
    {
        abort_unless($this->editing, 422);
        $this->resetValidation();
        $new = $this->editingId === null;
        $id = $this->editor()->save(auth()->user(), $this->centerId, 'programs', $this->editingId, $this->form);
        session()->flash('funders_status', __('funders.saved'));
        // A new funder stays open: its logo can be added now that it exists.
        $new ? $this->edit($id) : $this->close();
    }

    public function delete(): void
    {
        abort_unless($this->editing && $this->editingId !== null, 422);
        $this->resetValidation();
        $this->editor()->delete(auth()->user(), $this->centerId, 'programs', $this->editingId);
        $this->close();
        session()->flash('funders_status', __('funders.deleted'));
    }

    #[On('attachments-changed')]
    public function attachmentsChanged(): void {}

    public function render(): mixed
    {
        $user = auth()->user();

        return view('livewire.funders.index', $this->service()->all($user, $this->centerId) + [
            'centers' => $this->service()->centers($user),
            'canManage' => $this->service()->can($user, $this->centerId, 'lookups.manage'),
            'canBudget' => app(Budgets::class)->canManage($user, $this->centerId),
        ])->layout('components.layouts.hc', ['title' => __('funders.title')]);
    }
}
