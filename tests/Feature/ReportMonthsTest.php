<?php

namespace Tests\Feature;

use App\Livewire\Reports\Operations\Index;
use App\Models\Account;
use App\Services\Reports\Months\MonthChanges;
use App\Services\Reports\Months\ReportMoment;
use App\Services\Reports\Months\ReportMonths;
use App\Services\Reports\Operations\OperationsReports;
use App\Support\TableTools\TableQuery;
use App\Tables\AidHistoryTable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/** R25: the report as of a day, the kept months, why a number changed, and the day of an old receipt. */
class ReportMonthsTest extends TestCase
{
    use RefreshDatabase;

    private int $center;

    private Account $admin;

    private int $link;

    private int $here;

    private int $away;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-11-15 10:00:00');
        $this->center = $this->seedBase();
        $this->admin = $this->account('boss', 'administrator', $this->center);
        $partner = $this->add('partners', ['name_ar' => 'شريك', 'partner_group_id' => DB::table('partner_groups')->value('id'), 'is_active' => true]);
        $this->link = $this->add('partner_programs', ['partner_id' => $partner, 'program_id' => DB::table('programs')->value('id'), 'is_active' => true]);
        $this->here = (int) DB::table('person_statuses')->where('is_active_member', true)->value('id');
        $this->away = (int) DB::table('person_statuses')->where('is_active_member', false)->value('id');
        foreach ([[0, 17, 'قاصر'], [18, 64, 'بالغ'], [65, 120, 'مسن']] as $i => [$min, $max, $name]) {
            DB::table('age_ranges')->insert(['name_ar' => $name, 'min_age' => $min, 'max_age' => $max, 'sort_order' => $i + 1, 'is_active' => true]);
        }
    }

    private function add(string $table, array $row): int
    {
        return (int) DB::table($table)->insertGetId($row + ['center_id' => $this->center, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function family(string $code, bool $funded = true): int
    {
        $id = $this->add('families', ['code' => $code]);
        $funded && $this->add('family_enrollments', ['family_id' => $id, 'partner_program_id' => $this->link, 'is_active' => true, 'activated_on' => '2025-01-01']);

        return $id;
    }

    private function person(int $family, string $name, string $born, string $since = '2025-01-01', string $sex = 'male'): int
    {
        $id = $this->add('people', ['first_name' => $name, 'birth_date' => $born, 'sex' => $sex]);
        $this->add('family_members', ['family_id' => $family, 'person_id' => $id]);
        $this->setStatus($family, $id, $this->here, $since);

        return $id;
    }

    private function setStatus(int $family, int $person, int $status, string $on): void
    {
        DB::table('person_status_history')->where('person_id', $person)->update(['is_current' => false]);
        $this->add('person_status_history', ['family_id' => $family, 'person_id' => $person, 'person_status_id' => $status, 'recorded_on' => $on, 'is_current' => true]);
    }

    private function total(string $moment, array $filters = []): int
    {
        return app(OperationsReports::class)->ageGender($this->admin, $this->center, $filters + ['moment' => ReportMoment::parse($this->center, $moment)])['totals']['total'];
    }

    public function test_a_report_as_of_a_day_has_the_statuses_and_ages_of_that_day(): void
    {
        $f = $this->family('A1');
        $this->person($f, 'باق', '2008-06-01');
        $gone = $this->person($f, 'مسافر', '1980-01-01');
        $this->setStatus($f, $gone, $this->away, '2026-10-10');
        $this->person($f, 'مولود', '2026-10-20', '2026-10-25');
        $this->person($f, 'مضاف', '1990-01-01', '2026-10-05');

        $this->assertSame(3, $this->total('today'));
        $this->assertSame(3, $this->total('2026-11-15'), 'as of today equals the report of today');
        $this->assertSame(2, $this->total('2026-09-30'), 'before the journey, the birth and the new member');
        $this->assertSame(3, $this->total('2026-10-05'));
        $row = fn (string $day) => collect(app(OperationsReports::class)->ageGender($this->admin, $this->center, ['moment' => ReportMoment::parse($this->center, $day)])['rows'])->keyBy('label');
        $this->assertSame([1, 1], [$row('2025-12-31')['قاصر']['total'], $row('2025-12-31')['بالغ']['total']]);
        $this->assertSame([0, 2], [$row('2026-01-31')['قاصر']['total'], $row('2026-01-31')['بالغ']['total']]);
        $names = app(OperationsReports::class)->members($this->admin, $this->center, ['moment' => ReportMoment::parse($this->center, '2026-09-30')], 'all');
        $this->assertEqualsCanonicalizing(['باق', 'مسافر'], $names->pluck('name')->all());

        foreach (['2027-01-01', '2026-02-30', 'm:999', "2026-01-01' OR 1=1", ''] as $bad) {
            $this->assertNull(ReportMoment::parse($this->center, $bad));
        }
    }

    public function test_a_distribution_is_read_as_of_its_own_date(): void
    {
        $f = $this->family('D1');
        $gone = $this->person($f, 'مسافر', '1980-01-01');
        $this->setStatus($f, $gone, $this->away, '2026-10-10');
        $d = $this->add('distributions', ['name' => 'أيلول', 'kind' => 'cash', 'distributed_on' => '2026-09-01']);
        $list = $this->add('distribution_partners', ['distribution_id' => $d, 'partner_program_id' => $this->link]);
        $this->add('payout_list_items', ['distribution_partner_id' => $list, 'family_id' => $f, 'members_count' => 1, 'amount' => 5]);

        $r = app(OperationsReports::class)->ageGender($this->admin, $this->center, ['distribution' => [$d]]);
        $this->assertSame([1, 1], [$r['totals']['total'], $r['families']]);
        $this->assertSame(0, $this->total('today'));
    }

    public function test_the_month_that_ended_is_kept_once_and_never_changes(): void
    {
        $f = $this->family('K1');
        $p = $this->person($f, 'ثابت', '1980-01-01');
        $this->travelTo('2026-12-01 08:00:00');
        $this->actingAs($this->admin)->get('/ar')->assertOk();
        $this->actingAs($this->admin)->get('/ar')->assertOk();
        Cache::flush();
        app(ReportMonths::class)->keepLastMonth();
        $month = DB::table('report_months')->get();
        $this->assertCount(1, $month);
        $this->assertSame(['2026-11', 1, '2026-11-30', null], [$month[0]->month, (int) $month[0]->version, $month[0]->as_of, $month[0]->created_by]);
        $key = 'm:'.$month[0]->id;
        $this->assertSame(1, $this->total($key));

        // Everything about the person changes afterwards, even in the past.
        $this->setStatus($f, $p, $this->away, '2026-11-01');
        DB::table('people')->where('id', $p)->update(['birth_date' => '2015-01-01', 'sex' => 'female', 'deleted_at' => now()]);
        DB::table('family_enrollments')->update(['is_active' => false]);
        Cache::flush();
        $kept = app(OperationsReports::class)->ageGender($this->admin, $this->center, ['scope' => 'active', 'moment' => ReportMoment::parse($this->center, $key)]);
        $this->assertSame(['male' => 1, 'female' => 0, 'unspecified' => 0, 'total' => 1], $kept['totals']);
        $this->assertSame(0, $this->total('2026-11-30'));
    }

    public function test_a_correction_is_a_new_version_with_a_reason_and_only_an_administrator_makes_it(): void
    {
        $f = $this->family('V1');
        $this->person($f, 'أول', '1980-01-01');
        $months = app(ReportMonths::class);
        $this->assertSame(1, $months->keep($this->admin, $this->center, '2026-10'));
        $this->person($f, 'منسي', '1985-01-01', '2026-10-01');
        $refused = function (string $field, array $args) use ($months) {
            try {
                $months->keep($this->admin, $this->center, ...$args);
                $this->fail('kept');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey($field, $e->errors());
            }
        };
        $refused('keepReason', ['2026-10']);
        $refused('keepMonth', ['2026-11', 'سبب']);
        $refused('keepMonth', ['2026-13', 'سبب']);
        $this->assertSame(2, $months->keep($this->admin, $this->center, '2026-10', 'فرد نُسي'));
        $ids = DB::table('report_months')->orderBy('version')->pluck('id');
        $this->assertSame([1, 2], [$this->total('m:'.$ids[0]), $this->total('m:'.$ids[1])]);
        $this->assertSame('m:'.$ids[1], array_key_first($months->choices($this->center)), 'the last version is the one offered');
        $this->assertSame(2, DB::table('account_audit_events')->where('event_type', 'reports.month_kept')->count());

        foreach (['viewer', 'data_entry', 'finance'] as $role) {
            try {
                $months->keep($this->account('u'.$role, $role, $this->center), $this->center, '2026-09');
                $this->fail($role.' kept a month');
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
        }
    }

    public function test_every_change_has_one_reason_and_they_add_up(): void
    {
        $f = $this->family('W1');
        $g = $this->family('W2');
        $this->person($f, 'باق', '1970-01-01');
        $dead = $this->person($f, 'متوفى', '1950-01-01');
        $back = $this->person($f, 'عائد', '1990-01-01');
        $this->setStatus($f, $back, $this->away, '2026-02-01');
        $wrong = $this->person($f, 'مصحح', '1991-01-01');
        $grown = $this->person($g, 'كبر', '2009-05-01');
        $archived = $this->person($g, 'محذوف', '1992-01-01');
        app(ReportMonths::class)->keep($this->admin, $this->center, '2026-10');

        $this->setStatus($f, $dead, $this->away, '2026-11-03');
        $this->setStatus($f, $back, $this->here, '2026-11-04');
        DB::table('people')->where('id', $wrong)->update(['birth_date' => '1993-01-01']);
        DB::table('people')->where('id', $archived)->update(['deleted_at' => now()]);
        $this->person($f, 'مولود', '2026-11-05', '2026-11-06');
        $this->person($f, 'جديد', '1999-01-01', '2026-11-07');
        $this->travelTo('2027-01-15 10:00:00');

        $first = ReportMoment::parse($this->center, 'm:'.DB::table('report_months')->value('id'));
        $changes = app(MonthChanges::class);
        $r = $changes->between($this->admin, $this->center, $first, ReportMoment::today());
        $counts = array_map(fn ($x) => count($x['rows']), $r['reasons']);
        $this->assertSame([5, 6], [$r['from'], $r['to']]);
        $this->assertSame($r['to'] - $r['from'], $r['joined'] - $r['left']);
        $minor = DB::table('age_ranges')->where('name_ar', 'قاصر')->value('id');
        $adult = DB::table('age_ranges')->where('name_ar', 'بالغ')->value('id');
        $this->assertEquals(['status_'.$this->away => 1, 'removed' => 1, 'returned' => 1, 'born' => 1, 'added' => 1, 'data' => 1, "age_{$minor}_{$adult}" => 1], $counts);
        $this->assertSame(['كبر'], $changes->names($r['reasons']["age_{$minor}_{$adult}"]['rows'])->pluck('name')->all());
        $this->assertSame($r['from'], array_sum(array_column($r['ranges'], 'before')));
        $this->assertSame($r['to'], array_sum(array_column($r['ranges'], 'after')));

        // Among the funded families only, a family whose funding ended is its own reason.
        DB::table('family_enrollments')->where('family_id', $g)->update(['is_active' => false, 'deactivated_on' => '2026-12-01']);
        $funded = $changes->between($this->admin, $this->center, $first, ReportMoment::today(), ['scope' => 'active']);
        $this->assertCount(1, $funded['reasons']['family_out']['rows']);
        $this->assertSame($grown, $funded['reasons']['family_out']['rows'][0][0]);
    }

    public function test_the_pages_and_their_files(): void
    {
        $f = $this->family('P1');
        $gone = $this->person($f, 'زينب', '1980-01-01', sex: 'female');
        app(ReportMonths::class)->keep($this->admin, $this->center, '2026-10');
        $this->setStatus($f, $gone, $this->away, '2026-11-02');
        $key = 'm:'.DB::table('report_months')->value('id');
        $this->actingAs($this->admin);

        Livewire::test(Index::class)->set('moment', $key)->assertSee('مثبّت')->call('showNames', 'all')->assertSee('زينب')->call('showNames', 'all')->assertDontSee('زينب')
            ->set('moment', 'm:999')->assertSet('moment', 'today')->set('moment', 'day')->set('day', '2026-10-15')->call('showNames', '1')->assertSee('زينب')->set('day', '2030-01-01')->assertSet('day', '2026-11-15');
        Livewire::test(Index::class)->set('report', 'why')->assertSet('first', $key)->assertSet('second', 'today')->call('showNames', 'status_'.$this->away)->assertSee('زينب')->call('showNames', 'nonsense')->assertDontSee('زينب');
        Livewire::test(Index::class)->set('report', 'months')->assertSee(__('months.keep_title', [], 'ar'))->set('keepMonth', '2026-10')->call('keepTheMonth')->assertHasErrors('keepReason')
            ->set('keepReason', 'تصحيح')->call('keepTheMonth')->assertHasNoErrors()->assertSet('keepReason', '')->assertSee('النسخة 2');

        $file = fn (array $q) => $this->get('/ar/reports/export/'.$q['report'].'?'.http_build_query($q + ['center' => $this->center, 'format' => 'csv']));
        $this->assertStringContainsString('زينب', $file(['report' => 'age_gender', 'moment' => $key, 'names' => 'all'])->assertOk()->streamedContent());
        $this->assertStringNotContainsString('زينب', $file(['report' => 'age_gender', 'names' => 'all'])->assertOk()->streamedContent());
        $this->assertStringContainsString('زينب', $file(['report' => 'why', 'first' => $key, 'second' => 'today', 'names' => 'status_'.$this->away])->assertOk()->streamedContent());
        $file(['report' => 'why', 'first' => $key])->assertOk();
        $file(['report' => 'months'])->assertOk();
        $file(['report' => 'age_gender', 'moment' => 'm:999'])->assertNotFound();

        $this->actingAs($this->account('look', 'viewer', $this->center));
        Livewire::test(Index::class)->set('report', 'months')->assertDontSee(__('months.keep_title', [], 'ar'))->set('keepMonth', '2026-09')->call('keepTheMonth')->assertForbidden();
    }

    public function test_an_old_receipt_has_the_day_of_its_distribution_and_the_newest_come_first(): void
    {
        $items = [];
        foreach (['2024-03-01' => 3, '2026-05-01' => 2, '2025-02-01' => 30] as $date => $families) {
            $d = $this->add('distributions', ['name' => 'ت'.$date, 'kind' => 'cash', 'distributed_on' => $date]);
            $list = $this->add('distribution_partners', ['distribution_id' => $d, 'partner_program_id' => $this->link]);
            for ($i = 0; $i < $families; $i++) {
                $items[] = $this->add('payout_list_items', ['distribution_partner_id' => $list, 'family_id' => $this->family("R$list-$i"), 'members_count' => 1, 'amount' => 5, 'is_received' => true]);
            }
        }
        DB::table('payout_list_items')->where('id', $items[0])->update(['received_at' => '2026-05-03 09:00:00']);
        DB::table('payout_list_items')->where('id', $items[5])->update(['received_at' => '2025-02-20 09:00:00']);
        $ask = fn (array $input = []) => app(TableQuery::class)->prepare($this->admin, app(AidHistoryTable::class), $input);

        $table = $ask();
        $slow = $table->query()->pluck('id')->map(fn ($id) => (int) $id)->all();
        $this->assertSame($items[0], $slow[0]);
        foreach ([1, 2, 3] as $page) {
            $fast = app(AidHistoryTable::class)->pageIds($table->state, $table->centers, $page, 10);
            $this->assertSame(array_slice($slow, ($page - 1) * 10, 10), array_map('intval', $fast));
        }
        $this->assertNull(app(AidHistoryTable::class)->pageIds($table->state, $table->centers, 4, 10), 'the last page is read the ordinary way');
        $this->assertSame(3, $ask(['filters' => ['year' => ['2026']]])->count());
        $this->assertSame(30, $ask(['filters' => ['received_between' => ['from' => '2025-01-01', 'to' => '2025-12-31']]])->count());
    }
}
