<?php

namespace App\Tables;

use App\Support\ReceiptDay;
use App\Support\TableTools\Column;
use App\Support\TableTools\Filter;
use App\Support\TableTools\TableDefinition;
use App\Support\TableTools\TableState;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** T26: the aid history — every receipt the center has recorded (one row per family per distribution), newest first. Read only. */
final class AidHistoryTable extends TableDefinition
{
    public function key(): string
    {
        return 'aid_history';
    }

    public function title(): string
    {
        return 'desk.aid.title';
    }

    public function capability(): string
    {
        return 'distributions.view';
    }

    public function centerColumn(): string
    {
        return 'pli.center_id';
    }

    /**
     * Read from the receipts in their own order: left to choose, the database starts from the partners and sorts a quarter of a
     * million rows to show twenty five. A search or another sort needs every row anyway.
     */
    public function joinHint(TableState $state): string
    {
        return $state->search === '' && $state->sort === null ? 'STRAIGHT_JOIN' : '';
    }

    /** Without a search or filter the total needs only the joins that can hide a receipt. */
    public function total(TableState $state, array $centers): ?int
    {
        if ($state->search !== '' || $state->filters !== []) {
            return null;
        }

        return (int) DB::table('payout_list_items as pli')->join('distribution_partners as dp', 'dp.id', '=', 'pli.distribution_partner_id')->join('distributions as d', 'd.id', '=', 'dp.distribution_id')
            ->leftJoin('families as f', 'f.id', '=', 'pli.family_id')->whereIn('pli.center_id', $centers)->where('pli.is_received', true)
            ->whereNull('pli.deleted_at')->whereNull('dp.deleted_at')->whereNull('d.deleted_at')->whereNull('f.deleted_at')
            ->selectRaw('STRAIGHT_JOIN COUNT(*) AS total')->value('total');
    }

    public function base(): Builder
    {
        return DB::table('payout_list_items as pli')->join('distribution_partners as dp', 'dp.id', '=', 'pli.distribution_partner_id')->join('distributions as d', 'd.id', '=', 'dp.distribution_id')
            ->leftJoin('partner_programs as pp', 'pp.id', '=', 'dp.partner_program_id')->leftJoin('partners as pa', 'pa.id', '=', 'pp.partner_id')->leftJoin('programs as pr', 'pr.id', '=', DB::raw('COALESCE(pp.program_id, d.program_id)'))
            ->leftJoin('families as f', 'f.id', '=', 'pli.family_id')->join('centers as c', 'c.id', '=', 'pli.center_id')
            ->where('pli.is_received', true)->whereNull('pli.deleted_at')->whereNull('dp.deleted_at')->whereNull('d.deleted_at')->whereNull('f.deleted_at') // a row with no family passes too

            ->select('pli.id', 'pli.center_id', 'pli.family_id');
    }

    public function columns(): array
    {
        $name = app()->getLocale() === 'ar' ? 'name_ar' : 'name_en';

        return [
            new Column('received', 'desk.cols.received_on', ReceiptDay::sql(), sortable: true),
            new Column('code', 'families.fields.code', 'f.code', sortable: true, searchable: true, value: fn ($r) => $r->code ?? __('payouts.no_family')),
            new Column('receiver', 'desk.cols.receiver', ActiveFamiliesTable::RECEIVER, searchable: true),
            new Column('distribution', 'desk.cols.distribution', 'd.name', sortable: true, searchable: true),
            new Column('kind', 'desk.cols.kind', 'd.kind', sortable: true, value: fn ($r) => __('distributions.kinds.'.$r->kind)),
            new Column('program', 'desk.cols.program', 'pr.code', sortable: true, searchable: true),
            new Column('partner', 'desk.cols.partner', "COALESCE(NULLIF(pa.$name, ''), pa.name_ar, dp.title)", sortable: true, searchable: true),
            new Column('members', 'desk.cols.members', 'pli.members_count', sortable: true, numeric: true),
            new Column('amount', 'desk.cols.amount', 'pli.amount', sortable: true, numeric: true),
            new Column('center', 'family-ui.center', 'c.'.$name, sortable: true, visible: false),
        ];
    }

