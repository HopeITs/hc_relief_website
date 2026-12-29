<?php

namespace Tests\Feature;

use App\Livewire\Entry\FamilyEntry;
use App\Models\Account;
use Database\Seeders\VisitSurveyListsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/** R13: the family, its members and its M&E visit on one page, saved together. */
class FamilyEntryTest extends TestCase
{
    use RefreshDatabase;

    private int $center;

    private Account $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->center = $this->seedBase();
        $this->seed(VisitSurveyListsSeeder::class);
        $this->row('areas', ['center_id' => $this->center, 'name_ar' => 'حي', 'name_en' => 'Area', 'is_active' => true]);
        $this->admin = $this->account('admin', 'administrator', $this->center);
        $this->actingAs($this->admin);
    }

    private function row(string $table, array $data): int
    {
        return (int) DB::table($table)->insertGetId($data + ['created_at' => now(), 'updated_at' => now()]);
    }

    private function first(string $table): string
    {
        return (string) DB::table($table)->where('is_active', true)->value('id');
    }

    private function household(Testable $page, string $code = 'E0001'): Testable
    {
        return $page->set('household.code', $code)->set('household.area_id', (string) DB::table('areas')->where('center_id', $this->center)->value('id'))->set('household.denomination_id', $this->first('denominations'));
    }

    private function member(Testable $page, int $i, string $name, array $more = []): Testable
    {
        foreach ($more + ['identity.first_name' => $name, 'identity.father_name' => 'جورج', 'identity.last_name' => 'حداد', 'identity.sex' => 'male', 'identity.birth_date' => '1980-05-05',
            'identity.nationality_id' => $this->first('nationalities'), 'identity.is_educated' => '0', 'status.person_status_id' => $this->first('person_statuses'), 'marital.marital_status_id' => $this->first('marital_statuses')] as $k => $v) {
            $page->set("members.$i.$k", $v);
        }

        return $page;
    }

    private function family(): int
    {
        $family = $this->row('families', ['center_id' => $this->center, 'code' => 'R0001', 'lives_with_other_family' => false]);
        $person = $this->row('people', ['center_id' => $this->center, 'first_name' => 'سمير', 'last_name' => 'خوري', 'sex' => 'male', 'birth_date' => '1970-01-01']);
        $this->row('family_members', ['center_id' => $this->center, 'family_id' => $family, 'person_id' => $person, 'is_receiver' => true]);

        return $family;
    }

    private function visit(int $family, array $data): int
    {
        return $this->row('visits', $data + ['center_id' => $this->center, 'family_id' => $family, 'visit_type_id' => DB::table('visit_types')->where('code', 'me')->value('id'), 'me_round' => 0, 'name' => 'M&E - 0', 'state' => 'done',
            'scheduled_on' => '2026-10-01', 'visited_on' => '2026-10-02']);
    }

    public function test_a_family_with_members_and_a_visit_is_saved_together(): void
    {
        $page = $this->household(Livewire::test(FamilyEntry::class))->set('household.mobile', '0991');
        $this->member($page, 0, 'الياس')->call('addMember')->assertSet('members.1.identity.last_name', 'حداد');
        $this->member($page, 1, 'ريم', ['identity.sex' => 'female', 'membership.relation_id' => $this->first('relations')]);
        $page->set('survey.h.rooms_count', '3')->call('addRow', 'assets', 'survey')->set('survey.grids.assets.0.address', 'أرض')
            ->call('toggle', 'm1-survey')->assertSee(__('survey.person.fields.has_disease'))->set('members.1.survey.r.has_disease', '1')->call('addRow', 'diseases', 'members.1.survey')
            ->set('members.1.survey.grids.diseases.0.disease_id', $this->first('diseases'))->set('visit.story', 'قصة')->call('save')->assertHasNoErrors()->assertRedirect();
        $family = DB::table('families')->where('code', 'E0001')->first();
        $people = DB::table('people as p')->join('family_members as m', 'm.person_id', '=', 'p.id')->where('m.family_id', $family->id)->orderBy('p.id')->get(['p.id', 'p.first_name', 'm.is_receiver']);
        $this->assertSame(['الياس', 'ريم'], $people->pluck('first_name')->all());
        $this->assertSame([1, 0], $people->pluck('is_receiver')->map(fn ($v) => (int) $v)->all());
        $visit = DB::table('visits')->where('family_id', $family->id)->first();
        $this->assertSame(['done', now()->toDateString(), 'قصة', 0], [$visit->state, substr($visit->visited_on, 0, 10), $visit->story, (int) $visit->me_round]);
        $this->assertDatabaseHas('visit_households', ['visit_id' => $visit->id, 'rooms_count' => 3]);
        $this->assertDatabaseHas('visit_assets', ['visit_id' => $visit->id, 'address' => 'أرض']);
        $this->assertDatabaseHas('person_visit_records', ['visit_id' => $visit->id, 'person_id' => $people[1]->id, 'has_disease' => 1]);
        $this->assertSame(1, DB::table('person_visit_records')->where('visit_id', $visit->id)->count());
        Livewire::test(FamilyEntry::class)->assertSet('draftAt', null)->assertSet('household.code', ''); // the draft is gone
    }

    public function test_without_a_visit_and_answers_are_never_dropped_silently(): void
    {
        $page = $this->household(Livewire::test(FamilyEntry::class))->call('removeMember', 0)->set('survey.h.rooms_count', '3')->set('visit.now', '0')->assertSee(__('entry.answers_without_visit'))->call('save')->assertHasErrors('visit.now');
        $this->assertSame(0, DB::table('families')->count());
        $page->call('clearAnswers')->call('save')->assertHasNoErrors()->assertRedirect();
        $this->assertSame([1, 0], [DB::table('families')->count(), DB::table('visits')->count()]);
    }

    public function test_an_error_anywhere_saves_nothing_and_opens_its_part(): void
    {
        $page = $this->household(Livewire::test(FamilyEntry::class));
        $this->member($page, 0, 'الياس')->set('members.0.status.status_year', '1700')->set('members.0.identity.birth_date', '')->call('save')->assertHasErrors('members.0.identity.birth_date');
        $page->set('members.0.identity.birth_date', '1980-05-05')->call('save')->assertHasErrors('members.0.status.status_year')->assertSet('open', ['m0-more']);
        $this->assertSame([0, 0], [DB::table('families')->count(), DB::table('people')->count()]);
        $page->set('members.0.status.status_year', '2000')->set('members.0.survey.r.operation_cost', 'abc')->call('save')->assertHasErrors('members.0.survey.r.operation_cost')->assertSet('open', ['m0-more', 'm0-survey']);
        $this->assertSame([0, 0, 0], [DB::table('families')->count(), DB::table('people')->count(), DB::table('visits')->count()]);
        // The same national number twice on one page.
        $page->set('members.0.survey.r.operation_cost', '')->set('members.0.identity.national_number', '02010012345')->call('addMember');
        $this->member($page, 1, 'ريم', ['membership.relation_id' => $this->first('relations'), 'identity.national_number' => '02010012345'])->call('save')->assertHasErrors('members.1.identity.national_number');
        $this->assertSame(0, DB::table('families')->count());
    }

    public function test_the_draft_comes_back_and_can_be_dropped(): void
    {
        $this->household(Livewire::test(FamilyEntry::class))->set('members.0.identity.first_name', 'الياس')->call('addMember')->call('addMember')->set('members.2.identity.first_name', 'ثالث')->call('toggle', 'm2-more')
            ->call('removeMember', 1)->assertSet('members.1.identity.first_name', 'ثالث')->assertSet('open', ['m1-more']);
        $page = Livewire::test(FamilyEntry::class)->assertSet('household.code', 'E0001')->assertSet('members.1.identity.first_name', 'ثالث')->assertSee(__('entry.draft_discard'));
        $this->actingAs($this->account('second', 'administrator', $this->center));
        Livewire::test(FamilyEntry::class)->assertSet('household.code', ''); // a draft belongs to its account
        $this->actingAs($this->admin);
        $page->call('discardDraft')->assertSet('household.code', '');
        Livewire::test(FamilyEntry::class)->assertSet('draftAt', null);
    }

    public function test_a_registered_family_records_its_scheduled_visit_with_a_copy_of_the_last_one(): void
    {
        $family = $this->family();
        $person = (int) DB::table('people')->value('id');
        $old = $this->visit($family, []);
        $this->row('visit_households', ['center_id' => $this->center, 'visit_id' => $old, 'rooms_count' => 4]);
        $this->row('person_visit_records', ['center_id' => $this->center, 'visit_id' => $old, 'person_id' => $person, 'operation_name' => 'قديمة']);
        $scheduled = $this->visit($family, ['me_round' => 1, 'name' => 'M&E - 1', 'state' => 'scheduled', 'scheduled_on' => '2099-01-01', 'visited_on' => null]);

        $page = Livewire::test(FamilyEntry::class, ['center' => $this->center, 'family' => $family])->assertSet('visitId', $scheduled)->assertSee('سمير')->call('copyPrevious')
            ->assertSet('survey.h.rooms_count', '4')->assertSet("answers.$person.r.operation_name", 'قديمة')->set('survey.h.rooms_count', '5')->call('toggle', "a$person")->call('addMember')->assertSet('members.0.identity.last_name', 'خوري');
        $this->member($page, 0, 'طفل', ['membership.relation_id' => $this->first('relations')])->call('save')->assertHasNoErrors()->assertRedirect();
        $this->assertSame(2, DB::table('visits')->count());
        $this->assertDatabaseHas('visits', ['id' => $scheduled, 'state' => 'done', 'copied_from_visit_id' => $old, 'visited_on' => now()->toDateString(), 'scheduled_on' => now()->toDateString()]);
        $this->assertDatabaseHas('visit_households', ['visit_id' => $scheduled, 'rooms_count' => 5]);
        $this->assertDatabaseHas('visit_households', ['visit_id' => $old, 'rooms_count' => 4]);
        $this->assertDatabaseHas('person_visit_records', ['visit_id' => $scheduled, 'person_id' => $person, 'operation_name' => 'قديمة']);
        $this->assertSame(2, DB::table('family_members')->where('family_id', $family)->count());
        // Another entry the same day starts without a visit and points at today's.
        Livewire::test(FamilyEntry::class, ['center' => $this->center, 'family' => $family])->assertSet('visit.now', '0')->assertSee(__('entry.open_today'));
    }

    public function test_a_visit_recorded_meanwhile_by_someone_else_is_not_written_over(): void
    {
        $family = $this->family();
        $visit = $this->visit($family, ['state' => 'scheduled', 'visited_on' => null]);
        $page = Livewire::test(FamilyEntry::class, ['center' => $this->center, 'family' => $family])->set('survey.h.rooms_count', '7');
        DB::table('visits')->where('id', $visit)->update(['state' => 'done', 'visited_on' => '2026-10-03']);
        $page->call('save')->assertHasErrors('visit.now');
        $this->assertSame(0, DB::table('visit_households')->count());
        Livewire::test(FamilyEntry::class, ['center' => $this->center, 'family' => $family])->assertSet('visitId', null)->assertSet('visit.me_round', '1')->assertSet('survey.h.rooms_count', '7')->call('save')->assertHasNoErrors()->assertRedirect();
        $this->assertSame(2, DB::table('visits')->count());
    }

    public function test_who_may_open_it_and_what_they_see(): void
    {
        $family = $this->family();
        $this->get(route('families.create', ['locale' => 'ar']))->assertOk()->assertSee(__('entry.title_new', locale: 'ar'));
        $this->get(route('entry.family', ['locale' => 'en', 'center' => $this->center, 'family' => $family]))->assertOk()->assertSee(__('entry.title_family', locale: 'en'));
        $this->actingAs($this->account('viewer', 'viewer', $this->center));
        $this->get(route('families.create', ['locale' => 'ar']))->assertForbidden();
        $this->get(route('entry.family', ['locale' => 'ar', 'center' => $this->center, 'family' => $family]))->assertForbidden();
    }

    public function test_the_page_refuses_paths_that_are_not_questionnaires(): void
    {
        Livewire::test(FamilyEntry::class)->call('addRow', 'assets', 'household')->assertStatus(422);
        Livewire::test(FamilyEntry::class)->call('addRow', 'diseases', 'members.9.survey')->assertStatus(422);
        Livewire::test(FamilyEntry::class)->call('toggle', 'a999')->assertStatus(404);
    }
}
