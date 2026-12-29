<?php

namespace App\Tables;

use App\Services\Complaints\ComplaintService;
use App\Support\TableTools\Column;
use App\Support\TableTools\Filter;
use App\Support\TableTools\TableDefinition;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** T23: the complaints list: priority first, then the newest. Used by the complaints screen and its export. */
final class ComplaintsTable extends TableDefinition
{
    public function key(): string
    {
        return 'complaints';
    }

    public function title(): string
    {
        return 'complaints.title';
    }

    public function capability(): string
    {
        return 'complaints.view';
    }

    public function centerColumn(): string
    {
        return 'c.center_id';
    }

    public function base(): Builder
    {
        return DB::table('complaints as c')->join('families as f', fn ($j) => $j->on('f.id', '=', 'c.family_id')->on('f.center_id', '=', 'c.center_id'))
            ->join('centers as ce', 'ce.id', '=', 'c.center_id')->leftJoin('accounts as a', 'a.id', '=', 'c.assigned_to')
            ->whereNull('c.deleted_at')->whereNull('f.deleted_at')->select('c.id', 'c.center_id', 'c.family_id', 'c.status as state_now');
    }

    public function columns(): array
    {
        $name = app()->getLocale() === 'ar' ? 'name_ar' : 'name_en';

        return [
            new Column('family', 'complaints.family', 'f.code', sortable: true, searchable: true),
            new Column('received', 'complaints.received_on', 'c.received_on', sortable: true),
            new Column('description', 'complaints.description', 'c.description', searchable: true),
            new Column('status', 'complaints.status', 'c.status', sortable: true, value: fn ($r) => __('complaints.statuses.'.$r->status)),
            new Column('within', 'complaints.within_criteria', 'c.within_criteria', sortable: true, value: fn ($r) => __('complaints.within.'.$r->within)),
            new Column('priority', 'complaints.priority', 'c.is_priority', sortable: true, value: fn ($r) => (bool) $r->priority),
            new Column('assignee', 'complaints.assignee', 'a.name', sortable: true, searchable: true),
            new Column('follow_up', 'complaints.follow_up_on', 'c.follow_up_on', sortable: true),
            new Column('outcome', 'complaints.outcome', 'c.outcome', searchable: true, visible: false),
            new Column('resolved', 'complaints.resolved_at', 'c.resolved_at', sortable: true, visible: false),
            new Column('center', 'family-ui.center', 'ce.'.$name, sortable: true, visible: false),
        ];
    }

    public function filters(): array
    {
        $name = app()->getLocale() === 'ar' ? 'name_ar' : 'name_en';

        return [
            new Filter('center', 'family-ui.center', fn ($ids) => DB::table('centers')->whereIn('id', $ids)->pluck($name, 'id')->all(), fn ($q, $v) => $q->where('c.center_id', (int) $v)),
            new Filter('status', 'complaints.status', fn ($ids) => collect(ComplaintService::STATUSES)->mapWithKeys(fn ($s) => [$s => __('complaints.statuses.'.$s)])->all(), fn ($q, $v) => $q->where('c.status', $v)),
            new Filter('within', 'complaints.within_criteria', fn ($ids) => collect(ComplaintService::WITHIN)->mapWithKeys(fn ($s) => [$s => __('complaints.within.'.$s)])->all(), fn ($q, $v) => $q->where('c.within_criteria', $v)),
            new Filter('priority', 'complaints.priority', fn ($ids) => ['yes' => __('tables.yes'), 'no' => __('tables.no')], fn ($q, $v) => $q->where('c.is_priority', $v === 'yes')),
            new Filter('assignee', 'complaints.assignee', fn ($ids) => DB::table('accounts as a')->join('account_center_capabilities as g', 'g.account_id', '=', 'a.id')->whereIn('g.center_id', $ids)
                ->where('g.capability', 'complaints.manage')->whereNull('g.revoked_at')->distinct()->orderBy('a.name')->pluck('a.name', 'a.id')->all(), fn ($q, $v) => $q->where('c.assigned_to', (int) $v)),
            new Filter('mine', 'complaints.mine', fn ($ids) => ['yes' => __('tables.yes')], fn ($q, $v) => $q->where('c.assigned_to', (int) auth()->id())),
            new Filter('follow_up', 'complaints.follow_up_on', fn ($ids) => __('complaints.follow_ups'), fn ($q, $v) => match ($v) {
                'late' => $q->where('c.status', '<>', 'closed')->where('c.follow_up_on', '<', now()->toDateString()),
                'week' => $q->where('c.status', '<>', 'closed')->whereBetween('c.follow_up_on', [now()->toDateString(), now()->addDays(7)->toDateString()]),
                default => $q->where('c.status', '<>', 'closed')->whereNull('c.follow_up_on'),
            }),
            Filter::dates('received_between', 'complaints.received_on', 'c.received_on'),
            new Filter('area', 'families.fields.area_id', fn ($ids) => DB::table('areas')->whereIn('center_id', $ids)->orderBy('sort_order')->pluck($name, 'id')->all(), fn ($q, $v) => $q->where('f.area_id', (int) $v)),
            new Filter('year', 'complaints.year', fn ($ids) => DB::table('complaints')->whereIn('center_id', $ids)->whereNull('deleted_at')->selectRaw('DISTINCT YEAR(received_on) y')
                ->orderByDesc('y')->pluck('y')->filter()->mapWithKeys(fn ($y) => [(string) $y => (string) $y])->all(), fn ($q, $v) => $q->whereRaw('YEAR(c.received_on) = ?', [(int) $v])),
        ];
    }

    public function defaultOrder(Builder $query): void
    {
        $query->orderByDesc('c.is_priority')->orderByDesc('c.received_on')->orderByDesc('c.id');
    }
}
