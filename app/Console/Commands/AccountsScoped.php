<?php

namespace App\Console\Commands;

use App\Services\AccountAccess;
use App\Services\AccountAuditTrail;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Before going back to this version from the redesign. There an account may be limited to some cities and/or funders (one row of
 * `account_data_scopes` per city or funder); this version does not read that table, so such an account would see everything.
 */
class AccountsScoped extends Command
{
    private const TABLE = 'account_data_scopes';

    protected $signature = 'accounts:scoped {--deactivate : stop these accounts and sign them out} {--dry-run : with --deactivate, only show what would be stopped}';

    protected $description = 'List the accounts limited to some cities or funders, and stop them before going back to a version that does not know the limit';

    public function handle(AccountAuditTrail $audit): int
    {
        if (! Schema::hasTable(self::TABLE)) {
            $this->info('No account is limited here (the table '.self::TABLE.' does not exist). Nothing to do.');

            return self::SUCCESS;
        }
        $accounts = $this->limited();
        $this->line('Accounts limited to some cities or funders: '.count($accounts));
        if ($accounts === []) {
            return self::SUCCESS;
        }
        $this->table(['User name', 'Name', 'Active', 'Cities', 'Funders'], array_map(fn ($a) => [$a['username'], $a['name'], $a['active'] ? 'yes' : 'no', $a['cities'] ?: 'all', $a['programs'] ?: 'all'], $accounts));
        $active = array_filter($accounts, fn ($a) => $a['active']);
        if (! $this->option('deactivate')) {
            $this->info($active === [] ? 'All of them are already stopped.' : count($active).' still active. Nothing changed: add --deactivate to stop them.');

            return self::SUCCESS;
        }

        $dry = (bool) $this->option('dry-run');
        $stopped = 0;
        $kept = [];
        DB::transaction(function () use ($active, $audit, $dry, &$stopped, &$kept): void {
            // The same lock order as the accounts page: centers first, then the accounts.
            DB::table('centers')->orderBy('id')->lockForUpdate()->get(['id']);
            $gone = [];
            foreach ($active as $id => $a) {
                if ($this->isLastManager($id, $gone)) {
                    $kept[] = $a['username'];

                    continue;
                }
                $gone[] = $id;
                $stopped++;
                if ($dry) {
                    continue;
                }
                DB::table('accounts')->where('id', $id)->update(['is_active' => false, 'remember_token' => null, 'updated_at' => now()]);
                DB::table('sessions')->where('user_id', $id)->delete();
                $audit->record(null, 'account.updated', 'succeeded', null, 'account', $id, [['field' => 'is_active', 'before' => true, 'after' => false]]);
            }
        });
        AccountAccess::forget();
        $this->info($dry ? "Would stop: {$stopped}. Nothing changed." : "Stopped: {$stopped}. Turn them on again from the accounts page once the redesign is back.");
        if ($kept !== []) {
            $this->error('Not stopped, because a center would have no account manager left: '.implode(', ', $kept).'. Give another account that role, then run this again.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /** @return array<int, array{username: string, name: string, active: bool, cities: string, programs: string}> */
    private function limited(): array
    {
        $rows = DB::table(self::TABLE.' as s')->join('accounts as a', 'a.id', '=', 's.account_id')
            ->leftJoin('cities as c', 'c.id', '=', 's.city_id')->leftJoin('programs as p', 'p.id', '=', 's.program_id')
            ->orderBy('a.username')->orderBy('s.id')
            ->selectRaw('a.id, a.username, a.name, a.is_active, COALESCE(c.name_en, c.name_ar) as city, COALESCE(p.name_en, p.name_ar) as program')->get();

        return $rows->groupBy('id')->map(fn ($g) => ['username' => $g[0]->username, 'name' => $g[0]->name, 'active' => (bool) $g[0]->is_active,
            'cities' => $g->pluck('city')->filter()->implode(', '), 'programs' => $g->pluck('program')->filter()->implode(', ')])->all();
    }

    /** @param list<int> $gone accounts already stopped by this run */
    private function isLastManager(int $id, array $gone): bool
    {
        $manages = fn () => DB::table('account_center_capabilities as g')->join('centers as c', 'c.id', '=', 'g.center_id')->join('accounts as a', 'a.id', '=', 'g.account_id')
            ->where('c.is_active', true)->where('a.is_active', true)->where('g.capability', 'accounts.manage')->whereNull('g.revoked_at');
        foreach ($manages()->where('g.account_id', $id)->pluck('g.center_id') as $center) {
            if (! $manages()->where('g.center_id', $center)->whereNotIn('g.account_id', [...$gone, $id])->exists()) {
                return true;
            }
        }

        return false;
    }
}
