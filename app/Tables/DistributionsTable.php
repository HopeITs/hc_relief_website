<?php

namespace App\Tables;

use App\Support\DataScope;
use App\Support\TableTools\Column;
use App\Support\TableTools\Filter;
use App\Support\TableTools\TableDefinition;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** T22: distributions for the unified search and its export: name, kind, program, date, and how many partner lists it has (approved ones apart). */
final class DistributionsTable extends TableDefinition
{
    public function key(): string
    {
        return 'distributions';
    }

    public function title(): string
    {
        return 'search.scopes.distributions';
    }

    public function capability(): string
    {
        return 'distributions.view';
    }

    public function centerColumn(): string
    {
        return 'd.center_id';
    }

    public function base(): Builder
    {
        return DB::table('distributions as d')->join('centers as c', 'c.id', '=', 'd.center_id')->leftJoin('programs as pr', 'pr.id', '=', 'd.program_id')
            ->whereNull('d.deleted_at')->select('d.id', 'd.center_id');
    }

    public function columns(): array
    {
        $name = app()->getLocale() === 'ar' ? 'name_ar' : 'name_en';
        $lists = '(SELECT COUNT(*) FROM distribution_partners dp WHERE dp.distribution_id = d.id AND dp.deleted_at IS NULL'.DataScope::also('distribution_partners', 'dp').')';
        $approved = '(SELECT COUNT(*) FROM distribution_partners dp WHERE dp.distribution_id = d.id AND dp.deleted_at IS NULL AND dp.list_approved = 1'.DataScope::also('distribution_partners', 'dp').')';

        return [
            new Column('name', 'search.cols.distribution', 'd.name', sortable: true, searchable: true),
            new Column('kind', 'search.cols.kind', 'd.kind', sortable: true, value: fn ($r) => __('search.kinds.'.$r->kind)),
            new Column('program', 'search.cols.program', 'pr.code', sortable: true),
            new Column('date', 'search.cols.month', "DATE_FORMAT(d.distributed_on, '%Y-%m')", sortable: true),
            new Column('lists', 'search.cols.lists', $lists, numeric: true),
            new Column('approved', 'search.cols.approved', $approved, numeric: true),
            new Column('center', 'family-ui.center', 'c.'.$name, sortable: true, visible: false),
        ];
    }

    public function filters(): array
    {
        $name = app()->getLocale() === 'ar' ? 'name_ar' : 'name_en';

        return [
            new Filter('center', 'family-ui.center', fn ($ids) => DB::table('centers')->whereIn('id', $ids)->pluck($name, 'id')->all(), fn ($q, $v) => $q->where('d.center_id', (int) $v)),
            new Filter('kind', 'search.cols.kind', fn ($ids) => ['cash' => __('search.kinds.cash'), 'in_kind' => __('search.kinds.in_kind')], fn ($q, $v) => $q->where('d.kind', $v)),
            new Filter('program', 'search.cols.program', fn ($ids) => DB::table('programs')->orderBy('sort_order')->pluck('code', 'id')->all(), fn ($q, $v) => $q->where('d.program_id', (int) $v)),
            Filter::dates('date_between', 'search.cols.date', 'd.distributed_on'),
            new Filter('year', 'search.cols.year', fn ($ids) => DB::table('distributions')->whereIn('center_id', $ids)->whereNull('deleted_at')->selectRaw('DISTINCT YEAR(COALESCE(distributed_on, created_at)) y')
                ->orderByDesc('y')->pluck('y')->filter()->mapWithKeys(fn ($y) => [(string) $y => (string) $y])->all(), fn ($q, $v) => $q->whereRaw('YEAR(COALESCE(d.distributed_on, d.created_at)) = ?', [(int) $v])),
        ];
    }

    public function defaultOrder(Builder $query): void
    {
        $query->orderByRaw('COALESCE(d.distributed_on, d.created_at) DESC')->orderByDesc('d.id');
    }
}
