<?php

namespace App\Services\Reports\Finance;

use App\Models\Account;
use App\Services\AccountAccess;
use App\Services\Budgets\PartnerBalances;
use App\Support\Filters\Multi;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * T20: the finance report over approved payout lists, grouped by partner, funder (program), kind of aid, year, budget, city or place of delivery, and inside each group by a second one of them. Cash and in-kind are kept apart:
 * cash figures are money (planned = the frozen amounts of the list rows, delivered = rows confirmed received), in-kind figures are
 * quantities per item and unit, never added to money. Incoming money and admin costs come from the lists' own fields (once per list).
 * Totals are the sum of the group rows; `reconcile()` compares the partner figures of a year with the balances ledger (T19).
 * Needs reports.view and balances.view in the center; every call checks again. Money is summed in cents.
 */
final class FinanceReport
{
    public const GROUPS = ['partner', 'program', 'kind', 'year', 'budget', 'city', 'place'];

    /** Where a list was handed out: the place of its appointment, or else the one written on the distribution. '|' separates two groupings. */
    private const PLACE = "NULLIF(REPLACE(TRIM(COALESCE(sl.place, d.location, '')), '|', '/'), '')";

    private const BLANK = ['distributions' => 0, 'lists' => 0, 'families' => 0, 'received_families' => 0, 'cash_planned' => 0, 'cash_delivered' => 0, 'incoming' => 0, 'admin' => 0];

    private const YEAR = 'YEAR(COALESCE(d.distributed_on, d.created_at))';

    public function __construct(private AccountAccess $access, private PartnerBalances $balances) {}

    private function authorize(Account $actor, int $center): void
    {
        AccountAccess::forget();
        abort_unless($this->access->check($actor, $center, 'reports.view') && $this->access->check($actor, $center, 'balances.view'), 403);
    }

    public function canExport(Account $actor, int $center): bool
    {
        AccountAccess::forget();

        return $this->access->check($actor, $center, 'reports.export') && $this->access->check($actor, $center, 'distributions.view');
    }

    private static function cents(mixed $v): int
    {
        return $v === null || $v === '' ? 0 : (int) round(((float) $v) * 100);
    }

    /** @return array{0: string, 1: string} key and label expressions of the grouping; key 0 = lists without a partner, program or budget */
    private function dimension(string $by): array
    {
        return match ($by) {
            'program' => ['COALESCE(pr.id, 0)', 'pr.name_ar'],
            'year' => [self::YEAR, self::YEAR],
            'kind' => ['d.kind', 'd.kind'],
            'budget' => ['COALESCE(b.id, 0)', 'b.name'],
            'city' => ['COALESCE(d.city_id, 0)', 'ci.name_ar'],
            'place' => ['COALESCE('.self::PLACE.", '0')", self::PLACE],
            default => ['COALESCE(pa.id, 0)', 'pa.name_ar'],
        };
    }

    /** Each of the filters takes one value or several; any of the values matches. */
    private function lists(int $center, array $filters): Builder
    {
        [$years, $programs, $partners, $budgets, $cities] = array_map(fn (string $key) => Multi::ids($filters[$key] ?? null), ['year', 'program', 'partner', 'budget', 'city']);
        $places = Multi::clean($filters['place'] ?? null);
        $slots = DB::table('distribution_slots')->whereNull('deleted_at')->whereNull('cancelled_at')->where('location', '<>', '')->groupBy('distribution_partner_id')->selectRaw('distribution_partner_id, MIN(location) as place');

        return DB::table('distribution_partners as dp')->join('distributions as d', 'd.id', '=', 'dp.distribution_id')->leftJoin('partner_programs as pp', 'pp.id', '=', 'dp.partner_program_id')
            ->leftJoin('partners as pa', 'pa.id', '=', 'pp.partner_id')->leftJoin('programs as pr', 'pr.id', '=', DB::raw('COALESCE(pp.program_id, d.program_id)'))
            ->leftJoin('budgets as b', fn ($j) => $j->on('b.id', '=', 'd.budget_id')->whereNull('b.deleted_at'))
            ->leftJoin('cities as ci', 'ci.id', '=', 'd.city_id')->leftJoinSub($slots, 'sl', 'sl.distribution_partner_id', '=', 'dp.id')
            ->when($cities !== [], fn ($q) => $q->whereIn('d.city_id', $cities))
            ->when($places !== [], fn ($q) => $q->whereIn(DB::raw(self::PLACE), $places))
            ->when($budgets !== [], fn ($q) => $q->whereIn('b.id', $budgets))
            ->when(Multi::clean($filters['kind'] ?? null, ['cash' => 1, 'in_kind' => 1]), fn ($q, $kinds) => $q->whereIn('d.kind', $kinds))
            ->where('dp.center_id', $center)->where('d.center_id', $center)->where('dp.list_approved', true)->whereNull('dp.deleted_at')->whereNull('d.deleted_at')
            ->when($years !== [], fn ($q) => $q->whereIn(DB::raw(self::YEAR), $years))
            ->when($programs !== [], fn ($q) => $q->whereIn('pr.id', $programs))
            ->when($partners !== [], fn ($q) => $q->whereIn('pa.id', $partners));
    }

