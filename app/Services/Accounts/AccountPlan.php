<?php

namespace App\Services\Accounts;

use App\Models\Account;
use App\Services\AccessRoles;
use App\Services\AccountAuditTrail;
use Illuminate\Support\Facades\DB;

/**
 * Accounts as a plan file: who may do what in which center. It exists so the accounts that come from the desktop
 * program (same user names and passwords) get the right web roles again after every data reload, and so the team
 * can decide the roles in a spreadsheet. Rows: username, name, active, center, roles, partners, note.
 * roles are separated by ";" (administrator, data_entry, viewer, finance, monitoring, partner_staff);
 * partners (for partner_staff) are partner names, separated by ";".
 */
class AccountPlan
{
    public const HEADER = ['username', 'name', 'active', 'center', 'roles', 'partners', 'note'];

    public function __construct(private AccessRoles $roles, private AccountAuditTrail $audit) {}

    /** @return list<array<string, string>> */
    public function export(): array
    {
        $centers = DB::table('centers')->pluck('code', 'id')->all();
        $out = [];
        foreach (DB::table('accounts')->orderBy('username')->get(['id', 'username', 'name', 'is_active']) as $account) {
            $roles = DB::table('account_center_roles')->where('account_id', $account->id)->whereNull('revoked_at')->orderBy('role')->get(['center_id', 'role'])->groupBy('center_id');
            $links = DB::table('account_partner_links as l')->join('partners as p', 'p.id', '=', 'l.partner_id')->where('l.account_id', $account->id)->orderBy('p.name_ar')->get(['l.center_id', 'p.name_ar'])->groupBy('center_id');
            if ($roles->isEmpty()) {
                $out[] = ['username' => $account->username, 'name' => $account->name, 'active' => $account->is_active ? '1' : '0', 'center' => '', 'roles' => '', 'partners' => '', 'note' => ''];
            }
            foreach ($roles as $center => $rows) {
                $out[] = ['username' => $account->username, 'name' => $account->name, 'active' => $account->is_active ? '1' : '0', 'center' => $centers[$center] ?? (string) $center,
                    'roles' => $rows->pluck('role')->implode(';'), 'partners' => ($links[$center] ?? collect())->pluck('name_ar')->implode(';'), 'note' => ''];
            }
        }

        return $out;
    }

