<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Services\AccessRoles;
use App\Services\Families\FamilyCohabitations;
use App\Services\Families\FamilyFlags;
use App\Services\Families\FamilyService;
use App\Support\CenterContext;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

class FamilyServicesTest extends TestCase
{
    use RefreshDatabase;

    private int $center;

    private Account $editor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->center = $this->seedBase();
        $this->editor = $this->account('editor', 'data_entry', $this->center);
    }

    private function family(string $code = 'A1', array $input = []): int
    {
        return app(FamilyService::class)->save($this->editor, $this->center, null, ['code' => $code] + $input);
    }

    private function rejected(callable $action, int|string $reason): void
    {
        try {
            $action();
            $this->fail('The operation should have been rejected.');
        } catch (ValidationException $exception) {
            $this->assertIsString($reason);
            $this->assertArrayHasKey($reason, $exception->errors());
        } catch (HttpExceptionInterface $exception) {
            $this->assertSame($reason, $exception->getStatusCode());
        }
    }

    public function test_create_and_partial_update_preserve_metadata_and_record_the_explicit_actor(): void
    {
        $otherActor = $this->account('signed-in', 'administrator', $this->center);
        $this->actingAs($otherActor);
        $id = $this->family(' A1 ', ['address' => ' عنوان ', 'floor' => -1, 'latitude' => '36.200000', 'longitude' => '37.150000',
            'center_id' => 999, 'legacy_id' => 123, 'created_by' => $otherActor->id, 'deleted_at' => now(), 'approval' => true]);
        $this->assertDatabaseHas('families', ['id' => $id, 'center_id' => $this->center, 'code' => 'A1', 'address' => 'عنوان',
            'floor' => -1, 'created_by' => $this->editor->id, 'updated_by' => $this->editor->id, 'legacy_id' => null, 'deleted_at' => null]);
        app(FamilyService::class)->save($this->editor, $this->center, $id, ['notes' => 'ملاحظة']);
        $this->assertDatabaseHas('families', ['id' => $id, 'address' => 'عنوان', 'notes' => 'ملاحظة']);
        $this->assertDatabaseHas('account_audit_events', ['account_id' => $this->editor->id, 'center_id' => $this->center, 'event_type' => 'families.created', 'subject_id' => $id]);
        $this->assertDatabaseHas('account_audit_events', ['event_type' => 'families.updated', 'subject_id' => $id]);
        $this->assertDatabaseCount('family_status_flags', 0);
        $this->assertDatabaseCount('family_enrollments', 0);
    }

    public function test_unchanged_profile_write_does_not_create_duplicate_audit_events(): void
    {
        $id = $this->family();
        app(FamilyService::class)->save($this->editor, $this->center, $id, ['code' => 'A1']);
        $this->assertDatabaseCount('account_audit_events', 1);
    }

    public function test_family_codes_are_unique_per_center_including_soft_deleted_records(): void
    {
        $id = $this->family();
        $this->rejected(fn () => $this->family(), 'code');
        DB::table('families')->where('id', $id)->update(['deleted_at' => now()]);
        $this->rejected(fn () => $this->family(), 'code');
        $other = $this->secondCenter();
        app(AccessRoles::class)->assign($this->editor, $other, 'data_entry');
        app(FamilyService::class)->save($this->editor, $other, null, ['code' => 'A1']);
        $this->assertDatabaseCount('families', 2);
    }

    public function test_cross_center_and_inactive_lookups_are_rejected_but_unchanged_retired_values_are_kept(): void
    {
        $other = $this->secondCenter();
        $area = DB::table('areas')->insertGetId(['center_id' => $other, 'name_ar' => 'خارج المركز', 'sort_order' => 1, 'is_active' => true]);
        $this->rejected(fn () => $this->family('A1', ['area_id' => $area]), 'area_id');
        $area = (int) DB::table('areas')->where('center_id', $this->center)->value('id');
        $denomination = (int) DB::table('denominations')->value('id');
        $id = $this->family('A1', ['area_id' => $area, 'denomination_id' => $denomination]);
        DB::table('areas')->where('id', $area)->update(['is_active' => false]);
        DB::table('denominations')->where('id', $denomination)->update(['is_active' => false]);
        $this->rejected(fn () => $this->family('A2', ['area_id' => $area]), 'area_id');
        $this->rejected(fn () => $this->family('A2', ['denomination_id' => $denomination]), 'denomination_id');
        app(FamilyService::class)->save($this->editor, $this->center, $id, ['area_id' => $area, 'denomination_id' => $denomination]);
        $options = app(FamilyService::class)->lookups($this->editor, $this->center, $id);
        $this->assertContains($area, array_column($options['areas'], 'id'));
        $this->assertNotContains($area, array_column(app(FamilyService::class)->lookups($this->editor, $this->center)['areas'], 'id'));
    }

    public function test_schema_limits_coordinates_and_unicode_text_are_validated_in_both_languages(): void
    {
        $this->rejected(fn () => $this->family('TOO-LONG-CODE'), 'code');
        $this->rejected(fn () => $this->family('A1', ['floor' => 32768]), 'floor');
        $this->rejected(fn () => $this->family('A1', ['latitude' => 91, 'longitude' => 20]), 'latitude');
        $this->rejected(fn () => $this->family('A1', ['latitude' => 20]), 'latitude');
        $this->rejected(fn () => $this->family('A1', ['latitude' => '20.1234567', 'longitude' => 20]), 'latitude');
        $this->rejected(fn () => $this->family('A1', ['notes' => str_repeat('ع', 33000)]), 'notes');
        foreach (['ar' => 'حقل رمز العائلة مطلوب.', 'en' => 'The Family code field is required.'] as $locale => $message) {
            app()->setLocale($locale);
            try {
                app(FamilyService::class)->save($this->editor, $this->center, null, []);
                $this->fail('Missing code should fail.');
            } catch (ValidationException $exception) {
                $this->assertSame($message, $exception->errors()['code'][0]);
            }
        }
    }

    public function test_coordinates_can_be_updated_or_cleared_as_a_pair(): void
    {
        $id = $this->family('A1', ['latitude' => 0, 'longitude' => 0]);
        app(FamilyService::class)->save($this->editor, $this->center, $id, ['latitude' => '36.2']);
        $this->assertDatabaseHas('families', ['id' => $id, 'latitude' => '36.200000', 'longitude' => 0]);
        $this->rejected(fn () => app(FamilyService::class)->save($this->editor, $this->center, $id, ['latitude' => null]), 'latitude');
        app(FamilyService::class)->save($this->editor, $this->center, $id, ['latitude' => '', 'longitude' => '']);
        $this->assertDatabaseHas('families', ['id' => $id, 'latitude' => null, 'longitude' => null]);
    }

    public function test_viewer_cannot_write_and_services_do_not_depend_on_the_model_center_scope(): void
    {
        $id = $this->family();
        $viewer = $this->account('viewer', 'viewer', $this->center);
        app(CenterContext::class)->clear();
        $this->assertSame('A1', app(FamilyService::class)->profile($viewer, $this->center, $id)['family']['code']);
        $this->rejected(fn () => app(FamilyService::class)->save($viewer, $this->center, $id, ['notes' => 'Denied']), 403);
        $this->rejected(fn () => app(FamilyFlags::class)->set($viewer, $this->center, $id, ['flag' => 'approval', 'is_on' => true]), 403);
        $this->rejected(fn () => app(FamilyCohabitations::class)->set($viewer, $this->center, $id, $id, ['is_on' => true]), 403);
        $this->assertDatabaseCount('account_audit_events', 1);
    }

    public function test_foreign_and_deleted_families_are_not_accessible_even_with_multiple_center_grants(): void
    {
        $id = $this->family();
        $other = $this->secondCenter();
        $service = app(FamilyService::class);
        $this->rejected(fn () => $service->profile($this->editor, $other, $id), 403);
        app(AccessRoles::class)->assign($this->editor, $other, 'data_entry');
        $this->rejected(fn () => $service->profile($this->editor, $other, $id), 404);
        $this->rejected(fn () => $service->save($this->editor, $other, $id, ['notes' => 'Denied']), 404);
        $this->rejected(fn () => app(FamilyFlags::class)->set($this->editor, $other, $id, ['flag' => 'pdm', 'is_on' => true]), 404);
        DB::table('families')->where('id', $id)->update(['deleted_at' => now()]);
        $this->rejected(fn () => $service->profile($this->editor, $this->center, $id), 404);
    }

    public function test_contacts_are_redacted_and_cannot_be_changed_or_probed_without_permission(): void
    {
        $id = $this->family('A1', ['mobile' => '0900000000', 'mobile_2' => '0911111111', 'landline' => '0210000000']);
        $this->assertDatabaseHas('families', ['id' => $id, 'mobile_2' => '0911111111']);
        $audit = DB::table('account_audit_events')->where('event_type', 'families.created')->value('details');
        $this->assertStringNotContainsString('0900000000', $audit);
        $this->assertContainsEquals(['field' => 'mobile', 'hidden' => true], json_decode($audit, true));
        DB::table('account_center_capabilities')->where('account_id', $this->editor->id)->where('capability', 'contacts.view')->update(['revoked_at' => now()]);
        $service = app(FamilyService::class);
        $profile = $service->profile($this->editor, $this->center, $id);
        $this->assertFalse($profile['can_view_contacts']);
        $this->assertNull($profile['family']['mobile']);
        $this->assertNull($profile['family']['mobile_2']);
        $this->assertNull($profile['family']['landline']);
        foreach (['0900000000', '0911111111', null] as $value) {
            $this->rejected(fn () => $service->save($this->editor, $this->center, $id, ['mobile' => $value]), 403);
        }
        $service->save($this->editor, $this->center, $id, ['address' => 'Updated']);
        $this->assertDatabaseHas('families', ['id' => $id, 'mobile' => '0900000000', 'address' => 'Updated']);
    }

    public function test_revoked_permissions_and_disabled_accounts_and_centers_are_rechecked(): void
    {
        $id = $this->family();
        $service = app(FamilyService::class);
        $service->profile($this->editor, $this->center, $id);
        app(AccessRoles::class)->revoke($this->editor, $this->center, 'data_entry');
        $this->rejected(fn () => $service->save($this->editor, $this->center, $id, ['notes' => 'Denied']), 403);
        app(AccessRoles::class)->assign($this->editor, $this->center, 'data_entry');
        DB::table('accounts')->where('id', $this->editor->id)->update(['is_active' => false]);
        $this->rejected(fn () => $service->profile($this->editor, $this->center, $id), 403);
        DB::table('accounts')->where('id', $this->editor->id)->update(['is_active' => true]);
        DB::table('centers')->where('id', $this->center)->update(['is_active' => false]);
        $this->rejected(fn () => app(FamilyFlags::class)->history($this->editor, $this->center, $id), 403);
    }

    public function test_all_four_flags_have_idempotent_transitions_and_immutable_history(): void
    {
        $id = $this->family();
        foreach (FamilyFlags::FLAGS as $flag) {
            $service = app(FamilyFlags::class);
            $flagId = $service->set($this->editor, $this->center, $id, ['flag' => $flag, 'is_on' => true, 'note' => 'سبب']);
            $service->set($this->editor, $this->center, $id, ['flag' => $flag, 'is_on' => true, 'note' => 'سبب']);
            $service->set($this->editor, $this->center, $id, ['flag' => $flag, 'is_on' => true, 'note' => 'تصحيح']);
            $service->set($this->editor, $this->center, $id, ['flag' => $flag, 'is_on' => false, 'note' => null]);
            $this->assertDatabaseHas('family_status_flags', ['id' => $flagId, 'is_on' => false, 'note' => null, 'set_by_account_id' => $this->editor->id, 'set_on' => today()->toDateString()]);
            $this->assertDatabaseHas('family_status_events', ['family_id' => $id, 'flag' => $flag, 'is_on' => true, 'note' => 'سبب', 'account_id' => $this->editor->id]);
            $this->assertDatabaseHas('family_status_events', ['family_id' => $id, 'flag' => $flag, 'is_on' => false, 'note' => null]);
        }
        $this->assertDatabaseCount('family_status_flags', 4);
        $this->assertDatabaseCount('family_status_events', 8);
        $this->assertSame(8, app(FamilyFlags::class)->history($this->editor, $this->center, $id)->total());
        $this->assertDatabaseCount('legacy_family_scores', 0);
    }

    public function test_invalid_flags_cannot_change_complaints_funding_or_scoring(): void
    {
        $id = $this->family();
        $this->rejected(fn () => app(FamilyFlags::class)->set($this->editor, $this->center, $id, ['flag' => 'complaint', 'is_on' => true]), 'flag');
        $this->rejected(fn () => app(FamilyFlags::class)->set($this->editor, $this->center, $id, ['flag' => 'pdm', 'is_on' => 'yes']), 'is_on');
        $this->assertDatabaseCount('family_status_flags', 0);
        $this->assertDatabaseCount('family_status_events', 0);
    }

    public function test_cohabitation_is_canonical_visible_from_both_sides_and_note_can_be_cleared(): void
    {
        $a = $this->family('A1');
        $b = $this->family('A2');
        $service = app(FamilyCohabitations::class);
        $id = $service->set($this->editor, $this->center, $b, $a, ['is_on' => true, 'note' => 'سكن مشترك']);
        $this->assertSame($id, $service->set($this->editor, $this->center, $a, $b, ['is_on' => true]));
        $this->assertDatabaseCount('family_cohabitations', 1);
        $this->assertDatabaseHas('family_cohabitations', ['id' => $id, 'family_id' => $a, 'other_family_id' => $b]);
        foreach ([$a => $b, $b => $a] as $family => $other) {
            $profile = app(FamilyService::class)->profile($this->editor, $this->center, $family);
            $this->assertSame($other, $profile['cohabitations'][0]['family_id']);
            $this->assertTrue((bool) $profile['family']['lives_with_other_family']);
        }
        $service->set($this->editor, $this->center, $a, $b, ['is_on' => true, 'note' => null]);
        $this->assertDatabaseHas('family_cohabitations', ['id' => $id, 'note' => null]);
        $this->assertSame(2, DB::table('account_audit_events')->where('event_type', 'families.cohabitation_changed')->count());
    }

    public function test_unlink_updates_both_families_and_relink_preserves_row_and_legacy_identity(): void
    {
        $a = $this->family('A1');
        $b = $this->family('A2');
        $c = $this->family('A3');
        $service = app(FamilyCohabitations::class);
        $id = $service->set($this->editor, $this->center, $a, $b, ['is_on' => true, 'note' => 'Original']);
        DB::table('family_cohabitations')->where('id', $id)->update(['legacy_id' => 123]);
        $service->set($this->editor, $this->center, $a, $c, ['is_on' => true]);
        $service->set($this->editor, $this->center, $a, $b, ['is_on' => false]);
        $this->assertDatabaseHas('families', ['id' => $a, 'lives_with_other_family' => true]);
        $this->assertDatabaseHas('families', ['id' => $b, 'lives_with_other_family' => false]);
        $this->assertNotNull(DB::table('family_cohabitations')->where('id', $id)->value('deleted_at'));
        $this->assertSame([], app(FamilyService::class)->profile($this->editor, $this->center, $b)['cohabitations']);
        $this->assertSame($id, $service->set($this->editor, $this->center, $b, $a, ['is_on' => true]));
        $this->assertDatabaseHas('family_cohabitations', ['id' => $id, 'legacy_id' => 123, 'deleted_at' => null, 'note' => 'Original']);
    }

    public function test_cohabitation_rejects_self_foreign_and_deleted_families_and_inconsistent_flag(): void
    {
        $a = $this->family('A1');
        $b = $this->family('A2');
        $service = app(FamilyCohabitations::class);
        $this->rejected(fn () => $service->set($this->editor, $this->center, $a, $a, ['is_on' => true]), 'other_family_id');
        $other = $this->secondCenter();
        app(AccessRoles::class)->assign($this->editor, $other, 'data_entry');
        $foreign = app(FamilyService::class)->save($this->editor, $other, null, ['code' => 'B1']);
        $this->rejected(fn () => $service->set($this->editor, $this->center, $a, $foreign, ['is_on' => true]), 404);
        $service->set($this->editor, $this->center, $a, $b, ['is_on' => true]);
        $this->rejected(fn () => app(FamilyService::class)->save($this->editor, $this->center, $a, ['lives_with_other_family' => false]), 'lives_with_other_family');
        DB::table('families')->where('id', $b)->update(['deleted_at' => now()]);
        $this->rejected(fn () => $service->set($this->editor, $this->center, $a, $b, ['is_on' => true]), 404);
    }

    public function test_flag_updates_preserve_legacy_metadata_and_restore_the_same_unique_row(): void
    {
        $id = $this->family();
        $flag = app(FamilyFlags::class)->set($this->editor, $this->center, $id, ['flag' => 'pdm', 'is_on' => true]);
        DB::table('family_status_flags')->where('id', $flag)->update(['legacy_table' => 'family', 'legacy_id' => 1, 'legacy_group' => 'pdm', 'set_by_legacy_name' => 'Historical actor', 'deleted_at' => now()]);
        $this->assertSame($flag, app(FamilyFlags::class)->set($this->editor, $this->center, $id, ['flag' => 'pdm', 'is_on' => false]));
        $this->assertDatabaseHas('family_status_flags', ['id' => $flag, 'legacy_id' => 1, 'set_by_legacy_name' => 'Historical actor', 'deleted_at' => null]);
        $this->assertDatabaseCount('family_status_flags', 1);
    }

    public function test_audit_failure_rolls_back_profile_flag_history_and_housing_changes(): void
    {
        $a = $this->family('A1');
        $b = $this->family('A2');
        DB::listen(function (QueryExecuted $query) {
            if (str_starts_with($query->sql, 'insert into `account_audit_events`')) {
                throw new \RuntimeException('audit failure');
            }
        });
        $actions = [
            fn () => app(FamilyService::class)->save($this->editor, $this->center, $a, ['notes' => 'Rollback']),
            fn () => app(FamilyFlags::class)->set($this->editor, $this->center, $a, ['flag' => 'approval', 'is_on' => true]),
            fn () => app(FamilyCohabitations::class)->set($this->editor, $this->center, $a, $b, ['is_on' => true]),
        ];
        foreach ($actions as $action) {
            try {
                $action();
                $this->fail('Audit failure must roll back.');
            } catch (\RuntimeException $exception) {
                $this->assertSame('audit failure', $exception->getMessage());
            }
        }
        $this->assertDatabaseHas('families', ['id' => $a, 'notes' => null, 'lives_with_other_family' => false]);
        $this->assertDatabaseHas('families', ['id' => $b, 'lives_with_other_family' => false]);
        $this->assertDatabaseCount('family_status_flags', 0);
        $this->assertDatabaseCount('family_status_events', 0);
        $this->assertDatabaseCount('family_cohabitations', 0);
        $this->assertDatabaseCount('account_audit_events', 2);
    }
}
