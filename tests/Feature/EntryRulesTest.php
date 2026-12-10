<?php

namespace Tests\Feature;

use App\Livewire\Families\Editor as FamilyEditor;
use App\Livewire\People\Editor as PersonEditor;
use App\Services\Families\FamilyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class EntryRulesTest extends TestCase
{
    use RefreshDatabase;

    public function test_family_form_applies_desktop_rules_without_blocking_old_records(): void
    {
        $center = $this->seedBase();
        $editor = $this->account('editor', 'data_entry', $center);
        Livewire::actingAs($editor)->test(FamilyEditor::class)
            ->set('form.code', 'AB1')->assertSee(__('entry.code_length'))
            ->set('form.mobile', 'abc')->assertSee(__('entry.phone'))
            ->call('save')->assertHasErrors(['code', 'mobile', 'denomination_id', 'area_id']);

        // An imported record with a short code and nothing else filled can still be edited.
        $id = app(FamilyService::class)->save($editor, $center, null, ['code' => 'OLD1']);
        Livewire::actingAs($editor)->test(FamilyEditor::class, ['center' => $center, 'family' => $id])
            ->assertSee(__('entry.no_receiver'))->set('form.notes', 'note')->call('save')->assertHasNoErrors();
        Livewire::actingAs($editor)->test(FamilyEditor::class, ['center' => $center, 'family' => $id])
            ->set('form.code', '')->call('save')->assertHasErrors(['code']);
        $this->assertSame('OLD1', DB::table('families')->where('id', $id)->value('code'));
    }

    public function test_person_form_requires_desktop_fields_and_language_of_names(): void
    {
        $center = $this->seedBase();
        $editor = $this->account('editor', 'data_entry', $center);
        $family = app(FamilyService::class)->save($editor, $center, null, ['code' => 'FAM01']);
        DB::table('nationalities')->insert(['name_ar' => 'سوري', 'name_en' => 'Syrian', 'sort_order' => 1, 'is_active' => true]);
        Livewire::actingAs($editor)->test(PersonEditor::class, ['family' => $family])
            ->assertSeeHtml('wire:model.live="identity.nationality_id"')
            ->set('identity.first_name', 'Sami')->assertSee(__('entry.arabic_only'))
            ->set('identity.first_name_en', 'سامي')->assertSee(__('entry.latin_only'))
            ->set('identity.national_number', '1234567')->assertSee(__('entry.national_length'))
            ->call('save')->assertHasErrors(['person.first_name', 'person.first_name_en', 'person.father_name', 'person.last_name',
                'person.birth_date', 'person.sex', 'person.nationality_id', 'person.is_educated', 'marital.marital_status_id',
                'status.person_status_id', 'membership.relation_id']);
        $this->assertSame(0, DB::table('people')->count());
    }
}
