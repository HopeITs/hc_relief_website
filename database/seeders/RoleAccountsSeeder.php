<?php

namespace Database\Seeders;

use App\Models\Account;
use App\Services\AccessRoles;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * One local test account per role in Aleppo (user names admin, data, viewer, finance, monitoring).
 * Their password is F2F_SEED_PASSWORD from .env (see .env.example); there is no default, so no shared password exists.
 */
class RoleAccountsSeeder extends Seeder
{
    public const ACCOUNTS = ['admin' => 'administrator', 'data' => 'data_entry', 'viewer' => 'viewer', 'finance' => 'finance', 'monitoring' => 'monitoring'];

    public function run(): void
    {
        $password = (string) env('F2F_SEED_PASSWORD', '');
        if (strlen($password) < 10) {
            $this->command?->warn('F2F_SEED_PASSWORD is not set (10+ characters): test accounts were not created.');

            return;
        }
        $center = (int) DB::table('centers')->where('code', 'ALP')->value('id');
        foreach (self::ACCOUNTS as $username => $role) {
            $account = Account::where('username', $username)->first() ?? new Account;
            $account->forceFill(['username' => $username, 'name' => ucfirst($username), 'is_active' => true, 'password' => $password])->save();
            app(AccessRoles::class)->assign($account, $center, $role);
        }
    }
}
