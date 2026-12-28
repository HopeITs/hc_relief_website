<?php

namespace Tests\Feature;

use App\Models\Family;
use App\Services\AccessRoles;
use App\Services\AccountAccess;
use App\Services\Desk\DeskWidgets;
use App\Support\CenterContext;
use App\Support\Navigation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

/** One database for every center: an account reads and writes only the centers it holds a grant in. */
class CenterAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_center_rows_are_limited_to_the_permitted_centers(): void
    {
        $aleppo = $this->seedBase();
        $other = $this->secondCenter();
        Family::create(['center_id' => $aleppo, 'code' => 'A1', 'lives_with_other_family' => false]);
        Family::create(['center_id' => $other, 'code' => 'B1', 'lives_with_other_family' => false]);

        app(CenterContext::class)->restrictTo([$aleppo]);
        $this->assertSame(['A1'], Family::pluck('code')->all());
        app(CenterContext::class)->clear();
        $this->assertCount(2, Family::all());
    }

    public function test_writing_a_row_of_another_center_is_refused(): void
    {
        $aleppo = $this->seedBase();
        $other = $this->secondCenter();
        app(CenterContext::class)->restrictTo([$aleppo]);

        $this->expectException(RuntimeException::class);
        Family::create(['center_id' => $other, 'code' => 'B2', 'lives_with_other_family' => false]);
    }

    public function test_a_new_row_goes_to_the_current_center_and_records_its_author(): void
    {
        $aleppo = $this->seedBase();
        $account = $this->account('data', 'data_entry', $aleppo);
        $this->actingAs($account);
        app(CenterContext::class)->restrictTo([$aleppo]);

        $family = Family::create(['code' => 'A9', 'lives_with_other_family' => false]);
        $this->assertSame($aleppo, $family->center_id);
        $this->assertSame($account->id, $family->created_by);
        $this->assertSame($account->id, $family->updated_by);
    }

    public function test_the_home_page_counts_only_the_permitted_center(): void
    {
        $aleppo = $this->seedBase();
        $other = $this->secondCenter();
        Family::create(['center_id' => $aleppo, 'code' => 'A1', 'lives_with_other_family' => false]);
        Family::create(['center_id' => $other, 'code' => 'B1', 'lives_with_other_family' => false]);
        Family::create(['center_id' => $other, 'code' => 'B2', 'lives_with_other_family' => false]);
        $account = $this->account('viewer', 'viewer', $aleppo);

        $this->actingAs($account)->get('/en')->assertOk();
        $this->assertSame(1, app(DeskWidgets::class)->stat('families_total', $account, $aleppo)['value']);
    }

    public function test_roles_grant_and_revoke_their_capabilities(): void
    {
        $aleppo = $this->seedBase();
        $account = $this->account('mixed', 'viewer', $aleppo);
        $access = app(AccountAccess::class);
        $this->assertTrue($access->check($account, $aleppo, 'families.view'));
        $this->assertFalse($access->check($account, $aleppo, 'payouts.approve'));

        app(AccessRoles::class)->assign($account, $aleppo, 'finance');
        $this->assertTrue($access->check($account, $aleppo, 'payouts.approve'));

        app(AccessRoles::class)->revoke($account, $aleppo, 'finance');
        $this->assertFalse($access->check($account, $aleppo, 'payouts.approve'));
        // families.view is also part of viewer, so it stays.
        $this->assertTrue($access->check($account, $aleppo, 'families.view'));
        $this->assertSame(['viewer'], app(AccessRoles::class)->roles($account, $aleppo));
    }

    public function test_the_menu_follows_the_capabilities(): void
    {
        $aleppo = $this->seedBase();
        $viewer = $this->account('viewer', 'viewer', $aleppo);
        $admin = $this->account('admin', 'administrator', $aleppo);
        $this->actingAs($viewer)->get('/ar');
        $keys = fn ($account) => collect(Navigation::for($account))->flatten(1)->pluck('key');
        foreach (['accounts', 'lookups', 'audit', 'budgets', 'scan', 'micro_check'] as $key) {
            $this->assertNotContains($key, $keys($viewer), $key);
            $this->assertContains($key, $keys($admin), $key);
        }
        $this->actingAs($admin)->get('/ar')->assertOk()->assertSee(__('hc.nav_accounts', [], 'ar'));
    }
}
