<?php

namespace Tests\Feature;

use App\Livewire\Reports\Operations\Index;
use App\Models\Account;
use App\Services\Reports\Operations\OperationsReports;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class OperationsReportsTest extends TestCase
{
    use RefreshDatabase;

    private int $center;

    private Account $admin;

    private int $program;

    private int $link;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-15 10:00:00'); // the criteria and the dates below are of 2026
        $this->center = $this->seedBase();
        $this->admin = $this->account('ops', 'administrator', $this->center);
        $this->program = (int) DB::table('programs')->where('code', 'CP')->value('id');
        $partner = (int) DB::table('partners')->insertGetId(['center_id' => $this->center, 'name_ar' => 'كنيسة س', 'partner_group_id' => DB::table('partner_groups')->value('id'), 'is_active' => true] + $this->now());
        $this->link = (int) DB::table('partner_programs')->insertGetId(['center_id' => $this->center, 'partner_id' => $partner, 'program_id' => $this->program, 'is_active' => true] + $this->now());
        foreach ([[0, 17, 'قاصر'], [18, 64, 'بالغ'], [65, 120, 'مسن']] as $i => [$min, $max, $name]) {
            DB::table('age_ranges')->insert(['name_ar' => $name, 'min_age' => $min, 'max_age' => $max, 'sort_order' => $i + 1, 'is_active' => true] + $this->now());
        }
    }

    private function now(): array
    {
        return ['created_at' => now(), 'updated_at' => now()];
    }

    /** @param list<array{int, string}> $members age and sex of each member; returns the family id */
    private function family(string $code, array $members, bool $enrolled = false): int
    {
        $f = (int) DB::table('families')->insertGetId(['center_id' => $this->center, 'code' => $code, 'created_by' => $this->admin->id] + $this->now());
        foreach ($members as $i => [$age, $sex]) {
            $p = (int) DB::table('people')->insertGetId(['center_id' => $this->center, 'first_name' => 'ف'.$code.$i, 'birth_date' => now()->subYears($age)->toDateString(), 'sex' => $sex, 'created_by' => $this->admin->id] + $this->now());
            DB::table('family_members')->insert(['center_id' => $this->center, 'family_id' => $f, 'person_id' => $p, 'is_receiver' => $i === 0] + $this->now());
        }
        $enrolled && DB::table('family_enrollments')->insert(['center_id' => $this->center, 'family_id' => $f, 'partner_program_id' => $this->link, 'is_active' => true] + $this->now());

        return $f;
    }

    private function distribution(string $name, string $date, array $families, bool $approved = true): int
    {
        $d = (int) DB::table('distributions')->insertGetId(['center_id' => $this->center, 'name' => $name, 'kind' => 'cash', 'distributed_on' => $date, 'program_id' => $this->program] + $this->now());
        $dp = (int) DB::table('distribution_partners')->insertGetId(['center_id' => $this->center, 'distribution_id' => $d, 'partner_program_id' => $this->link, 'list_approved' => $approved] + $this->now());
        foreach ($families as $f) {
            DB::table('payout_list_items')->insert(['center_id' => $this->center, 'distribution_partner_id' => $dp, 'family_id' => $f, 'members_count' => 2, 'amount' => '10.00', 'is_received' => true, 'received_at' => now(), 'received_by' => $this->admin->id] + $this->now());
        }

        return $d;
    }

    private function service(): OperationsReports
    {
        return app(OperationsReports::class);
    }

    public function test_age_gender_buckets_active_members_and_adds_up(): void
    {
        $this->family('A1', [[40, 'male'], [10, 'female'], [70, 'female']], enrolled: true);
        $b = $this->family('A2', [[30, 'male']]);
        $left = (int) DB::table('people')->insertGetId(['center_id' => $this->center, 'first_name' => 'غادر', 'birth_date' => now()->subYears(5)->toDateString(), 'sex' => 'male'] + $this->now());
        DB::table('family_members')->insert(['center_id' => $this->center, 'family_id' => $b, 'person_id' => $left, 'left_on' => '2025-01-01'] + $this->now());
        $inactive = DB::table('person_statuses')->where('is_active_member', false)->value('id');
        $dead = (int) DB::table('people')->insertGetId(['center_id' => $this->center, 'first_name' => 'متوفى', 'birth_date' => now()->subYears(50)->toDateString(), 'sex' => 'male'] + $this->now());
        DB::table('family_members')->insert(['center_id' => $this->center, 'family_id' => $b, 'person_id' => $dead] + $this->now());
        DB::table('person_status_history')->insert(['center_id' => $this->center, 'family_id' => $b, 'person_id' => $dead, 'person_status_id' => $inactive, 'is_current' => true] + $this->now());
        $noBirth = (int) DB::table('people')->insertGetId(['center_id' => $this->center, 'first_name' => 'مجهول', 'sex' => null] + $this->now());
        DB::table('family_members')->insert(['center_id' => $this->center, 'family_id' => $b, 'person_id' => $noBirth] + $this->now());

        $all = $this->service()->ageGender($this->admin, $this->center);
        $this->assertSame(['male' => 2, 'female' => 2, 'unspecified' => 1, 'total' => 5], $all['totals']);
        $this->assertSame(2, $all['families']);
        $byLabel = collect($all['rows'])->keyBy('label');
        $this->assertSame(1, $byLabel['قاصر']['female']);
        $this->assertSame(2, $byLabel['بالغ']['male']);
        $this->assertSame(1, $byLabel['مسن']['female']);
        $this->assertSame(1, $byLabel['بلا تاريخ ميلاد']['unspecified']);
        $this->assertSame($all['totals']['total'], array_sum(array_column($all['rows'], 'total')));

        $active = $this->service()->ageGender($this->admin, $this->center, ['scope' => 'active']);
        $this->assertSame(3, $active['totals']['total']);
        $this->assertSame(1, $active['families']);
    }

    public function test_distribution_age_gender_covers_only_that_distributions_families(): void
    {
        $a = $this->family('D1', [[40, 'male'], [8, 'female']]);
        $this->family('D2', [[50, 'male']]);
        $d = $this->distribution('آذار', '2026-03-01', [$a]);
        $r = $this->service()->ageGender($this->admin, $this->center, ['distribution' => $d]);
        $this->assertSame(2, $r['totals']['total']);
        $this->assertSame(1, $r['families']);
        $partner = DB::table('partner_programs')->where('id', $this->link)->value('partner_id');
        $this->assertSame(2, $this->service()->ageGender($this->admin, $this->center, ['distribution' => $d, 'partner' => $partner])['totals']['total']);
        $this->assertSame(0, $this->service()->ageGender($this->admin, $this->center, ['distribution' => $d, 'partner' => 999999])['totals']['total']);
    }

    public function test_compare_finds_new_dropped_and_kept_against_the_previous_distribution(): void
    {
        [$a, $b, $c] = [$this->family('C1', [[40, 'male']]), $this->family('C2', [[40, 'male']]), $this->family('C3', [[40, 'male']])];
        $this->distribution('نيسان', '2026-04-01', [$a, $b]);
        $this->distribution('شباط', '2026-02-01', [$a, $c]);
        $may = $this->distribution('أيار', '2026-05-01', [$b, $c]);

        $r = $this->service()->compare($this->admin, $this->center, $may);
        $this->assertSame('نيسان', $r['previous']->name, 'the previous one is the latest dated before');
        $this->assertSame(['C3'], $r['new']->pluck('code')->all());
        $this->assertSame(['C1'], $r['dropped']->pluck('code')->all());
        $this->assertSame(1, $r['kept']);
        $this->assertNotSame('', $r['new'][0]['receiver']);

        $first = $this->service()->compare($this->admin, $this->center, (int) DB::table('distributions')->where('name', 'شباط')->value('id'));
        $this->assertNull($first['previous']);
        $this->assertSame(2, $first['new']->count());
    }

    public function test_received_families_are_grouped_with_counts_and_dates_in_the_period(): void
    {
        [$a, $b] = [$this->family('R1', [[40, 'male']]), $this->family('R2', [[40, 'male']])];
        $this->distribution('نيسان', '2026-04-01', [$a, $b]);
        $this->distribution('أيار', '2026-05-01', [$a]);
        DB::table('payout_list_items')->update(['received_at' => null]);
        DB::table('payout_list_items')->where('family_id', $b)->update(['is_received' => false]);

        $all = $this->service()->receivedFamilies($this->admin, $this->center, '2026-01-01', '2026-12-31');
        $this->assertSame(['R1'], $all->pluck('code')->all());
        $this->assertSame(2, (int) $all[0]->times);
        $this->assertSame('2026-04-01, 2026-05-01', $all[0]->dates);
        $this->assertNotSame('', $all[0]->receiver);
        $this->assertSame(1, (int) $this->service()->receivedFamilies($this->admin, $this->center, '2026-04-15', '2026-12-31')[0]->times);
        $this->assertCount(0, $this->service()->receivedFamilies($this->admin, $this->center, '2027-01-01', '2027-12-31'));
    }

    public function test_schedule_matrix_has_the_first_slot_of_each_partner_and_distribution(): void
    {
        $d1 = $this->distribution('كانون', '2026-01-10', []);
        $d2 = $this->distribution('شباط', '2026-02-10', []);
        $this->distribution('سنة أخرى', '2025-02-10', []);
        $dp = (int) DB::table('distribution_partners')->where('distribution_id', $d1)->value('id');
        DB::table('distribution_slots')->insert(['center_id' => $this->center, 'distribution_partner_id' => $dp, 'slot_date' => '2026-01-12', 'slot_time' => '10:00'] + $this->now());
        DB::table('distribution_slots')->insert(['center_id' => $this->center, 'distribution_partner_id' => $dp, 'slot_date' => '2026-01-20', 'slot_time' => '11:00'] + $this->now());

        $r = $this->service()->schedule($this->admin, $this->center, 2026);
        $this->assertSame([$d1 => 'كانون', $d2 => 'شباط'], $r['distributions']);
        $this->assertCount(1, $r['rows']);
        $this->assertSame('2026-01-12 10:00', $r['rows'][0]['cells'][$d1]);
        $this->assertNull($r['rows'][0]['cells'][$d2]);
        $this->assertSame([], $this->service()->schedule($this->admin, $this->center, 2024)['rows']);
    }

    public function test_indicators_reconcile_with_the_detail_reports(): void
    {
        $a = $this->family('I1', [[40, 'male'], [10, 'female'], [70, 'female']], enrolled: true);
        $b = $this->family('I2', [[30, 'male']]);
        DB::table('families')->where('id', $b)->update(['lives_with_other_family' => true]);
        DB::table('visits')->insert(['center_id' => $this->center, 'family_id' => $a, 'visit_type_id' => DB::table('visit_types')->value('id'), 'state' => 'done', 'visited_on' => '2026-02-02'] + $this->now());
        DB::table('visits')->insert(['center_id' => $this->center, 'family_id' => $b, 'visit_type_id' => DB::table('visit_types')->value('id'), 'state' => 'scheduled', 'scheduled_on' => '2026-02-03'] + $this->now());
        $this->distribution('آذار', '2026-03-01', [$a]);
        DB::table('complaints')->insert(['center_id' => $this->center, 'family_id' => $a, 'received_on' => '2026-03-05', 'description' => 'x', 'within_criteria' => 'yes', 'status' => 'closed'] + $this->now());
        DB::table('complaints')->insert(['center_id' => $this->center, 'family_id' => $b, 'received_on' => '2025-03-05', 'description' => 'y', 'within_criteria' => 'no', 'status' => 'new'] + $this->now());

        $i = $this->service()->indicators($this->admin, $this->center, 2026);
        $this->assertSame(2, $i['families']['families_total']);
        $this->assertSame(1, $i['families']['families_active']);
        $this->assertSame($i['families']['families_total'], $i['families']['families_active'] + $i['families']['families_inactive']);
        $this->assertSame(1, $i['families']['families_shared_housing']);
        $this->assertSame($i['families']['families_total'], $i['families']['families_visited'] + $i['families']['families_never_visited']);
        $this->assertSame($this->service()->ageGender($this->admin, $this->center)['totals']['total'], $i['people']['members_active']);
        $this->assertSame($i['people']['members_active'], $i['people']['members_male'] + $i['people']['members_female']);
        $this->assertSame(1, $i['people']['members_children']);
        $this->assertSame(1, $i['people']['members_elderly']);
        $this->assertSame(['visits_total' => 2, 'visits_done' => 1, 'visits_scheduled' => 1, 'visits_cancelled' => 0], $i['visits']);
        $this->assertSame(['distributions_total' => 1, 'lists_approved' => 1, 'families_received' => 1, 'cash_delivered' => '10.00'], $i['distributions']);
        $this->assertSame(['complaints_total' => 1, 'complaints_open' => 0, 'complaints_closed' => 1], $i['complaints']);
        $this->assertSame(2, $this->service()->indicators($this->admin, $this->center, null)['complaints']['complaints_total']);
        $count = array_sum(array_map('count', $i));
        $this->assertSame($count, count(array_merge(...array_values(OperationsReports::INDICATORS))));
    }

    public function test_productivity_counts_what_each_account_did_in_the_period(): void
    {
        $worker = $this->account('worker', 'data_entry', $this->center);
        $f = $this->family('P1', [[40, 'male']]);
        DB::table('families')->insert(['center_id' => $this->center, 'code' => 'P2', 'created_by' => $worker->id, 'created_at' => '2025-01-01 10:00:00', 'updated_at' => now()]);
        $cid = (int) DB::table('complaints')->insertGetId(['center_id' => $this->center, 'family_id' => $f, 'received_on' => '2026-03-05', 'description' => 'x', 'within_criteria' => 'yes', 'status' => 'closed', 'created_by' => $worker->id, 'resolved_by' => $this->admin->id, 'resolved_at' => now()] + $this->now());
        $this->assertGreaterThan(0, $cid);
        DB::table('distributions')->insert(['center_id' => $this->center, 'name' => 'x', 'kind' => 'cash'] + $this->now());
        $this->distribution('آذار', '2026-03-01', [$f]);

        $rows = $this->service()->productivity($this->admin, $this->center, now()->subDay()->toDateString(), now()->toDateString())->keyBy('account_id');
        $this->assertSame(1, $rows[$this->admin->id]->families);
        $this->assertSame(1, $rows[$this->admin->id]->people);
        $this->assertSame(1, $rows[$this->admin->id]->closed);
        $this->assertSame(1, $rows[$this->admin->id]->receipts);
        $this->assertSame(1, $rows[$worker->id]->complaints);
        $this->assertSame(0, $rows[$worker->id]->families, 'the 2025 family is outside the period');
        $this->assertSame($this->admin->id, $this->service()->productivity($this->admin, $this->center, now()->subDay()->toDateString(), now()->toDateString())->first()->account_id, 'busiest first');
    }

    public function test_permissions_center_isolation_and_the_productivity_restriction(): void
    {
        $viewer = $this->account('looker', 'viewer', $this->center);
        $this->assertSame(0, $this->service()->indicators($viewer, $this->center)['families']['families_total'], 'a viewer reads the indicators');
        foreach ([fn () => $this->service()->productivity($viewer, $this->center, '2026-01-01', '2026-02-01'), fn () => $this->service()->ageGender($this->account('out', 'administrator', $this->secondCenter()), $this->center)] as $call) {
            try {
                $call();
                $this->fail('Expected 403.');
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
        }
        $this->actingAs($viewer)->get('/ar/reports?report=productivity')->assertOk();
        Livewire::actingAs($viewer)->test(Index::class)->set('report', 'productivity')->assertSet('report', 'age_gender');
        $nobody = $this->account('nobody', null);
        $this->actingAs($nobody)->get('/ar/reports')->assertForbidden();
    }

    public function test_the_screen_shows_each_report_and_exports_it(): void
    {
        $a = $this->family('S1', [[40, 'male'], [10, 'female']], enrolled: true);
        $d = $this->distribution('آذار', '2026-03-01', [$a]);
        $c = Livewire::actingAs($this->admin)->test(Index::class)->assertSee('الأفراد حسب العمر والجنس')->assertSee('بالغ');
        $c->set('report', 'compare')->assertSee('اختر توزيعاً');
        $c->set('distribution', (string) $d)->assertSee('عائلات جديدة')->assertSee('S1');
        $c->set('report', 'indicators')->assertSee('كل العائلات')->set('report', 'schedule')->assertSee('كنيسة س')->set('report', 'productivity')->assertSee('Ops');

        foreach (OperationsReports::REPORTS as $report) {
            $response = $this->actingAs($this->admin)->get('/ar/reports/export/'.$report.'?center='.$this->center.'&format=csv&distribution='.$d.'&year=2026');
            $response->assertOk();
            $this->assertStringContainsString('text/csv', $response->headers->get('content-type'));
        }
        $csv = $this->actingAs($this->admin)->get('/ar/reports/export/age_gender?center='.$this->center.'&format=csv')->streamedContent();
        $this->assertStringContainsString('بالغ', $csv);
        $this->assertTrue(DB::table('account_audit_events')->where('event_type', 'exports.operations')->where('outcome', 'succeeded')->exists());

        $viewer = $this->account('v3', 'viewer', $this->center);
        $this->actingAs($viewer)->get('/ar/reports/export/age_gender?center='.$this->center)->assertForbidden();
        $this->assertTrue(DB::table('account_audit_events')->where('event_type', 'exports.operations')->where('outcome', 'denied')->exists());
        $this->actingAs($this->admin)->get('/ar/reports/export/nothing?center='.$this->center)->assertNotFound();
    }

    public function test_every_report_opens_again_from_a_cache_that_stores_text(): void
    {
        config(['cache.stores.array.serialize' => true]);
        Cache::forgetDriver('array');
        $this->distribution('CP 2026-05', '2026-05-01', [$this->family('R-1', [[40, 'male'], [9, 'female']], true)]);
        $pages = array_map(fn ($r) => '/ar/reports?report='.$r, OperationsReports::REPORTS);
        foreach ([...$pages, '/ar/reports/statistics', '/ar/reports/finance', '/ar/criteria'] as $url) {
            foreach ([1, 2] as $time) {
                $this->assertSame(200, $this->actingAs($this->admin)->get($url)->status(), $url.' opening '.$time);
            }
        }
    }
}
