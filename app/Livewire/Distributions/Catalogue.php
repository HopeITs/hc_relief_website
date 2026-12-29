<?php

namespace App\Livewire\Distributions;

use App\Livewire\Concerns\AsksFilters;
use App\Services\AccountAccess;
use App\Services\Distributions\Contents\Catalogue as Service;
use App\Services\Distributions\Contents\Entitlement;
use App\Services\Distributions\Setup\PayoutScales;
use App\Support\Filters\Multi;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * R22: what distributions are set up from, on one page: payout scales, ready-made baskets and items. Each opens in a window in the middle.
 * All checks live in the two services; a distribution never changes when something is edited here.
 */
class Catalogue extends Component
{
    use AsksFilters;
    use WithPagination;

    #[Url(as: 'center', except: 0)]
    public int $centerId = 0;

    /** The section a link opens on: "scales", "kits" or "items". Everything is on the page either way. */
    #[Url(except: '')]
    public string $tab = '';

    #[Url(as: 'q', except: '')]
    public string $search = '';

    /** @var list<string>|string one value or several; always read through Multi */
    #[Url]
    public $category = [];

    /** @var list<string> the ticked items */
    public array $picked = [];

    /** What was just done, shown in its own section. @var array{section: string, text: string}|null */
    #[Locked]
    public ?array $notice = null;

    /** "scale", "kit" or "item" while the window is open. */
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

    private function scales(): PayoutScales
    {
        return app(PayoutScales::class);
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
            $this->reset('picked', 'notice');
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
        $this->notice = null;
        $this->editing = $what;
        $this->editingId = $id;
        $this->form = $form;
    }

    private function done(string $section, string $text): void
    {
        $this->close();
        $this->notice = ['section' => $section, 'text' => $text];
    }

    // Payout scales -------------------------------------------------------------------------------------------------

    public function createScale(): void
    {
        $this->scales()->authorize(auth()->user(), $this->centerId, 'distributions.manage');
        $this->open('scale', null, ['name' => '', 'is_default' => false, 'steps' => [['members_count' => '1', 'amount' => '']]]);
    }

    /** Opens for reading too; the service decides who may save. */
    public function editScale(int $id): void
    {
        $row = $this->scales()->find(auth()->user(), $this->centerId, $id);
        $this->open('scale', $id, ['name' => $row->name, 'is_default' => (bool) $row->is_default,
            'steps' => $row->steps->map(fn ($s) => ['members_count' => (string) $s->members_count, 'amount' => Entitlement::trim($s->amount)])->all()]);
    }

    public function addStep(): void
    {
        abort_unless($this->editing === 'scale', 422);
        $last = collect($this->form['steps'] ?? [])->pluck('members_count')->filter(fn ($v) => is_numeric($v))->max();
        $this->form['steps'][] = ['members_count' => (string) (($last ?? 0) + 1), 'amount' => ''];
    }

    public function removeStep(int $index): void
    {
        abort_unless($this->editing === 'scale', 422);
        unset($this->form['steps'][$index]);
        $this->form['steps'] = array_values($this->form['steps'] ?? []);
    }

    public function deleteScale(int $id): void
    {
        $this->resetValidation();
        $this->scales()->delete(auth()->user(), $this->centerId, $id);
        $this->done('scales', __('distributions.scale_deleted'));
    }

    // Items and baskets ---------------------------------------------------------------------------------------------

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
        $user = auth()->user();
        if ($this->editing === 'scale') {
            $scales = $this->scales();
            $scales->save($user, $this->centerId, $this->editingId, $this->form);
            $this->done('scales', $scales->forked ? __('catalogue.scale_copied', ['name' => $scales->forked[1]])
                : __($this->editingId === null ? 'distributions.scale_created' : 'distributions.scale_saved'));
        } elseif ($this->editing === 'kit') {
            $this->service()->saveKit($user, $this->centerId, $this->editingId, $this->form);
            $this->done('kits', __('catalogue.saved'));
        } else {
            $this->service()->saveItem($user, $this->centerId, $this->editingId, $this->form);
            $this->done('items', __('catalogue.saved'));
        }
    }

    /** Stops the ticked items, or switches them on again: the same save as in the window, one item after the other. */
    public function switchPicked(bool $active): void
    {
        $service = $this->service();
        $service->authorize(auth()->user(), $this->centerId, 'distributions.manage');
        $rows = DB::table('catalog_items')->where('center_id', $this->centerId)->whereNull('deleted_at')->whereIn('id', Multi::ids($this->picked))
            ->where('is_active', ! $active)->get(['id', 'name', 'unit', 'category_id']);
        DB::transaction(fn () => $rows->each(fn ($row) => $service->saveItem(auth()->user(), $this->centerId, (int) $row->id, ['is_active' => $active] + (array) $row)));
        $this->reset('picked');
        $this->done('items', trans_choice($active ? 'catalogue.switched_on' : 'catalogue.switched_off', $rows->count(), ['count' => $rows->count()]));
    }

    public function deleteKit(int $id): void
    {
        $this->service()->deleteKit(auth()->user(), $this->centerId, $id);
        $this->done('kits', __('catalogue.deleted'));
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
            'scales' => $this->scales()->list($user, $this->centerId),
            'scale' => $this->editing === 'scale' && $this->editingId ? $this->scales()->find($user, $this->centerId, $this->editingId) : null,
            'rows' => $service->items($user, $this->centerId, ['search' => $this->search, 'category' => $this->category]),
            'kits' => $service->kits($user, $this->centerId),
            // A basket being edited keeps showing an item that has since been switched off.
            'choices' => $this->editing === 'kit' ? DB::table('catalog_items')->where('center_id', $this->centerId)->whereNull('deleted_at')
                ->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', array_map('intval', array_column($this->form['lines'] ?? [], 'catalog_item_id'))))
                ->orderBy('name')->get(['id', 'name', 'unit']) : collect(),
        ])->layout('components.layouts.hc', ['title' => __('catalogue.title')]);
    }
}