    public function filters(): array
    {
        $name = app()->getLocale() === 'ar' ? 'name_ar' : 'name_en';

        return [
            new Filter('center', 'family-ui.center', fn ($ids) => DB::table('centers')->whereIn('id', $ids)->pluck($name, 'id')->all(), fn ($q, $v) => $q->where('pli.center_id', (int) $v)),
            Filter::dates('received_between', 'desk.cols.received_on', ReceiptDay::sql()),
            new Filter('year', 'desk.cols.year', fn ($ids) => $this->years($ids), fn ($q, $v) => $q->whereRaw('YEAR('.ReceiptDay::sql().') = ?', [(int) $v])),
            new Filter('program', 'desk.cols.program', fn ($ids) => DB::table('programs')->orderBy('sort_order')->pluck('code', 'id')->all(), fn ($q, $v) => $q->where('pr.id', (int) $v)),
            new Filter('partner', 'desk.cols.partner', fn ($ids) => DB::table('partners')->whereIn('center_id', $ids)->whereNull('deleted_at')->orderBy('name_ar')->pluck($name, 'id')->all(), fn ($q, $v) => $q->where('pp.partner_id', (int) $v)),
            new Filter('kind', 'desk.cols.kind', fn ($ids) => collect(['cash', 'in_kind'])->mapWithKeys(fn ($k) => [$k => __('distributions.kinds.'.$k)])->all(), fn ($q, $v) => $q->where('d.kind', (string) $v)),
        ];
    }

    public function defaultOrder(Builder $query): void
    {
        $query->orderByRaw(ReceiptDay::sql().' DESC')->orderByDesc('pli.id');
    }

    /**
     * The years of the distributions and of the recorded days: reading the day of every receipt would take a second.
     *
     * @param  list<int>  $centers
     * @return array<int, int>
     */
    private function years(array $centers): array
    {
        return DB::table('distributions')->whereIn('center_id', $centers)->whereNull('deleted_at')->selectRaw('DISTINCT YEAR(COALESCE(distributed_on, created_at)) as y')->pluck('y')
            ->concat(DB::table('payout_list_items')->whereIn('center_id', $centers)->where('is_received', true)->whereNull('deleted_at')->whereNotNull('received_at')->selectRaw('DISTINCT YEAR(received_at) as y')->pluck('y'))
            ->unique()->sortDesc()->mapWithKeys(fn ($y) => [(int) $y => (int) $y])->all();
    }

    /**
     * Newest first without sorting a quarter of a million receipts: the newest distributions that hold enough receipts for this page,
     * together with the receipts recorded since the oldest of them, contain every receipt of the page.
     */
    public function pageIds(TableState $state, array $centers, int $page, int $perPage): ?array
    {
        $need = $page * $perPage;
        if ($state->search !== '' || $state->filters !== [] || $state->sort !== null || $need > 5000) {
            return null;
        }
        $rows = fn () => $this->base()->whereIn('pli.center_id', $centers)->selectRaw(ReceiptDay::sql().' as day')->orderByRaw(ReceiptDay::sql().' DESC')->orderByDesc('pli.id')->limit($need);
        $days = DB::table('distributions as d')->whereIn('d.center_id', $centers)->whereNull('d.deleted_at')->selectRaw('d.id, COALESCE(d.distributed_on, DATE(d.created_at)) as day')->orderByDesc('day')->get()->groupBy('day');
        $chosen = [];
        foreach ($days as $since => $same) {
            array_push($chosen, ...$same->pluck('id')->all());
            $found = $rows()->whereIn('d.id', $chosen)->whereNull('pli.received_at')->get();
            if ($found->count() >= $need) {
                return $found->concat($rows()->where('pli.received_at', '>=', $since.' 00:00:00')->get())
                    ->sort(fn ($a, $b) => [$b->day, $b->id] <=> [$a->day, $a->id])->slice($need - $perPage, $perPage)->pluck('id')->values()->all();
            }
        }

        return null;
    }
}
