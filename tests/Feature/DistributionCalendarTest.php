<?php

namespace Tests\Feature;

use App\Livewire\Distributions\Calendar as Page;
use App\Services\Desk\DeskCards;
use App\Services\Distributions\Calendar;
use App\Services\Transfer\Transforms;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class DistributionCalendarTest extends TestCase
{
    use RefreshDatabase;

    private int $center;

    protected function setUp(): void
    {
        parent::setUp();
        $this->center = $this->seedBase();
        $this->travelTo('2026-12-12 09:00:00');
    }

    private function stamps(): array
    {
        return ['created_at' => now(), 'updated_at' => now()];
    }

    private function partnerList(int $distribution, string $name): int
    {
        $program = DB::table('programs')->value('id');
        $partner = DB::table('partners')->insertGetId(['center_id' => $this->center, 'name_ar' => $name, 'is_active' => true] + $this->stamps());
        $link = DB::table('partner_programs')->insertGetId(['center_id' => $this->center, 'partner_id' => $partner, 'program_id' => $program, 'is_active' => true] + $this->stamps());

        return (int) DB::table('distribution_partners')->insertGetId(['center_id' => $this->center, 'distribution_id' => $distribution, 'partner_program_id' => $link] + $this->stamps());
    }

    private function distribution(string $name = 'توزيع كانون'): int
    {
        return (int) DB::table('distributions')->insertGetId(['center_id' => $this->center, 'name' => $name, 'kind' => 'cash'] + $this->stamps());
    }

    private function slot(int $list, string $date, string $time = '10:00 AM'): int
    {
        return (int) DB::table('distribution_slots')->insertGetId(['center_id' => $this->center, 'distribution_partner_id' => $list, 'slot_date' => $date, 'slot_time' => $time, 'start_time' => Transforms::clock($time)] + $this->stamps());
    }

    private function row(int $id): object
    {
        return DB::table('distribution_slots')->find($id);
    }

    public function test_desktop_times_are_read_as_24_hour_clock(): void
    {
        foreach (['10:00 AM' => '10:00', '12:00 PM' => '12:00', '12:35 AM' => '00:35', '05:30 PM' => '17:30', '14:30' => '14:30', '9:15 ص' => '09:15'] as $text => $clock) {
            $this->assertSame($clock, Transforms::clock($text), $text);
        }
        foreach (['', 'من 10 إلى 12', '13:00 PM', '10:75', '10'] as $text) {
            $this->assertNull(Transforms::clock($text), $text);
        }
    }

    public function test_dates_for_several_partners_are_staggered_and_keep_the_desktop_text(): void
    {
        $admin = $this->account('boss', 'administrator', $this->center);
        $d = $this->distribution();
        $lists = [$this->partnerList($d, 'أ'), $this->partnerList($d, 'ب')];

        app(Calendar::class)->add($admin, $this->center, ['distribution' => $d, 'lists' => $lists, 'date' => '2026-12-20', 'start' => '11:45', 'end' => '12:15', 'gap' => 30, 'location' => 'القاعة']);

        $slots = DB::table('distribution_slots')->orderBy('id')->get();
        $this->assertSame(['11:45', '12:15'], $slots->pluck('start_time')->all());
        $this->assertSame(['12:15', '12:45'], $slots->pluck('end_time')->all());
        $this->assertSame(['11:45 AM', '12:15 PM'], $slots->pluck('slot_time')->all());
    }

    public function test_one_partner_by_default_gets_several_times_and_the_drawer_stays_ready(): void
    {
        $admin = $this->account('boss', 'administrator', $this->center);
        $d = $this->distribution();
        $one = $this->partnerList($d, 'أ');
        $this->partnerList($d, 'ب');

        $page = Livewire::actingAs($admin)->test(Page::class)->call('openDay', '2026-12-21')->set('form.distribution', (string) $d)
            ->assertSet('form.lists', [])->call('add')->assertHasErrors('lists')
            ->call('pick', $one)->call('addTime')->call('addTime', true)
            ->assertSet('form.times.1.start', '11:00')->assertSet('form.times.2.date', '2026-12-22')
            ->call('add')->assertHasNoErrors()->assertSet('day', '2026-12-21')->assertSet('form.lists', []);
        $this->assertSame([$one, $one, $one], DB::table('distribution_slots')->orderBy('id')->pluck('distribution_partner_id')->map(fn ($v) => (int) $v)->all());

        // The same partner at the same moment is refused and nothing of the batch is kept.
        $page->call('pick', $one)->set('form.times.0.date', '2026-12-23')->call('addTime', true)->set('form.times.1.date', '2026-12-21')
            ->call('add')->assertHasErrors('times.1.start');
        $this->assertSame(3, DB::table('distribution_slots')->count());

        $page->call('addFor', (int) DB::table('distribution_slots')->value('id'))->assertSet('form.lists', [(string) $one])->assertSet('form.distribution', (string) $d);
    }

    public function test_a_list_of_another_distribution_is_refused(): void
    {
        $admin = $this->account('boss', 'administrator', $this->center);
        $mine = $this->distribution();
        $other = $this->partnerList($this->distribution('آخر'), 'ج');

        $this->expectException(ValidationException::class);
        app(Calendar::class)->add($admin, $this->center, ['distribution' => $mine, 'lists' => [$other], 'date' => '2026-12-20', 'start' => '10:00']);
    }

    public function test_moving_remembers_the_old_day_and_cancelling_needs_a_reason(): void
    {
        $admin = $this->account('boss', 'administrator', $this->center);
        $id = $this->slot($this->partnerList($this->distribution(), 'أ'), '2026-12-14', '10:00 AM');
        $calendar = app(Calendar::class);

        $calendar->move($admin, $this->center, $id, '2026-12-16');
        $this->assertSame('2026-12-16', substr($this->row($id)->slot_date, 0, 10));
        $this->assertSame('2026-12-14', substr($this->row($id)->postponed_from, 0, 10));
        $this->assertSame('10:00 AM', $this->row($id)->slot_time);

        try {
            $calendar->cancel($admin, $this->center, $id, ' ');
            $this->fail('A reason is required.');
        } catch (ValidationException) {
        }
        $calendar->cancel($admin, $this->center, $id, 'عطلة');
        $this->assertNotNull($this->row($id)->cancelled_at);
        $this->assertCount(0, $calendar->reminders($admin, $this->center)['upcoming']);
        $calendar->restore($admin, $this->center, $id);
        $this->assertCount(1, $calendar->reminders($admin, $this->center)['upcoming']);
        $this->assertSame(3, DB::table('account_audit_events')->where('event_type', 'distributions.slot_updated')->count());
    }

    public function test_reminders_pick_the_right_lists(): void
    {
        $admin = $this->account('boss', 'administrator', $this->center);
        $d = $this->distribution();
        $soon = $this->partnerList($d, 'قريب');
        $this->slot($soon, '2026-12-13');
        $this->slot($soon, '2026-12-14');
        $this->slot($this->partnerList($d, 'أسبوع'), '2026-12-18');
        $this->slot($this->partnerList($d, 'متأخر'), '2026-12-01');
        $this->slot($this->partnerList($d, 'قديم'), '2026-01-01');
        $still = $this->partnerList($d, 'لم ينته');
        $this->slot($still, '2026-12-01');
        $this->slot($still, '2026-12-30');

        $due = app(Calendar::class)->reminders($admin, $this->center);

        $this->assertCount(3, $due['upcoming']);
        $this->assertSame([$soon], $due['unapproved']->pluck('distribution_partner_id')->map(fn ($v) => (int) $v)->all());
        $this->assertSame(['متأخر'], $due['overdue']->pluck('name_ar')->all());
        $cards = collect(app(DeskCards::class)->for($admin, $this->center))->pluck('count', 'key');
        $this->assertSame([3, 1, 1], [$cards['slots_upcoming'], $cards['slots_unapproved'], $cards['slots_overdue']]);
        $this->assertSame(3, app(Calendar::class)->badge($admin));
    }

    public function test_viewers_see_the_calendar_but_cannot_change_it(): void
    {
        $viewer = $this->account('eye', 'viewer', $this->center);
        $id = $this->slot($this->partnerList($this->distribution(), 'كنيسة'), '2026-12-14');

        $this->actingAs($viewer)->get('/ar/distributions/calendar')->assertOk()->assertSee('كنيسة')->assertSee(__('calendar.title'));
        $this->actingAs($viewer)->get('/en/distributions/calendar?view=agenda')->assertOk()->assertSee('كنيسة');
        // The desk shows today and tomorrow (R24); the week is a card to add.
        $this->actingAs($viewer)->get('/ar')->assertOk()->assertSee(__('desk.dates'));

        try {
            app(Calendar::class)->move($viewer, $this->center, $id, '2026-12-20');
            $this->fail('A viewer may not move a date.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_the_page_adds_and_edits_through_its_drawers(): void
    {
        $admin = $this->account('boss', 'administrator', $this->center);
        $d = $this->distribution();
        $this->partnerList($d, 'أ');

        $page = Livewire::actingAs($admin)->test(Page::class)->call('openDay', '2026-12-21')->set('form.distribution', (string) $d)->call('add')->assertHasNoErrors();
        $id = (int) DB::table('distribution_slots')->value('id');
        $page->call('openSlot', $id)->set('edit.start', '14:00')->call('save')->assertHasNoErrors();
        $this->assertSame('02:00 PM', $this->row($id)->slot_time);
        $page->call('openSlot', $id)->call('remove');
        $this->assertNotNull($this->row($id)->deleted_at);
    }
}
