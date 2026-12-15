<?php

namespace Tests\Feature;

use App\Livewire\Visits\PersonSurveyForm;
use App\Livewire\Visits\Show;
use App\Services\Visits\FamilySurvey;
use App\Services\Visits\PersonSurvey;
use Database\Seeders\VisitSurveyListsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/** T13 stage 3: the member pages of the visit questionnaire. */
class PersonSurveyTest extends TestCase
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
        $this->family = (int) DB::table('families')->insertGetId(['center_id' => $this->center, 'code' => 'P001', 'lives_with_other_family' => false, 'created_at' => now(), 'updated_at' => now()]);
        $this->person = $this->member('سامر');
    }

    private function member(string $name, ?int $family = null): int
    {
        $id = (int) DB::table('people')->insertGetId(['center_id' => $this->center, 'first_name' => $name, 'last_name' => 'الخوري', 'is_beneficiary' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('family_members')->insert(['center_id' => $this->center, 'family_id' => $family ?? $this->family, 'person_id' => $id, 'is_receiver' => false, 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    private function visit(array $extra = []): int
    {
        return (int) DB::table('visits')->insertGetId($extra + ['center_id' => $this->center, 'family_id' => $this->family, 'visit_type_id' => DB::table('visit_types')->where('code', 'me')->value('id'),
            'me_round' => 1, 'name' => 'M&E - 1', 'state' => 'done', 'scheduled_on' => '2026-10-01', 'visited_on' => '2026-10-02', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function list(string $table, string $source, int $legacy): string
    {
        return (string) DB::table('lookup_legacy_map')->where('lookup_table', $source)->where('legacy_id', $legacy)->where('target_table', $table)->value('target_value');
    }

    private function form(int $visit, $actor, ?int $person = null): array
    {
        $s = app(PersonSurvey::class);

        return $s->form($s->load($actor, $this->center, $visit, $person ?? $this->person));
    }

    public function test_answers_rows_and_their_costs_are_saved_and_removed(): void
    {
        $actor = $this->account('admin', 'administrator', $this->center);
        $visit = $this->visit();
        $s = app(PersonSurvey::class);
        $form = $this->form($visit, $actor);
        $form['r']['has_disease'] = '1';
        $form['grids']['diseases'][] = ['id' => '', 'disease_id' => $this->list('diseases', 'disease', 1), 'severity' => 'moderate', 'is_recovered' => '0', 'note' => ''];
        $form['s']['exp_9'] = ['amount' => '50000', 'frequency' => 'monthly'];
        $form['s']['aid_1'] = ['is_received' => '1', 'aid_source_id' => $this->list('aid_sources', 'aidsource', 2), 'amount' => '20000', 'aid_period_id' => $this->list('aid_periods', 'aidperiod', 1)];
        $form['r']['has_work'] = '1';
        $work = $s->blankRow('work');
        $work['work_kind_id'] = $this->list('work_kinds', 'workexp', 1);
        $work['monthly_wage'] = '900000';
        $work['x']['exp_7'] = ['is_used' => '1', 'quantity' => '2', 'amount' => '40000'];
        $form['grids']['work'][] = $work;
        $form['r']['has_microproject'] = '1';
        $mp = $s->blankRow('microprojects');
        $mp['fund_year'] = '2023';
        $mp['x']['aid_22_mp'] = ['aid_source_id' => '', 'amount' => '1500000', 'aid_period_id' => ''];
        $form['grids']['microprojects'][] = $mp;
        $form['needs'][$this->list('need_types', 'needs', 3)] = true;

        $this->assertGreaterThan(0, $s->save($actor, $this->center, $visit, $this->person, $form));
        $record = DB::table('person_visit_records')->where('visit_id', $visit)->where('person_id', $this->person)->first();
        $this->assertTrue((bool) $record->has_disease);
        $this->assertDatabaseHas('person_visit_diseases', ['visit_id' => $visit, 'person_id' => $this->person, 'severity' => 'moderate', 'is_recovered' => 0]);
        $this->assertDatabaseHas('visit_expenses', ['visit_id' => $visit, 'person_id' => $this->person, 'context' => 'person', 'expense_type_id' => $this->list('expense_types', 'expenses', 9), 'amount' => 50000]);
        $this->assertDatabaseHas('visit_aids', ['visit_id' => $visit, 'person_id' => $this->person, 'context' => 'person', 'aid_type_id' => $this->list('aid_types', 'aid', 1), 'is_received' => 1]);
        $workId = (int) DB::table('person_work_records')->where('visit_id', $visit)->value('id');
        $this->assertDatabaseHas('visit_expenses', ['work_record_id' => $workId, 'context' => 'work', 'person_id' => $this->person, 'quantity' => 2, 'amount' => 40000, 'is_used' => 1]);
        $mpId = (int) DB::table('person_microproject_records')->where('visit_id', $visit)->value('id');
        $this->assertDatabaseHas('visit_aids', ['microproject_record_id' => $mpId, 'context' => 'microproject', 'amount' => 1500000]);
        $this->assertDatabaseHas('person_visit_needs', ['person_visit_record_id' => $record->id, 'need_type_id' => $this->list('need_types', 'needs', 3), 'deleted_at' => null]);
        // The family page suggests the working members from these rows.
        $this->assertSame(1, app(FamilySurvey::class)->workingMembers($this->center, $visit));

        // Same answers: nothing written. Removing the job removes its costs; unticking a need soft-deletes it.
        $again = $this->form($visit, $actor);
        $this->assertSame(0, $s->save($actor, $this->center, $visit, $this->person, $again));
        $again['grids']['work'] = [];
        $again['r']['has_work'] = '0';
        $again['needs'][$this->list('need_types', 'needs', 3)] = false;
        $s->save($actor, $this->center, $visit, $this->person, $again);
        $this->assertNotNull(DB::table('person_work_records')->where('id', $workId)->value('deleted_at'));
        $this->assertSame(0, DB::table('visit_expenses')->where('work_record_id', $workId)->whereNull('deleted_at')->count());
        $this->assertSame(0, DB::table('person_visit_needs')->where('person_visit_record_id', $record->id)->whereNull('deleted_at')->count());
        $this->assertSame(2, DB::table('account_audit_events')->where('event_type', 'visits.person_survey_saved')->count());
    }

    public function test_validation_and_follow_up_answers(): void
    {
        $actor = $this->account('admin', 'administrator', $this->center);
        $visit = $this->visit();
        $s = app(PersonSurvey::class);
        $bad = $this->form($visit, $actor);
        $bad['r']['has_disease'] = '0';
        $bad['grids']['diseases'][] = ['id' => '', 'disease_id' => '', 'severity' => 'huge', 'is_recovered' => '', 'note' => 'x'];
        $bad['r']['operation_cost'] = '-5';
        $mp = $s->blankRow('microprojects');
        $mp['fund_year'] = '1700';
        $bad['grids']['microprojects'][] = $mp;
        try {
            $s->save($actor, $this->center, $visit, $this->person, $bad);
            $this->fail('Expected validation errors.');
        } catch (ValidationException $e) {
            $this->assertEqualsCanonicalizing(['r.has_disease', 'grids.diseases.0.disease_id', 'grids.diseases.0.severity', 'r.operation_cost', 'grids.microprojects.0.fund_year'], array_keys($e->errors()));
        }
        $this->assertDatabaseCount('person_visit_records', 0);

        // "Not a student" clears the education answers.
        $form = $this->form($visit, $actor);
        $form['r']['is_student'] = '0';
        $form['s']['exp_8'] = ['amount' => '100000', 'frequency' => 'yearly'];
        $s->save($actor, $this->center, $visit, $this->person, $form);
        $this->assertDatabaseHas('person_visit_records', ['visit_id' => $visit, 'is_student' => 0]);
        $this->assertDatabaseMissing('visit_expenses', ['visit_id' => $visit, 'expense_type_id' => $this->list('expense_types', 'expenses', 8)]);
    }

    public function test_access_members_and_centers(): void
    {
        $admin = $this->account('admin', 'administrator', $this->center);
        $viewer = $this->account('viewer', 'viewer', $this->center);
        $visit = $this->visit();
        $s = app(PersonSurvey::class);
        $this->assertSame([$this->person], array_column($s->people($admin, $this->center, $visit), 'id'));
        try {
            $s->save($viewer, $this->center, $visit, $this->person, $this->form($visit, $admin));
            $this->fail('Expected a refusal.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $otherFamily = (int) DB::table('families')->insertGetId(['center_id' => $this->center, 'code' => 'P002', 'lives_with_other_family' => false, 'created_at' => now(), 'updated_at' => now()]);
        $stranger = $this->member('غريب', $otherFamily);
        try {
            $s->load($admin, $this->center, $visit, $stranger);
            $this->fail('Expected not found.');
        } catch (HttpException $e) {
            $this->assertSame(404, $e->getStatusCode());
        }
        $other = $this->secondCenter();
        $this->expectException(HttpException::class);
        $s->people($this->account('other', 'administrator', $other), $other, $visit);
    }

    public function test_screen_copy_previous_and_draft(): void
    {
        $actor = $this->account('admin', 'administrator', $this->center);
        $this->actingAs($actor);
        $s = app(PersonSurvey::class);
        $first = $this->visit();
        $form = $this->form($first, $actor);
        $form['r']['has_disease'] = '1';
        $form['grids']['diseases'][] = ['id' => '', 'disease_id' => $this->list('diseases', 'disease', 2), 'severity' => 'mild', 'is_recovered' => '', 'note' => ''];
        $form['r']['note'] = 'ملاحظة أولى';
        $s->save($actor, $this->center, $first, $this->person, $form);
        $second = $this->visit(['me_round' => 2, 'name' => 'M&E - 2', 'scheduled_on' => '2026-11-01', 'visited_on' => '2026-11-02']);
        $sister = $this->member('ريم');
        Cache::flush();

        Livewire::test(Show::class, ['center' => $this->center, 'visit' => $second])->set('tab', 'people')->assertSee('سامر')->assertSee('ريم');
        $c = Livewire::test(PersonSurveyForm::class, ['center' => $this->center, 'visit' => $second])->assertSet('personId', $this->person)->assertSee('M&E - 1')
            ->call('copyPrevious')->assertSet('form.r.note', 'ملاحظة أولى')->assertSet('form.grids.diseases.0.id', '')
            ->set('form.r.note', 'ملاحظة ثانية')->assertSee(__('survey.changed'));
        Livewire::test(PersonSurveyForm::class, ['center' => $this->center, 'visit' => $second])->assertSet('form.r.note', 'ملاحظة ثانية');
        $c->call('save')->assertHasNoErrors()->assertSet('dirty', false);
        $this->assertDatabaseHas('person_visit_records', ['visit_id' => $second, 'person_id' => $this->person, 'note' => 'ملاحظة ثانية']);
        $this->assertSame(2, DB::table('person_visit_diseases')->where('person_id', $this->person)->whereNull('deleted_at')->count());
        $this->assertDatabaseHas('visits', ['id' => $second, 'copied_from_visit_id' => $first]);

        // Switching member opens their own (empty) page; a wrong answer shows an Arabic message.
        $c->call('choose', $sister)->assertSet('personId', $sister)->assertSet('form.r.note', '')
            ->set('form.r.operation_cost', 'abc')->call('save')->assertHasErrors('form.r.operation_cost')->assertSee(__('survey.errors.money'));
        $c->call('choose', 999999)->assertStatus(404);
    }

    public function test_slot_only_answers_are_available_to_history_and_copy(): void
    {
        $actor = $this->account('admin', 'administrator', $this->center);
        $visit = $this->visit();
        $s = app(PersonSurvey::class);
        $form = $this->form($visit, $actor);
        $form['s']['exp_9']['amount'] = '9999999999998.98';
        $s->save($actor, $this->center, $visit, $this->person, $form);
        $this->assertTrue($s->people($actor, $this->center, $visit)[0]['answered']);
        $next = $this->visit(['me_round' => 2, 'visited_on' => '2026-11-02']);
        $this->assertSame($visit, (int) $s->previous($this->center, DB::table('visits')->find($next), $this->person)->id);
        $form = $this->form($visit, $actor);
        $form['s']['exp_9']['amount'] = '9999999999998.99';
        $this->assertSame(1, $s->save($actor, $this->center, $visit, $this->person, $form));
        $this->assertDatabaseHas('visit_expenses', ['visit_id' => $visit, 'amount' => '9999999999998.99']);
    }

    public function test_long_text_is_rejected_without_truncating_or_changing_retired_answers(): void
    {
        $actor = $this->account('admin', 'administrator', $this->center);
        $visit = $this->visit();
        $s = app(PersonSurvey::class);
        $form = $this->form($visit, $actor);
        $form['r']['note'] = 'Original';
        $s->save($actor, $this->center, $visit, $this->person, $form);
        $details = json_decode(DB::table('account_audit_events')->where('event_type', 'visits.person_survey_saved')->value('details'), true);
        $this->assertContainsEquals(['field' => 'person_id', 'before' => null, 'after' => (string) $this->person], $details);
        $this->assertContainsEquals(['field' => 'note', 'before' => null, 'after' => 'Original'], $details);
        DB::table('person_visit_records')->where('visit_id', $visit)->update(['extra_note' => 'Legacy']);
        $form['r']['operation_name'] = str_repeat('أ', 151);
        try {
            $s->save($actor, $this->center, $visit, $this->person, $form);
            $this->fail('Expected text length validation.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('r.operation_name', $e->errors());
        }
        $form['r']['operation_name'] = 'عملية';
        $form['r']['extra_note'] = 'Forged';
        $s->save($actor, $this->center, $visit, $this->person, $form);
        $this->assertDatabaseHas('person_visit_records', ['visit_id' => $visit, 'extra_note' => 'Legacy', 'operation_name' => 'عملية']);
    }

    public function test_the_member_cannot_be_changed_by_client_property_updates(): void
    {
        $actor = $this->account('admin', 'administrator', $this->center);
        $this->actingAs($actor);
        $visit = $this->visit();
        $sister = $this->member('ريم');
        $component = Livewire::test(PersonSurveyForm::class, ['center' => $this->center, 'visit' => $visit]);
        $this->expectException(CannotUpdateLockedPropertyException::class);
        $component->set('personId', $sister);
    }

    public function test_duplicate_grid_ids_and_invalid_needs_are_rejected(): void
    {
        $actor = $this->account('admin', 'administrator', $this->center);
        $visit = $this->visit();
        $s = app(PersonSurvey::class);
        $form = $this->form($visit, $actor);
        $form['grids']['work'][] = $s->blankRow('work');
        $form['grids']['work'][0]['business_name'] = 'Test';
        $s->save($actor, $this->center, $visit, $this->person, $form);
        $form = $this->form($visit, $actor);
        $duplicate = $form;
        $duplicate['grids']['work'][] = $form['grids']['work'][0];
        foreach ([$duplicate, array_replace($form, ['needs' => ['1x' => true]]), array_replace($form, ['needs' => [1 => 'false']])] as $bad) {
            try {
                $s->save($actor, $this->center, $visit, $this->person, $bad);
                $this->fail('Expected invalid input refusal.');
            } catch (HttpException $e) {
                $this->assertSame(422, $e->getStatusCode());
            }
        }
        $this->assertDatabaseCount('person_work_records', 1);
    }

    public function test_cancelled_visits_are_read_only_and_audit_failure_rolls_back_answers(): void
    {
        $actor = $this->account('admin', 'administrator', $this->center);
        $cancelled = $this->visit(['state' => 'cancelled', 'visited_on' => null, 'cancel_reason' => 'Test']);
        $form = $this->form($cancelled, $actor);
        $form['r']['note'] = 'Must not save';
        try {
            app(PersonSurvey::class)->save($actor, $this->center, $cancelled, $this->person, $form);
            $this->fail('Expected read only refusal.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $visit = $this->visit(['me_round' => 2]);
        $form = $this->form($visit, $actor);
        $form['s']['exp_9']['amount'] = '150';
        $failAudit = true;
        DB::listen(static function ($query) use (&$failAudit) {
            if ($failAudit && str_contains($query->sql, 'insert into `account_audit_events`')) {
                throw new \RuntimeException('Audit unavailable');
            }
        });
        try {
            app(PersonSurvey::class)->save($actor, $this->center, $visit, $this->person, $form);
            $this->fail('Expected audit failure.');
        } catch (\RuntimeException $e) {
            $this->assertSame('Audit unavailable', $e->getMessage());
        } finally {
            $failAudit = false;
        }
        $this->assertDatabaseCount('person_visit_records', 0);
        $this->assertDatabaseCount('visit_expenses', 0);
    }

    public function test_copy_does_not_read_a_later_visit_on_the_same_day(): void
    {
        $actor = $this->account('admin', 'administrator', $this->center);
        $first = $this->visit();
        $later = $this->visit(['me_round' => 2]);
        $form = $this->form($later, $actor);
        $form['r']['note'] = 'Later';
        app(PersonSurvey::class)->save($actor, $this->center, $later, $this->person, $form);
        $this->assertNull(app(PersonSurvey::class)->previous($this->center, DB::table('visits')->find($first), $this->person));
    }
}
