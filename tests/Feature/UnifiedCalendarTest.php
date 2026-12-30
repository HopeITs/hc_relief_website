<?php

namespace Tests\Feature;

use App\Livewire\Distributions\Calendar as Page;
use App\Models\Account;
use App\Services\AccountAccess;
use App\Services\Calendar\Reminders;
use App\Services\Calendar\UnifiedCalendar;
use App\Support\Navigation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/** R23: distribution dates, visits, follow-ups, reminders and deadlines on one calendar. */
class UnifiedCalendarTest extends TestCase
{
    use RefreshDatabase;

    private int $center;

    private Account $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->center = $this->seedBase();
        $this->travelTo('2026-12-12 09:00:00');
        $this->admin = $this->account('boss', 'administrator', $this->center);
    }

    private function add(string $table, array $row): int
    {
        return (int) DB::table($table)->insertGetId($row + ['center_id' => $this->center, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function family(string $code): int
    {
        return $this->add('families', ['code' => $code]);
    }

    private function visit(int $family, string $day, array $over = []): int
    {
        return $this->add('visits', $over + ['family_id' => $family, 'visit_type_id' => DB::table('visit_types')->where('code', '<>', 'me')->value('id'), 'name' => 'Story', 'state' => 'scheduled', 'scheduled_on' => $day]);
    }

    private function complaint(int $family, ?string $day, string $status = 'new'): int
    {
        return $this->add('complaints', ['family_id' => $family, 'received_on' => '2026-12-01', 'description' => 'نص الشكوى', 'status' => $status, 'follow_up_on' => $day]);
    }

    /** @return array{0: int, 1: int, 2: int} partner, enrolment link, list */
    private function partnerList(string $name, string $day = '2026-12-15'): array
    {
        $partner = $this->add('partners', ['name_ar' => $name, 'is_active' => true]);
        $link = $this->add('partner_programs', ['partner_id' => $partner, 'program_id' => DB::table('programs')->value('id'), 'is_active' => true]);
        $list = $this->add('distribution_partners', ['distribution_id' => $this->add('distributions', ['name' => 'توزيعة '.$name, 'kind' => 'cash', 'distributed_on' => '2026-12-10']), 'partner_program_id' => $link]);
        $day === '' || $this->add('distribution_slots', ['distribution_partner_id' => $list, 'slot_date' => $day, 'slot_time' => '10:00 AM', 'start_time' => '10:00']);

        return [$partner, $link, $list];
    }

    private function titles(Account $who, array $filters = [], string $from = '2026-12-01', string $to = '2026-12-31'): array
    {
        return app(UnifiedCalendar::class)->events($who, $this->center, $from, $to, $filters)->map(fn ($e) => $e->kind.':'.$e->title)->all();
    }

    private function refused(callable $do, int $status = 403): void
    {
        try {
            $do();
        } catch (HttpException $e) {
            $this->assertSame($status, $e->getStatusCode());

            return;
        }
        $this->fail('It should have been refused.');
    }

    public function test_every_kind_is_on_one_calendar_in_order_and_filters_leave_out_what_they_cannot_ask(): void
    {
        [$partner, $link] = $this->partnerList('كنيسة');
        [$mine, $other] = [$this->family('T0001'), $this->family('T0002')];
        $this->add('family_enrollments', ['family_id' => $mine, 'partner_program_id' => $link, 'is_active' => true]);
        $this->visit($mine, '2026-12-10');
        $this->visit($other, '2026-12-20', ['scheduled_time' => '09:30']);
        $this->visit($other, '2026-12-21', ['state' => 'done', 'visited_on' => '2026-12-21']);
        $this->complaint($mine, '2026-12-14');
        $this->complaint($other, '2026-12-14', 'closed');
        app(Reminders::class)->save($this->admin, $this->center, null, ['title' => 'اجتماع', 'date' => '2026-12-15', 'start' => '08:00']);
        $this->add('budgets', ['name' => 'ميزانية', 'amount' => 100, 'currency' => 'USD', 'kind' => 'cash', 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31']);
        DB::table('eligibility_criteria')->delete();

        $this->assertSame(['visit:T0001', 'complaint:T0001', 'reminder:اجتماع', 'slot:كنيسة', 'visit:T0002', 'deadline:ميزانية'], $this->titles($this->admin));
        $this->assertSame(['visit:T0001', 'complaint:T0001', 'slot:كنيسة'], $this->titles($this->admin, ['partner' => [(string) $partner]]));
        $this->assertSame(['slot:كنيسة'], $this->titles($this->admin, ['distribution' => [(string) DB::table('distributions')->value('id')]]));
        $late = app(UnifiedCalendar::class)->events($this->admin, $this->center, '2026-12-01', '2026-12-31')->where('late', true)->pluck('title')->all();
        $this->assertSame(['T0001'], $late);
    }

    public function test_each_kind_needs_the_right_of_its_own_page(): void
    {
        $this->visit($this->family('T0001'), '2026-12-14');
        $this->partnerList('كنيسة');
        $viewer = $this->account('eye', 'viewer', $this->center);
        DB::table('account_center_capabilities')->where('account_id', $viewer->id)->where('capability', 'visits.view')->update(['revoked_at' => now()]);
        AccountAccess::forget();

        $this->assertSame(['slot:كنيسة'], $this->titles($viewer));
        $this->assertSame(['reminder'], app(UnifiedCalendar::class)->addable($viewer, $this->center));
        $stranger = $this->account('none', 'viewer', $this->center);
        DB::table('account_center_capabilities')->where('account_id', $stranger->id)->update(['revoked_at' => now()]);
        AccountAccess::forget();
        $this->refused(fn () => $this->titles($stranger));
        $this->actingAs($stranger)->get('/ar/distributions/calendar')->assertForbidden();
        $this->assertNotContains('distribution_calendar', collect(Navigation::for($stranger))->flatten(1)->pluck('key')->all());
    }

    public function test_partner_staff_see_the_dates_of_their_partner_only(): void
    {
        [$mine] = $this->partnerList('شريكي');
        $this->partnerList('شريك غيري');
        $this->visit($this->family('T0001'), '2026-12-14');
        $staff = $this->account('staff', 'partner_staff', $this->center);
        DB::table('account_partner_links')->insert(['account_id' => $staff->id, 'center_id' => $this->center, 'partner_id' => $mine, 'created_at' => now(), 'updated_at' => now()]);
        app(Reminders::class)->save($this->admin, $this->center, null, ['title' => 'اجتماع الفريق', 'date' => '2026-12-15', 'audience' => 'team']);
        app(Reminders::class)->save($staff, $this->center, null, ['title' => 'تذكيري', 'date' => '2026-12-16']);
        $other = (int) DB::table('distribution_slots')->orderByDesc('id')->value('id');

        $this->assertSame(['slot:شريكي', 'reminder:تذكيري'], $this->titles($staff));
        foreach (['month', 'week', 'agenda'] as $view) {
            $this->actingAs($staff)->get('/ar/distributions/calendar?view='.$view.'&week=2026-12-12')->assertOk()->assertSee('شريكي')->assertDontSee('شريك غيري')->assertDontSee('اجتماع الفريق')->assertDontSee('T0001');
        }
        foreach ([[404, 'openSlot', $other], [404, 'addFor', $other], [403, 'openItem', 'visit', (int) DB::table('visits')->value('id')], [404, 'openItem', 'reminder', (int) DB::table('calendar_reminders')->value('id')]] as $call) {
            Livewire::actingAs($staff)->test(Page::class)->call(...array_slice($call, 1))->assertStatus($call[0]);
        }
        $this->refused(fn () => app(Reminders::class)->find($staff, $this->center, (int) DB::table('calendar_reminders')->value('id')), 404);
        $this->assertContains('distribution_calendar', collect(Navigation::for($staff))->flatten(1)->pluck('key')->all());
        // Telling the whole team is not theirs.
        $this->expectException(ValidationException::class);
        app(Reminders::class)->save($staff, $this->center, null, ['title' => 'للكل', 'date' => '2026-12-16', 'audience' => 'team']);
    }

    public function test_reminders_repeat_stay_private_and_belong_to_their_writer(): void
    {
        $data = $this->account('data', 'data_entry', $this->center);
        $r = app(Reminders::class);
        $r->save($data, $this->center, null, ['title' => 'سرّي', 'date' => '2026-12-13']);
        $weekly = $r->save($data, $this->center, null, ['title' => 'أسبوعي', 'date' => '2026-12-05', 'repeats' => 'weekly', 'until' => '2026-12-20', 'audience' => 'team']);
        $monthly = $r->save($this->admin, $this->center, null, ['title' => 'شهري', 'date' => '2026-10-31', 'repeats' => 'monthly']);
        $days = fn (int $id, string $from, string $to) => $r->between($this->admin, $this->center, $from, $to)->where('id', $id)->pluck('on')->values()->all();

        $this->assertSame(['2026-12-05', '2026-12-12', '2026-12-19'], $days($weekly, '2026-11-28', '2027-01-08'));
        $this->assertSame(['2026-12-12'], $days($weekly, '2026-12-06', '2026-12-18'));
        $this->assertSame(['2026-10-31', '2026-11-30', '2026-12-31', '2027-01-31', '2027-02-28'], $days($monthly, '2026-10-01', '2027-02-28'));
        $this->assertNotContains('reminder:سرّي', $this->titles($this->admin));
        $this->assertStringNotContainsString('سرّي', DB::table('account_audit_events')->get()->toJson(JSON_UNESCAPED_UNICODE));

        $monitor = $this->account('mon', 'monitoring', $this->center);
        $this->refused(fn () => $r->delete($monitor, $this->center, $weekly));
        $this->refused(fn () => $r->save($monitor, $this->center, $weekly, ['title' => 'غيره', 'date' => '2026-12-05']));
        // Who manages the accounts may clear up a meeting of the team.
        $r->delete($this->admin, $this->center, $weekly);
        $this->assertNotNull(DB::table('calendar_reminders')->where('id', $weekly)->value('deleted_at'));
        try {
            $r->move($this->admin, $this->center, $monthly, '2026-12-20');
            $this->fail('A repeated reminder is not dragged.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('date', $e->errors());
        }
        foreach ([['title' => ' '], ['date' => '2026-02-30'], ['start' => '25:00'], ['repeats' => 'daily'], ['repeats' => 'weekly', 'until' => '2026-12-01']] as $bad) {
            try {
                $r->save($data, $this->center, null, $bad + ['title' => 'عنوان', 'date' => '2026-12-13']);
                $this->fail(json_encode($bad));
            } catch (ValidationException $e) {
                $this->assertArrayHasKey(array_key_last($bad), $e->errors());
            }
        }
    }

    public function test_a_visit_is_added_moved_and_cancelled_from_the_calendar(): void
    {
        $family = $this->family('T0001');
        $type = (int) DB::table('visit_types')->where('code', '<>', 'me')->where('is_active', true)->value('id');
        $page = Livewire::actingAs($this->admin)->test(Page::class)->call('startAdding', 'visit', '2026-12-20')->assertSet('adding', 'visit')
            ->call('addVisit')->assertHasErrors('family')
            ->set('familySearch', 'T00')->assertSee('T0001')->call('pickFamily', $family)->set('visit.type', (string) $type)->set('visit.time', '11:15')->call('addVisit')->assertHasNoErrors()->assertSet('day', null);
        $row = fn () => DB::table('visits')->where('family_id', $family)->first();
        $this->assertSame(['2026-12-20', '11:15', 'scheduled'], [substr($row()->scheduled_on, 0, 10), $row()->scheduled_time, $row()->state]);

        DB::table('visits')->where('id', $row()->id)->update(['story' => 'قصة محفوظة']);
        $page->call('move', $row()->id, '2026-12-22', 'visit')->assertHasNoErrors();
        $page->call('openItem', 'visit', $row()->id)->assertSet('edit.date', '2026-12-22')->set('edit.date', '')->call('saveItem')->assertHasErrors('date')
            ->set('edit.date', '2026-12-23')->call('saveItem')->assertHasNoErrors();
        $this->assertSame(['2026-12-23', '11:15', 'قصة محفوظة'], [substr($row()->scheduled_on, 0, 10), $row()->scheduled_time, $row()->story]);
        $page->call('openItem', 'visit', $row()->id)->call('cancelVisit')->assertHasErrors('reason')->set('reason', 'سفر')->call('cancelVisit')->assertHasNoErrors();
        $this->assertSame(['cancelled', 'سفر'], [$row()->state, $row()->cancel_reason]);
        // A visit that is over is not changed from the calendar.
        $page->call('move', $row()->id, '2026-12-25', 'visit')->assertStatus(422);
    }

    public function test_a_viewer_reads_a_visit_and_a_follow_up_and_changes_neither(): void
    {
        $family = $this->family('T0001');
        [$visit, $complaint] = [$this->visit($family, '2026-12-14'), $this->complaint($family, '2026-12-14')];
        $viewer = $this->account('eye', 'viewer', $this->center);
        $page = fn () => Livewire::actingAs($viewer)->test(Page::class);
        $page()->call('openItem', 'visit', $visit)->assertOk()->assertDontSee(__('calendar.cancel_visit'));
        $page()->call('move', $visit, '2026-12-20', 'visit')->assertForbidden();
        $page()->call('move', $complaint, '2026-12-20', 'complaint')->assertForbidden();
        $page()->call('openItem', 'visit', $visit)->set('reason', 'x')->call('cancelVisit')->assertForbidden();
        $this->assertSame('2026-12-14', substr(DB::table('visits')->value('scheduled_on'), 0, 10));

        Livewire::actingAs($this->admin)->test(Page::class)->call('openItem', 'complaint', $complaint)->set('edit.date', '2026-11-01')->call('saveItem')->assertHasErrors('date')
            ->set('edit.date', '2026-12-18')->call('saveItem')->assertHasNoErrors();
        $this->assertSame('2026-12-18', substr(DB::table('complaints')->value('follow_up_on'), 0, 10));
    }

    public function test_lists_without_a_date_are_named_and_get_one(): void
    {
        [, , $list] = $this->partnerList('بلا موعد', '');
        $this->assertSame([], app(UnifiedCalendar::class)->undated($this->admin, $this->center)->all());
        $this->add('payout_list_items', ['distribution_partner_id' => $list, 'family_id' => $this->family('T0001'), 'members_count' => 1, 'amount' => 10]);

        $page = Livewire::actingAs($this->admin)->test(Page::class)->assertSee(__('calendar.reminders.undated'))->call('addForList', $list)
            ->assertSet('form.lists', [(string) $list])->set('form.times.0.date', '2026-12-20')->call('add')->assertHasNoErrors();
        $this->assertSame(1, DB::table('distribution_slots')->where('distribution_partner_id', $list)->count());
        $page->call('close')->assertDontSee(__('calendar.reminders.undated'));
    }

    public function test_the_week_and_the_month_keep_their_place_and_kinds_are_switched(): void
    {
        $this->visit($this->family('T0001'), '2027-02-02');
        $page = Livewire::actingAs($this->admin)->test(Page::class)->set('month', '2027-02')->assertSee('T0001')
            ->call('showView', 'week')->assertSet('week', '2027-01-30')->assertSee('T0001')
            ->call('toggleKind', 'visit')->assertDontSee('T0001')->call('toggleKind', 'visit')->call('toggleKind', 'nothing')->assertSet('hide', [])
            ->call('shift', 1)->assertSet('week', '2027-02-06')->assertDontSee('T0001')->call('showView', 'month')->assertSet('month', '2027-02')
            ->call('today')->assertSet('month', '')->assertSet('week', '');
        $page->set('week', '2027-13-99')->assertSet('week', '')->call('showView', 'nonsense')->assertSet('view', 'month');
    }
}
