<?php

namespace Tests\Support;

use App\Support\TableTools\Column;
use App\Support\TableTools\Filter;
use App\Support\TableTools\TableDefinition;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** A test-only list over families: the shape a module's definition takes (T08 writes the real one). */
class FamilyListFixture extends TableDefinition
{
    public function key(): string
    {
        return 'test_families';
    }

    public function title(): string
    {
        return 'tables.search';
    }

    public function capability(): string
    {
        return 'families.view';
    }

    public function centerColumn(): string
    {
        return 'f.center_id';
    }

    public function base(): Builder
    {
        return DB::table('families as f')->leftJoin('areas as a', 'a.id', '=', 'f.area_id')->whereNull('f.deleted_at')->select('f.id');
    }

    public function columns(): array
    {
        return [
            new Column('code', 'tables.search', 'f.code', sortable: true, searchable: true),
            new Column('area', 'tables.columns', 'a.name_ar', sortable: true, searchable: true),
            new Column('address', 'tables.export', 'f.address', searchable: true),
            new Column('building', 'tables.sort_by', 'f.building_no', sortable: true, numeric: true, visible: false),
            new Column('mobile', 'tables.actions', 'f.mobile', searchable: true, capability: 'contacts.view'),
            new Column('shared', 'tables.any', 'f.lives_with_other_family', value: fn ($row) => (bool) $row->shared),
        ];
    }

    public function filters(): array
    {
        return [new Filter('area', 'tables.columns',
            fn (array $centers) => DB::table('areas')->whereIn('center_id', $centers)->orderBy('id')->pluck('name_ar', 'id')->all(),
            fn (Builder $query, string $value) => $query->where('f.area_id', (int) $value))];
    }

    public function defaultOrder(Builder $query): void
    {
        $query->orderBy('f.id');
    }
}