    /**
     * Checks every row, then (unless $dry) applies them all in one transaction. Nothing changes when any row is wrong.
     *
     * @param  list<array<string, string>>  $rows
     * @return array{errors: list<string>, changes: list<string>}
     */
    public function apply(array $rows, bool $dry = false): array
    {
        $errors = [];
        $plan = [];
        $centers = DB::table('centers')->pluck('id', 'code')->all();
        $active = [];
        foreach ($rows as $i => $row) {
            $line = $i + 2;
            $username = trim((string) ($row['username'] ?? ''));
            $account = DB::table('accounts')->whereRaw('LOWER(username) = ?', [mb_strtolower($username)])->first(['id', 'username', 'is_active']);
            if ($account === null) {
                $errors[] = "line {$line}: no account named \"{$username}\"";

                continue;
            }
            $flag = trim((string) ($row['active'] ?? ''));
            if (! in_array($flag, ['0', '1'], true)) {
                $errors[] = "line {$line}: active must be 0 or 1";
            } elseif (isset($active[$account->id]) && $active[$account->id] !== $flag) {
                $errors[] = "line {$line}: {$username} has two different active values";
            } else {
                $active[$account->id] = $flag;
            }
            $code = trim((string) ($row['center'] ?? ''));
            if ($code === '') {
                continue; // an account kept without any center: nothing to grant
            }
            if (! isset($centers[$code])) {
                $errors[] = "line {$line}: unknown center \"{$code}\"";

                continue;
            }
            $roles = array_values(array_unique(array_filter(array_map('trim', explode(';', (string) ($row['roles'] ?? ''))))));
            foreach ($roles as $role) {
                if (! isset(AccessRoles::ROLES[$role])) {
                    $errors[] = "line {$line}: unknown role \"{$role}\"";
                }
            }
            $partners = [];
            foreach (array_filter(array_map('trim', explode(';', (string) ($row['partners'] ?? '')))) as $name) {
                $id = DB::table('partners')->where('center_id', $centers[$code])->where('name_ar', $name)->whereNull('deleted_at')->value('id');
                if ($id === null) {
                    $errors[] = "line {$line}: no partner named \"{$name}\" in {$code}";
                } else {
                    $partners[] = (int) $id;
                }
            }
            if (in_array('partner_staff', $roles, true) && $partners === []) {
                $errors[] = "line {$line}: partner_staff needs at least one partner";
            }
            $plan[] = ['account' => $account, 'center' => $centers[$code], 'code' => $code, 'roles' => $roles, 'partners' => array_values(array_unique($partners))];
        }
        // An active administrator must remain in every center that has one now.
        foreach ($centers as $code => $center) {
            $has = DB::table('account_center_roles as r')->join('accounts as a', 'a.id', '=', 'r.account_id')->where('r.center_id', $center)->where('r.role', 'administrator')->whereNull('r.revoked_at')->where('a.is_active', true)->exists();
            if (! $has) {
                continue;
            }
            $stays = collect($plan)->contains(fn ($p) => $p['center'] === $center && in_array('administrator', $p['roles'], true) && ($active[$p['account']->id] ?? (string) (int) $p['account']->is_active) === '1');
            $stays = $stays || DB::table('account_center_roles as r')->join('accounts as a', 'a.id', '=', 'r.account_id')->where('r.center_id', $center)->where('r.role', 'administrator')->whereNull('r.revoked_at')
                ->where('a.is_active', true)->whereNotIn('a.id', array_keys($active))->exists();
            if (! $stays) {
                $errors[] = "center {$code}: the plan leaves no active administrator";
            }
        }
        if ($errors !== []) {
            return ['errors' => $errors, 'changes' => []];
        }
        $changes = [];
        $run = function () use ($plan, $active, &$changes) {
            foreach ($active as $id => $flag) {
                $now = (int) DB::table('accounts')->where('id', $id)->value('is_active');
                if ($now !== (int) $flag) {
                    DB::table('accounts')->where('id', $id)->update(['is_active' => (bool) (int) $flag, 'updated_at' => now()]);
                    $changes[] = DB::table('accounts')->where('id', $id)->value('username').': active '.$now.' -> '.$flag;
                }
            }
            foreach ($plan as $p) {
                $account = Account::findOrFail($p['account']->id);
                $have = $this->roles->roles($account, $p['center']);
                foreach (array_diff($p['roles'], $have) as $role) {
                    $this->roles->assign($account, $p['center'], $role);
                    $changes[] = "{$account->username}@{$p['code']}: + {$role}";
                }
                foreach (array_diff($have, $p['roles']) as $role) {
                    $this->roles->revoke($account, $p['center'], $role);
                    $changes[] = "{$account->username}@{$p['code']}: - {$role}";
                }
                $old = DB::table('account_partner_links')->where('account_id', $account->id)->where('center_id', $p['center'])->pluck('partner_id')->map(fn ($v) => (int) $v)->all();
                $want = in_array('partner_staff', $p['roles'], true) ? $p['partners'] : [];
                if (array_diff($old, $want) !== [] || array_diff($want, $old) !== []) {
                    DB::table('account_partner_links')->where('account_id', $account->id)->where('center_id', $p['center'])->delete();
                    foreach ($want as $partner) {
                        DB::table('account_partner_links')->insert(['account_id' => $account->id, 'center_id' => $p['center'], 'partner_id' => $partner, 'created_at' => now(), 'updated_at' => now()]);
                    }
                    $changes[] = "{$account->username}@{$p['code']}: partners ".count($old).' -> '.count($want);
                }
            }
            if ($changes !== []) {
                $this->audit->record(null, 'account.plan_applied', 'succeeded', null, null, null, [['field' => 'changes', 'before' => null, 'after' => (string) count($changes)]]);
            }
        };
        if ($dry) {
            DB::beginTransaction();
            try {
                $run();
            } finally {
                DB::rollBack();
            }
        } else {
            DB::transaction($run);
        }

        return ['errors' => [], 'changes' => $changes];
    }
}
