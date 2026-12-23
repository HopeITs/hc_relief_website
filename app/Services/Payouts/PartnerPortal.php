<?php

namespace App\Services\Payouts;

use App\Models\Account;
use App\Services\AccountAccess;
use App\Services\Budgets\PartnerBalances;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What the staff of a partner see of the work: their own share of the money and their own lists. Every query starts from the partners
 * the account is linked to; the whole amount of a budget, other partners and other lists never appear.
 */
final class PartnerPortal
{
    public function __construct(private PartnerScope $scope, private PartnerBalances $balances) {}

    /** @return list<int> */
    private function mine(Account $actor, int $center): array
    {
        AccountAccess::forget();
        // Accounts with the wider capabilities have the full pages; this one is for the partner's staff.
        abort_unless($this->scope->restricted($actor, $center), 403);

        return $this->scope->partners($actor, $center);
    }

    private function lists(int $center, array $partners): Builder
    {
        return DB::table('distribution_partners as dp')->join('distributions as d', 'd.id', '=', 'dp.distribution_id')->join('partner_programs as pp', 'pp.id', '=', 'dp.partner_program_id')
            ->join('partners as pa', 'pa.id', '=', 'pp.partner_id')->where('dp.center_id', $center)->whereIn('pp.partner_id', $partners ?: [0])->whereNull('dp.deleted_at')->whereNull('d.deleted_at');
    }

    private const YEAR = 'YEAR(COALESCE(d.distributed_on, d.created_at))';

    /** @return Collection<int, int> */
    public function years(Account $actor, int $center): Collection
    {
        return $this->lists($center, $this->mine($actor, $center))->selectRaw('DISTINCT '.self::YEAR.' as y')->orderByDesc('y')->pluck('y')->map(fn ($y) => (int) $y)->values();
    }

    /** @return array{partners: Collection, budgets: Collection, lists: Collection} */
    public function view(Account $actor, int $center, int $year): array
    {
        $mine = $this->mine($actor, $center);
        $ar = app()->getLocale() === 'ar';
        $name = fn ($r) => $ar ? $r->name_ar : ($r->name_en ?: $r->name_ar);
        $rows = fn () => DB::table('payout_list_items as pl')->whereColumn('pl.distribution_partner_id', 'dp.id')->whereNull('pl.deleted_at');
        $lists = $this->lists($center, $mine)->leftJoin('budgets as b', fn ($j) => $j->on('b.id', '=', 'd.budget_id')->whereNull('b.deleted_at'))->whereRaw(self::YEAR.' = ?', [$year])
            ->orderByDesc('d.distributed_on')->orderByDesc('dp.id')
            ->select(['dp.id', 'd.name as distribution', 'd.kind', 'd.distributed_on', 'pa.id as partner_id', 'pa.name_ar', 'pa.name_en', 'b.id as budget_id', 'b.name as budget', 'dp.list_approved', 'dp.receipt_approved', 'dp.submitted_at'])
            ->selectSub($rows()->selectRaw('COUNT(*)'), 'families')->selectSub($rows()->where('pl.is_received', true)->selectRaw('COUNT(*)'), 'received')
            ->selectSub($rows()->selectRaw('COALESCE(SUM(pl.amount), 0)'), 'total')->selectSub($rows()->where('pl.is_received', true)->selectRaw('COALESCE(SUM(pl.amount), 0)'), 'delivered')
            ->selectSub(DB::table('distribution_slots as s')->whereColumn('s.distribution_partner_id', 'dp.id')->whereNull('s.deleted_at')->whereNull('s.cancelled_at')->where('s.slot_date', '>=', now()->toDateString())->selectRaw('MIN(s.slot_date)'), 'next_slot')
            ->get()->each(function ($l) use ($name) {
                $l->partner = $name($l);
                $l->stage = $l->receipt_approved ? 'closed' : (! $l->list_approved ? 'waiting' : ($l->submitted_at !== null ? 'submitted' : 'deliver'));
            });

        return [
            'partners' => DB::table('partners')->where('center_id', $center)->whereIn('id', $mine ?: [0])->whereNull('deleted_at')->orderBy('name_ar')->get(['id', 'name_ar', 'name_en'])
                ->map(fn ($p) => (object) ['id' => (int) $p->id, 'name' => $name($p), 'money' => $this->balances->ownYear($actor, $center, (int) $p->id, $year)]),
            // Their share of each budget: approved lists only, like everywhere else; the budget's own amount is not theirs to see.
            'budgets' => $lists->where('list_approved', 1)->groupBy(fn ($l) => $l->budget_id ?? 0)->map(fn ($g) => (object) ['name' => $g->first()->budget, 'kind' => $g->pluck('kind')->unique()->count() === 1 ? $g->first()->kind : null,
                'lists' => $g->count(), 'families' => (int) $g->sum('families'), 'received' => (int) $g->sum('received'), 'planned' => (float) $g->sum('total'), 'delivered' => (float) $g->sum('delivered')])->values(),
            'lists' => $lists,
        ];
    }
}
