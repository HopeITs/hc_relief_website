<?php

namespace App\Tables;

use App\Support\DataScope;
use App\Support\TableTools\Column;
use App\Support\TableTools\Filter;
use App\Support\TableTools\TableDefinition;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** T22: partners for the unified search and its export: name, group, the programs they serve, and whether they are active. */
final class PartnersTable extends TableDefinition
{
    public function key(): string
    {
        return 'partners';
    }

    public function title(): string
    {
        return 'search.scopes.partners';
    }

    public function capability(): string
    {
        return 'partners.view';
    }

    public function centerColumn(): string
    {
        return 'pa.center_id';
    }

    public function base(): Builder
    {
        return DB::table('partners as pa')->join('centers as c', 'c.id', '=', 'pa.center_id')->leftJoin('partner_groups as g', 'g.id', '=', 'pa.partner_group_id')
            ->whereNull('pa.deleted_at')->select('pa.id', 'pa.center_id');
    }

    public function columns(): array
    {
        $name = app()->getLocale() === 'ar' ? 'name_ar' : 'name_en';
        $programs = '(SELECT GROUP_CONCAT(pr.code ORDER BY pr.sort_order SEPARATOR \'، \') FROM partner_programs pp JOIN programs pr ON pr.id = pp.program_id WHERE pp.partner_id = pa.id AND pp.is_active = 1 AND pp.deleted_at IS NULL'.DataScope::also('partner_programs', 'pp').')';

        return [
            new Column('name', 'search.cols.partner', 'COALESCE(NULLIF(pa.'.$name.", ''), pa.name_ar)", sortable: true, searchable: true),
            new Column('group', 'search.cols.group', 'g.'.$name, sortable: true),
            new Column('programs', 'search.cols.programs', $programs),
            new Column('active', 'search.cols.active', 'pa.is_active', sortable: true, value: fn ($r) => (bool) $r->active),
            new Column('center', 'family-ui.center', 'c.'.$name, sortable: true, visible: false),
        ];
    }

    public function filters(): array
    {
        $name = app()->getLocale() === 'ar' ? 'name_ar' : 'name_en';

        return [
            new Filter('center', 'family-ui.center', fn ($ids) => DB::table('centers')->whereIn('id', $ids)->pluck($name, 'id')->all(), fn ($q, $v) => $q->where('pa.center_id', (int) $v)),
            new Filter('program', 'search.cols.programs', fn ($ids) => DB::table('programs')->orderBy('sort_order')->pluck('code', 'id')->all(),
                fn ($q, $v) => $q->whereExists(fn ($q) => $q->selectRaw('1')->from('partner_programs as fp')->whereColumn('fp.partner_id', 'pa.id')->whereNull('fp.deleted_at')->where('fp.program_id', (int) $v))),
            new Filter('group', 'search.cols.group', fn ($ids) => DB::table('partner_groups')->orderBy('sort_order')->pluck($name, 'id')->all(), fn ($q, $v) => $q->where('pa.partner_group_id', (int) $v)),
            new Filter('active', 'search.cols.active', fn ($ids) => ['yes' => __('tables.yes'), 'no' => __('tables.no')], fn ($q, $v) => $q->where('pa.is_active', $v === 'yes')),
        ];
    }

    public function defaultOrder(Builder $query): void
    {
        $query->orderBy('pa.name_ar')->orderBy('pa.id');
    }
}
