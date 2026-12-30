<?php

namespace Tests\Feature;

use App\Livewire\Desk\Board;
use App\Livewire\Desk\Follow;
use App\Livewire\Entry\FamilyEntry;
use App\Models\Account;
use App\Services\Desk\DeskFollows;
use App\Services\Desk\DeskStart;
use App\Services\Desk\DeskWidgets;
use App\Services\Entry\Drafts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/** R24: "start here", cards dragged and sized, followed records and a first desk for every kind of work. */
class DeskStartTest extends TestCase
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

    private function visit(int $family, string $day): int
    {
        return $this->add('visits', ['family_id' => $family, 'visit_type_id' => DB::table('visit_types')->where('code', '<>', 'me')->value('id'), 'name' => 'Story', 'state' => 'scheduled', 'scheduled_on' => $day]);
    }

    /** @return array{0: int, 1: int, 2: int} partner, distribution, list */
    private function partnerList(string $name, string $day, array $list = []): array
    {
        $partner = $this->add('partners', ['name_ar' => $name, 'is_active' => true]);
        $link = $this->add('partner_programs', ['partner_id' => $partner, 'program_id' => DB::table('programs')->value('id'), 'is_active' => true]);
        $distribution = $this->add('distributions', ['name' => 'توزيعة '.$name, 'kind' => 'cash', 'distributed_on' => '2026-12-10']);
        $id = $this->add('distribution_partners', $list + ['distribution_id' => $distribution, 'partner_program_id' => $link]);
        $this->add('distribution_slots', ['distribution_partner_id' => $id, 'slot_date' => $day, 'slot_time' => '10:00 AM', 'start_time' => '10:00']);

        return [$partner, $distribution, $id];
    }

    private function start(Account $who): array
    {
        return app(DeskStart::class)->tasks(app(DeskWidgets::class)->tasks($who, $this->center));
    }

    private function saved(Account $who): object
    {
        return DB::table('account_desk_layouts')->where('account_id', $who->id)->first();
    }

    public function test_start_here_holds_three_tasks_by_urgency_with_a_reason_and_only_what_the_account_can_do(): void
    {
        $family = $this->family('T0001');
        $this->visit($family, '2026-12-02');
        $this->visit($family, '2026-12-03');
        $this->visit($family, '2026-12-15');
        $this->add('complaints', ['family_id' => $family, 'received_on' => '2026-12-05', 'description' => 'نص', 'status' => 'new', 'follow_up_on' => '2026-12-11']);
        $this->partnerList('كنيسة', '2026-12-13');

        $start = $this->start($this->admin);
        $this->assertSame(['visit_due', 'complaint_unassigned', 'slot_unapproved'], array_column($start, 'kind'));
        $this->assertSame(['overdue', 'overdue', 'week'], array_column($start, 'bucket'));
        $this->assertSame([1, 0, 0], array_column($start, 'more'));
        $this->assertStringContainsString('منذ 10 أيام', $start[0]['why']);
        $this->assertStringContainsString('2026-12-11', $start[1]['why']);
        $this->assertStringContainsString('2026-12-13', $start[2]['why']);

        $this->actingAs($this->admin)->get('/ar')->assertOk()->assertSeeInOrder([__('desk.start'), $start[0]['why'], __('desk.action_visit')]);
        // A viewer sees the same dates but none of them is work it can do.
        $viewer = $this->account('reader', 'viewer', $this->center);
        $this->assertNotSame([], app(DeskWidgets::class)->tasks($viewer, $this->center));
        $this->assertSame([], $this->start($viewer));
        $this->actingAs($viewer)->get('/ar')->assertOk()->assertSee(__('desk.start_none'));
    }

    public function test_the_dates_are_today_and_tomorrow_and_partner_staff_get_only_their_own(): void
    {
        [$mine, , $list] = $this->partnerList('شريكي', '2026-12-13', ['list_approved' => true]);
        $this->partnerList('غيري', '2026-12-12');
        $this->partnerList('لاحق', '2026-12-14');
        $this->add('payout_list_items', ['distribution_partner_id' => $list, 'family_id' => $this->family('T0002'), 'members_count' => 3, 'is_received' => false]);
        $names = fn (Account $who) => array_map(fn ($day) => $day->pluck('title')->all(), app(DeskStart::class)->dates($who, $this->center));
        $this->assertSame(['2026-12-12' => ['غيري'], '2026-12-13' => ['شريكي']], $names($this->admin));

        $staff = $this->account('p_staff', 'partner_staff', $this->center);
        $this->add('account_partner_links', ['account_id' => $staff->id, 'partner_id' => $mine]);
        $this->assertSame(['2026-12-12' => [], '2026-12-13' => ['شريكي']], $names($staff));
        $this->assertSame(['receive'], array_column($this->start($staff), 'kind'));
        $this->actingAs($staff)->get('/ar')->assertOk()->assertSee(__('desk.w.partner_share'))->assertSee(__('desk.action_deliver'))->assertDontSee('غيري');
    }

    public function test_each_kind_of_work_starts_with_its_own_cards_and_a_saved_desk_opens_as_it_was(): void
    {
        foreach (['administrator' => 'budgets', 'finance' => 'budgets', 'data_entry' => 'drafts', 'monitoring' => 'drafts', 'viewer' => 'find'] as $role => $card) {
            $who = $this->account('u_'.$role, $role, $this->center);
            $this->assertContains($card, app(DeskWidgets::class)->layout($who, $this->center), $role);
            $this->actingAs($who)->get('/ar')->assertOk()->assertSee(__('desk.w.'.$card));
        }
        $old = ['tasks', 'stage', 'attention', 'week', 'active_families', 'go:visits'];
        DB::table('account_desk_layouts')->insert(['account_id' => $this->admin->id, 'widgets' => json_encode($old), 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame($old, app(DeskWidgets::class)->layout($this->admin, $this->center));
        $this->actingAs($this->admin)->get('/ar')->assertOk()->assertSee(__('desk.w.week'));
        $this->assertSame($old, json_decode($this->saved($this->admin)->widgets, true));
    }

    public function test_cards_are_dragged_and_sized_without_touching_the_order_the_old_interface_reads(): void
    {
        DB::table('account_desk_layouts')->insert(['account_id' => $this->admin->id, 'widgets' => json_encode(['tasks', 'families_total', 'people_total', 'r:late']), 'created_at' => now(), 'updated_at' => now()]);
        $board = Livewire::actingAs($this->admin)->test(Board::class, ['center' => $this->center])->call('toggleEdit');
        $order = fn () => json_decode($this->saved($this->admin)->widgets, true);
        $board->call('place', 'tasks', 'people_total');
        $this->assertSame(['families_total', 'people_total', 'tasks', 'r:late'], $order());
        $board->call('place', 'tasks', 'families_total')->call('place', 'tasks', 'nothing')->call('place', 'tasks', 'tasks');
        $this->assertSame(['tasks', 'families_total', 'people_total', 'r:late'], $order());

        // A number has three sizes, a list two; after the widest comes the smallest.
        $size = fn (string $key) => app(DeskWidgets::class)->usable($this->admin, $this->center, [$key])[$key]['size'];
        $board->call('resize', 'families_total');
        $this->assertSame('m', $size('families_total'));
        $board->call('resize', 'families_total')->call('resize', 'families_total')->call('resize', 'tasks');
        $this->assertSame(['s', 'm'], [$size('families_total'), $size('tasks')]);
        $board->assertSeeHtml('hc-w-m hc-w-tasks');
        $this->assertSame(['tasks', 'families_total', 'people_total', 'r:late'], $order());
        Livewire::actingAs($this->admin)->test(Board::class, ['center' => $this->center])->call('resize', 'budgets')->assertStatus(422);

        $board->call('resetLayout');
        $this->assertNull($this->saved($this->admin)->card_sizes);
    }

    public function test_a_record_is_followed_from_its_page_or_the_picker_only_by_who_may_open_it(): void
    {
        [$family, [$partner, $distribution]] = [$this->family('T0003'), $this->partnerList('كنيسة المتابعة', '2026-12-20')];
        $budget = $this->add('budgets', ['name' => 'ميزانية المتابعة', 'amount' => 100, 'currency' => 'USD', 'kind' => 'cash', 'starts_on' => '2026-01-01']);
        $keys = ['f:'.$family, 'p:'.$partner, 'd:'.$distribution, 'b:'.$budget];

        $button = Livewire::actingAs($this->admin)->test(Follow::class, ['record' => $keys[0], 'center' => $this->center])->assertSee(__('desk.follow'))->call('toggle')->assertSee(__('desk.followed'));
        $this->assertContains($keys[0], app(DeskWidgets::class)->layout($this->admin, $this->center));
        $button->call('toggle');
        $this->assertNotContains($keys[0], app(DeskWidgets::class)->layout($this->admin, $this->center));

        $board = Livewire::actingAs($this->admin)->test(Board::class, ['center' => $this->center])->call('openPicker')->set('find', 'المتابعة')
            ->assertSee('كنيسة المتابعة')->assertSee('ميزانية المتابعة')->set('find', '0003')->set('find', 'T0003')->assertSeeHtml("add('{$keys[0]}')");
        foreach ($keys as $key) {
            $board->call('add', $key);
        }
        $board->call('closePicker')->assertSee('ميزانية المتابعة')->assertSee(__('desk.fact_remaining'))->assertSee(__('desk.fact_open_lists'));
        foreach (["/ar/families/{$this->center}/{$family}", "/ar/partners?center={$this->center}&partner={$partner}", "/ar/distributions?center={$this->center}&distribution={$distribution}", "/ar/budgets?center={$this->center}&budget={$budget}"] as $page) {
            $this->actingAs($this->admin)->get($page)->assertOk()->assertSeeHtml('hc-follow')->assertSee(__('desk.followed'));
        }

        // Without the money capability the budget is neither shown nor found, nor added by its key; another center's records neither.
        $viewer = $this->account('reader', 'viewer', $this->center);
        DB::table('account_desk_layouts')->insert(['account_id' => $viewer->id, 'widgets' => json_encode($keys), 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame(array_slice($keys, 0, 3), app(DeskWidgets::class)->layout($viewer, $this->center));
        $this->assertArrayNotHasKey('budget', app(DeskFollows::class)->search($viewer, $this->center, 'المتابعة'));
        Livewire::actingAs($viewer)->test(Follow::class, ['record' => $keys[3], 'center' => $this->center])->assertDontSee(__('desk.follow'))->call('toggle')->assertStatus(422);
        $staff = $this->account('p_staff', 'partner_staff', $this->center);
        $this->assertSame([], app(DeskFollows::class)->cards($staff, $this->center, $keys));
        $foreign = (int) DB::table('families')->insertGetId(['center_id' => $this->secondCenter(), 'code' => 'T0009', 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame([], app(DeskFollows::class)->cards($this->admin, $this->center, ['f:'.$foreign, 'f:0', 'x:1', 'f:1 or 1', 7]));

        // A deleted record leaves the desk; its key stays until the desk is reset.
        DB::table('families')->where('id', $family)->update(['deleted_at' => now()]);
        $this->assertNotContains($keys[0], app(DeskWidgets::class)->layout($this->admin, $this->center));
    }

    public function test_drafts_lead_back_to_what_was_not_saved_and_leave_when_they_are_discarded(): void
    {
        $entry = $this->account('typist', 'data_entry', $this->center);
        $family = $this->family('T0004');
        $page = Livewire::actingAs($entry)->test(FamilyEntry::class, ['center' => $this->center, 'family' => $family])->call('addMember');
        $drafts = app(Drafts::class)->of($entry, $this->center);
        $this->assertSame(['entry'], array_column($drafts, 'kind'));
        $this->assertStringContainsString('T0004', $drafts[0]['code']);
        $this->actingAs($entry)->get('/ar')->assertOk()->assertSee($drafts[0]['url'], false);
        // The list says where a draft is, never what is in it, and belongs to one account.
        $this->assertSame(['kind', 'center', 'family', 'at'], array_keys(array_values(Cache::get('drafts-of:'.$entry->id))[0]));
        $this->assertSame([], app(Drafts::class)->of($this->admin, $this->center));
        $this->assertSame([], app(Drafts::class)->of($entry, $this->secondCenter()));

        $page->call('discardDraft');
        $this->assertSame([], app(Drafts::class)->of($entry, $this->center));
    }
}
