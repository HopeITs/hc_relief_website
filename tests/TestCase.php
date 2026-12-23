<?php

namespace Tests;

use App\Models\Account;
use App\Services\AccessRoles;
use Database\Seeders\CentersSeeder;
use Database\Seeders\ReferenceListsSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;

abstract class TestCase extends BaseTestCase
{
    protected function seedBase(): int
    {
        $this->seed([CentersSeeder::class, ReferenceListsSeeder::class]);

        return (int) DB::table('centers')->where('code', 'ALP')->value('id');
    }

    protected function secondCenter(): int
    {
        return (int) DB::table('centers')->insertGetId(['code' => 'TST', 'name_ar' => 'مركز اختبار', 'name_en' => 'Test center', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** The budget every new distribution needs: one per center, kind and funder, made the first time it is asked for. */
    protected function budgetFor(int $center, string $kind = 'cash', mixed $program = null): int
    {
        $name = "ميزانية اختبار {$kind} ".($program ?: 0);

        return (int) (DB::table('budgets')->where('center_id', $center)->where('name', $name)->value('id') ?? DB::table('budgets')->insertGetId(['center_id' => $center, 'name' => $name,
            'program_id' => $program ?: null, 'funder_name' => $program ? null : 'ممول', 'kind' => $kind, 'amount' => '1000000', 'currency' => 'SYP', 'starts_on' => '2020-01-01', 'created_at' => now(), 'updated_at' => now()]));
    }

    protected function account(string $username, ?string $role = 'administrator', ?int $center = null, string $password = 'correct-horse-battery'): Account
    {
        $account = new Account;
        $account->forceFill(['username' => $username, 'name' => ucfirst($username), 'is_active' => true, 'password' => $password])->save();
        if ($role !== null && $center !== null) {
            app(AccessRoles::class)->assign($account, $center, $role);
        }

        return $account;
    }
}
