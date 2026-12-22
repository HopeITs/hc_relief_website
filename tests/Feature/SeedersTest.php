<?php

namespace Tests\Feature;

use App\Models\Account;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\RoleAccountsSeeder;
use Database\Seeders\SyntheticDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SeedersTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_synthetic_data_builds_and_keeps_the_business_rules(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(SyntheticDataSeeder::FAMILIES, DB::table('families')->count());
        $this->assertSame(count(RoleAccountsSeeder::ACCOUNTS), Account::count());
        // One receiver in every family, one active enrollment at most.
        $this->assertSame(SyntheticDataSeeder::FAMILIES, DB::table('family_members')->where('is_receiver', true)->count());
        $this->assertSame(0, DB::table('family_enrollments')->where('is_active', true)->select('family_id')->groupBy('family_id')->havingRaw('COUNT(*) > 1')->get()->count());
        // Payout amounts are stored (frozen) on each list row.
        $this->assertSame(0, DB::table('payout_list_items')->whereNull('amount')->count());

        $this->post('/ar/login', ['login' => 'admin', 'password' => 'test-only-password'])->assertRedirect('/ar');
        $this->get('/ar')->assertOk()->assertSee('Hope Relief');
    }
}
