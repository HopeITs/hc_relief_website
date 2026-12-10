<?php

namespace Tests\Feature;

use App\Livewire\Reports\Statistics\Index;
use App\Models\Account;
use App\Services\Reports\Statistics\StatisticsReports;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/** T29: the rules of the corrected statistics. */
class StatisticsTest extends TestCase
{
    use RefreshDatabase;

    private int $center;

    private Account $admin;

    private int $program;

    /** @var array<string, int> ids of the list rows used below */
    private array $ids = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->center = $this->seedBase();
        $this->admin = $this->account('stats', 'administrator', $this->center);
        $this->program = (int) DB::table('programs')->where('code', 'F2F')->value('id');
        $partner = $this->add('partners', ['center_id' => $this->center, 'name_ar' => 'جهة', 'partner_group_id' => DB::table('partner_groups')->value('id'), 'is_active' => true]);
        $this->ids['link'] = $this->add('partner_programs', ['center_id' => $this->center, 'partner_id' => $partner, 'program_id' => $this->program, 'is_active' => true]);
        $this->ids['source'] = $this->add('aid_sources', ['name_ar' => 'جمعية']);
        foreach (['generator' => 4, 'food' => 11, 'boxes' => 21, 'medicine' => 1] as $name => $desktop) {
            $this->ids[$name] = $this->mapped('aid', $desktop, 'aid_types', $this->add('aid_types', ['name_ar' => $name]));
        }
        foreach (['worker' => 1, 'owner' => 2] as $name => $desktop) {
            $this->ids[$name] = $this->mapped('workposition', $desktop, 'work_positions', $this->add('work_positions', ['name_ar' => $name]));
        }
        $this->ids['ill'] = $this->add('diseases', ['name_ar' => 'مرض', 'severity_scale' => 'none', 'is_fatal' => true, 'is_disability' => false]);
    }

    private function add(string $table, array $data): int
    {
        return (int) DB::table($table)->insertGetId($data + ['created_at' => now(), 'updated_at' => now()]);
    }

    private function mapped(string $list, int $desktop, string $table, int $id): int
    {
        $this->add('lookup_legacy_map', ['center_id' => $this->center, 'lookup_table' => $list, 'legacy_id' => $desktop, 'target_table' => $table, 'target_value' => $id]);

        return $id;
    }

    private function family(string $code): int
    {
        return $this->add('families', ['center_id' => $this->center, 'code' => $code]);
    }

    private function person(int $family, string $sex = 'male', ?string $left = null): int
    {
        $p = $this->add('people', ['center_id' => $this->center, 'first_name' => 'ف', 'sex' => $sex, 'birth_date' => now()->subYears(30)->toDateString()]);
        $this->add('family_members', ['center_id' => $this->center, 'family_id' => $family, 'person_id' => $p, 'left_on' => $left]);

        return $p;
    }

    private function visit(int $family, string $date, array $household = []): int
    {
        $v = $this->add('visits', ['center_id' => $this->center, 'family_id' => $family, 'visit_type_id' => DB::table('visit_types')->value('id'), 'state' => 'done', 'visited_on' => $date, 'name' => 'R '.$date]);
        $household === [] || $this->add('visit_households', ['center_id' => $this->center, 'visit_id' => $v] + $household);

        return $v;
    }

    private function aid(int $visit, string $type, array $data, string $context = 'household'): void
    {
        $this->add('visit_aids', ['center_id' => $this->center, 'visit_id' => $visit, 'context' => $context, 'aid_type_id' => $this->ids[$type]] + $data);
    }

    private function table(string $group, string $key, array $filters = []): array
    {
        $rows = app(StatisticsReports::class)->group($this->admin, $this->center, $group, $filters)[$key]['rows'];

        return array_column(array_map(fn ($r) => [$r[0], count($r) === 2 ? $r[1] : array_slice($r, 1)], $rows), 1, 0);
    }

    public function test_the_desktop_catalogue_has_28_statistics(): void
    {
        $this->assertSame(28, array_sum(array_map('count', StatisticsReports::GROUPS)));
        foreach (array_keys(StatisticsReports::GROUPS) as $group) {
            $this->assertCount(count(StatisticsReports::GROUPS[$group]), app(StatisticsReports::class)->group($this->admin, $this->center, $group));
        }
    }

    public function test_a_family_counts_once_from_its_latest_answer_and_retired_questions_keep_theirs(): void
    {
        $f = $this->family('A1');
        $old = $this->visit($f, '2020-01-01', ['has_solar' => false]);
        $this->aid($old, 'food', ['aid_source_id' => $this->ids['source']]); // retired question: no yes/no, only a source
        $this->visit($f, '2024-01-01', ['has_solar' => true]);

        $this->assertSame([__('statistics.yes') => 1, __('statistics.no') => 0], $this->table('energy', 'solar'));
        // the chosen visit round answers instead of the latest visit
        $this->assertSame([__('statistics.yes') => 0, __('statistics.no') => 1], $this->table('energy', 'solar', ['round' => 'R 2020-01-01']));
        $this->assertSame(1, $this->table('aid', 'aid_types')['food']);
        $this->assertSame(['جمعية' => 1], $this->table('aid', 'aid_sources'));
    }

    public function test_aided_families_and_the_program_filter(): void
    {
        $aided = $this->family('A1');
        $this->person($aided);
        $this->person($aided, 'female');
        $this->person($aided, 'female', '2020-01-01'); // left the family
        $this->aid($this->visit($aided, '2024-01-01'), 'generator', ['is_received' => true], 'energy');
        $refused = $this->family('A2');
        $this->person($refused);
        $this->aid($this->visit($refused, '2024-01-01'), 'generator', ['is_received' => false, 'aid_source_id' => $this->ids['source']], 'energy');
        $this->add('family_enrollments', ['center_id' => $this->center, 'family_id' => $aided, 'partner_program_id' => $this->ids['link'], 'is_active' => true]);

        $this->assertSame(['2' => 1], $this->table('aid', 'aid_members'));
        $this->assertSame([__('statistics.yes') => 1, __('statistics.no') => 1], $this->table('energy', 'generator_aid'));
        $this->assertSame([__('statistics.yes') => 1, __('statistics.no') => 0], $this->table('energy', 'generator_aid', ['program' => (string) $this->program, 'state' => 'active']));
        $this->assertSame(30.0, $this->table('aid', 'aid_age')[__('statistics.average_age_aided')]);
        $this->assertSame(3, $this->table('family', 'summary')[__('statistics.total_members')]);
    }

    public function test_work_health_and_project_figures_follow_the_latest_records(): void
    {
        $f = $this->family('A1');
        $p = $this->person($f, 'female');
        $old = $this->visit($f, '2020-01-01');
        $new = $this->visit($f, '2024-01-01');
        $this->add('person_visit_records', ['center_id' => $this->center, 'visit_id' => $old, 'person_id' => $p, 'has_work' => false, 'has_disease' => false]);
        $this->add('person_visit_records', ['center_id' => $this->center, 'visit_id' => $new, 'person_id' => $p, 'has_work' => true, 'has_disease' => true, 'has_microproject' => true]);
        $this->add('person_work_records', ['center_id' => $this->center, 'person_id' => $p, 'visit_id' => $old, 'work_position_id' => $this->ids['worker']]);
        $this->add('person_work_records', ['center_id' => $this->center, 'person_id' => $p, 'visit_id' => $new, 'work_position_id' => $this->ids['owner']]);
        $this->add('person_visit_diseases', ['center_id' => $this->center, 'person_id' => $p, 'visit_id' => $new, 'disease_id' => $this->ids['ill']]);
        $this->add('visit_aids', ['center_id' => $this->center, 'visit_id' => $new, 'person_id' => $p, 'context' => 'person', 'aid_type_id' => $this->ids['boxes'], 'aid_source_id' => $this->ids['source']]);
        $project = $this->add('person_microproject_records', ['center_id' => $this->center, 'person_id' => $p, 'visit_id' => $new]);
        $this->add('visit_aids', ['center_id' => $this->center, 'visit_id' => $new, 'microproject_record_id' => $project, 'context' => 'microproject', 'aid_type_id' => $this->ids['food'], 'aid_source_id' => $this->ids['source']]);

        $this->assertSame([0, 1], $this->table('work', 'working')[__('statistics.working_yes')]);
        $this->assertSame(1, $this->table('work', 'position')[__('statistics.owner')]);
        $this->assertSame(0, $this->table('work', 'position')[__('statistics.worker')]);
        $this->assertSame(['جمعية' => 1], $this->table('work', 'project_sources'));
        $this->assertSame([__('statistics.fatal') => 1, __('statistics.disability') => 0], $this->table('health', 'disease_kind'));
        $this->assertSame([__('statistics.medicine_boxes') => 1, __('statistics.medicine_money') => 0], $this->table('health', 'medicine_aid'));
        $this->assertSame(0, $this->table('work', 'position', ['sex' => 'male'])[__('statistics.owner')]);
    }

    public function test_screen_export_and_permissions(): void
    {
        $this->person($this->family('A1'));
        $this->actingAs($this->admin);
        Livewire::test(Index::class)->assertSee(__('statistics.tables.summary'))
            ->set('group', 'people')->assertSee(__('statistics.tables.age_gender'))
            ->set('filters.sex', 'robot')->assertSet('filters', [])
            ->call('export', 'csv')->assertFileDownloaded();
        $this->assertTrue(DB::table('account_audit_events')->where('event_type', 'exports.operations')->where('outcome', 'succeeded')->exists());
        $this->get(route('reports.statistics', ['locale' => 'ar']))->assertOk();

        $this->expectException(HttpException::class);
        app(StatisticsReports::class)->group($this->admin, $this->secondCenter(), 'family');
    }
}