    /**
     * @param  array{year?: mixed, program?: mixed, partner?: mixed, budget?: mixed, kind?: mixed, city?: mixed, place?: mixed}  $filters
     * @param  string  $then  a second grouping; each row then carries its own rows in `parts`
     * @return array{rows: Collection, totals: array<string, mixed>, in_kind: Collection, by: string, then: string}
     */
    public function report(Account $actor, int $center, string $by = 'partner', array $filters = [], string $then = ''): array
    {
        $this->authorize($actor, $center);
        $by = in_array($by, self::GROUPS, true) ? $by : 'partner';
        $then = $then !== $by && in_array($then, self::GROUPS, true) ? $then : '';
        [$key, $label] = $this->dimension($by);
        $groups = $this->figures($center, $filters, $key, $label, $by);
        $parts = [];
        if ($then !== '') {
            [$key2, $label2] = $this->dimension($then);
            foreach ($this->figures($center, $filters, "CONCAT($key, '|', $key2)", $label2, $then) as $k => $part) {
                [$parent, $own] = explode('|', (string) $k, 2);
                $parts[$parent][] = ['key' => $own] + $part;
            }
        }

        $inKind = [];
        foreach ($this->lists($center, $filters)->where('d.kind', 'in_kind')->join('payout_list_items as pl', fn ($j) => $j->on('pl.distribution_partner_id', '=', 'dp.id')->whereNull('pl.deleted_at'))
            ->selectRaw("$key as k, $label as label, pl.items, pl.is_received")->cursor() as $r) {
            foreach (json_decode((string) $r->items, true) ?: [] as $line) {
                $id = $r->k.'|'.$line['item_name'].'|'.$line['unit'];
                $inKind[$id] ??= ['key' => $r->k, 'label' => $r->label, 'item_name' => $line['item_name'], 'unit' => $line['unit'], 'planned' => 0, 'delivered' => 0];
                $q = self::cents($line['total']);
                $inKind[$id]['planned'] += $q;
                $inKind[$id]['delivered'] += $r->is_received ? $q : 0;
            }
        }

        foreach ($inKind as &$item) {
            $item['label'] = $this->label($by, $item['label']);
        }
        unset($item);

        $sorted = $this->sorted($groups, $by);
        $totals = self::BLANK;
        foreach ($sorted as $g) {
            foreach (array_keys($totals) as $f) {
                $totals[$f] += $g[$f];
            }
        }
        $money = fn (array $g) => array_merge($g, [
            'cash_planned' => PartnerBalances::money($g['cash_planned']), 'cash_delivered' => PartnerBalances::money($g['cash_delivered']), 'incoming' => PartnerBalances::money($g['incoming']), 'admin' => PartnerBalances::money($g['admin']),
        ], [
            'cash_pending' => PartnerBalances::money($g['cash_planned'] - $g['cash_delivered']),
        ]);

        return [
            'by' => $by,
            'then' => $then,
            'rows' => $sorted->map(fn ($g) => (object) ($money($g) + ['parts' => $this->sorted($parts[$g['key']] ?? [], $then)->map(fn ($p) => (object) $money($p))])),
            'totals' => $money($totals),
            'in_kind' => collect($inKind)->sortBy(fn ($i) => [$i['label'], $i['item_name']])->values()->map(fn ($i) => (object) array_merge($i, ['planned' => PartnerBalances::money($i['planned']), 'delivered' => PartnerBalances::money($i['delivered'])])),
        ];
    }

