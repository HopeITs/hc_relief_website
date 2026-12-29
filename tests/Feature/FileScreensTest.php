<?php

namespace Tests\Feature;

use App\Livewire\Families\Profile as FamilyFile;
use App\Livewire\People\Profile as PersonFile;
use App\Livewire\Visits\FromVisit;
use App\Services\AccountAccess;
use App\Services\Families\FamilyFlags;
use App\Services\Visits\PersonSurvey;
use Database\Seeders\VisitSurveyListsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\TestCase;

/** R10 and R11: the family file and the person file, each one page with "from the visit" and its switcher. */
class FileScreensTest extends TestCase
{
    use RefreshDatabase;

    private int $center;

    private int $family;

    private int $person;

    protected function setUp(): void
    {
        parent::setUp();
        $this->center = $this->seedBase();
        $this->seed(VisitSurveyListsSeeder::class);
        $this->family = $this->newFamily('F0101', ['booklet_number' => 'BOOK-7', 'denomination_id' => DB::table('denominations')->value('id'), 'area_id' => DB::table('areas')->where('center_id', $this->center)->value('id'),
            'address' => 'STREET-7', 'building_no' => 7345, 'floor' => 47, 'landline' => 'LAND-7', 'mobile' => 'MOB-7', 'mobile_2' => 'MOB-8', 'visit_suitable' => true, 'notes' => 'FAMILY-NOTE', 'partner_notes' => 'PARTNER-NOTE',
            'latitude' => '36.210000', 'longitude' => '37.150000']);
        $this->person = $this->member('سامر', $this->family, ['is_receiver' => true]);
    }

