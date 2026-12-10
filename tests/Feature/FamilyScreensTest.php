<?php

namespace Tests\Feature;

use App\Livewire\Families\Editor;
use App\Livewire\Families\Index;
use App\Livewire\Families\Profile;
use App\Services\AccountAccess;
use App\Services\Families\FamilyService;
use App\Support\TableTools\TableQuery;
use App\Support\TableTools\TableRegistry;
use App\Tables\FamiliesTable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class FamilyScreensTest extends TestCase
{
    use RefreshDatabase;

    private function setupFamilies(): array
    {
        $center = $this->seedBase();
        $editor = $this->account('editor', 'data_entry', $center);
        $viewer = $this->account('reader', 'viewer', $center);
        $id = app(FamilyService::class)->save($editor, $center, null, ['code' => 'F0008', 'mobile' => 'PRIVATE-PHONE-008', 'notes' => 'Family screen test']);

        return [$center, $editor, $viewer, $id];
    }

    public function test_bilingual_list_profile_and_route_authorization(): void
    {
        [$center,$editor,$viewer,$id] = $this->setupFamilies();
        $this->get('/ar/families')->assertRedirect('/ar/login');
        $this->actingAs($viewer)->get('/ar/families')->assertOk()->assertSee('العائلات')->assertDontSee('PRIVATE-PHONE-008');
        $this->get('/en/families')->assertOk()->assertSee('Families');
        $this->get('/en/families/create')->assertForbidden();
        $this->get("/en/families/{$center}/{$id}")->assertOk()->assertSee('F0008')->assertDontSee('PRIVATE-PHONE-008');
        $this->get("/en/families/{$center}/{$id}/edit")->assertForbidden();
        $this->actingAs($editor)->get("/ar/families/{$center}/{$id}/edit")->assertOk()->assertSee('تعديل العائلة');
    }

    public function test_create_validates_coordinates_and_redirects_to_saved_family(): void
    {
        [$center,$editor] = $this->setupFamilies();
        $component = Livewire::actingAs($editor)->test(Editor::class)
            ->set('form.code', 'F0009')->set('form.denomination_id', DB::table('denominations')->value('id'))->set('form.area_id', DB::table('areas')->where('center_id', $center)->value('id'))->set('form.latitude', '36.2')->call('save')->assertHasErrors(['latitude']);
        $component->set('form.longitude', '37.1')->call('save')->assertHasNoErrors();
        $id = DB::table('families')->where('code', 'F0009')->value('id');
        $component->assertRedirect(route('families.show', ['locale' => app()->getLocale(), 'center' => $center, 'family' => $id]));
        $this->assertDatabaseHas('families', ['id' => $id, 'center_id' => $center, 'created_by' => $editor->id]);
        $this->assertDatabaseHas('account_audit_events', ['event_type' => 'families.created', 'subject_id' => $id]);
    }

    public function test_edit_is_partial_and_keeps_unchanged_legacy_values_and_inactive_selections(): void
    {
        [$center,$editor,,$id] = $this->setupFamilies();
        $area = DB::table('areas')->where('center_id', $center)->value('id');
        DB::table('areas')->where('id', $area)->update(['is_active' => false]);
        DB::table('families')->where('id', $id)->update(['area_id' => $area, 'latitude' => '123.000000', 'longitude' => '37.100000']);
        Livewire::actingAs($editor)->test(Editor::class, ['center' => $center, 'family' => $id])->set('form.notes', 'Updated note')->call('save')->assertHasNoErrors();
        $this->assertDatabaseHas('families', ['id' => $id, 'notes' => 'Updated note', 'area_id' => $area, 'latitude' => '123.000000']);
    }

    public function test_editor_without_contacts_drops_phone_fields_and_preserves_numbers(): void
    {
        [$center,$editor,,$id] = $this->setupFamilies();
        DB::table('account_center_capabilities')->where('account_id', $editor->id)->where('capability', 'contacts.view')->update(['revoked_at' => now()]);
        AccountAccess::forget();
        $component = Livewire::actingAs($editor)->test(Editor::class, ['center' => $center, 'family' => $id]);
        $this->assertArrayNotHasKey('mobile', $component->get('form'));
        $component->set('form.mobile', 'forged')->set('form.notes', 'Allowed edit')->call('save')->assertHasNoErrors();
        $this->assertDatabaseHas('families', ['id' => $id, 'mobile' => 'PRIVATE-PHONE-008', 'notes' => 'Allowed edit']);
    }

    public function test_center_and_family_ids_cannot_be_used_to_edit_another_center(): void
    {
        [$center,$editor,,$id] = $this->setupFamilies();
        $other = $this->secondCenter();
        $outsider = $this->account('outside', 'administrator', $other);
        $foreign = app(FamilyService::class)->save($outsider, $other, null, ['code' => 'SECRET-F']);
        $this->actingAs($editor)->get("/en/families/{$other}/{$foreign}")->assertForbidden();
        $this->get("/en/families/{$center}/{$foreign}")->assertNotFound();
        Livewire::actingAs($editor)->test(Editor::class)->set('selectedCenter', $other)->assertForbidden();
    }

    public function test_flags_and_history_are_idempotent_and_viewer_cannot_write(): void
    {
        [$center,$editor,$viewer,$id] = $this->setupFamilies();
        $page = Livewire::actingAs($editor)->test(Profile::class, ['center' => $center, 'family' => $id])
            ->set('flagStates.approval', true)->set('flagNotes.approval', 'Approved screen note')->call('saveFlag', 'approval')->assertHasNoErrors();
        $page->call('saveFlag', 'approval')->call('selectTab', 'history')->assertSee('Approved screen note');
        $this->assertSame(1, DB::table('family_status_events')->where('family_id', $id)->count());
        Livewire::actingAs($viewer)->test(Profile::class, ['center' => $center, 'family' => $id])->call('saveFlag', 'approval')->assertForbidden();
    }

    public function test_cohabitation_search_link_and_unlink_use_the_family_service(): void
    {
        [$center,$editor,,$id] = $this->setupFamilies();
        $other = app(FamilyService::class)->save($editor, $center, null, ['code' => 'F010']);
        $page = Livewire::actingAs($editor)->test(Profile::class, ['center' => $center, 'family' => $id])->set('relatedSearch', 'F010')->assertSee('F010')
            ->set('otherFamily', $other)->set('cohabitationNote', 'Shared address')->call('linkFamily')->assertHasNoErrors()->assertSee('Shared address');
        $this->assertDatabaseHas('families', ['id' => $id, 'lives_with_other_family' => true]);
        $page->call('unlinkFamily', $other)->assertHasNoErrors();
        $this->assertDatabaseHas('families', ['id' => $id, 'lives_with_other_family' => false]);
    }

    public function test_registered_table_protects_phone_search_columns_and_exports(): void
    {
        [$center,$editor,$viewer,$id] = $this->setupFamilies();
        $this->assertInstanceOf(FamiliesTable::class, TableRegistry::get('families'));
        $prepared = app(TableQuery::class)->prepare($viewer, new FamiliesTable, ['search' => 'PRIVATE-PHONE-008', 'columns' => ['mobile'], 'sort' => 'mobile']);
        $this->assertSame(0, $prepared->query()->count());
        $this->assertNotContains('mobile', array_map(fn ($c) => $c->key, $prepared->columns));
        Livewire::actingAs($viewer)->test(Index::class)->call('exportList', 'csv')->assertSet('exportError', __('tables.export_denied'));
        Livewire::actingAs($editor)->test(Index::class)->set('filters.flag', 'approval')->assertSee(__('tables.empty'));
    }

    public function test_domain_tabs_are_permission_checked_and_do_not_leak_national_numbers(): void
    {
        [$center,$editor,$viewer,$id] = $this->setupFamilies();
        $person = DB::table('people')->insertGetId(['center_id' => $center, 'first_name' => 'UI Person', 'national_number' => 'SECRET-ID', 'is_beneficiary' => true]);
        DB::table('family_members')->insert(['center_id' => $center, 'family_id' => $id, 'person_id' => $person, 'is_receiver' => true]);
        Livewire::actingAs($viewer)->test(Profile::class, ['center' => $center, 'family' => $id])->call('selectTab', 'people')->assertSee('UI Person')->assertDontSee('SECRET-ID');
        DB::table('account_center_capabilities')->where('account_id', $viewer->id)->where('capability', 'people.view')->update(['revoked_at' => now()]);
        AccountAccess::forget();
        Livewire::actingAs($viewer)->test(Profile::class, ['center' => $center, 'family' => $id])->call('selectTab', 'people')->assertForbidden();
    }

    public function test_stale_form_cannot_save_after_manage_permission_is_revoked(): void
    {
        [$center,$editor,,$id] = $this->setupFamilies();
        $page = Livewire::actingAs($editor)->test(Editor::class, ['center' => $center, 'family' => $id])->set('form.notes', 'Should not save');
        DB::table('account_center_capabilities')->where('account_id', $editor->id)->where('capability', 'families.manage')->update(['revoked_at' => now()]);
        AccountAccess::forget();
        $page->call('save')->assertForbidden();
        $this->assertDatabaseMissing('families', ['id' => $id, 'notes' => 'Should not save']);
    }
}
