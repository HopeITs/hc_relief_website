<?php

namespace App\Services\Distributions;

use App\Models\Account;
use App\Services\AccountAccess;
use App\Services\Payouts\PartnerScope;
use App\Support\Filters\Multi;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Read-only navigation of distribution-partner lists; opening a list never generates or approves it. */
final class ListDirectory
{
    public const STATES = ['draft', 'approved', 'receipt_approved'];

    public function authorize(Account $actor, int $center): void
    {
        AccountAccess::forget();
        $access = app(AccountAccess::class);
        abort_unless($access->check($actor, $center, 'distributions.view') || $access->check($actor, $center, 'payouts.partner'), 403);
    }

    private function base(int $center): Builder
    {
        return DB::table('distribution_partners as dp')
            ->join('distributions as d', fn ($j) => $j->on('d.id', '=', 'dp.distribution_id')->on('d.center_id', '=', 'dp.center_id'))
            // Left joins: a list without a partner is named by its title.
            ->leftJoin('partner_programs as pp', fn ($j) => $j->on('pp.id', '=', 'dp.partner_program_id')->on('pp.center_id', '=', 'dp.center_id'))
            ->leftJoin('partners as pa', fn ($j) => $j->on('pa.id', '=', 'pp.partner_id')->on('pa.center_id', '=', 'pp.center_id'))
            ->leftJoin('programs as pr', 'pr.id', '=', DB::raw('COALESCE(pp.program_id, d.program_id)'))
            ->where('dp.center_id', $center)->whereNull('dp.deleted_at')->whereNull('d.deleted_at')->whereNull('pp.deleted_at')->whereNull('pa.deleted_at');
    }

    public function view(Account $actor, int $center, array $filters): array
    {
        $this->authorize($actor, $center);
        [$partner, $distribution, $year, $state, $month] = array_map(fn (string $key) => Multi::clean($filters[$key] ?? null), ['partner', 'distribution', 'year', 'state', 'month']);
        $all = fn (array $values, string $pattern) => preg_grep($pattern, $values) === $values;
        abort_unless($all($month, '/\A(?:[1-9]|1[0-2])\z/') && $all($year, '/\A(?:20|21)\d{2}\z/') && array_diff($state, self::STATES) === []
            && $all($partner, '/\A[1-9]\d*\z/') && $all($distribution, '/\A[1-9]\d*\z/'), 422);
        // Partner staff only see the lists of their own partners, and the distributions those lists belong to.
        $scope = app(PartnerScope::class);
        $mine = $scope->restricted($actor, $center) ? ($scope->partners($actor, $center) ?: [0]) : null;
        $partners = DB::table('partners')->where('center_id', $center)->whereNull('deleted_at')->when($mine !== null, fn ($q) => $q->whereIn('id', $mine))->orderBy('name_ar')->get(['id', 'name_ar', 'name_en', 'is_active']);
        $distributions = DB::table('distributions')->where('center_id', $center)->whereNull('deleted_at')
            ->when($mine !== null, fn ($q) => $q->whereExists(fn ($e) => $e->from('distribution_partners as x')->join('partner_programs as xp', 'xp.id', '=', 'x.partner_program_id')->whereColumn('x.distribution_id', 'distributions.id')->whereNull('x.deleted_at')->whereIn('xp.partner_id', $mine)))
            ->orderByDesc('distributed_on')->orderByDesc('id')->get(['id', 'name']);
        abort_if(array_diff($partner, $partners->pluck('id')->map(fn ($id) => (string) $id)->all()) !== [], 404);
        abort_if(array_diff($distribution, $distributions->pluck('id')->map(fn ($id) => (string) $id)->all()) !== [], 404);
        $query = $this->base($center)
            ->when($mine !== null, fn ($q) => $q->whereIn('pa.id', $mine))
            ->when($partner !== [], fn ($q) => $q->whereIn('pa.id', array_map('intval', $partner)))
            ->when($distribution !== [], fn ($q) => $q->whereIn('d.id', array_map('intval', $distribution)))
            ->when($year !== [], fn ($q) => $q->whereIn(DB::raw('YEAR(COALESCE(d.distributed_on, d.created_at))'), array_map('intval', $year)))
            ->when($month !== [], fn ($q) => $q->whereIn(DB::raw('MONTH(COALESCE(d.distributed_on, d.created_at))'), array_map('intval', $month)));
        if ($state !== []) {
            $query->where(function ($w) use ($state) {
                foreach ($state as $one) {
                    $w->orWhere(fn ($or) => match ($one) {
                        'draft' => $or->where('dp.list_approved', false)->where('dp.receipt_approved', false),
                        'approved' => $or->where('dp.list_approved', true)->where('dp.receipt_approved', false),
                        default => $or->where('dp.receipt_approved', true),
                    });
                }
            });
        }
        $rows = $query->select('dp.id', 'dp.center_id', 'd.id as distribution_id', 'd.name as distribution_name', 'd.distributed_on', 'd.kind',
            'pa.id as partner_id', DB::raw('COALESCE(pa.name_ar, dp.title) as name_ar'), DB::raw('COALESCE(pa.name_en, dp.title) as name_en'), 'pr.code as program_code', 'dp.list_approved', 'dp.receipt_approved', 'dp.submitted_at')
            ->selectSub(DB::table('payout_list_items as pl')->whereColumn('pl.distribution_partner_id', 'dp.id')->whereColumn('pl.center_id', 'dp.center_id')->whereNull('pl.deleted_at')->selectRaw('COUNT(*)'), 'rows_count')
            ->orderByDesc(DB::raw('COALESCE(d.distributed_on, d.created_at)'))->orderByDesc('dp.id')->paginate(25);

        return [
            'rows' => $rows, 'partners' => $partners, 'distributions' => $distributions,
            'years' => $this->base($center)->when($mine !== null, fn ($q) => $q->whereIn('pa.id', $mine))->selectRaw('DISTINCT YEAR(COALESCE(d.distributed_on, d.created_at)) as year')->orderByDesc('year')->pluck('year'),
            'selectedPartner' => count($partner) === 1 ? $partners->firstWhere('id', (int) $partner[0]) : null,
            'selectedDistribution' => count($distribution) === 1 ? $distributions->firstWhere('id', (int) $distribution[0]) : null,
        ];
    }
}
