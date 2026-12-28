<?php

namespace Tests\Feature;

use App\Livewire\People\Editor;
use App\Livewire\People\Index;
use App\Livewire\People\Profile;
use App\Services\People\MemberCounts;
use App\Services\People\PersonData;
use App\Services\People\PersonLabels;
use App\Services\People\PersonProfile;
use App\Services\People\PersonService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class PeopleTest extends TestCase
{
    use RefreshDatabase;

    private int $center;

    private int $other;

    private int $familyA;

    private int $familyB;

    /** @var array<string, int> */
    private array $ids = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->center = $this->seedBase();
        $this->other = $this->secondCenter();
        $now = now();
        $family = fn (int $center, string $code) => (int) DB::table('families')->insertGetId(['center_id' => $center, 'code' => $code, 'created_at' => $now, 'updated_at' => $now]);
        $this->familyA = $family($this->center, 'A100');
        $this->familyB = $family($this->center, 'B200');
        $this->ids['foreign_family'] = $family($this->other, 'Z900');
        $id = fn (string $table, string $ar) => (int) DB::table($table)->where('name_ar', $ar)->value('id');
        $this->ids['head'] = $id('relations', 'رب الأسرة');
        $this->ids['spouse'] = $id('relations', 'زوج/زوجة');
        $this->ids['child'] = $id('relations', 'ابن/ابنة');
        $this->ids['living'] = $id('person_statuses', 'مقيم مع العائلة');
        $this->ids['travelling'] = $id('person_statuses', 'مسافر');
        $this->ids['married'] = $id('marital_statuses', 'متزوج/متزوجة');
        $this->ids['widowed'] = $id('marital_statuses', 'أرمل/أرملة');
        $this->ids['na'] = (int) DB::table('person_statuses')->insertGetId(['name_ar' => 'N/A', 'name_en' => 'N/A', 'is_active_member' => true, 'sort_order' => 0, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        $this->ids['retired_status'] = (int) DB::table('person_statuses')->insertGetId(['name_ar' => 'قديمة', 'name_en' => 'Old', 'is_active_member' => true, 'sort_order' => 9, 'is_active' => false, 'created_at' => $now, 'updated_at' => $now]);
        $this->ids['syrian'] = (int) DB::table('nationalities')->insertGetId(['name_ar' => 'سوري', 'name_en' => 'Syrian', 'sort_order' => 1, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        $this->ids['university'] = (int) DB::table('education_levels')->insertGetId(['name_ar' => 'جامعي', 'name_en' => 'University', 'sort_order' => 1, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        $this->ids['source'] = (int) DB::table('aid_sources')->insertGetId(['name_ar' => 'الكنيسة', 'name_en' => 'Church', 'sort_order' => 1, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
    }

    private function input(array $overrides = []): array
    {
        return array_replace_recursive([
            'person' => ['first_name' => 'أحمد', 'father_name' => 'سمير', 'last_name' => 'الحلبي', 'first_name_en' => 'Ahmad', 'sex' => 'male',
                'birth_date' => '1950-04-01', 'nationality_id' => $this->ids['syrian'], 'national_number' => '01020304050', 'is_educated' => true],
            'membership' => ['relation_id' => $this->ids['head'], 'is_receiver' => true],
            'status' => ['person_status_id' => $this->ids['living'], 'status_year' => 2024, 'address_text' => 'حلب'],
            'marital' => ['marital_status_id' => $this->ids['married']],
            'educations' => [1 => ['education_level_id' => $this->ids['university'], 'note' => 'جامعة حلب']],
        ], $overrides);
    }

    private function people(): PersonService
    {
        return app(PersonService::class);
    }

    public function test_create_writes_person_membership_status_marital_education_snapshot_and_audit(): void
    {
        $clerk = $this->account('clerk', 'data_entry', $this->center);
        $id = $this->people()->create($clerk, $this->center, $this->familyA, $this->input());

        $this->assertDatabaseHas('people', ['id' => $id, 'center_id' => $this->center, 'first_name' => 'أحمد', 'national_number' => '01020304050', 'created_by' => $clerk->id]);
        $this->assertDatabaseHas('family_members', ['person_id' => $id, 'family_id' => $this->familyA, 'relation_id' => $this->ids['head'], 'is_receiver' => true, 'left_on' => null]);
        $this->assertDatabaseHas('person_status_history', ['person_id' => $id, 'family_id' => $this->familyA, 'person_status_id' => $this->ids['living'], 'is_current' => true, 'status_year' => 2024]);
        $this->assertDatabaseHas('person_marital_history', ['person_id' => $id, 'marital_status_id' => $this->ids['married'], 'is_current' => true]);
        $this->assertDatabaseHas('person_educations', ['person_id' => $id, 'position' => 1, 'education_level_id' => $this->ids['university'], 'note' => 'جامعة حلب']);
        $this->assertDatabaseMissing('person_educations', ['person_id' => $id, 'position' => 2]);
        $this->assertDatabaseHas('family_member_count_snapshots', ['family_id' => $this->familyA, 'members_count' => 1, 'beneficiaries_count' => 1]);

        $event = DB::table('account_audit_events')->where('event_type', 'people.created')->sole();
        $this->assertSame([$id, $this->center], [(int) $event->subject_id, (int) $event->center_id]);
        $this->assertStringNotContainsString('01020304050', $event->details);
        $this->assertContains(['field' => 'national_number', 'hidden' => true], json_decode($event->details, true));
    }

    public function test_one_receiver_per_family_moves_to_the_new_choice(): void
    {
        $clerk = $this->account('clerk', 'data_entry', $this->center);
        $first = $this->people()->create($clerk, $this->center, $this->familyA, $this->input());
        $second = $this->people()->create($clerk, $this->center, $this->familyA, $this->input(['person' => ['first_name' => 'سعاد', 'national_number' => null], 'membership' => ['relation_id' => $this->ids['spouse']]]));

        $this->assertSame([$second], DB::table('family_members')->where('family_id', $this->familyA)->where('is_receiver', true)->pluck('person_id')->map(fn ($v) => (int) $v)->all());
        $this->people()->update($clerk, $this->center, $first, ['membership' => ['is_receiver' => true]]);
        $this->assertSame([$first], DB::table('family_members')->where('family_id', $this->familyA)->where('is_receiver', true)->pluck('person_id')->map(fn ($v) => (int) $v)->all());

        $this->expectException(QueryException::class);
        DB::table('family_members')->where('person_id', $second)->update(['is_receiver' => true]);
    }

    public function test_status_and_marital_changes_add_history_and_unchanged_saves_write_nothing(): void
    {
        $clerk = $this->account('clerk', 'data_entry', $this->center);
        $id = $this->people()->create($clerk, $this->center, $this->familyA, $this->input());
        $profile = app(PersonProfile::class)->show($clerk, $this->center, $id);
        $status = collect($profile['statuses'])->firstWhere('is_current', true);
        $form = array_intersect_key($status, array_flip(PersonData::STATUS));
        $before = DB::table('account_audit_events')->count();

        $this->people()->update($clerk, $this->center, $id, ['person' => array_map(fn ($v) => is_bool($v) ? $v : (string) $v, array_intersect_key($profile['person'], array_flip(PersonData::PERSON))),
            'status' => $form, 'marital' => ['marital_status_id' => (string) $this->ids['married']], 'educations' => [1 => $profile['educations'][1], 2 => []]]);
        $this->assertSame($before, DB::table('account_audit_events')->count());
        $this->assertSame(1, DB::table('person_status_history')->where('person_id', $id)->count());

        $this->people()->update($clerk, $this->center, $id, ['status' => ['person_status_id' => $this->ids['travelling']] + $form, 'marital' => ['marital_status_id' => $this->ids['widowed']]]);
        $rows = DB::table('person_status_history')->where('person_id', $id)->orderBy('id')->get();
        $this->assertSame([[(int) $this->ids['living'], 0], [(int) $this->ids['travelling'], 1]], $rows->map(fn ($r) => [(int) $r->person_status_id, (int) $r->is_current])->all());
        $this->assertSame([0, 1], DB::table('person_marital_history')->where('person_id', $id)->orderBy('id')->pluck('is_current')->map(fn ($v) => (int) $v)->all());
        $this->assertDatabaseHas('family_member_count_snapshots', ['family_id' => $this->familyA, 'members_count' => 1, 'beneficiaries_count' => 0]);
        $this->assertSame(['members' => 1, 'beneficiaries' => 0], MemberCounts::count($this->familyA));

        // Emptying an education archives it; filling it again restores the same row.
        $this->people()->update($clerk, $this->center, $id, ['educations' => [1 => []]]);
        $this->assertNotNull(DB::table('person_educations')->where('person_id', $id)->value('deleted_at'));
        $this->people()->update($clerk, $this->center, $id, ['educations' => [1 => ['note' => 'معهد']]]);
        $this->assertSame([['معهد', null]], DB::table('person_educations')->where('person_id', $id)->get(['note', 'deleted_at'])->map(fn ($r) => [$r->note, $r->deleted_at])->all());
    }

    public function test_validation_keeps_legacy_values_but_rejects_new_bad_ones(): void
    {
        $clerk = $this->account('clerk', 'data_entry', $this->center);
        $id = $this->people()->create($clerk, $this->center, $this->familyA, $this->input());
        DB::table('people')->where('id', $id)->update(['national_number' => 'OLD-12']);
        DB::table('person_status_history')->where('person_id', $id)->update(['person_status_id' => $this->ids['retired_status']]);

        // The imported national number and the now-inactive status survive an edit of another field.
        $this->people()->update($clerk, $this->center, $id, ['person' => ['national_number' => 'OLD-12', 'notes' => 'ملاحظة'],
            'status' => ['person_status_id' => $this->ids['retired_status'], 'status_year' => 2024, 'address_text' => 'حلب']]);
        $this->assertDatabaseHas('people', ['id' => $id, 'national_number' => 'OLD-12', 'notes' => 'ملاحظة']);

        foreach ([
            ['person' => ['national_number' => '12-34']],
            ['person' => ['birth_date' => now()->addDay()->toDateString()]],
            ['person' => ['first_name' => '']],
            ['status' => ['person_status_id' => $this->ids['retired_status'] + 999]],
            ['status' => ['person_status_id' => $this->ids['living'], 'support_amount' => '-5']],
            ['membership' => ['relation_id' => 999999]],
        ] as $bad) {
            try {
                $this->people()->update($clerk, $this->center, $id, $bad);
                $this->fail('Accepted '.json_encode($bad));
            } catch (ValidationException $e) {
                $this->assertNotEmpty($e->errors());
            }
        }
        DB::table('people')->where('id', $id)->update(['national_number' => '01020304050']);
        try {
            $this->people()->create($clerk, $this->center, $this->familyB, $this->input());
            $this->fail('Duplicate national number accepted');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('A100', $e->errors()['person.national_number'][0]);
        }
    }

    public function test_national_number_needs_contacts_permission(): void
    {
        $monitor = $this->account('monitor', 'monitoring', $this->center);
        $clerk = $this->account('clerk', 'data_entry', $this->center);
        $id = $this->people()->create($clerk, $this->center, $this->familyA, $this->input());
        $this->assertNull(app(PersonProfile::class)->show($monitor, $this->center, $id)['person']['national_number']);
        $this->assertSame('01020304050', app(PersonProfile::class)->show($clerk, $this->center, $id)['person']['national_number']);
        $this->assertNull(app(PersonProfile::class)->members($monitor, $this->center, $this->familyA)[0]['national_number']);
        $this->expectException(HttpException::class);
        // monitoring may not manage people at all
        $this->people()->update($monitor, $this->center, $id, ['person' => ['notes' => 'x']]);
    }

    public function test_move_ends_old_membership_keeps_history_and_can_return(): void
    {
        $clerk = $this->account('clerk', 'data_entry', $this->center);
        $id = $this->people()->create($clerk, $this->center, $this->familyA, $this->input());
        $this->people()->move($clerk, $this->center, $id, $this->familyB, ['person_status_id' => $this->ids['living'], 'relation_id' => $this->ids['spouse']]);

        $old = DB::table('family_members')->where('person_id', $id)->where('family_id', $this->familyA)->first();
        $this->assertSame([now()->toDateString(), 0], [$old->left_on, (int) $old->is_receiver]);
        $this->assertDatabaseHas('family_members', ['person_id' => $id, 'family_id' => $this->familyB, 'left_on' => null, 'relation_id' => $this->ids['spouse'], 'is_receiver' => false]);
        $this->assertSame(0, (int) DB::table('person_status_history')->where('person_id', $id)->where('family_id', $this->familyA)->value('is_current'));
        $this->assertDatabaseHas('person_status_history', ['person_id' => $id, 'family_id' => $this->familyB, 'is_current' => true, 'note' => 'نُقل من العائلة A100']);
        $this->assertSame(['members' => 0, 'beneficiaries' => 0], MemberCounts::count($this->familyA));
        $this->assertSame(['members' => 1, 'beneficiaries' => 1], MemberCounts::count($this->familyB));
        $this->assertSame(2, DB::table('family_member_count_snapshots')->where('note', 'like', 'Person moved%')->count());
        $this->assertDatabaseHas('account_audit_events', ['event_type' => 'people.moved', 'subject_id' => $id]);

        $this->people()->move($clerk, $this->center, $id, $this->familyA, ['person_status_id' => $this->ids['living']]);
        $this->assertSame(2, DB::table('family_members')->where('person_id', $id)->count());
        $this->assertSame([$this->familyA], DB::table('family_members')->where('person_id', $id)->whereNull('left_on')->pluck('family_id')->map(fn ($v) => (int) $v)->all());

        foreach ([[$this->familyA, ValidationException::class], [$this->ids['foreign_family'], HttpException::class]] as [$target, $error]) {
            try {
                $this->people()->move($clerk, $this->center, $id, $target, ['person_status_id' => $this->ids['living']]);
                $this->fail('Moved to '.$target);
            } catch (\Throwable $e) {
                $this->assertInstanceOf($error, $e);
            }
        }
    }

    public function test_archive_needs_families_delete_and_keeps_rows(): void
    {
        $clerk = $this->account('clerk', 'data_entry', $this->center);
        $admin = $this->account('admin', 'administrator', $this->center);
        $id = $this->people()->create($clerk, $this->center, $this->familyA, $this->input());
        try {
            $this->people()->delete($clerk, $this->center, $id);
            $this->fail('data entry archived a person');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $this->people()->delete($admin, $this->center, $id);
        $this->assertNotNull(DB::table('people')->where('id', $id)->value('deleted_at'));
        $this->assertSame(1, DB::table('person_status_history')->where('person_id', $id)->count());
        $this->assertSame(['members' => 0, 'beneficiaries' => 0], MemberCounts::count($this->familyA));
        // The receiver guard no longer holds the family: someone else can become receiver.
        $this->people()->create($clerk, $this->center, $this->familyA, $this->input(['person' => ['national_number' => null]]));
        $this->assertSame(1, DB::table('family_members')->where('family_id', $this->familyA)->where('is_receiver', true)->whereNull('deleted_at')->count());
    }

    public function test_other_centers_are_invisible(): void
    {
        $clerk = $this->account('clerk', 'data_entry', $this->center);
        $outsider = $this->account('outsider', 'administrator', $this->other);
        $id = $this->people()->create($clerk, $this->center, $this->familyA, $this->input());
        foreach ([
            fn () => app(PersonProfile::class)->show($outsider, $this->center, $id),
            fn () => app(PersonProfile::class)->show($outsider, $this->other, $id),
            fn () => $this->people()->create($clerk, $this->center, $this->ids['foreign_family'], $this->input()),
            fn () => $this->people()->move($outsider, $this->other, $id, $this->ids['foreign_family'], ['person_status_id' => $this->ids['living']]),
        ] as $call) {
            try {
                $call();
                $this->fail('Crossed a center');
            } catch (HttpException $e) {
                $this->assertContains($e->getStatusCode(), [403, 404]);
            }
        }
        $this->actingAs($outsider)->get("/ar/people/{$this->center}/{$id}")->assertNotFound();
        $this->actingAs($outsider)->get("/ar/people/{$this->other}/{$id}")->assertNotFound();
    }

    public function test_labels_follow_the_owner_decisions(): void
    {
        app()->setLocale('ar');
        $this->assertSame('رب الأسرة', PersonLabels::status('N/A', 'N/A'));
        $this->assertSame('مسافر', PersonLabels::status('مسافر', null));
        $this->assertSame('متوسطة (يحتاج أداة مساعدة للحركة)', PersonLabels::severity('motor', 'moderate', null));
        $this->assertSame('كاملة (فاقد للبصر)', PersonLabels::severity('visual', 'complete', null));
        $this->assertSame('شديدة (صعوبة كبيرة في التواصل السمعي)', PersonLabels::severity('hearing', 'severe', false));
        $this->assertSame('بسيطة', PersonLabels::severity('general', 'mild', null));
        $this->assertSame('متعافية', PersonLabels::severity('cancer', null, true));
        $this->assertNull(PersonLabels::severity('none', null, null));
        app()->setLocale('en');
        $this->assertSame('Head of family', PersonLabels::status('N/A', 'N/A'));
    }

    public function test_screens_list_add_edit_move_with_arabic_search(): void
    {
        $clerk = $this->account('clerk', 'data_entry', $this->center);
        $this->actingAs($clerk);
        Livewire::test(Editor::class, ['family' => $this->familyA])
            ->set('identity.first_name', 'فاطمة')->set('identity.father_name', 'سمير')->set('identity.last_name', 'الأحمد')->set('identity.sex', 'female')
            ->set('identity.birth_date', '1980-02-02')->set('identity.nationality_id', $this->ids['syrian'])->set('identity.is_educated', '0')->set('marital.marital_status_id', $this->ids['married'])
            ->set('membership.relation_id', $this->ids['spouse'])->set('status.person_status_id', $this->ids['na'])
            ->call('save')->assertHasNoErrors()->assertRedirect();
        $id = (int) DB::table('people')->where('first_name', 'فاطمة')->value('id');

        Livewire::test(Index::class)->set('search', 'فاطمه')->assertSee('فاطمة')->assertSee('رب الأسرة')->assertSee('A100');
        Livewire::test(Editor::class, ['center' => $this->center, 'person' => $id])->assertSet('identity.first_name', 'فاطمة')
            ->set('status.person_status_id', $this->ids['travelling'])->set('identity.national_number', '123')->call('save')
            ->assertHasErrors(['person.national_number']);
        Livewire::test(Editor::class, ['center' => $this->center, 'person' => $id])->set('status.person_status_id', $this->ids['travelling'])
            ->call('save')->assertHasNoErrors();
        $this->assertSame(2, DB::table('person_status_history')->where('person_id', $id)->count());

        Livewire::test(Profile::class, ['center' => $this->center, 'person' => $id])->assertSee('فاطمة سمير الأحمد')
            ->call('openMove')->set('familySearch', 'B2')->assertSee('B200')
            ->call('chooseFamily', $this->familyB)->set('moveStatusId', $this->ids['living'])->call('move')->assertHasNoErrors();
        $this->assertDatabaseHas('family_members', ['person_id' => $id, 'family_id' => $this->familyB, 'left_on' => null]);

        $viewer = $this->account('viewer', 'viewer', $this->center);
        $this->actingAs($viewer)->get("/ar/people/{$this->center}/{$id}")->assertOk()->assertSee('فاطمة')->assertDontSee(__('people.move'));
        $this->actingAs($viewer)->get("/ar/people/{$this->center}/{$id}/edit")->assertForbidden();
        $this->actingAs($viewer)->get('/en/people')->assertOk();
    }

    public function test_not_educated_hides_and_empties_the_education_questions(): void
    {
        $clerk = $this->account('clerk', 'data_entry', $this->center);
        $this->actingAs($clerk);
        $id = app(PersonService::class)->create($clerk, $this->center, $this->familyA, $this->input(['person' => ['is_educated' => true], 'educations' => [1 => ['note' => 'معهد']]]));
        $edit = fn () => Livewire::test(Editor::class, ['center' => $this->center, 'person' => $id]);

        $edit()->assertSee('id="e1-note"', false)->set('identity.is_educated', '0')->assertDontSee('id="e1-note"', false)
            ->set('identity.is_educated', '1')->assertSee('id="e1-note"', false)->assertSet('educations.1.note', 'معهد');
        $edit()->set('identity.is_educated', '0')->call('save')->assertHasNoErrors();
        $this->assertFalse(DB::table('person_educations')->where('person_id', $id)->whereNull('deleted_at')->whereNotNull('note')->exists());

        // Imported data can hold both: the answers stay in view and a save keeps them.
        DB::table('person_educations')->where('person_id', $id)->delete();
        DB::table('person_educations')->insert(['center_id' => $this->center, 'person_id' => $id, 'position' => 1, 'note' => 'قديم', 'created_at' => now(), 'updated_at' => now()]);
        $edit()->assertSee('id="e1-note"', false)->call('save')->assertHasNoErrors();
        $this->assertDatabaseHas('person_educations', ['person_id' => $id, 'note' => 'قديم', 'deleted_at' => null]);
    }
}
