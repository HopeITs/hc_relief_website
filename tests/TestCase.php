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
