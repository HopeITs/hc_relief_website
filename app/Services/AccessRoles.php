<?php

namespace App\Services;

use App\Models\Account;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Named bundles of the per-center capabilities. The desktop roles map as L0_Admin and Admin -> administrator,
 * Data -> data_entry, Viewer -> viewer; finance and monitoring are new web roles. The bundles are enforced on the
 * server (the desktop only hid menus). They can be tuned per module in M4.
 */
final class AccessRoles
{
    private const READ = ['families.view', 'people.view', 'visits.view', 'partners.view', 'distributions.view', 'complaints.view', 'reports.view'];

    public const ROLES = [
        'administrator' => AccountAccess::CAPABILITIES,
        'data_entry' => [
            ...self::READ, 'families.manage', 'people.manage', 'visits.manage', 'partners.manage', 'distributions.manage', 'payouts.receive',
            'complaints.manage', 'lookups.manage', 'reports.export', 'contacts.view', 'balances.view',
        ],
        'viewer' => self::READ,
        'finance' => [...self::READ, 'distributions.manage', 'payouts.approve', 'payouts.receive', 'balances.view', 'balances.close_year', 'reports.export', 'contacts.view'],
        'monitoring' => [...self::READ, 'visits.manage', 'complaints.manage', 'reports.export'],
        // Works only on the payout lists of the partners the account is linked to (PartnerScope), and only records receipts.
        'partner_staff' => ['payouts.partner'],
    ];

    /** One choice on the accounts page for two roles kept apart in the database, so the old interface understands it. */
    public const TOGETHER = ['entry_monitoring' => ['data_entry', 'monitoring']];

    /** @param list<string> $roles stored roles @return list<string> as the accounts page offers them */
    public static function choices(array $roles): array
    {
        foreach (self::TOGETHER as $choice => $both) {
            if (array_diff($both, $roles) === []) {
                $roles = [$choice, ...array_diff($roles, $both)];
            }
        }

        return array_values($roles);
    }

    /** @param list<string> $choices @return list<string> the roles to store */
    public static function stored(array $choices): array
    {
        return array_values(array_unique(array_merge([], ...array_map(fn ($c) => is_string($c) ? (self::TOGETHER[$c] ?? [$c]) : [$c], array_values($choices)))));
    }

    /** @return list<string> */
    public static function capabilities(string $role): array
    {
        return self::ROLES[$role] ?? throw new InvalidArgumentException('Unknown role.');
    }

    /** Grants every capability of the role in one center and records the role; an active assignment is refreshed, never duplicated. */
    public function assign(Account $account, int $center, string $role, ?int $actor = null): void
    {
        $capabilities = self::capabilities($role);
        DB::transaction(function () use ($account, $center, $role, $actor, $capabilities) {
            $now = now();
            DB::table('account_center_roles')->upsert(
                [['account_id' => $account->id, 'center_id' => $center, 'role' => $role, 'granted_by' => $actor, 'granted_at' => $now, 'revoked_at' => null, 'created_at' => $now, 'updated_at' => $now]],
                ['account_id', 'center_id', 'role'], ['granted_by', 'granted_at', 'revoked_at', 'updated_at']);
            foreach ($capabilities as $capability) {
                DB::table('account_center_capabilities')->upsert(
                    [['account_id' => $account->id, 'center_id' => $center, 'capability' => $capability, 'granted_by' => $actor, 'granted_at' => $now, 'revoked_at' => null, 'created_at' => $now, 'updated_at' => $now]],
                    ['account_id', 'center_id', 'capability'], ['granted_by', 'granted_at', 'revoked_at', 'updated_at']);
            }
        });
        AccountAccess::forget();
    }

    /** Ends the role and revokes the capabilities that no other active role of the account in that center still gives. */
    public function revoke(Account $account, int $center, string $role): int
    {
        self::capabilities($role);
        $count = DB::transaction(function () use ($account, $center, $role) {
            $now = now();
            $ended = DB::table('account_center_roles')->where(['account_id' => $account->id, 'center_id' => $center, 'role' => $role])
                ->whereNull('revoked_at')->update(['revoked_at' => $now, 'updated_at' => $now]);
            if ($ended === 0) {
                throw new InvalidArgumentException('The role is not assigned.');
            }
            $kept = [];
            foreach ($this->roles($account, $center) as $other) {
                $kept = [...$kept, ...self::capabilities($other)];
            }
            $revoke = array_values(array_diff(self::capabilities($role), $kept));

            return DB::table('account_center_capabilities')->where(['account_id' => $account->id, 'center_id' => $center])
                ->whereIn('capability', $revoke)->whereNull('revoked_at')->update(['revoked_at' => $now, 'updated_at' => $now]);
        });
        AccountAccess::forget();

        return $count;
    }

    /** @return list<string> the account's active roles in the center */
    public function roles(Account $account, int $center): array
    {
        return DB::table('account_center_roles')->where(['account_id' => $account->id, 'center_id' => $center])
            ->whereNull('revoked_at')->orderBy('role')->pluck('role')->all();
    }
}
