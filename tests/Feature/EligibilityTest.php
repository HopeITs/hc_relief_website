<?php

namespace Tests\Feature;

use App\Livewire\Criteria\Index;
use App\Livewire\Families\Index as Families;
use App\Models\Account;
use App\Services\Eligibility\CriteriaEditor;
use App\Services\Eligibility\EligibilityEvaluator;
use App\Services\Eligibility\EligibilityFacts;
use App\Services\Eligibility\EligibilityFields;
use Database\Seeders\EligibilityCriteriaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class EligibilityTest extends TestCase
{
    use RefreshDatabase;

    private int $center;

    private ?Account $ev = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-15 10:00:00'); // the criteria and the dates below are of 2026
        $this->center = $this->seedBase();
        $this->seed(EligibilityCriteriaSeeder::class);
    }

    private function now(): array
    {
        return ['created_at' => now(), 'updated_at' => now()];
    }

    /** A family with a head (and optional extra members); returns the family id. */
    private function family(string $code, ?string $birth, string $sex = 'male', int $extra = 0, ?string $maritalName = null): int
    {
        $f = (int) DB::table('families')->insertGetId(['center_id' => $this->center, 'code' => $code] + $this->now());
        $head = (int) DB::table('relations')->where('name_en', 'Head of family')->value('id');
        $child = (int) DB::table('relations')->where('name_en', 'Child')->value('id');
        $p = (int) DB::table('people')->insertGetId(['center_id' => $this->center, 'first_name' => 'رب', 'birth_date' => $birth, 'sex' => $sex] + $this->now());
        DB::table('family_members')->insert(['center_id' => $this->center, 'family_id' => $f, 'person_id' => $p, 'relation_id' => $head, 'is_receiver' => true] + $this->now());
        for ($i = 0; $i < $extra; $i++) {
            $c = (int) DB::table('people')->insertGetId(['center_id' => $this->center, 'first_name' => 'ابن', 'birth_date' => '2010-01-01', 'sex' => 'male'] + $this->now());
            DB::table('family_members')->insert(['center_id' => $this->center, 'family_id' => $f, 'person_id' => $c, 'relation_id' => $child] + $this->now());
        }
        if ($maritalName !== null) {
            DB::table('person_marital_history')->insert(['center_id' => $this->center, 'person_id' => $p, 'marital_status_id' => DB::table('marital_statuses')->where('name_ar', 'like', $maritalName.'%')->value('id'), 'is_current' => true] + $this->now());
        }

        return $f;
    }

    private function visit(int $family, string $on = '2026-05-01'): int
    {
        return (int) DB::table('visits')->insertGetId(['center_id' => $this->center, 'family_id' => $family, 'visit_type_id' => DB::table('visit_types')->value('id'), 'state' => 'done', 'visited_on' => $on] + $this->now());
    }

    private function verdict(int $family): array
    {
        return app(EligibilityEvaluator::class)->evaluate($this->ev ??= $this->account('ev', 'administrator', $this->center), $this->center, [$family])[$family];
    }

    private function age(int $years): string
    {
        return now()->subYears($years)->subMonth()->toDateString();
    }

    public function test_the_seeder_gives_the_four_2026_criteria_once(): void
    {
        $this->assertSame(4, DB::table('eligibility_criteria')->where('year', 2026)->count());
        $this->seed(EligibilityCriteriaSeeder::class);
        $this->assertSame(4, DB::table('eligibility_criteria')->count());
    }

    public function test_an_elderly_head_matches_and_a_younger_one_does_not(): void
    {
        $old = $this->family('A1', $this->age(80), 'male', 2);
        $young = $this->family('A2', $this->age(60), 'male', 2);
        $this->assertTrue($this->verdict($old)['eligible']);
        $this->assertStringContainsString('75', $this->verdict($old)['criterion']);
        $this->assertFalse($this->verdict($young)['eligible']);
    }

    public function test_a_single_woman_by_marital_status(): void
    {
        $widow = $this->family('B1', $this->age(50), 'female', 2, 'أرمل');
        $married = $this->family('B2', $this->age(50), 'female', 2, 'متزوج');
        $man = $this->family('B3', $this->age(50), 'male', 2, 'أرمل');
        $this->assertTrue($this->verdict($widow)['eligible']);
        $this->assertFalse($this->verdict($married)['eligible']);
        $this->assertFalse($this->verdict($man)['eligible']);
    }

    public function test_a_criterion_is_in_force_only_inside_its_period(): void
    {
        $evaluator = app(EligibilityEvaluator::class);
        $this->assertNotNull($evaluator->currentYear());
        DB::table('eligibility_criteria')->update(['valid_from' => now()->subYears(2)->toDateString(), 'valid_to' => now()->subYear()->toDateString()]);
        $this->assertNull($evaluator->currentYear());
        $this->assertCount(0, $evaluator->criteria());
        DB::table('eligibility_criteria')->update(['valid_from' => now()->subDay()->toDateString(), 'valid_to' => now()->addMonth()->toDateString()]);
        $this->assertCount(4, $evaluator->criteria());
    }

    public function test_a_year_of_criteria_is_copied_once_with_its_edits(): void
    {
        DB::table('eligibility_criteria')->where('sort_order', 1)->update(['name_ar' => 'اسم معدل', 'is_active' => false]);
        $shape = fn (int $year) => DB::table('eligibility_criteria')->where('year', $year)->orderBy('id')->get()->map(fn ($c) => [
            $c->program_id, $c->name_ar, $c->name_en, $c->sort_order, $c->is_active,
            DB::table('eligibility_conditions')->where('criterion_id', $c->id)->orderBy('id')->get(['field', 'operator', 'value', 'is_exclusion', 'note'])->map(fn ($k) => (array) $k)->all(),
        ])->all();
        $before = $shape(2026);

        $this->artisan('criteria:copy-year', ['from' => 2026, 'to' => 2027])->expectsOutput('Criteria copied: 4')->assertSuccessful();
        $this->artisan('criteria:copy-year', ['from' => 2026, 'to' => 2027])->expectsOutput('Criteria copied: 0')->assertSuccessful();

        $this->assertCount(4, $before);
        $this->assertSame($before, $shape(2026));
        $this->assertSame($before, $shape(2027));
        $this->travelTo('2026-12-31');
        $this->assertSame(2026, app(EligibilityEvaluator::class)->currentYear());
        $this->travelTo('2027-01-01');
        $this->assertSame(2027, app(EligibilityEvaluator::class)->currentYear());
        $this->assertCount(3, app(EligibilityEvaluator::class)->criteria());
    }

    public function test_a_lone_elder_between_68_and_74(): void
    {
        $this->assertTrue($this->verdict($this->family('C1', $this->age(70)))['eligible']);
        $this->assertFalse($this->verdict($this->family('C2', $this->age(70), 'male', 1))['eligible']);
        $this->assertFalse($this->verdict($this->family('C3', $this->age(66)))['eligible']);
    }

    public function test_exclusions_a_second_property_a_small_project_and_solar(): void
    {
        $f = $this->family('D1', $this->age(80));
        $v = $this->visit($f);
        $this->assertTrue($this->verdict($f)['eligible']);

        DB::table('visit_assets')->insert(['center_id' => $this->center, 'visit_id' => $v, 'family_id' => $f, 'ownership_status' => 'undamaged'] + $this->now());
        $this->assertTrue($this->verdict($f)['eligible'], 'one property is allowed');
        DB::table('visit_assets')->insert(['center_id' => $this->center, 'visit_id' => $v, 'family_id' => $f, 'ownership_status' => 'sold'] + $this->now());
        $this->assertTrue($this->verdict($f)['eligible'], 'a sold property is not a property');
        DB::table('visit_assets')->insert(['center_id' => $this->center, 'visit_id' => $v, 'family_id' => $f, 'ownership_status' => 'main_income'] + $this->now());
        $this->assertFalse($this->verdict($f)['eligible'], 'a second property excludes');
        DB::table('visit_assets')->where('visit_id', $v)->delete();

        DB::table('visit_households')->insert(['center_id' => $this->center, 'visit_id' => $v, 'has_solar' => true] + $this->now());
        $this->assertFalse($this->verdict($f)['eligible'], 'solar without a church or charity aid excludes');
        DB::table('visit_aids')->insert(['center_id' => $this->center, 'visit_id' => $v, 'context' => 'energy', 'aid_type_id' => DB::table('aid_types')->insertGetId(['name_ar' => 'طاقة', 'sort_order' => 1, 'is_active' => true] + $this->now()), 'is_received' => true] + $this->now());
        $this->assertTrue($this->verdict($f)['eligible'], 'solar given as an aid is allowed');

        $person = (int) DB::table('family_members')->where('family_id', $f)->value('person_id');
        DB::table('person_microproject_records')->insert(['center_id' => $this->center, 'person_id' => $person, 'visit_id' => $v] + $this->now());
        $this->assertFalse($this->verdict($f)['eligible'], 'a small project excludes');
    }

    public function test_the_latest_done_visit_decides(): void
    {
        $f = $this->family('E1', $this->age(80));
        $old = $this->visit($f, '2025-01-01');
        DB::table('visit_households')->insert(['center_id' => $this->center, 'visit_id' => $old, 'has_solar' => true] + $this->now());
        $this->assertFalse($this->verdict($f)['eligible']);
        $this->visit($f, '2026-06-01');
        $this->assertTrue($this->verdict($f)['eligible'], 'the newer visit has no solar');
    }

    public function test_serious_illness_matches_unless_there_is_a_small_project(): void
    {
        $f = $this->family('F1', $this->age(40), 'male', 2);
        $v = $this->visit($f);
        $person = (int) DB::table('family_members')->where('family_id', $f)->value('person_id');
        $disease = (int) DB::table('diseases')->insertGetId(['name_ar' => 'فشل كلوي', 'name_en' => 'Kidney failure', 'is_fatal' => false, 'is_disability' => false, 'severity_scale' => 'none', 'is_active' => true] + $this->now());
        $row = ['center_id' => $this->center, 'person_id' => $person, 'visit_id' => $v, 'disease_id' => $disease] + $this->now();
        $id = DB::table('person_visit_diseases')->insertGetId($row);
        $this->assertTrue($this->verdict($f)['eligible']);
        $this->assertTrue($this->verdict($f)['facts']['has_kidney_failure']);
        DB::table('person_visit_diseases')->where('id', $id)->update(['is_recovered' => true]);
        $this->assertFalse($this->verdict($f)['eligible'], 'a recovered illness does not count');
    }

    public function test_conditions_compare_by_operator(): void
    {
        $c = fn ($op, $v) => (object) ['field' => 'head_age', 'operator' => $op, 'value' => $v];
        $facts = ['head_age' => 70, 'head_marital' => 3, 'has_small_project' => false];
        $this->assertTrue(EligibilityEvaluator::holds($c('between', [68, 74]), $facts));
        $this->assertFalse(EligibilityEvaluator::holds($c('gte', 75), $facts));
        $this->assertTrue(EligibilityEvaluator::holds((object) ['field' => 'head_marital', 'operator' => 'in', 'value' => ['2', '3']], $facts));
        $this->assertTrue(EligibilityEvaluator::holds((object) ['field' => 'head_marital', 'operator' => 'not_in', 'value' => ['1']], $facts));
        $this->assertTrue(EligibilityEvaluator::holds((object) ['field' => 'has_small_project', 'operator' => 'is_false', 'value' => null], $facts));
        $this->assertFalse(EligibilityEvaluator::holds($c('gte', 1), ['head_age' => null]), 'an unknown fact never holds');
    }

    public function test_a_criterion_without_normal_conditions_matches_nobody(): void
    {
        $criterion = (object) ['conditions' => collect([(object) ['field' => 'has_small_project', 'operator' => 'is_true', 'value' => null, 'is_exclusion' => true]])];
        $this->assertFalse(EligibilityEvaluator::match($criterion, ['has_small_project' => false])['ok']);
    }

    public function test_evaluation_needs_the_family_capability_in_that_center(): void
    {
        $f = $this->family('G1', $this->age(80));
        $outsider = $this->account('out', 'administrator', $this->secondCenter());
        $this->expectException(HttpException::class);
        app(EligibilityEvaluator::class)->evaluate($outsider, $this->center, [$f]);
    }

    public function test_eligible_ids_list_the_matching_families(): void
    {
        $in = $this->family('H1', $this->age(80));
        $this->family('H2', $this->age(40));
        $this->assertSame([$in], app(EligibilityEvaluator::class)->eligibleIds($this->account('ids', 'viewer', $this->center), [$this->center]));
    }

    public function test_the_editor_saves_validates_and_audits(): void
    {
        $admin = $this->account('editor', 'administrator', $this->center);
        $editor = app(CriteriaEditor::class);
        $id = $editor->save($admin, null, ['name_ar' => 'معيار', 'valid_from' => '2027-01-01', 'valid_to' => '2027-12-31', 'is_active' => true], [
            ['field' => 'head_age', 'operator' => 'between', 'value' => ['60', '70']],
            ['field' => 'has_small_project', 'operator' => 'is_true', 'value' => 'ignored', 'is_exclusion' => true, 'note' => 'ملاحظة'],
        ]);
        $conditions = DB::table('eligibility_conditions')->where('criterion_id', $id)->orderBy('id')->get();
        $this->assertSame([60, 70], json_decode($conditions[0]->value, true));
        $this->assertNull($conditions[1]->value);
        $this->assertTrue((bool) $conditions[1]->is_exclusion);
        $this->assertTrue(DB::table('account_audit_events')->where('event_type', 'criteria.created')->where('subject_id', $id)->exists());

        $editor->save($admin, $id, ['name_ar' => 'معيار معدل', 'valid_from' => '2027-01-01', 'valid_to' => '2027-12-31'], [['field' => 'head_age', 'operator' => 'gte', 'value' => 80]]);
        $this->assertSame(1, DB::table('eligibility_conditions')->where('criterion_id', $id)->count(), 'the conditions are replaced');
        $editor->delete($admin, $id);
        $this->assertFalse(DB::table('eligibility_criteria')->where('id', $id)->exists());
        $this->assertSame(0, DB::table('eligibility_conditions')->where('criterion_id', $id)->count());
    }

    #[DataProvider('badConditions')]
    public function test_the_editor_rejects_values_that_do_not_fit(array $condition): void
    {
        $this->expectException(ValidationException::class);
        app(CriteriaEditor::class)->save($this->account('bad', 'administrator', $this->center), null, ['name_ar' => 'س', 'valid_from' => '2027-01-01', 'valid_to' => '2027-12-31'], [$condition]);
    }

    public static function badConditions(): array
    {
        return [
            'unknown field' => [['field' => 'salary', 'operator' => 'gte', 'value' => 1]],
            'operator of another type' => [['field' => 'head_age', 'operator' => 'is_true']],
            'text for a number' => [['field' => 'head_age', 'operator' => 'gte', 'value' => 'abc']],
            'reversed range' => [['field' => 'head_age', 'operator' => 'between', 'value' => [70, 60]]],
            'option not in the list' => [['field' => 'head_sex', 'operator' => 'eq', 'value' => 'other']],
            'empty list' => [['field' => 'head_marital', 'operator' => 'in', 'value' => []]],
            'only an exclusion' => [['field' => 'has_small_project', 'operator' => 'is_true', 'is_exclusion' => true]],
        ];
    }

    public function test_only_criteria_managers_may_use_the_editor(): void
    {
        $viewer = $this->account('viewer', 'viewer', $this->center);
        $this->actingAs($viewer)->get('/ar/criteria')->assertForbidden();
        $this->expectException(HttpException::class);
        app(CriteriaEditor::class)->save($viewer, null, ['name_ar' => 'س', 'valid_from' => '2027-01-01', 'valid_to' => '2027-12-31'], [['field' => 'head_age', 'operator' => 'gte', 'value' => 1]]);
    }

    public function test_the_screen_shows_the_criteria_in_use_and_links_to_their_families(): void
    {
        $this->family('IN001', $this->age(80));
        $this->family('OUT01', $this->age(30));
        $admin = $this->account('boss', 'administrator', $this->center);
        $elderly = DB::table('eligibility_criteria')->where('sort_order', 1)->value('id');
        Livewire::actingAs($admin)->test(Index::class)->assertSet('matches', null)->assertSee(__('eligibility.counting'))->assertSeeHtml('wire:init="countFamilies"')
            ->call('countFamilies')->assertSet('matches', [$elderly => 1])->assertDontSee(__('eligibility.counting'))
            ->call('toggle', $elderly)->assertSet('matches', null)->call('countFamilies')->assertSet('matches', [])
            ->call('toggle', $elderly)->call('countFamilies')->assertSet('matches', [$elderly => 1])
            ->assertSee(__('eligibility.current', ['year' => 2026]))->assertSee(__('eligibility.show_families'));
        Livewire::actingAs($admin)->test(Families::class)->set('filters.eligibility', 'c'.$elderly)->assertSee('IN001')->assertDontSee('OUT01');
    }

    public function test_an_age_is_counted_by_the_year_of_birth_so_nobody_comes_of_age_in_the_middle_of_a_year(): void
    {
        $f = $this->family('AGE01', '2000-02-29');
        $age = fn (string $day) => app(EligibilityFacts::class)->forFamilies($this->center, [$f], Carbon::parse($day.' 23:00'))[$f]['head_age'];
        $this->assertSame([26, 26, 26, 27, 27], [$age('2026-01-01'), $age('2026-02-28'), $age('2026-12-31'), $age('2027-01-01'), $age('2027-12-31')]);
    }

    public function test_the_screen_creates_a_criterion_and_explains_a_family(): void
    {
        $admin = $this->account('screen', 'administrator', $this->center);
        $f = $this->family('Z9', $this->age(80));
        $this->actingAs($admin)->get('/ar/criteria')->assertOk()->assertSee('معايير الأهلية');

        Livewire::actingAs($admin)->test(Index::class)
            ->call('create')
            ->set('form.name_ar', 'من الشاشة')->set('form.valid_from', '2025-01-01')->set('form.valid_to', '2025-12-31')
            ->set('conditions.0.field', 'head_age')->set('conditions.0.operator', 'between')
            ->set('conditions.0.value.0', '10')->set('conditions.0.value.1', '20')
            ->call('save')->assertHasNoErrors()->assertSee('من الشاشة');
        $this->assertTrue(DB::table('eligibility_criteria')->where('name_ar', 'من الشاشة')->exists());

        Livewire::actingAs($admin)->test(Index::class)
            ->set('checkCode', 'Z9')->call('runCheck')->assertSee('داخل المعايير');
        Livewire::actingAs($admin)->test(Index::class)->set('checkCode', 'nope')->call('runCheck')->assertHasErrors('checkCode');
        $this->assertSame(['head_age', 'head_sex', 'head_marital'], array_slice(EligibilityFields::keys(), 0, 3));
    }

    public function test_the_criteria_filter_reads_only_the_families_the_other_filters_left_and_keeps_the_answer(): void
    {
        $area = fn (string $name) => (int) DB::table('areas')->insertGetId(['center_id' => $this->center, 'name_ar' => $name] + $this->now());
        [$here, $there] = [$area('ميدان'), $area('السليمانية')];
        foreach (['NEAR1' => [80, $here], 'NEAR2' => [30, $here], 'FAR01' => [80, $there]] as $code => [$age, $where]) {
            DB::table('families')->where('id', $this->family($code, $this->age($age)))->update(['area_id' => $where]);
        }
        $admin = $this->account('boss', 'administrator', $this->center);
        $read = 0;
        DB::listen(function ($q) use (&$read) {
            $read += str_contains($q->sql, 'from `family_members` as `fm` inner join `people` as `p`') && str_contains($q->sql, 'relations') ? count($q->bindings) : 0;
        });
        // The criteria filter is named first and still runs last.
        $list = Livewire::actingAs($admin)->test(Families::class)->set('filters', ['eligibility' => 'inside', 'area' => (string) $here])
            ->assertSee('NEAR1')->assertDontSee('NEAR2')->assertDontSee('FAR01');
        $first = $read;
        $this->assertGreaterThan(0, $first);
        $list->call('sortBy', 'code')->assertSee('NEAR1');
        $this->assertSame($first, $read, 'sorting reads no family again');
        $list->set('filters', ['eligibility' => 'outside', 'area' => (string) $here])->assertSee('NEAR2')->assertDontSee('NEAR1')->assertDontSee('FAR01');
        $list->set('filters', ['eligibility' => 'inside'])->assertSee('NEAR1')->assertSee('FAR01')->assertDontSee('NEAR2');
        $list->set('filters', ['eligibility' => ['inside', 'outside']])->assertSee('NEAR1')->assertSee('NEAR2')->assertSee('FAR01');
    }
}
