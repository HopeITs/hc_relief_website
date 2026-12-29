<?php

namespace App\Livewire\Families;

use App\Livewire\Concerns\TogglesFilters;
use App\Services\AccountAccess;
use App\Support\FamilyCodes;
use App\Support\TableTools\PreparedTable;
use App\Support\TableTools\TableQuery;
use App\Tables\FamiliesTable;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Component;
use Livewire\WithPagination;

/** Aggregate desktop Show Map replacement, using the family list's permissions and filters. */
class Map extends Component
{
    use TogglesFilters;
    use WithPagination;

    public string $search = '';

    public array $filters = [];

    public function clearFilters(): void
    {
        $this->reset('search', 'filters', 'ask', 'askUnknown', 'askDone');
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedFilters(): void
    {
        $this->resetPage();
    }

    protected function preparedTable(): PreparedTable
    {
        return app(TableQuery::class)->prepare(auth()->user(), app(FamiliesTable::class), [
            'search' => $this->search, 'filters' => $this->filters, 'columns' => ['code'],
        ]);
    }

    public function render(): mixed
    {
        AccountAccess::forget();
        $table = $this->preparedTable();
        $total = $table->query()->count();
        $points = $table->query()->select('f.id', 'f.center_id', 'f.latitude', 'f.longitude')->selectRaw(FamilyCodes::sql('f').' as code')
            ->whereNotNull('f.latitude')->whereNotNull('f.longitude')
            ->whereBetween('f.latitude', [-90, 90])->whereBetween('f.longitude', [-180, 180])
            ->get()->map(fn ($row) => [
                'code' => $row->code, 'latitude' => (float) $row->latitude, 'longitude' => (float) $row->longitude,
                'url' => route('families.show', ['locale' => app()->getLocale(), 'center' => $row->center_id, 'family' => $row->id]),
            ])->all();

        $page = max(1, (int) $this->getPage());
        $mappedFamilies = new LengthAwarePaginator(array_slice($points, ($page - 1) * 25, 25), count($points), 25, $page);

        return view('livewire.families.map-index', ['table' => $table, 'points' => $points, 'total' => $total, 'mappedFamilies' => $mappedFamilies])
            ->layout('components.layouts.hc', ['title' => __('family-ui.map_title')]);
    }
}
