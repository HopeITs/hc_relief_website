<?php

namespace App\Services\Payouts;

use App\Services\AccountAuditTrail;
use Illuminate\Support\Facades\DB;

/**
 * Repairs for payout rows that came from the desktop data (owner decisions of 2026-12-16):
 * the same family twice on one list keeps the fuller row, and rows without a family are archived (soft-deleted, so they stay in
 * the table and can be restored). The same rules are applied by the importer for a fresh load.
 */
class PayoutCleanup
{
    public function __construct(private AccountAuditTrail $audit) {}

    /**
     * @return array{keep: list<array{keep: int, drop: list<int>}>, no_family: list<int>}
     */
    public function plan(): array
    {
        $groups = DB::table('payout_list_items')->whereNull('deleted_at')->whereNotNull('family_id')->groupBy('distribution_partner_id', 'family_id')->havingRaw('COUNT(*) > 1')->get(['distribution_partner_id', 'family_id']);
        $keep = [];
        foreach ($groups as $group) {
            // The fuller row first: received, then with a signature, then the one with a reason or proxy, then the oldest.
            $rows = DB::table('payout_list_items')->whereNull('deleted_at')->where('distribution_partner_id', $group->distribution_partner_id)->where('family_id', $group->family_id)
                ->orderByDesc('is_received')->orderByRaw('signature_path IS NULL')->orderByRaw('manual_reason IS NULL')->orderByRaw('proxy_name IS NULL')->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
            $keep[] = ['keep' => $rows[0], 'drop' => array_slice($rows, 1)];
        }

        return ['keep' => $keep, 'no_family' => DB::table('payout_list_items')->whereNull('deleted_at')->whereNull('family_id')->pluck('id')->map(fn ($id) => (int) $id)->all()];
    }

    /** @return array{duplicates: int, no_family: int} the rows archived */
    public function apply(bool $duplicates, bool $noFamily): array
    {
        $plan = $this->plan();
        $drop = $duplicates ? array_merge(...array_map(fn ($g) => $g['drop'], $plan['keep']) ?: [[]]) : [];
        $orphans = $noFamily ? $plan['no_family'] : [];
        DB::transaction(function () use ($drop, $orphans) {
            foreach ([['payout_duplicate', $drop], ['payout_without_family', $orphans]] as [$reason, $ids]) {
                foreach (array_chunk($ids, 500) as $chunk) {
                    DB::table('payout_list_items')->whereIn('id', $chunk)->whereNull('deleted_at')->update(['deleted_at' => now(), 'updated_at' => now()]);
                }
                if ($ids !== []) {
                    $this->audit->record(null, 'payouts.rows_archived', 'succeeded', null, null, null, [['field' => $reason, 'before' => (string) count($ids), 'after' => null], ['field' => 'first_ids', 'before' => implode(',', array_slice($ids, 0, 20)), 'after' => null]]);
                }
            }
        });

        return ['duplicates' => count($drop), 'no_family' => count($orphans)];
    }
}
