<?php

namespace App\Services\Distributions;

use App\Models\Account;
use App\Services\AccountAccess;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Read-only navigation of distribution-partner lists; opening a list never generates or approves it. */
final class ListDirectory
{
    public const STATES = ['draft', 'approved', 'receipt_approved'];

    public function authorize(Account $actor, int $center): void
    {
        AccountAccess::forget();
        abort_unless(app(AccountAccess::class)->check($actor, $center, 'distributions.view'), 403);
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
        $partner = (string) ($filters['partner'] ?? '');
        $distribution = (string) ($filters['distribution'] ?? '');
        $year = (string) ($filters['year'] ?? '');
        $state = (string) ($filters['state'] ?? '');
        $month = (string) ($filters['month'] ?? '');
        abort_unless($month === '' || preg_match('/\A(?:[1-9]|1[0-2])\z/', $month) === 1, 422);
        foreach ([$partner, $distribution] as $id) {
            abort_unless($id === '' || (ctype_digit($id) && (int) $id > 0), 422);
        }
        abort_unless($year === '' || preg_match('/\A(?:20|21)\d{2}\z/', $year) === 1, 422);
        abort_unless($state === '' || in_array($state, self::STATES, true), 422);
        $partners = DB::table('partners')->where('center_id', $center)->whereNull('deleted_at')->orderBy('name_ar')->get(['id', 'name_ar', 'name_en', 'is_active']);
        $distributions = DB::table('distributions')->where('center_id', $center)->whereNull('deleted_at')->orderByDesc('distributed_on')->orderByDesc('id')->get(['id', 'name']);
        abort_if($partner !== '' && ! $partners->contains('id', (int) $partner), 404);
        abort_if($distribution !== '' && ! $distributions->contains('id', (int) $distribution), 404);
        $query = $this->base($center)
            ->when($partner !== '', fn ($q) => $q->where('pa.id', (int) $partner))
            ->when($distribution !== '', fn ($q) => $q->where('d.id', (int) $distribution))
            ->when($year !== '', fn ($q) => $q->whereRaw('YEAR(COALESCE(d.distributed_on, d.created_at)) = ?', [(int) $year]))
            ->when($month !== '', fn ($q) => $q->whereRaw('MONTH(COALESCE(d.distributed_on, d.created_at)) = ?', [(int) $month]));
        if ($state === 'draft') {
            $query->where('dp.list_approved', false)->where('dp.receipt_approved', false);
        } elseif ($state === 'approved') {
            $query->where('dp.list_approved', true)->where('dp.receipt_approved', false);
        } elseif ($state === 'receipt_approved') {
            $query->where('dp.receipt_approved', true);
        }
        $rows = $query->select('dp.id', 'dp.center_id', 'd.id as distribution_id', 'd.name as distribution_name', 'd.distributed_on', 'd.kind',
            'pa.id as partner_id', DB::raw('COALESCE(pa.name_ar, dp.title) as name_ar'), DB::raw('COALESCE(pa.name_en, dp.title) as name_en'), 'pr.code as program_code', 'dp.list_approved', 'dp.receipt_approved')
            ->selectSub(DB::table('payout_list_items as pl')->whereColumn('pl.distribution_partner_id', 'dp.id')->whereColumn('pl.center_id', 'dp.center_id')->whereNull('pl.deleted_at')->selectRaw('COUNT(*)'), 'rows_count')
            ->orderByDesc(DB::raw('COALESCE(d.distributed_on, d.created_at)'))->orderByDesc('dp.id')->paginate(25);

        return [
            'rows' => $rows, 'partners' => $partners, 'distributions' => $distributions,
            'years' => $this->base($center)->selectRaw('DISTINCT YEAR(COALESCE(d.distributed_on, d.created_at)) as year')->orderByDesc('year')->pluck('year'),
            'selectedPartner' => $partner === '' ? null : $partners->firstWhere('id', (int) $partner),
            'selectedDistribution' => $distribution === '' ? null : $distributions->firstWhere('id', (int) $distribution),
        ];
    }
}
