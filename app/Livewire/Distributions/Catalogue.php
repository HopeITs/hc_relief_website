<?php

namespace App\Livewire\Distributions;

use App\Livewire\Concerns\AsksFilters;
use App\Services\AccountAccess;
use App\Services\Distributions\Contents\Catalogue as Service;
use App\Services\Distributions\Contents\Entitlement;
use App\Support\Filters\Multi;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Schema v9: the item catalogue and ready-made baskets of a center. All checks live in the service. */
class Catalogue extends Component
{
    use AsksFilters;
    use WithPagination;

    #[Url(as: 'center', except: 0)]
    public int $centerId = 0;

    #[Url(except: 'items')]
    public string $tab = 'items';

    #[Url(as: 'q', except: '')]
    public string $search = '';

    /** @var list<string>|string one value or several; always read through Multi */
    #[Url]
    public $category = [];

    /** "item" or "kit" while the drawer is open. */
    #[Locked]
    public ?string $editing = null;

    #[Locked]
    public ?int $editingId = null;

    public array $form = [];

    public function mount(): void
    {
        $this->centerId = $this->centerId ?: (int) app(AccountAccess::class)->centers(auth()->user(), 'distributions.view')->first()?->id;
        $this->service()->authorize(auth()->user(), $this->centerId);
    }

    private function service(): Service
    {
        return app(Service::class);
    }

    /** @return array<string, array<string, mixed>> */
    protected function askFields(): array
    {
        $name = fn ($row) => app()->getLocale() === 'ar' ? $row->name_ar : ($row->name_en ?: $row->name_ar);

        return ['category' => ['model' => 'category', 'label' => __('catalogue.category'), 'chosen' => $this->category,
            'options' => $this->service()->categories()->mapWithKeys(fn ($c) => [$c->id => $name($c)])->all()]];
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
        if (in_array($property, ['centerId', 'search', 'category'], true)) {
            $this->resetPage();
        }
    }

    public function close(): void
    {
        $this->reset('editing', 'editingId', 'form');
        $this->resetValidation();
    }

    private function open(string $what, ?int $id, array $form): void
    {
        $this->resetValidation();
        $this->editing = $what;
        $this->editingId = $id;
        $this->form = $form;
    }

    public function createItem(): void
    {
        $this->service()->authorize(auth()->user(), $this->centerId, 'distributions.manage');
        $this->open('item', null, ['name' => '', 'unit' => '', 'category_id' => Multi::clean($this->category)[0] ?? '', 'is_active' => true]);
    }

    public function editItem(int $id): void
    {
        $this->service()->authorize(auth()->user(), $this->centerId);
        $row = DB::table('catalog_items')->where('id', $id)->where('center_id', $this->centerId)->whereNull('deleted_at')->first();
        abort_if($row === null, 404);
        $this->open('item', $id, ['name' => $row->name, 'unit' => $row->unit, 'category_id' => (string) $row->category_id, 'is_active' => (bool) $row->is_active]);
    }

    public function createKit(): void
    {
        $this->service()->authorize(auth()->user(), $this->centerId, 'distributions.manage');
        $this->open('kit', null, ['name' => '', 'notes' => '', 'is_active' => true, 'lines' => [['catalog_item_id' => '', 'quantity' => '']]]);
    }

    public function editKit(int $id, bool $copy = false): void
    {
        $kit = $this->service()->findKit(auth()->user(), $this->centerId, $id);
        $this->open('kit', $copy ? null : $id, ['name' => $copy ? __('catalogue.copy_name', ['name' => $kit->name]) : $kit->name, 'notes' => (string) $kit->notes, 'is_active' => (bool) $kit->is_active,
            'lines' => $kit->lines->map(fn ($l) => ['catalog_item_id' => (string) $l->catalog_item_id, 'quantity' => Entitlement::trim($l->quantity)])->values()->all()]);
    }

    public function addLine(): void
    {
        abort_unless($this->editing === 'kit', 422);
        $this->form['lines'][] = ['catalog_item_id' => '', 'quantity' => ''];
    }

    public function removeLine(int $index): void
    {
        abort_unless($this->editing === 'kit', 422);
        unset($this->form['lines'][$index]);
        $this->form['lines'] = array_values($this->form['lines'] ?? []);
    }

    public function save(): void
    {
        abort_unless($this->editing !== null, 422);
        $this->resetValidation();
        $this->editing === 'item'
            ? $this->service()->saveItem(auth()->user(), $this->centerId, $this->editingId, $this->form)
            : $this->service()->saveKit(auth()->user(), $this->centerId, $this->editingId, $this->form);
        $this->close();
        session()->flash('catalogue_status', __('catalogue.saved'));
    }

    public function deleteKit(int $id): void
    {
        $this->service()->deleteKit(auth()->user(), $this->centerId, $id);
        $this->close();
        session()->flash('catalogue_status', __('catalogue.deleted'));
    }

    public function render(): mixed
    {
        $user = auth()->user();
        $service = $this->service();

        return view('livewire.distributions.catalogue', [
            'centers' => app(AccountAccess::class)->centers($user, 'distributions.view'),
            'canManage' => $service->canManage($user, $this->centerId),
            'categories' => $service->categories(),
            'fields' => $this->askFields(),
            'rows' => $this->tab === 'kits' ? null : $service->items($user, $this->centerId, ['search' => $this->search, 'category' => $this->category]),
            'kits' => $this->tab === 'kits' ? $service->kits($user, $this->centerId) : null,
            // A basket being edited keeps showing an item that has since been switched off.
            'choices' => $this->editing === 'kit' ? DB::table('catalog_items')->where('center_id', $this->centerId)->whereNull('deleted_at')
                ->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', array_map('intval', array_column($this->form['lines'] ?? [], 'catalog_item_id'))))
                ->orderBy('name')->get(['id', 'name', 'unit']) : collect(),
        ])->layout('components.layouts.hc', ['title' => __('catalogue.title')]);
    }
}
