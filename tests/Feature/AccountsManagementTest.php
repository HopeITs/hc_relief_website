<?php

namespace Tests\Feature;

use App\Livewire\Accounts\Index;
use App\Services\AccessRoles;
use App\Services\Accounts\AccountManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class AccountsManagementTest extends TestCase
{
    use RefreshDatabase;

    private function payload(int $center, string $username = 'new.staff'): array
    {
        return ['name' => 'Synthetic staff', 'username' => $username, 'email' => $username.'@example.test', 'is_active' => true,
            'password' => 'new-test-password', 'password_confirmation' => 'new-test-password', 'grants' => [$center => ['viewer']]];
    }

    public function test_account_pages_are_bilingual_and_restricted_to_account_managers(): void
    {
        $center = $this->seedBase();
        $viewer = $this->account('reader', 'viewer', $center);
        $this->actingAs($viewer)->get('/en/admin/accounts')->assertForbidden();
        $this->get('/ar/admin/centers')->assertForbidden();
        $admin = $this->account('manager', 'administrator', $center);
        $this->actingAs($admin)->get('/en/admin/accounts')->assertOk()->assertSee('Accounts &amp; access', false)->assertSee('dir="ltr"', false);
        $this->get('/ar/admin/accounts')->assertOk()->assertSee('الحسابات والصلاحيات')->assertSee('dir="rtl"', false);
        $this->get('/en/admin/centers')->assertOk()->assertSee('Centers');
    }

    public function test_manager_creates_hashed_account_and_audits_without_credentials(): void
    {
        $center = $this->seedBase();
        $admin = $this->account('manager', 'administrator', $center);
        $data = $this->payload($center);
        $account = app(AccountManager::class)->save($admin, null, $data);
        $this->assertTrue(Hash::check($data['password'], $account->password));
        $this->assertSame(['viewer'], app(AccessRoles::class)->roles($account, $center));
        $this->assertDatabaseHas('account_audit_events', ['event_type' => 'account.created', 'subject_id' => $account->id]);
        $this->assertStringNotContainsString($data['password'], json_encode(DB::table('account_audit_events')->get()));
        $this->assertStringNotContainsString($account->password, json_encode(DB::table('account_audit_events')->get()));
    }

    public function test_cross_center_accounts_are_hidden_and_forged_grants_are_rejected(): void
    {
        $center = $this->seedBase();
        $other = $this->secondCenter();
        $admin = $this->account('manager', 'administrator', $center);
        $outside = $this->account('PRIVATE-CENTER-ACCOUNT', 'administrator', $other);
        $this->assertFalse(app(AccountManager::class)->query($admin)->whereKey($outside->id)->exists());
        $this->actingAs($admin)->get('/en/admin/accounts')->assertDontSee('PRIVATE-CENTER-ACCOUNT');
        $this->expectException(HttpException::class);
        app(AccountManager::class)->save($admin, null, $this->payload($other));
    }

    public function test_shared_account_roles_can_change_without_exposing_or_changing_other_center_grants(): void
    {
        $center = $this->seedBase();
        $other = $this->secondCenter();
        $admin = $this->account('manager', 'administrator', $center);
        $target = $this->account('shared', 'viewer', $center);
        app(AccessRoles::class)->assign($target, $other, 'finance');
        $data = app(AccountManager::class)->edit($admin, $target->id);
        $this->assertFalse($data['profileEditable']);
        $this->assertArrayNotHasKey($other, $data['grants']);
        $data['grants'][$center] = ['data_entry'];
        app(AccountManager::class)->save($admin, $target->id, $data);
        $this->assertSame(['finance'], app(AccessRoles::class)->roles($target, $other));
        $this->assertSame(['data_entry'], app(AccessRoles::class)->roles($target, $center));
    }

    public function test_shared_identity_and_password_cannot_be_modified_by_one_center_manager(): void
    {
        $center = $this->seedBase();
        $other = $this->secondCenter();
        $admin = $this->account('manager', 'administrator', $center);
        $target = $this->account('shared', 'viewer', $center);
        app(AccessRoles::class)->assign($target, $other, 'viewer');
        $data = app(AccountManager::class)->edit($admin, $target->id);
        $data['password'] = $data['password_confirmation'] = 'another-test-password';
        try {
            app(AccountManager::class)->save($admin, $target->id, $data);
            $this->fail('Shared credential write must be refused.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $this->assertTrue(Hash::check('correct-horse-battery', $target->fresh()->password));
    }

    public function test_last_manager_cannot_be_disabled_or_demoted_and_other_changes_roll_back(): void
    {
        $center = $this->seedBase();
        $admin = $this->account('manager', 'administrator', $center);
        $data = app(AccountManager::class)->edit($admin, $admin->id);
        $data['name'] = 'Must roll back';
        $data['grants'][$center] = ['viewer'];
        try {
            app(AccountManager::class)->save($admin, $admin->id, $data);
            $this->fail('Last manager demotion must be refused.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('grants', $e->errors());
        }
        $this->assertSame('Manager', $admin->fresh()->name);
        $this->assertSame(['administrator'], app(AccessRoles::class)->roles($admin, $center));
        $data['grants'][$center] = ['administrator'];
        $data['is_active'] = false;
        $this->expectException(ValidationException::class);
        app(AccountManager::class)->save($admin, $admin->id, $data);
    }

    public function test_role_replacement_revokes_old_capabilities_and_keeps_overlapping_roles(): void
    {
        $center = $this->seedBase();
        $admin = $this->account('manager', 'administrator', $center);
        $target = $this->account('worker', 'data_entry', $center);
        $data = app(AccountManager::class)->edit($admin, $target->id);
        $data['grants'][$center] = ['finance', 'viewer'];
        app(AccountManager::class)->save($admin, $target->id, $data);
        $this->assertDatabaseHas('account_center_capabilities', ['account_id' => $target->id, 'capability' => 'payouts.approve', 'revoked_at' => null]);
        $this->assertNotNull(DB::table('account_center_capabilities')->where('account_id', $target->id)->where('capability', 'people.manage')->value('revoked_at'));
    }

    public function test_password_reset_revokes_remember_token_and_existing_sessions(): void
    {
        $center = $this->seedBase();
        $admin = $this->account('manager', 'administrator', $center);
        $target = $this->account('worker', 'viewer', $center);
        $target->forceFill(['remember_token' => 'test-only-token'])->save();
        DB::table('sessions')->insert(['id' => 'test-session', 'user_id' => $target->id, 'payload' => '', 'last_activity' => time()]);
        $data = app(AccountManager::class)->edit($admin, $target->id);
        $data['password'] = $data['password_confirmation'] = 'changed-test-password';
        app(AccountManager::class)->save($admin, $target->id, $data);
        $this->assertNull($target->fresh()->remember_token);
        $this->assertDatabaseMissing('sessions', ['id' => 'test-session']);
        $this->assertTrue(Hash::check('changed-test-password', $target->fresh()->password));
    }

    public function test_livewire_create_search_validation_and_tampered_center_filter(): void
    {
        $center = $this->seedBase();
        $admin = $this->account('manager', 'administrator', $center);
        $component = Livewire::actingAs($admin)->test(Index::class)->call('create')
            ->set('name', 'New staff')->set('username', 'staff.ui')->set('password', 'staff-test-password')->set('password_confirmation', 'staff-test-password')
            ->call('save')->assertHasErrors(['grants']);
        $component->set('grants', [$center => ['viewer']])->call('save')->assertHasNoErrors()->assertSet('showEditor', false)->assertSet('password', '')
            ->set('search', 'staff.ui')->assertSee('staff.ui')->assertDontSee('manager@example.test')
            ->set('centerFilter', 999999)->assertForbidden();
    }

    public function test_revoked_manager_cannot_save_a_form_opened_before_revocation(): void
    {
        $center = $this->seedBase();
        $admin = $this->account('manager', 'administrator', $center);
        $component = Livewire::actingAs($admin)->test(Index::class)->call('create')
            ->set('name', 'Stale')->set('username', 'stale')->set('password', 'stale-test-password')->set('password_confirmation', 'stale-test-password')
            ->set('grants', [$center => ['administrator']]);
        app(AccessRoles::class)->revoke($admin, $center, 'administrator');
        $component->call('save')->assertForbidden();
        $this->assertDatabaseMissing('accounts', ['username' => 'stale']);
    }

    public function test_center_creation_assigns_creator_and_last_active_managed_center_cannot_be_disabled(): void
    {
        $center = $this->seedBase();
        $admin = $this->account('manager', 'administrator', $center);
        $manager = app(AccountManager::class);
        try {
            $manager->saveCenter($admin, $center, ['code' => 'ALP', 'name_ar' => 'حلب', 'name_en' => 'Aleppo', 'is_active' => false]);
            $this->fail('Last active managed center must remain active.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('is_active', $e->errors());
        }
        $new = $manager->saveCenter($admin, null, ['code' => 'NEW', 'name_ar' => 'مركز تجريبي', 'name_en' => 'Synthetic center', 'is_active' => true]);
        $this->assertSame(['administrator'], app(AccessRoles::class)->roles($admin, $new));
        $manager->saveCenter($admin, $new, ['code' => 'NEW', 'name_ar' => 'مركز تجريبي', 'name_en' => 'Synthetic center', 'is_active' => false]);
        $this->assertDatabaseHas('centers', ['id' => $new, 'is_active' => false]);
        $manager->saveCenter($admin, $new, ['code' => 'NEW', 'name_ar' => 'مركز تجريبي', 'name_en' => 'Synthetic center', 'is_active' => true]);
        $this->assertDatabaseHas('centers', ['id' => $new, 'is_active' => true]);
    }

    public function test_two_manager_demotions_leave_one_active_manager(): void
    {
        $center = $this->seedBase();
        $first = $this->account('first.manager', 'administrator', $center);
        $second = $this->account('second.manager', 'administrator', $center);
        $manager = app(AccountManager::class);
        $firstData = $manager->edit($first, $first->id);
        $secondData = $manager->edit($second, $second->id);
        $firstData['grants'][$center] = ['viewer'];
        $secondData['grants'][$center] = ['viewer'];
        $manager->save($first, $first->id, $firstData);
        try {
            $manager->save($second, $second->id, $secondData);
            $this->fail('The second demotion must be refused.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('grants', $e->errors());
        }
        $this->assertSame(['viewer'], app(AccessRoles::class)->roles($first, $center));
        $this->assertSame(['administrator'], app(AccessRoles::class)->roles($second, $center));
    }

    public function test_unicode_passwords_exceeding_bcrypt_byte_limit_fail_validation(): void
    {
        $center = $this->seedBase();
        $admin = $this->account('manager', 'administrator', $center);
        $data = $this->payload($center);
        $data['password'] = $data['password_confirmation'] = str_repeat('ع', 40);
        $this->expectException(ValidationException::class);
        app(AccountManager::class)->save($admin, null, $data);
    }
}
