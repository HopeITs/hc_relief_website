<?php

namespace Tests\Feature;

use App\Livewire\Lookups\Index;
use App\Models\Family;
use App\Services\AccessRoles;
use App\Services\Lookups\LookupCatalog;
use App\Services\Lookups\LookupEditor;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class LookupEditorTest extends TestCase
{
    use RefreshDatabase;

    public function test_both_languages_render_and_viewer_and_guest_cannot_access(): void
    {
        $center = $this->seedBase();
        $this->get('/en/lookups')->assertRedirect('/en/login');
        $this->actingAs($this->account('viewer', 'viewer', $center))->get('/en/lookups')->assertForbidden();
        $this->actingAs($this->account('editor', 'data_entry', $center));
        $this->get('/en/lookups')->assertOk()->assertSee('Lists and programs')->assertSee('shared by all centers');
        $this->get('/ar/lookups')->assertOk()->assertSee('القوائم والبرامج')->assertSee('dir="rtl"', false);
    }

    public function test_every_approved_list_can_be_created_with_its_special_fields(): void
    {
        $center = $this->seedBase();
        $actor = $this->account('editor', 'administrator', $center);
        $catalog = app(LookupCatalog::class);
        $this->assertCount(40, $catalog->tables());
        foreach ($catalog->tables() as $table => $definition) {
            $values = $catalog->defaults($table);
            $values['name_ar'] = 'قيمة تجريبية';
            $values['name_en'] = 'Test value';
            if (array_key_exists('code', $values)) {
                $values['code'] = $table === 'cities' ? 'T' : 'test_code';
            }
            $id = app(LookupEditor::class)->save($actor, $center, $table, null, $values + ['logo_path' => '../../forbidden', 'center_id' => 999]);
            $this->assertDatabaseHas($table, ['id' => $id, 'name_en' => 'Test value']);
            if ($definition['scope'] === 'center_lookup') {
                $this->assertDatabaseHas($table, ['id' => $id, 'center_id' => $center]);
            }
        }
        $this->assertDatabaseHas('programs', ['code' => 'test_code', 'logo_path' => null]);
        $this->assertDatabaseCount('account_audit_events', 40);
    }

    public function test_livewire_creates_edits_orders_deactivates_searches_and_deletes(): void
    {
        $center = $this->seedBase();
        $this->actingAs($this->account('editor', 'administrator', $center));
        $component = Livewire::test(Index::class)->set('table', 'nationalities')->call('create')
            ->set('form.name_ar', 'تجربة')->set('form.name_en', 'Example')->set('form.sort_order', 7)->call('save')->assertHasNoErrors();
        $id = (int) DB::table('nationalities')->value('id');
        $component->call('edit', $id)->set('form.name_en', 'Updated')->set('form.is_active', false)
            ->set('form.sort_order', 2)->call('save')->assertHasNoErrors()->assertSee('Updated')->assertSee(__('lookups.inactive'));
        $this->assertDatabaseHas('nationalities', ['id' => $id, 'sort_order' => 2, 'is_active' => false]);
        $component->set('search', 'missing')->assertDontSee('Updated')->set('search', 'تجربة')->assertSee('Updated')
            ->call('delete', $id)->assertHasNoErrors();
        $this->assertDatabaseMissing('nationalities', ['id' => $id]);
        $this->assertDatabaseHas('account_audit_events', ['event_type' => 'lookups.updated', 'subject_type' => 'nationalities', 'subject_id' => $id]);
        $this->assertDatabaseHas('account_audit_events', ['event_type' => 'lookups.deleted', 'subject_id' => $id]);
    }

    public function test_center_lists_are_scoped_and_hidden_values_cannot_be_edited_or_deleted(): void
    {
        $center = $this->seedBase();
        $other = $this->secondCenter();
        $editor = $this->account('editor', 'administrator', $center);
        $otherEditor = $this->account('other', 'administrator', $other);
        $service = app(LookupEditor::class);
        $id = $service->save($otherEditor, $other, 'areas', null, ['name_ar' => 'منطقة أخرى', 'sort_order' => 0, 'is_active' => true]);
        $this->actingAs($editor);
        Livewire::test(Index::class)->set('table', 'areas')->assertDontSee('منطقة أخرى')->call('edit', $id)->assertNotFound();
        Livewire::test(Index::class)->set('table', 'areas')->call('delete', $id)->assertNotFound();
        Livewire::test(Index::class)->set('centerId', $other)->assertForbidden();
        $this->assertDatabaseHas('areas', ['id' => $id, 'center_id' => $other]);
    }

    public function test_global_used_value_is_protected_even_by_soft_deleted_family_in_another_center(): void
    {
        $center = $this->seedBase();
        $other = $this->secondCenter();
        $id = (int) DB::table('denominations')->value('id');
        Family::create(['center_id' => $other, 'code' => 'ARCHIVE', 'denomination_id' => $id, 'lives_with_other_family' => false, 'deleted_at' => now()]);
        $this->actingAs($this->account('editor', 'administrator', $center));
        Livewire::test(Index::class)->set('table', 'denominations')->call('delete', $id)->assertHasErrors('record')
            ->call('edit', $id)->set('form.is_active', false)->call('save')->assertHasNoErrors();
        $this->assertDatabaseHas('denominations', ['id' => $id, 'is_active' => false]);
        $this->assertDatabaseMissing('account_audit_events', ['event_type' => 'lookups.deleted']);
    }

    public function test_legacy_mapping_alone_prevents_deletion(): void
    {
        $center = $this->seedBase();
        $id = (int) DB::table('relations')->value('id');
        DB::table('lookup_legacy_map')->insert(['center_id' => $center, 'lookup_table' => 'relation', 'legacy_id' => 5, 'target_table' => 'relations', 'target_value' => (string) $id]);
        $this->actingAs($this->account('editor', 'administrator', $center));
        Livewire::test(Index::class)->set('table', 'relations')->call('delete', $id)->assertHasErrors('record');
        $this->assertDatabaseHas('relations', ['id' => $id]);
    }

    public function test_special_field_validation_and_program_code_uniqueness(): void
    {
        $center = $this->seedBase();
        $this->actingAs($this->account('editor', 'administrator', $center));
        Livewire::test(Index::class)->set('table', 'age_ranges')->call('create')->set('form.name_ar', 'أعمار')
            ->set('form.min_age', 20)->set('form.max_age', 10)->call('save')->assertHasErrors('max_age');
        Livewire::test(Index::class)->set('table', 'diseases')->call('create')->set('form.name_ar', 'مرض')
            ->set('form.disease_category_id', 999999)->set('form.severity_scale', 'invalid')->call('save')
            ->assertHasErrors(['disease_category_id', 'severity_scale']);
        Livewire::test(Index::class)->call('create')->set('form.name_ar', 'برنامج')->set('form.code', 'TEST')->call('save')->assertHasNoErrors()
            ->call('create')->set('form.name_ar', 'مكرر')->set('form.code', 'TEST')->call('save')->assertHasErrors('code');
    }

    public function test_visit_type_identity_is_immutable_and_invalid_tables_are_rejected(): void
    {
        $center = $this->seedBase();
        $this->actingAs($this->account('editor', 'administrator', $center));
        $id = (int) DB::table('visit_types')->value('id');
        Livewire::test(Index::class)->set('table', 'visit_types')->call('edit', $id)->set('form.code', 'changed')->call('save')->assertHasErrors('code');
        Livewire::test(Index::class)->set('table', 'accounts')->assertNotFound();
        Livewire::test(Index::class)->set('table', 'lookup_legacy_map')->assertNotFound();
    }

    public function test_permission_is_rechecked_after_component_mount(): void
    {
        $center = $this->seedBase();
        $actor = $this->account('editor', 'data_entry', $center);
        $this->actingAs($actor);
        $component = Livewire::test(Index::class)->call('create')->set('form.name_ar', 'ممنوع')->set('form.code', 'DENIED');
        app(AccessRoles::class)->revoke($actor, $center, 'data_entry');
        $component->call('save')->assertForbidden();
        $this->assertDatabaseMissing('programs', ['code' => 'DENIED']);
    }

    public function test_validation_messages_are_translated_and_pagination_preserves_order(): void
    {
        $center = $this->seedBase();
        $this->actingAs($this->account('editor', 'administrator', $center));
        app()->setLocale('ar');
        Livewire::test(Index::class)->set('table', 'nationalities')->call('create')->call('save')
            ->assertHasErrors('name_ar')->assertSee('حقل الاسم بالعربية مطلوب.');
        for ($i = 1; $i <= 27; $i++) {
            DB::table('nationalities')->insert(['name_ar' => 'قيمة '.$i, 'name_en' => 'Value '.$i, 'sort_order' => 28 - $i, 'is_active' => true]);
        }
        $component = Livewire::test(Index::class)->set('table', 'nationalities')
            ->assertSeeInOrder(['Value 27', 'Value 26'])->assertDontSee('Value 1</td>', false)
            ->call('gotoPage', 2)->assertSee('Value 1');
        $component->set('search', 'Value 27')->assertSee('Value 27')->assertSet('paginators.page', 1);
    }

    public function test_direct_service_access_cannot_bypass_authorization(): void
    {
        $center = $this->seedBase();
        $actor = $this->account('viewer', 'viewer', $center);
        $this->expectException(HttpException::class);
        app(LookupEditor::class)->save($actor, $center, 'programs', null, ['code' => 'NO', 'name_ar' => 'ممنوع']);
    }

    public function test_audit_failure_rolls_back_the_write(): void
    {
        $center = $this->seedBase();
        $actor = $this->account('editor', 'administrator', $center);
        // A DB failure during auditing must leave neither an untracked change nor a successful event.
        DB::listen(function (QueryExecuted $query) {
            if (str_starts_with($query->sql, 'insert into `account_audit_events`')) {
                throw new \RuntimeException('audit failure');
            }
        });
        try {
            app(LookupEditor::class)->save($actor, $center, 'nationalities', null, ['name_ar' => 'Rollback', 'sort_order' => 0, 'is_active' => true]);
            $this->fail('Expected the audit insert to fail.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('audit failure', $exception->getMessage());
            $this->assertDatabaseMissing('nationalities', ['name_ar' => 'Rollback']);
        }
    }
}
