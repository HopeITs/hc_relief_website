<?php

namespace App\Services\Payouts;

use App\Models\Account;
use App\Services\AccountAccess;
use Illuminate\Support\Facades\DB;

/**
 * Partner staff (role partner_staff, capability payouts.partner) see and receive on the payout lists of the partners
 * their account is linked to, and nothing else. Accounts with the wider distribution capabilities are never limited by this.
 */
final class PartnerScope
{
    public function __construct(private AccountAccess $access) {}

    /** True for an account that only holds the partner capability in this center: every list screen must narrow to its partners. */
    public function restricted(Account $actor, int $center): bool
    {
        return $this->access->check($actor, $center, 'payouts.partner') && ! $this->access->check($actor, $center, 'distributions.view');
    }

    /** @return list<int> */
    public function partners(Account $actor, int $center): array
    {
        if (! $this->access->check($actor, $center, 'payouts.partner')) {
            return [];
        }

        return DB::table('account_partner_links')->where('account_id', $actor->id)->where('center_id', $center)->pluck('partner_id')->map(fn ($id) => (int) $id)->all();
    }

    /** Is this list (distribution_partners row) of one of the account's partners? */
    public function allowsList(Account $actor, int $center, int $distributionPartnerId): bool
    {
        $partners = $this->partners($actor, $center);
        if ($partners === []) {
            return false;
        }

        return DB::table('distribution_partners as dp')->join('partner_programs as pp', 'pp.id', '=', 'dp.partner_program_id')
            ->where('dp.id', $distributionPartnerId)->where('dp.center_id', $center)->whereNull('dp.deleted_at')->whereIn('pp.partner_id', $partners)->exists();
    }

    /** Is this family on an approved or draft list of one of the account's partners? (for the proxy picker of a receipt) */
    public function allowsFamily(Account $actor, int $center, int $familyId): bool
    {
        $partners = $this->partners($actor, $center);
        if ($partners === []) {
            return false;
        }

        return DB::table('payout_list_items as pl')->join('distribution_partners as dp', 'dp.id', '=', 'pl.distribution_partner_id')->join('partner_programs as pp', 'pp.id', '=', 'dp.partner_program_id')
            ->where('pl.family_id', $familyId)->where('pl.center_id', $center)->whereNull('pl.deleted_at')->whereNull('dp.deleted_at')->whereIn('pp.partner_id', $partners)->exists();
    }
}
