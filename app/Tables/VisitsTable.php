<?php

namespace App\Tables;

use App\Services\Visits\VisitService;
use App\Support\TableTools\Column;
use App\Support\TableTools\Filter;
use App\Support\TableTools\TableDefinition;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class VisitsTable extends TableDefinition
{
    public function key(): string
    {
        return 'visits';
    }

    public function title(): string
    {
        return 'visits.title';
    }

    public function capability(): string
    {
        return 'visits.view';
    }

    public function centerColumn(): string
    {
        return 'v.center_id';
    }

    public function base(): Builder
    {
        return DB::table('visits as v')->join('families as f', fn ($j) => $j->on('f.id', '=', 'v.family_id')->on('f.center_id', '=', 'v.center_id'))
            ->join('visit_types as t', 't.id', '=', 'v.visit_type_id')->join('centers as c', 'c.id', '=', 'v.center_id')
            ->whereNull('v.deleted_at')->whereNull('f.deleted_at')->select('v.id', 'v.center_id', 'v.family_id');
    }

    public function columns(): array
    {
        $name = app()->getLocale() === 'ar' ? 'name_ar' : 'name_en';
        $team = "(SELECT GROUP_CONCAT(COALESCE(NULLIF(vs.{$name}, ''), vs.name_ar) ORDER BY vv.position SEPARATOR '، ') FROM visit_visitors vv JOIN visitors vs ON vs.id = vv.visitor_id WHERE vv.visit_id = v.id AND vv.deleted_at IS NULL)";

        return [
            new Column('family', 'visits.fields.family', 'f.code', sortable: true, searchable: true),
            new Column('type', 'visits.fields.visit_type_id', 't.'.$name, sortable: true),
            new Column('name', 'visits.fields.name', 'v.name', sortable: true, searchable: true),
            new Column('state', 'visits.fields.state', 'v.state', sortable: true, value: fn ($r) => __('visits.states.'.$r->state)),
            new Column('scheduled', 'visits.fields.scheduled_on', 'v.scheduled_on', sortable: true),
            new Column('visited', 'visits.fields.visited_on', 'v.visited_on', sortable: true),
            new Column('team', 'visits.fields.team', $team),
            new Column('reason', 'visits.fields.cancel_reason', 'v.cancel_reason', searchable: true, visible: false),
            new Column('center', 'visits.center', 'c.'.$name, sortable: true, visible: false),
        ];
    }

    public function filters(): array
    {
        $name = app()->getLocale() === 'ar' ? 'name_ar' : 'name_en';

        return [
            new Filter('center', 'visits.center', fn ($ids) => DB::table('centers')->whereIn('id', $ids)->pluck($name, 'id')->all(), fn ($q, $v) => $q->where('v.center_id', (int) $v)),
            new Filter('type', 'visits.fields.visit_type_id', fn ($ids) => DB::table('visit_types')->orderBy('sort_order')->pluck($name, 'id')->all(), fn ($q, $v) => $q->where('v.visit_type_id', (int) $v)),
            new Filter('state', 'visits.fields.state', fn ($ids) => collect(VisitService::STATES)->mapWithKeys(fn ($s) => [$s => __('visits.states.'.$s)])->all(), fn ($q, $v) => $q->where('v.state', $v)),
            new Filter('round', 'visits.fields.me_round', fn ($ids) => DB::table('visits')->whereIn('center_id', $ids)->whereNotNull('me_round')->distinct()->orderBy('me_round')->pluck('me_round')
                ->mapWithKeys(fn ($r) => [(string) $r => 'M&E - '.$r])->all(), fn ($q, $v) => $q->where('v.me_round', (int) $v)),
            new Filter('visitor', 'visits.fields.visitor', fn ($ids) => DB::table('visitors')->whereIn('center_id', $ids)->orderBy('sort_order')->pluck($name, 'id')->all(),
                fn ($q, $v) => $q->whereExists(fn ($q) => $q->selectRaw('1')->from('visit_visitors as fv')->whereColumn('fv.visit_id', 'v.id')->whereNull('fv.deleted_at')->where('fv.visitor_id', (int) $v))),
            Filter::dates('visited_between', 'visits.fields.visited_on', 'v.visited_on'),
            Filter::dates('scheduled_between', 'visits.fields.scheduled_on', 'v.scheduled_on'),
            new Filter('area', 'families.fields.area_id', fn ($ids) => DB::table('areas')->whereIn('center_id', $ids)->orderBy('sort_order')->pluck($name, 'id')->all(), fn ($q, $v) => $q->where('f.area_id', (int) $v)),
            new Filter('year', 'visits.year', fn ($ids) => DB::table('visits')->whereIn('center_id', $ids)->whereNull('deleted_at')->selectRaw('DISTINCT YEAR(COALESCE(visited_on, scheduled_on)) y')
                ->orderByDesc('y')->pluck('y')->filter()->mapWithKeys(fn ($y) => [(string) $y => (string) $y])->all(), fn ($q, $v) => $q->whereRaw('YEAR(COALESCE(v.visited_on, v.scheduled_on)) = ?', [(int) $v])),
        ];
    }

    public function defaultOrder(Builder $query): void
    {
        $query->orderByRaw('COALESCE(v.visited_on, v.scheduled_on) DESC')->orderByDesc('v.id');
    }
}
