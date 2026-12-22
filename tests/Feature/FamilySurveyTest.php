<?php

namespace Tests\Feature;

use App\Livewire\Families\Profile;
use App\Livewire\Visits\FamilySurveyForm;
use App\Livewire\Visits\Show;
use App\Services\Visits\FamilySurvey;
use Database\Seeders\VisitSurveyListsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/** T13 stage 2: the family page of the visit questionnaire. */
class FamilySurveyTest extends TestCase
{
    use RefreshDatabase;

    private int $center;

    private int $family;

    protected function setUp(): void
    {
        parent::setUp();
        $this->center = $this->seedBase();
        $this->seed(VisitSurveyListsSeeder::class);
        $this->family = (int) DB::table('families')->insertGetId(['center_id' => $this->center, 'code' => 'S001', 'lives_with_other_family' => false, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function visit(array $extra = []): int
    {
        return (int) DB::table('visits')->insertGetId($extra + ['center_id' => $this->center, 'family_id' => $this->family, 'visit_type_id' => DB::table('visit_types')->where('code', 'me')->value('id'),
            'me_round' => 1, 'name' => 'M&E - 1', 'state' => 'done', 'scheduled_on' => '2026-10-01', 'visited_on' => '2026-10-02', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function list(string $table, string $source, int $legacy): int
    {
        return (int) DB::table('lookup_legacy_map')->where('lookup_table', $source)->where('legacy_id', $legacy)->where('target_table', $table)->value('target_value');
    }

    private function form(int $visit, $actor): array
    {
        $s = app(FamilySurvey::class);

        return $s->form($s->load($actor, $this->center, $visit));
    }

    public function test_an_owned_home_asks_nothing_about_rent_and_the_profile_shows_the_answers(): void
    {
        $actor = $this->account('admin', 'administrator', $this->center);
        $this->actingAs($actor);
        $visit = $this->visit();
        $rent = (string) $this->list('home_types', 'hometype', 2);
        $owned = (string) $this->list('home_types', 'hometype', 1);

        $form = Livewire::test(FamilySurveyForm::class, ['center' => $this->center, 'visit' => $visit])
            ->assertDontSee(__('survey.slots.exp_6_home2'))
            ->set('form.h.home_type_id', $rent)->assertSee(__('survey.slots.exp_6_home2'))
            ->set('form.s.exp_6_home2.amount', '250000')
            ->set('form.h.home_type_id', $owned)->assertDontSee(__('survey.slots.exp_6_home2'))
            ->assertSet('form.s.exp_6_home2.amount', '');
        $form->set('form.h.rooms_count', '3')->call('save')->assertHasNoErrors();

        Livewire::test(Profile::class, ['center' => $this->center, 'family' => $this->family])
            ->assertSee(__('survey.fields.rooms_count'))
            ->call('startSurvey')->assertRedirect();
        $this->assertDatabaseHas('visits', ['family_id' => $this->family, 'state' => 'done', 'me_round' => 2, 'visited_on' => now()->format('Y-m-d')]);
    }

    public function test_answers_save_into_the_imported_slots_and_only_changes_are_written(): void
    {
        $actor = $this->account('admin', 'administrator', $this->center);
        $visit = $this->visit();
        $survey = app(FamilySurvey::class);
        $form = $this->form($visit, $actor);
        $form['h']['home_type_id'] = (string) $this->list('home_types', 'hometype', 2);
        $form['h']['rooms_count'] = '3';
        $form['h']['has_generator_subscription'] = '1';
        $form['h']['generator_amps'] = '2.5';
        $form['s']['exp_7_home']['amount'] = '60000';
        $form['s']['exp_6_home2'] = ['amount' => '250000', 'frequency' => 'monthly'];
        $form['s']['aid_4'] = ['is_received' => '1', 'aid_source_id' => (string) $this->list('aid_sources', 'aidsource', 2), 'amount' => '30000', 'aid_period_id' => (string) $this->list('aid_periods', 'aidperiod', 1)];
        $form['h']['has_solar'] = '0';
        $form['h']['has_other_assets'] = '1';
        $form['grids']['assets'][] = ['id' => '', 'asset_type_id' => (string) $this->list('asset_types', 'asset', 2), 'home_type_id' => '', 'rent_cost' => '', 'installment_cost' => '',
            'rent_income' => '100000', 'heirs_count' => '', 'address' => 'الميدان', 'ownership_status' => 'sold', 'sold_year' => '2024'];
        $form['h']['has_fixed_income'] = '1';
        $form['grids']['incomes'][] = ['id' => '', 'income_type_id' => (string) $this->list('income_types', 'income', 2), 'amount' => '400000', 'note' => ''];

        $this->assertGreaterThan(0, $survey->save($actor, $this->center, $visit, $form));
        $this->assertDatabaseHas('visit_households', ['visit_id' => $visit, 'rooms_count' => 3, 'has_generator_subscription' => 1, 'generator_amps' => 2.5, 'has_solar' => 0, 'has_battery' => null]);
        $this->assertDatabaseHas('visit_expenses', ['visit_id' => $visit, 'context' => 'energy', 'expense_type_id' => $this->list('expense_types', 'expenses', 7), 'amount' => 60000]);
        $this->assertDatabaseHas('visit_expenses', ['visit_id' => $visit, 'context' => 'housing', 'expense_type_id' => $this->list('expense_types', 'expenses', 6), 'frequency' => 'monthly']);
        $this->assertDatabaseHas('visit_aids', ['visit_id' => $visit, 'context' => 'energy', 'aid_type_id' => $this->list('aid_types', 'aid', 4), 'is_received' => 1, 'amount' => 30000]);
        $this->assertDatabaseMissing('visit_aids', ['visit_id' => $visit, 'aid_type_id' => DB::table('aid_types')->where('name_en', 'Solar allowance')->value('id')]);
        $this->assertDatabaseHas('visit_assets', ['visit_id' => $visit, 'family_id' => $this->family, 'ownership_status' => 'sold', 'sold_year' => 2024, 'rent_income' => 100000]);
        $this->assertDatabaseHas('visit_incomes', ['visit_id' => $visit, 'family_id' => $this->family, 'amount' => 400000]);

        // Re-saving the same answers writes nothing; clearing a slot soft-deletes its row; a "no" clears its follow-ups.
        $again = $this->form($visit, $actor);
        $this->assertSame(0, $survey->save($actor, $this->center, $visit, $again));
        $again['h']['has_generator_subscription'] = '0';
        $again['grids']['incomes'] = [];
        $survey->save($actor, $this->center, $visit, $again);
        $this->assertDatabaseHas('visit_households', ['visit_id' => $visit, 'generator_amps' => null]);
        $this->assertSame(1, DB::table('visit_expenses')->where('visit_id', $visit)->where('context', 'energy')->whereNotNull('deleted_at')->count());
        $this->assertSame(1, DB::table('visit_aids')->where('visit_id', $visit)->where('context', 'energy')->whereNotNull('deleted_at')->count());
        $this->assertSame(1, DB::table('visit_incomes')->where('visit_id', $visit)->whereNotNull('deleted_at')->count());
        $this->assertSame(2, DB::table('account_audit_events')->where('event_type', 'visits.family_survey_saved')->count());
    }

    public function test_validation_retired_answers_and_rules(): void
    {
        $actor = $this->account('admin', 'administrator', $this->center);
        $visit = $this->visit();
        DB::table('visit_households')->insert(['center_id' => $this->center, 'visit_id' => $visit, 'has_battery' => true, 'food_level' => 'below', 'rooms_count' => 2, 'created_at' => now(), 'updated_at' => now()]);
        $survey = app(FamilySurvey::class);
        $form = $this->form($visit, $actor);
        $this->assertArrayNotHasKey('has_battery', $form['h']);
        $this->assertArrayNotHasKey('exp_3', $form['s']);

        $bad = $form;
        $bad['h']['rooms_count'] = 'abc';
        $bad['h']['generator_amps'] = '-1';
        $bad['h']['home_type_id'] = '99999';
        $bad['h']['has_car'] = '0';
        $bad['grids']['vehicles'][] = ['id' => '', 'home_type_id' => '', 'usage' => 'private', 'release_year' => '1800', 'fuel_cost' => '', 'fuel_frequency' => '', 'note' => ''];
        $bad['grids']['assets'][] = ['id' => '', 'asset_type_id' => '', 'home_type_id' => '', 'rent_cost' => '', 'installment_cost' => '', 'rent_income' => '', 'heirs_count' => '', 'address' => 'x', 'ownership_status' => 'sold', 'sold_year' => ''];
        try {
            $survey->save($actor, $this->center, $visit, $bad);
            $this->fail('Expected validation errors.');
        } catch (ValidationException $e) {
            $this->assertEqualsCanonicalizing(['h.rooms_count', 'h.generator_amps', 'h.home_type_id', 'h.has_car', 'grids.vehicles.0.release_year', 'grids.assets.0.sold_year'], array_keys($e->errors()));
        }

        // Saving keeps the removed questions' old answers untouched.
        $form['h']['rooms_count'] = '4';
        $survey->save($actor, $this->center, $visit, $form);
        $this->assertDatabaseHas('visit_households', ['visit_id' => $visit, 'rooms_count' => 4, 'has_battery' => 1, 'food_level' => 'below']);
    }

    public function test_only_done_me_visits_by_managers_can_be_filled(): void
    {
        $admin = $this->account('admin', 'administrator', $this->center);
        $viewer = $this->account('viewer', 'viewer', $this->center);
        $planned = $this->visit(['state' => 'scheduled', 'visited_on' => null, 'me_round' => 2, 'name' => 'M&E - 2']);
        $done = $this->visit();
        $survey = app(FamilySurvey::class);
        foreach ([[$admin, $planned], [$viewer, $done]] as [$actor, $visit]) {
            try {
                $survey->save($actor, $this->center, $visit, $this->form($visit, $admin));
                $this->fail('Expected a refusal.');
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
        }
        $other = $this->secondCenter();
        $this->expectException(HttpException::class);
        $survey->load($this->account('other', 'administrator', $other), $other, $done);
    }

    public function test_copy_previous_visit_draft_and_screen(): void
    {
        $actor = $this->account('admin', 'administrator', $this->center);
        $this->actingAs($actor);
        $first = $this->visit();
        $survey = app(FamilySurvey::class);
        $form = $this->form($first, $actor);
        $form['h']['rooms_count'] = '3';
        $form['h']['has_fixed_income'] = '1';
        $form['grids']['incomes'][] = ['id' => '', 'income_type_id' => (string) $this->list('income_types', 'income', 2), 'amount' => '400000', 'note' => ''];
        $survey->save($actor, $this->center, $first, $form);
        $second = $this->visit(['me_round' => 2, 'name' => 'M&E - 2', 'scheduled_on' => '2026-11-01', 'visited_on' => '2026-11-02']);
        Cache::flush();

        Livewire::test(Show::class, ['center' => $this->center, 'visit' => $second])->assertSee(__('survey.family_tab'))->set('tab', 'family')->assertSee(__('survey.sections.housing'));
        $c = Livewire::test(FamilySurveyForm::class, ['center' => $this->center, 'visit' => $second])->assertSee('M&E - 1')
            ->call('copyPrevious')->assertSet('form.h.rooms_count', '3')->assertSet('form.grids.incomes.0.id', '')
            ->set('form.h.rooms_count', '4')->assertSee(__('survey.changed'));
        // The draft survives a reload until it is saved.
        Livewire::test(FamilySurveyForm::class, ['center' => $this->center, 'visit' => $second])->assertSet('form.h.rooms_count', '4')->assertSet('copiedFrom', $first);
        $c->call('save')->assertHasNoErrors()->assertSet('dirty', false);
        $this->assertDatabaseHas('visits', ['id' => $second, 'copied_from_visit_id' => $first]);
        $this->assertDatabaseHas('visit_households', ['visit_id' => $second, 'rooms_count' => 4]);
        $this->assertSame(2, DB::table('visit_incomes')->whereNull('deleted_at')->count());
        $this->assertNull(Cache::get('visit-survey-draft:'.$actor->id.':'.$this->center.':'.$second));

        // A wrong answer shows an Arabic message under the field and saves nothing.
        Livewire::test(FamilySurveyForm::class, ['center' => $this->center, 'visit' => $second])->set('form.h.heirs_count', '-3')->call('save')
            ->assertHasErrors('form.h.heirs_count')->assertSee(__('survey.errors.int'));
    }
}
