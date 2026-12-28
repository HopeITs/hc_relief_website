<?php

namespace App\Services;

use App\Models\Account;
use App\Support\DataScope;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What an account may do in each center: active capability grants in account_center_capabilities
 * (given through the role bundles of AccessRoles). Read once per request.
 */
final class AccountAccess
{
    public const CAPABILITIES = [
        'families.view', 'families.manage', 'families.delete',
        'people.view', 'people.manage',
        'visits.view', 'visits.manage', 'visits.delete',
        'partners.view', 'partners.manage',
        'distributions.view', 'distributions.manage', 'payouts.approve', 'payouts.receive', 'payouts.partner',
        'balances.view', 'balances.close_year',
        'complaints.view', 'complaints.manage',
        'criteria.manage', 'lookups.manage',
        'reports.view', 'reports.export', 'contacts.view',
        'accounts.manage', 'audit.view',
    ];

    private const MEMO = 'account-access';

    /** @return array{active: bool, centers: array<string, array<int, object>>} */
    private function grants(Account $account): array
    {
        $attributes = request()->attributes;
        $memo = $attributes->get(self::MEMO, []);
        $key = (int) $account->getKey();
        if (! isset($memo[$key])) {
            $active = Account::whereKey($key)->where('is_active', true)->exists();
            $centers = [];
            if ($active) {
                $rows = DB::table('centers as c')->join('account_center_capabilities as g', 'g.center_id', '=', 'c.id')
                    ->where('g.account_id', $key)->whereNull('g.revoked_at')->where('c.is_active', true)
                    ->orderBy('c.id')->get(['g.capability', 'c.id', 'c.code', 'c.name_ar', 'c.name_en']);
                $limited = DataScope::of($key) !== null;
                foreach ($rows as $row) {
                    if ($limited && in_array($row->capability, DataScope::WHOLE_CENTER, true)) {
                        continue;
                    }
                    $centers[$row->capability][(int) $row->id] = (object) ['id' => (int) $row->id, 'code' => $row->code, 'name_ar' => $row->name_ar, 'name_en' => $row->name_en];
                }
            }
            $memo[$key] = ['active' => $active, 'centers' => $centers];
            $attributes->set(self::MEMO, $memo);
        }

        return $memo[$key];
    }

    /** Drops what this request remembered (after any write to accounts, grants or centers). */
    public static function forget(): void
    {
        request()->attributes->remove(self::MEMO);
        DataScope::forget();
    }

    public function active(Account $account): bool
    {
        return $this->grants($account)['active'];
    }

    /** Centers where the account holds the capability. */
    public function centers(Account $account, string $capability = 'families.view'): Collection
    {
        return collect(array_values($this->grants($account)['centers'][$capability] ?? []));
    }

    /** Every center where the account holds any capability. */
    public function anyCenters(Account $account): Collection
    {
        $all = [];
        foreach ($this->grants($account)['centers'] as $centers) {
            $all += $centers;
        }
        ksort($all);

        return collect(array_values($all));
    }

    public function check(Account $account, int $center, string $capability): bool
    {
        return in_array($capability, self::CAPABILITIES, true) && isset($this->grants($account)['centers'][$capability][$center]);
    }
}
