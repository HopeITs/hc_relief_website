<?php

namespace Tests\Feature;

use App\Livewire\Desk\Active;
use App\Livewire\Families\Index as Families;
use App\Livewire\People\Editor;
use App\Livewire\People\Index as People;
use App\Support\Ago;
use App\Support\FamilyCodes;
use App\Support\TableTools\ListSummary;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/** R09: the families and people lists: last visit in words, summary and chart, receipt period, and what can be done with ticked families. */
class ListScreensTest extends TestCase
{
    use RefreshDatabase;

    private int $center;

    /** @var array<string, int> */
    private array $family = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->center = $this->seedBase();
        $areas = DB::table('areas')->where('center_id', $this->center)->limit(2)->pluck('id')->all();
        $partner = $this->row('partners', ['name_ar' => 'شريك', 'name_en' => 'Partner', 'is_active' => true]);
        $link = $this->row('partner_programs', ['partner_id' => $partner, 'program_id' => DB::table('programs')->value('id'), 'is_active' => true]);
        // code => [months since the last M&E visit, active, area]
        foreach (['F0001' => [2, true, $areas[0]], 'F0002' => [14, true, $areas[0]], 'F0003' => [30, false, $areas[1] ?? null], 'F0004' => [null, false, null]] as $code => [$months, $active, $area]) {
            $id = $this->family[$code] = $this->row('families', ['code' => $code, 'area_id' => $area, 'lives_with_other_family' => false]);
            if ($months !== null) {
                $this->visit($id, 'me', 'done', now()->subMonthsNoOverflow($months)->subDay()->toDateString(), 0);
            }
            if ($active) {
                $this->row('family_enrollments', ['family_id' => $id, 'partner_program_id' => $link, 'is_active' => true, 'activated_on' => '2025-01-01']);
            }
        }
        foreach (['2026-01-10' => 100, '2026-03-10' => 250] as $day => $amount) {
            $distribution = $this->row('distributions', ['name' => $day, 'kind' => 'cash', 'distributed_on' => $day]);
            $list = $this->row('distribution_partners', ['distribution_id' => $distribution, 'partner_program_id' => $link]);
            $this->row('payout_list_items', ['distribution_partner_id' => $list, 'family_id' => $this->family['F0001'], 'members_count' => 1, 'amount' => $amount, 'is_received' => true]);
        }
    }

    private function row(string $table, array $data): int
    {
        return (int) DB::table($table)->insertGetId($data + ['center_id' => $this->center, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function visit(int $family, string $type, string $state, string $on, ?int $round = null): int
    {
        return $this->row('visits', ['family_id' => $family, 'visit_type_id' => DB::table('visit_types')->where('code', $type)->value('id'), 'name' => $type, 'state' => $state, 'me_round' => $round, 'scheduled_on' => $on, 'visited_on' => $state === 'done' ? $on : null]);
    }

    private function boss(): void
    {
        $this->actingAs($this->account('boss', 'administrator', $this->center));
        app()->setLocale('ar');
    }

    /** The code people read with the letter of the city is also the code they may type. */
    public function test_a_family_code_shows_the_letter_of_its_city_and_is_found_with_or_without_it(): void
    {
        $city = DB::table('cities')->first(['id', 'code']);
        DB::table('families')->where('id', $this->family['F0001'])->update(['city_id' => $city->id]);
        FamilyCodes::forget();
        $shown = $city->code.'F0001';
        foreach (['F0001', $shown] as $typed) {
            $this->assertSame([$shown], array_column(FamilyCodes::candidates([$this->center], $typed), 'code'));
        }
        $this->assertSame([], FamilyCodes::candidates([$this->center], $shown, $this->family['F0001']));
        $this->assertCount(4, FamilyCodes::candidates([$this->center], ''));
        $this->assertSame([], FamilyCodes::candidates([$this->center], '%'));
        $person = $this->row('people', ['first_name' => 'سليم', 'last_name' => 'تجربة']);
        $this->row('family_members', ['person_id' => $person, 'family_id' => $this->family['F0001'], 'is_receiver' => true]);
        $this->boss();
        Livewire::test(People::class)->assertSee($shown);
        Livewire::test(Active::class)->assertSee($shown);
        Livewire::test(Editor::class)->set('familySearch', $shown)->assertSee($shown);
    }

    public function test_past_dates_are_said_in_words(): void
    {
        Carbon::setTestNow('2026-12-29 10:00');
        app()->setLocale('ar');
        foreach (['2026-12-29' => 'اليوم', '2026-12-27' => 'منذ يومين', '2026-12-09' => 'منذ أسبوعين', '2026-11-28' => 'منذ شهر', '2025-10-20' => 'منذ 14 شهراً', '2020-01-01' => 'منذ 6 سنوات', '2027-06-27' => '2027-06-27'] as $date => $words) {
            $this->assertSame($words, Ago::words($date));
        }
        $this->assertFalse(Ago::olderThan('2025-12-29', 12));
        $this->assertTrue(Ago::olderThan('2025-12-28', 12));
        Carbon::setTestNow();
    }

    public function test_the_last_visit_is_in_words_and_late_ones_say_so(): void
    {
        $this->boss();
        $page = Livewire::test(Families::class)->assertSee('منذ شهرين')->assertSee('منذ 14 شهراً')->assertSee('منذ سنتين')->assertSee(__('family-ui.never_visited'));
        // Late is said of active families only: the one visited 14 months ago, not the inactive one.
        $this->assertSame(1, substr_count($page->html(), 'class="hc-late"'));
        // A newer story visit does not hide the monitoring visit the family file opens on, and a scheduled one is not a visit.
        $this->visit($this->family['F0002'], 'story', 'done', now()->subDays(3)->toDateString());
        $this->visit($this->family['F0002'], 'me', 'scheduled', now()->toDateString(), 1);
        Livewire::test(Families::class)->assertSee('منذ 14 شهراً')->assertDontSee('منذ 3 أيام');
    }

    public function test_the_filters_in_use_are_shown_and_go_with_one_press(): void
    {
        $this->boss();
        Livewire::test(Families::class)->set('filters', ['active' => 'yes', 'shared' => 'no'])->assertSee("removeFilter('active')", false)->assertSee("removeFilter('shared')", false)
            ->assertViewHas('all', 4)->assertSee(__('tables.of_all', ['total' => 4]))
            ->call('removeFilter', 'active')->assertDontSee("removeFilter('active')", false)->assertViewHas('rows', fn ($rows) => $rows->total() === 4)
            ->call('exportList', 'xlsx')->assertRedirect();
    }

    public function test_every_number_of_the_summary_is_the_list_it_opens(): void
    {
        $this->boss();
        foreach ([Families::class, People::class] as $class) {
            $page = Livewire::test($class)->call('showAs', 'summary');
            $table = $page->viewData('table');
            $all = $table->count();
            $this->assertSame([], array_diff(array_column($table->definition->groups(), 'key'), array_keys($table->filters)), 'a group is always a filter');
            foreach (array_keys(ListSummary::groups($table)) as $group) {
                $summary = $page->set('by', $group)->viewData('summary');
                $this->assertEquals($all, $summary['total'], "$class $group");
                foreach ($summary['rows'] as $row) {
                    if ($row['link']) {
                        Livewire::test($class)->set('shape', 'summary')->set('by', $group)->call('openGroup', $row['key'])->assertSet('shape', 'table')
                            ->assertViewHas('rows', fn ($rows) => $rows->total() === (int) $row['total']);
                    }
                }
            }
        }
        $split = Livewire::test(Families::class)->set('shape', 'summary')->set('by', 'active')->set('by2', 'area')->assertOk()->viewData('summary');
        $this->assertEquals(4, array_sum(array_map(fn ($row) => array_sum($row['cells']), $split['rows'])));
        // Names that are not offered fall back to what is.
        Livewire::test(Families::class)->set('shape', 'summary')->set('by', 'f.notes')->set('measure', 'mobile')->assertSet('by', 'area')->assertSet('measure', 'rows');
    }

    public function test_receipts_are_counted_by_the_months_of_their_distributions(): void
    {
        $this->boss();
        $read = fn ($page) => collect($page->viewData('rows')->items())->firstWhere('code', $this->shown('F0001'));
        $page = Livewire::test(Families::class)->assertSee(__('family-ui.period_all'));
        $this->assertSame([2, 350.0], [(int) $read($page)->aid_count, (float) $read($page)->aid_total]);
        $page->set('period', ['from' => '2026-02', 'to' => '2026-12'])->call('applyPeriod')->assertSee('2026-02')->assertSee(__('desk.cols.aid_count'));
        $this->assertSame([1, 250.0], [(int) $read($page)->aid_count, (float) $read($page)->aid_total]);
        $page->set('filters', ['aid' => 'received'])->assertViewHas('rows', fn ($rows) => $rows->total() === 1);
        $page->set('period', ['from' => '2025-01', 'to' => '2025-12'])->assertViewHas('rows', fn ($rows) => $rows->total() === 0);
        $page->set('period', ['from' => "2026-01' OR 1=1", 'to' => ['x']])->assertSet('period', ['from' => '', 'to' => '']);
        $this->assertEquals(250, Livewire::test(Families::class)->set('period', ['from' => '2026-03', 'to' => ''])->set('shape', 'summary')->set('measure', 'aid_total')->viewData('summary')['total']);
    }

    private function shown(string $code): string
    {
        return (string) DB::table('families as f')->leftJoin('cities as ci', 'ci.id', '=', 'f.city_id')->where('f.code', $code)->value(DB::raw("CONCAT(COALESCE(ci.code, ''), f.code)"));
    }

    public function test_one_date_for_several_families(): void
    {
        $this->boss();
        $day = now()->addDays(5)->toDateString();
        $this->visit($this->family['F0002'], 'me', 'scheduled', now()->toDateString(), 1);
        $this->visit($this->family['F0003'], 'me', 'done', '2024-01-01', 3);
        $before = DB::table('visits')->count();
        $page = Livewire::test(Families::class)->set('picked', array_values($this->family))->call('openAppointment')->assertSet('appointing', true)
            ->set('appointment', ['type' => (string) DB::table('visit_types')->where('code', 'me')->value('id'), 'date' => now()->subDay()->toDateString(), 'time' => ''])->call('saveAppointment')->assertHasErrors('appointment.date')
            ->set('appointment.date', $day)->set('appointment.time', '10:30')->call('saveAppointment')->assertHasNoErrors()->assertSet('appointing', false)->assertSet('picked', []);
        $this->assertSame(2, $page->get('appointed')['saved']);
        $page->assertSee(__('family-ui.appointment_has'))->assertSee(__('family-ui.appointment_rounds'));
        $this->assertSame($before + 2, DB::table('visits')->count());
        $this->assertSame([1, 0], [(int) DB::table('visits')->where('family_id', $this->family['F0001'])->where('scheduled_on', $day)->value('me_round'), (int) DB::table('visits')->where('family_id', $this->family['F0004'])->where('scheduled_on', $day)->value('me_round')]);

        $viewer = $this->account('looker', 'viewer', $this->center);
        Livewire::actingAs($viewer)->test(Families::class)->assertDontSee(__('family-ui.appointment'))->set('picked', [$this->family['F0001']])->call('openAppointment')->assertForbidden();
        Livewire::actingAs($viewer)->test(Families::class)->set('picked', [$this->family['F0001']])->set('appointment', ['type' => '1', 'date' => $day, 'time' => ''])->call('saveAppointment')->assertForbidden();
    }

    public function test_the_cards_of_ticked_families(): void
    {
        $this->boss();
        $this->get('/ar/families/cards?families='.implode(',', $this->family).',999999,x')->assertOk()->assertSee($this->shown('F0001'))->assertSee($this->shown('F0002'))->assertDontSee('F0003')
            ->assertSee(__('card.left_out', ['count' => 2]));
        $this->get('/ar/families/cards?families[]=1')->assertOk()->assertSee(__('card.empty'));
    }
}