    private function newFamily(string $code, array $extra = []): int
    {
        return (int) DB::table('families')->insertGetId($extra + ['center_id' => $this->center, 'code' => $code, 'lives_with_other_family' => false, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function member(string $name, int $family, array $membership = [], array $person = []): int
    {
        $id = (int) DB::table('people')->insertGetId($person + ['center_id' => $this->center, 'first_name' => $name, 'last_name' => 'الخوري', 'is_beneficiary' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('family_members')->insert($membership + ['center_id' => $this->center, 'family_id' => $family, 'person_id' => $id, 'is_receiver' => false, 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    private function visit(string $kind, string $state, string $on, ?int $rooms = null, array $extra = []): int
    {
        $id = (int) DB::table('visits')->insertGetId($extra + ['center_id' => $this->center, 'family_id' => $this->family, 'visit_type_id' => DB::table('visit_types')->where('code', $kind)->value('id'),
            'name' => $kind, 'state' => $state, 'scheduled_on' => $on, 'visited_on' => $state === 'done' ? $on : null, 'created_at' => now(), 'updated_at' => now()]);
        if ($rooms !== null) {
            DB::table('visit_households')->insert(['center_id' => $this->center, 'visit_id' => $id, 'rooms_count' => $rooms, 'created_at' => now(), 'updated_at' => now()]);
        }

        return $id;
    }

    private function list(string $table, string $source, int $legacy): string
    {
        return (string) DB::table('lookup_legacy_map')->where('lookup_table', $source)->where('legacy_id', $legacy)->where('target_table', $table)->value('target_value');
    }

    private function answer($actor, int $visit, int $person, callable $change): void
    {
        $service = app(PersonSurvey::class);
        $form = $service->form($service->load($actor, $this->center, $visit, $person));
        $change($form, $service);
        $service->save($actor, $this->center, $visit, $person, $form);
    }

    private function familyFile()
    {
        return Livewire::test(FamilyFile::class, ['center' => $this->center, 'family' => $this->family]);
    }

    private function fromVisit(array $of = [])
    {
        return Livewire::test(FromVisit::class, ['centerId' => $this->center] + ($of ?: ['familyId' => $this->family]));
    }

    private function revoke($account, string $capability): void
    {
        DB::table('account_center_capabilities')->where('account_id', $account->id)->where('capability', $capability)->update(['revoked_at' => now()]);
        AccountAccess::forget();
    }

    public function test_the_family_file_has_every_field_section_and_action_of_the_old_one(): void
    {
        $this->actingAs($this->account('admin', 'administrator', $this->center));
        foreach (['ar', 'en'] as $locale) {
            app()->setLocale($locale);
            $page = $this->familyFile();
            foreach (['code', 'city_id', 'booklet_number', 'denomination_id', 'area_id', 'address', 'building_no', 'floor', 'mobile', 'mobile_2', 'landline', 'visit_suitable', 'lives_with_other_family', 'notes', 'partner_notes', 'latitude', 'longitude'] as $field) {
                $page->assertSee(__('families.fields.'.$field));
            }
            foreach (['F0101', 'BOOK-7', 'STREET-7', '7345', '47', 'LAND-7', 'MOB-7', 'MOB-8', 'FAMILY-NOTE', 'PARTNER-NOTE', '36.210000', '37.150000', 'family-location-map'] as $value) {
                $page->assertSee($value, false);
            }
            foreach (['overview', 'people', 'from-visit', 'forms', 'funding', 'payouts', 'visits', 'complaints', 'history', 'cohabitations'] as $section) {
                $page->assertSee('id="family-'.$section.'"', false);
            }
            foreach (FamilyFlags::FLAGS as $flag) {
                $page->assertSee(__('families.flags.'.$flag))->assertSee("editFlag('{$flag}')", false);
            }
            foreach ([['families.edit', ['family' => $this->family]], ['visits.create', ['family' => $this->family]], ['complaints.create', ['family' => $this->family]]] as [$route, $record]) {
                $page->assertSee(route($route, ['locale' => $locale, 'center' => $this->center] + $record), false);
            }
            $page->assertSee(route('people.create', ['locale' => $locale, 'family' => $this->family]), false)->assertSee(route('people.show', ['locale' => $locale, 'center' => $this->center, 'person' => $this->person]), false)
                ->assertSee('wire:click="startSurvey"', false)->assertSee('wire:click="openLink"', false)->assertSee('attachments-open', false)
                ->assertSeeLivewire('funding.panel')->assertSeeLivewire('forms.family-panel')->assertSeeLivewire('visits.from-visit')->assertSeeLivewire('attachments.panel')
                ->assertDontSee('role="tab"', false);
        }
    }

    public function test_follow_up_and_shared_housing_are_edited_in_a_window(): void
    {
        $admin = $this->account('admin', 'administrator', $this->center);
        $this->actingAs($admin);
        $page = $this->familyFile()->assertDontSee('role="dialog"', false)->call('editFlag', 'pdm')->assertSee('id="family-flag-window"', false)
            ->set('flagStates.pdm', true)->set('flagNotes.pdm', 'PDM-NOTE')->call('saveFlag', 'pdm')->assertHasNoErrors()->assertSet('window', '')
            ->assertSee('PDM-NOTE')->assertSee($admin->name);
        $this->assertDatabaseHas('family_status_events', ['family_id' => $this->family, 'flag' => 'pdm', 'is_on' => true]);
        // Closing the window forgets what was typed.
        $page->call('editFlag', 'pdm')->set('flagNotes.pdm', 'NOT-SAVED')->call('close')->assertSet('flagNotes.pdm', 'PDM-NOTE')->assertDontSee('NOT-SAVED');

        $other = $this->newFamily('F0202');
        $page->call('openLink')->set('relatedSearch', 'F0202')->call('linkFamily')->assertHasErrors('otherFamily')->assertSet('window', 'link')
            ->set('otherFamily', $other)->set('cohabitationNote', 'SAME-HOUSE')->call('linkFamily')->assertHasNoErrors()->assertSet('window', '')->assertSee('SAME-HOUSE');
        $page->call('unlinkFamily', $other)->assertDontSee('SAME-HOUSE');

        $this->actingAs($this->account('viewer', 'viewer', $this->center));
        $this->familyFile()->assertDontSee('editFlag', false)->assertDontSee('openLink', false)->assertDontSee('startSurvey', false)->assertSee('PDM-NOTE')->call('editFlag', 'pdm')->assertForbidden();
        $this->familyFile()->call('openLink')->assertForbidden();
        $this->expectException(CannotUpdateLockedPropertyException::class);
        $this->familyFile()->set('window', 'link');
    }

    public function test_from_the_visit_opens_on_the_last_me_visit_and_changes_in_place(): void
    {
        $this->actingAs($this->account('admin', 'administrator', $this->center));
        $first = $this->visit('me', 'done', '2026-03-01', 2, ['me_round' => 1]);
        $last = $this->visit('me', 'done', '2026-06-01', 4, ['me_round' => 2]);
        $story = $this->visit('story', 'done', '2026-07-01', null, ['story' => 'STORY-TEXT']);
        $final = $this->visit('me', 'cancelled_final', '2026-08-01', null, ['me_round' => 3, 'cancel_reason' => 'REASON-TEXT']);
        $planned = $this->visit('me', 'scheduled', '2027-01-15', null, ['me_round' => 4]);

        $part = $this->fromVisit()->assertViewHas('current', fn ($v) => $v->id === $last)->assertViewHas('visits', fn ($v) => $v->pluck('id')->all() === [$planned, $final, $story, $last, $first])
            ->assertSee(__('survey.fields.rooms_count'))->assertSee(__('record.was', ['value' => '2']))->assertSee(__('record.next_scheduled', ['date' => '2027-01-15']))->assertSet('visit', '');
        foreach ([$planned, $final, $story, $last, $first] as $id) {
            $part->assertSee('value="'.$id.'"', false);
        }
        $part->call('show', $first)->assertSet('visit', (string) $first)->assertNoRedirect()->assertSee(__('record.old_note'))->assertDontSee(__('record.was', ['value' => '2']))
            ->assertViewHas('older', null)->assertViewHas('newer', fn ($v) => $v->id === $last);
        $part->call('show', $story)->assertSee('STORY-TEXT')->assertSee(__('record.no_answers'));
        $part->call('show', $final)->assertSee('REASON-TEXT')->assertSee(__('record.cancelled_note'));
        $part->call('show', $planned)->assertSee(__('record.scheduled_note'))->assertViewHas('newer', null);
        $part->call('show', $last)->assertSet('visit', '');

        // A saved address opens on its visit; one of another family, or a deleted one, opens on the latest.
        $foreign = $this->visit('me', 'done', '2026-09-01', 9, ['family_id' => $this->newFamily('F0303')]);
        Livewire::withQueryParams(['visit' => $first])->test(FromVisit::class, ['centerId' => $this->center, 'familyId' => $this->family])->assertViewHas('current', fn ($v) => $v->id === $first);
        Livewire::withQueryParams(['visit' => $foreign])->test(FromVisit::class, ['centerId' => $this->center, 'familyId' => $this->family])->assertViewHas('current', fn ($v) => $v->id === $last);
        $this->fromVisit()->call('show', $foreign)->assertNotFound();
    }

    public function test_a_family_without_visits_or_without_an_me_visit_still_opens(): void
    {
        $this->actingAs($this->account('admin', 'administrator', $this->center));
        $this->get("/ar/families/{$this->center}/{$this->family}")->assertOk()->assertSee(__('record.no_visits'));
        $this->get("/ar/people/{$this->center}/{$this->person}")->assertOk()->assertSee(__('record.no_visits_person'));
        $planned = $this->visit('me', 'scheduled', '2027-01-15');
        $this->fromVisit()->assertViewHas('current', fn ($v) => $v->id === $planned)->assertSee(__('record.scheduled_note'));
        $story = $this->visit('story', 'done', '2026-05-01');
        $this->fromVisit()->assertViewHas('current', fn ($v) => $v->id === $story);
    }

    public function test_person_answers_members_and_what_changed_are_shown(): void
    {
        $admin = $this->account('admin', 'administrator', $this->center);
        $this->actingAs($admin);
        $asked = $this->member('ريم', $this->family);
        $first = $this->visit('me', 'done', '2026-03-01', 2, ['me_round' => 1]);
        $last = $this->visit('me', 'done', '2026-06-01', 3, ['me_round' => 2]);
        [$one, $two] = [$this->list('diseases', 'disease', 1), $this->list('diseases', 'disease', 2)];
        $name = fn ($id) => DB::table('diseases')->where('id', $id)->value('name_ar');
        $need = $this->list('need_types', 'needs', 3);
        $this->answer($admin, $first, $asked, function (&$form) use ($one) {
            $form['r']['has_disease'] = '1';
            $form['r']['note'] = 'FIRST-NOTE';
            $form['grids']['diseases'][] = ['id' => '', 'disease_id' => $one, 'severity' => '', 'is_recovered' => '', 'note' => ''];
        });
        $this->answer($admin, $last, $asked, function (&$form, $service) use ($two, $need) {
            $form['r']['has_disease'] = '1';
            $form['r']['note'] = 'SECOND-NOTE';
            $form['r']['has_work'] = '1';
            $form['s']['exp_9'] = ['amount' => '50000', 'frequency' => 'monthly'];
            $form['grids']['diseases'][] = ['id' => '', 'disease_id' => $two, 'severity' => '', 'is_recovered' => '', 'note' => ''];
            $form['grids']['work'][] = array_merge($service->blankRow('work'), ['work_kind_id' => $this->list('work_kinds', 'workexp', 1), 'monthly_wage' => '900000']);
            $form['needs'][$need] = true;
        });

        app()->setLocale('ar');
        $part = $this->fromVisit(['personId' => $asked])->assertSee('SECOND-NOTE')->assertSee(__('record.was', ['value' => 'FIRST-NOTE']))->assertSee('50,000')->assertSee('900,000')
            ->assertSee(DB::table('need_types')->where('id', $need)->value('name_ar'))->assertSee($name($two));
        $part->call('show', $first)->assertSee('FIRST-NOTE')->assertDontSee('SECOND-NOTE');
        // Someone the visit did not ask about.
        $this->fromVisit(['personId' => $this->person])->assertSee(__('record.no_answers_person'));
        // The family file shows the work and illness of each asked member, with what changed.
        $this->fromVisit()->assertViewHas('members', fn ($m) => count($m) === 1 && $m[0]['id'] === $asked && $m[0]['illness'] === $name($two) && $m[0]['illness_before'] === $name($one) && $m[0]['work'] !== null)
            ->assertSee(route('people.show', ['locale' => 'ar', 'center' => $this->center, 'person' => $asked, 'visit' => $last]), false);
    }

    public function test_the_person_file_has_its_fields_the_five_histories_and_its_actions(): void
    {
        $admin = $this->account('admin', 'administrator', $this->center);
        $this->actingAs($admin);
        DB::table('people')->where('id', $this->person)->update(['father_name' => 'FATHER-7', 'first_name_en' => 'EN-FIRST', 'sex' => 'male', 'birth_date' => '1980-01-01', 'national_number' => 'NATIONAL-7', 'is_educated' => true, 'notes' => 'PERSON-NOTE']);
        DB::table('family_members')->where('person_id', $this->person)->update(['joined_on' => '2021-01-11']);
        $old = $this->newFamily('F0404');
        DB::table('family_members')->insert(['center_id' => $this->center, 'family_id' => $old, 'person_id' => $this->person, 'is_receiver' => false, 'joined_on' => '2019-02-12', 'left_on' => '2021-01-10']);
        $status = ['center_id' => $this->center, 'person_id' => $this->person, 'family_id' => $this->family, 'person_status_id' => DB::table('person_statuses')->value('id')];
        DB::table('person_status_history')->insert($status + ['is_current' => true, 'recorded_on' => '2022-03-13', 'address_text' => 'ABROAD-7', 'support_amount' => 77, 'support_note' => 'SUPPORT-7', 'support_period_id' => DB::table('aid_periods')->value('id')]);
        DB::table('person_marital_history')->insert(['center_id' => $this->center, 'person_id' => $this->person, 'marital_status_id' => DB::table('marital_statuses')->value('id'), 'is_current' => true, 'recorded_on' => '2023-04-14']);
        foreach ([1, 2] as $position) {
            DB::table('person_educations')->insert(['center_id' => $this->center, 'person_id' => $this->person, 'position' => $position, 'education_level_id' => DB::table('education_levels')->value('id'), 'note' => 'EDUCATION-'.$position]);
        }
        $visit = $this->visit('me', 'done', '2026-05-15', 2);
        $this->answer($admin, $visit, $this->person, function (&$form, $service) {
            $form['r']['has_disease'] = $form['r']['has_work'] = '1';
            $form['grids']['diseases'][] = ['id' => '', 'disease_id' => $this->list('diseases', 'disease', 1), 'severity' => '', 'is_recovered' => '', 'note' => 'ILL-7'];
            $form['grids']['work'][] = array_merge($service->blankRow('work'), ['work_kind_id' => $this->list('work_kinds', 'workexp', 1), 'business_name' => 'SHOP-7']);
        });
        $brother = $this->member('ريم', $this->family);

        foreach (['ar', 'en'] as $locale) {
            app()->setLocale($locale);
            $page = Livewire::test(PersonFile::class, ['center' => $this->center, 'person' => $this->person]);
            foreach (['first_name', 'father_name', 'last_name', 'first_name_en', 'father_name_en', 'last_name_en', 'sex', 'birth_date', 'nationality_id', 'national_number', 'is_educated', 'notes', 'education_level_id', 'education_type_id', 'education_field_id',
                'education_note', 'family_code', 'relation_id', 'is_receiver', 'person_status_id', 'status_year', 'residence_id', 'address_text', 'support_amount', 'support_period_id', 'support_note', 'marital_status_id'] as $field) {
                $page->assertSee(__('people.fields.'.$field));
            }
            foreach (['FATHER-7', 'EN-FIRST', 'NATIONAL-7', 'PERSON-NOTE', 'EDUCATION-1', 'EDUCATION-2', 'ABROAD-7', '77.00', 'SUPPORT-7', 'SHOP-7', 'ILL-7', __('record.year_only', ['year' => 1980])] as $value) {
                $page->assertSee($value);
            }
            // The five histories, each with its date.
            foreach (['families' => '2019-02-12', 'statuses' => '2022-03-13', 'marital' => '2023-04-14', 'work' => '2026-05-15', 'health' => '2026-05-15'] as $history => $date) {
                $this->assertMatchesRegularExpression('/id="person-'.$history.'".*?'.$date.'.*?<\/section>/s', $page->html(), $history);
            }
            $page->assertSee(route('people.edit', ['locale' => $locale, 'center' => $this->center, 'person' => $this->person]), false)->assertSee(route('families.show', ['locale' => $locale, 'center' => $this->center, 'family' => $this->family]), false)
                ->assertSee(route('people.show', ['locale' => $locale, 'center' => $this->center, 'person' => $brother]), false)
                ->assertSee('wire:click="openMove"', false)->assertSee('wire:click="archive"', false)->assertSee('attachments-open', false)->assertSeeLivewire('visits.from-visit')->assertSeeLivewire('attachments.panel');
        }
        $page->call('openMove')->assertSee('id="people-move"', false)->call('close')->assertDontSee('id="people-move"', false);
    }

    public function test_a_person_who_moved_keeps_the_visits_that_asked_about_them(): void
    {
        $admin = $this->account('admin', 'administrator', $this->center);
        $this->actingAs($admin);
        $asked = $this->visit('me', 'done', '2026-03-01', 2);
        $other = $this->visit('me', 'done', '2026-04-01', 2);
        $this->answer($admin, $asked, $this->person, function (&$form) {
            $form['r']['note'] = 'BEFORE-MOVE';
        });
        $new = $this->newFamily('F0505');
        DB::table('family_members')->where('person_id', $this->person)->update(['left_on' => '2026-05-01']);
        DB::table('family_members')->insert(['center_id' => $this->center, 'family_id' => $new, 'person_id' => $this->person, 'is_receiver' => false, 'joined_on' => '2026-05-01']);
        $this->fromVisit(['personId' => $this->person])->assertViewHas('visits', fn ($v) => $v->pluck('id')->all() === [$asked])->assertSee('BEFORE-MOVE')->assertSee(__('record.other_family', ['code' => 'F0101']));
        $this->fromVisit(['personId' => $this->person])->call('show', $other)->assertNotFound();
    }

    public function test_permissions_hide_sections_and_close_their_data(): void
    {
        $this->visit('me', 'done', '2026-03-01', 2);
        $viewer = $this->account('viewer', 'viewer', $this->center);
        $this->revoke($viewer, 'contacts.view');
        $this->actingAs($viewer);
        $this->familyFile()->assertDontSee('MOB-7')->assertDontSee('LAND-7')->assertDontSee('visits/create', false)->assertDontSee('people/create', false);
        DB::table('people')->where('id', $this->person)->update(['national_number' => 'NATIONAL-7']);
        Livewire::test(PersonFile::class, ['center' => $this->center, 'person' => $this->person])->assertDontSee('NATIONAL-7')->assertDontSee('openMove', false)->assertDontSee('wire:click="archive"', false);

        $part = $this->fromVisit();
        $this->revoke($viewer, 'visits.view');
        $this->familyFile()->assertDontSee('id="family-visits"', false)->assertDontSeeLivewire('visits.from-visit');
        Livewire::test(PersonFile::class, ['center' => $this->center, 'person' => $this->person])->assertDontSeeLivewire('visits.from-visit');
        $part->call('$refresh')->assertForbidden();
        $this->fromVisit()->assertForbidden();
        $this->fromVisit(['personId' => $this->person])->assertForbidden();

        $this->revoke($viewer, 'distributions.view');
        $this->revoke($viewer, 'complaints.view');
        $this->revoke($viewer, 'people.view');
        $this->familyFile()->assertDontSee('id="family-payouts"', false)->assertDontSee('id="family-complaints"', false)->assertDontSee('id="family-people"', false)->assertDontSee('سامر');

        $this->actingAs($this->account('stranger', 'administrator', $this->secondCenter()));
        $this->familyFile()->assertForbidden();
        $this->fromVisit()->assertForbidden();
    }

    public function test_each_list_of_the_family_file_turns_its_own_pages(): void
    {
        $this->actingAs($this->account('admin', 'administrator', $this->center));
        foreach (range(10, 29) as $i) {
            $this->visit('me', 'done', '2025-01-'.$i);
            $this->member('عضو-'.$i, $this->family);
        }
        $this->familyFile()->call('nextPage', 'visitsPage')->assertViewHas('rows', fn ($r) => $r['visits']->currentPage() === 2 && $r['people']->currentPage() === 1)
            ->call('nextPage', 'peoplePage')->assertViewHas('rows', fn ($r) => $r['people']->currentPage() === 2 && $r['people']->total() === 21);
    }
}