    /** One line of figures per value of $key, in cents. @return array<int|string, array<string, mixed>> */
    private function figures(int $center, array $filters, string $key, string $label, string $dimension): array
    {
        $groups = [];

        foreach ($this->lists($center, $filters)->selectRaw("$key as k, MIN($label) as label, COUNT(DISTINCT d.id) as distributions, COUNT(dp.id) as lists, COALESCE(SUM(dp.received_amount), 0) as incoming, COALESCE(SUM(dp.admin_cost), 0) as admin")
            ->groupBy('k')->get() as $g) {
            $groups[$g->k] = ['key' => $g->k, 'label' => $this->label($dimension, $g->label)] + self::BLANK;
            $groups[$g->k]['distributions'] = (int) $g->distributions;
            $groups[$g->k]['lists'] = (int) $g->lists;
            $groups[$g->k]['incoming'] = self::cents($g->incoming);
            $groups[$g->k]['admin'] = self::cents($g->admin);
        }
        $rows = $this->lists($center, $filters)->join('payout_list_items as pl', fn ($j) => $j->on('pl.distribution_partner_id', '=', 'dp.id')->whereNull('pl.deleted_at'))
            ->selectRaw("$key as k, COUNT(pl.id) as families, COALESCE(SUM(pl.is_received), 0) as received_families,
                COALESCE(SUM(CASE WHEN d.kind = 'cash' THEN pl.amount END), 0) as planned, COALESCE(SUM(CASE WHEN d.kind = 'cash' AND pl.is_received = 1 THEN pl.amount END), 0) as delivered")
            ->groupBy('k')->get();
        foreach ($rows as $r) {
            $groups[$r->k]['families'] = (int) $r->families;
            $groups[$r->k]['received_families'] = (int) $r->received_families;
            $groups[$r->k]['cash_planned'] = self::cents($r->planned);
            $groups[$r->k]['cash_delivered'] = self::cents($r->delivered);
        }

        return $groups;
    }

    private function label(string $by, mixed $label): string
    {
        return match (true) {
            $by === 'kind' => __('distributions.kinds.'.$label),
            $label !== null => (string) $label,
            default => $by === 'year' ? '' : __('finance.no_'.$by),
        };
    }

    private function sorted(array $groups, string $by): Collection
    {
        return collect($groups)->sortBy($by === 'year' ? fn ($g) => -$g['key'] : fn ($g) => $g['label'])->values();
    }

    /** Partner figures of a year against the balances ledger: returns the partners whose delivered, incoming or admin differ. */
    public function reconcile(Account $actor, int $center, int $year): Collection
    {
        $this->authorize($actor, $center);
        $report = $this->report($actor, $center, 'partner', ['year' => $year]);

        // Lists without a partner are not in any partner's ledger.
        return $report['rows']->filter(fn ($row) => (int) $row->key !== 0)->map(function ($row) use ($actor, $center, $year) {
            $ledger = $this->balances->year($actor, $center, (int) $row->key, $year);
            $diff = ['delivered' => [$row->cash_delivered, $ledger['delivered']], 'incoming' => [$row->incoming, $ledger['incoming']], 'admin' => [$row->admin, $ledger['admin']]];

            return (object) ['partner_id' => (int) $row->key, 'label' => $row->label, 'differences' => array_filter($diff, fn ($pair) => $pair[0] !== $pair[1])];
        })->filter(fn ($r) => $r->differences !== [])->values();
    }

    /** Years that have approved lists, newest first. */
    public function years(Account $actor, int $center): Collection
    {
        $this->authorize($actor, $center);

        return $this->lists($center, [])->selectRaw('DISTINCT '.self::YEAR.' as y')->orderByDesc('y')->pluck('y')->map(fn ($y) => (int) $y);
    }

    /** Places that have approved lists, for the filter. @return Collection<int, string> */
    public function places(Account $actor, int $center): Collection
    {
        $this->authorize($actor, $center);

        return $this->lists($center, [])->whereRaw(self::PLACE.' IS NOT NULL')->selectRaw('DISTINCT '.self::PLACE.' as place')->orderBy('place')->pluck('place');
    }

    /** Distributions with approved lists in the year, for the export choice. */
    public function distributions(Account $actor, int $center, int|array|null $year): Collection
    {
        $this->authorize($actor, $center);

        return $this->lists($center, ['year' => $year])->selectRaw('DISTINCT d.id, d.name, d.distributed_on')->orderByDesc('d.distributed_on')->orderByDesc('d.id')->get();
    }
}
