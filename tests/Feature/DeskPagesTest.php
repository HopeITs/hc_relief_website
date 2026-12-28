<?php

namespace Tests\Feature;

use App\Livewire\Desk\Active;
use App\Livewire\Desk\AidHistory;
use App\Models\Account;
use App\Services\Desk\DeskCards;
use App\Services\Desk\DeskWidgets;
use App\Support\TableTools\TableQuery;
use App\Support\TableTools\TableRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class DeskPagesTest extends TestCase
{
    use RefreshDatabase;

    private int $center;

    private Account $admin;

    private int $program;

    private int $link;

    protected function setUp(): void
    {
        parent::setUp();
        $this->center = $this->seedBase();
        $this->admin = $this->account('desk', 'administrator', $this->center);
        $this->program = (int) DB::table('programs')->where('code', 'CP')->value('id');
        $partner = (int) DB::table('partners')->insertGetId(['center_id' => $this->center, 'name_ar' => 'كنيسة س', 'partner_group_id' => DB::table('partner_groups')->value('id'), 'is_active' => true] + $this->now());
        $this->link = (int) DB::table('partner_programs')->insertGetId(['center_id' => $this->center, 'partner_id' => $partner, 'program_id' => $this->program, 'is_active' => true] + $this->now());
    }

    private function now(): array
    {
        return ['created_at' => now(), 'updated_at' => now()];
    }

    private function family(string $code, string $name, ?string $activated = null, bool $active = true, ?string $first = null): int
    {
        $f = (int) DB::table('families')->insertGetId(['center_id' => $this->center, 'code' => $code, 'created_by' => $this->admin->id] + $this->now());
        $p = (int) DB::table('people')->insertGetId(['center_id' => $this->center, 'first_name' => $name, 'created_by' => $this->admin->id] + $this->now());
        DB::table('family_members')->insert(['center_id' => $this->center, 'family_id' => $f, 'person_id' => $p, 'is_receiver' => true] + $this->now());
        $activated !== null && DB::table('family_enrollments')->insert(['center_id' => $this->center, 'family_id' => $f, 'partner_program_id' => $this->link, 'is_active' => $active, 'activated_on' => $activated, 'first_received_on' => $first] + $this->now());

        return $f;
    }

    private function receipt(int $family, string $name, string $on, string $amount, bool $received = true, bool $approved = true): int
    {
        $d = (int) DB::table('distributions')->insertGetId(['center_id' => $this->center, 'name' => $name, 'kind' => 'cash', 'distributed_on' => $on, 'program_id' => $this->program] + $this->now());
        $dp = (int) DB::table('distribution_partners')->insertGetId(['center_id' => $this->center, 'distribution_id' => $d, 'partner_program_id' => $this->link, 'list_approved' => $approved] + $this->now());
        DB::table('payout_list_items')->insert(['center_id' => $this->center, 'distribution_partner_id' => $dp, 'family_id' => $family, 'members_count' => 3, 'amount' => $amount, 'is_received' => $received, 'received_at' => $received ? $on.' 10:00:00' : null] + $this->now());

        return $d;
    }

    public function test_active_page_lists_only_active_links_with_first_and_last_aid(): void
    {
        $a = $this->family('Q-A1', 'سامر', '2026-03-05');
        $this->family('Q-A2', 'ليلى', '2025-12-01', active: false);
        $this->family('Q-A3', 'نادر');
        $this->receipt($a, 'Jan', '2026-04-10', '50.00');
        $this->receipt($a, 'Feb', '2026-05-10', '70.00');
        $this->receipt($a, 'Mar', '2026-06-10', '99.00', received: false);

        Livewire::actingAs($this->admin)->test(Active::class)->assertSee('Q-A1')->assertDontSee('Q-A2')->assertDontSee('Q-A3')->assertSee('سامر')->assertSee('2026-03')
            ->assertSee('2026-04-10')->assertSee('2026-05-10')->assertSee('120');
    }

    public function test_first_aid_prefers_the_stored_date_and_the_filters_work(): void
    {
        $a = $this->family('Q-B1', 'أحمد', '2026-03-05', first: '2026-03-20');
        $b = $this->family('Q-B2', 'منى', '2026-04-02');
        $this->receipt($b, 'Jan', '2026-05-01', '10.00');
        $this->family('Q-B3', 'رنا', '2026-04-15');

        $c = Livewire::actingAs($this->admin)->test(Active::class)->assertSee('2026-03-20');
        $c->set('filters.month', '2026-04')->assertSee('Q-B2')->assertSee('Q-B3')->assertDontSee('Q-B1');
        $c->set('filters', ['aid' => 'none'])->assertSee('Q-B3')->assertDontSee('Q-B2')->assertDontSee('Q-B1');
        $c->set('filters', ['aid' => 'received'])->assertSee('Q-B1')->assertSee('Q-B2')->assertDontSee('Q-B3');
        $c->set('filters', [])->set('search', 'منى')->assertSee('Q-B2')->assertDontSee('Q-B1');
    }

    public function test_aid_history_shows_only_received_items_newest_first(): void
    {
        $a = $this->family('Q-C1', 'سامر', '2026-03-05');
        $this->receipt($a, 'OldDist', '2026-01-10', '10.00');
        $this->receipt($a, 'NewDist', '2026-02-10', '20.00');
        $this->receipt($a, 'LastYear', '2025-02-10', '5.00');
        $this->receipt($a, 'Pending', '2026-03-10', '30.00', received: false);

        Livewire::actingAs($this->admin)->test(AidHistory::class)->assertSeeInOrder(['NewDist', 'OldDist'])->assertDontSee('Pending')
            ->set('filters.year', '2026')->assertSee('NewDist')->assertDontSee('LastYear')->set('filters', ['year' => '2025'])->assertDontSee('NewDist')->assertSee('LastYear');
    }

    public function test_a_payout_row_without_a_family_still_shows_in_its_list_and_in_the_aid_history(): void
    {
        $d = (int) DB::table('distributions')->insertGetId(['center_id' => $this->center, 'name' => 'Archive', 'kind' => 'cash', 'distributed_on' => '2022-05-01', 'program_id' => $this->program] + $this->now());
        $dp = (int) DB::table('distribution_partners')->insertGetId(['center_id' => $this->center, 'distribution_id' => $d, 'partner_program_id' => $this->link, 'list_approved' => true] + $this->now());
        foreach ([[true, '40.00', 1], [false, '5.00', 2]] as [$received, $amount, $legacy]) {
            DB::table('payout_list_items')->insert(['center_id' => $this->center, 'distribution_partner_id' => $dp, 'family_id' => null, 'legacy_id' => $legacy, 'members_count' => 2, 'amount' => $amount, 'is_received' => $received, 'received_at' => $received ? '2022-05-02 10:00:00' : null] + $this->now());
        }

        Livewire::actingAs($this->admin)->test(AidHistory::class)->assertSee('Archive')->assertSee(__('payouts.no_family'));
        $this->actingAs($this->admin)->get("/ar/distributions/{$this->center}/{$dp}")->assertOk()->assertSee('عائلة غير مسجلة')->assertSee('40.00')->assertDontSee('openReceive(', false);
        $this->actingAs($this->admin)->get("/ar/distributions/{$this->center}/{$dp}/print")->assertOk()->assertSee('عائلة غير مسجلة');
    }

    /** The pages read ids first, hint the join order and count some lists another way: the rows must be those of the plain query. */
    public function test_every_list_pages_the_same_rows_as_its_plain_query(): void
    {
        foreach (['Q-P1' => 'سامر', 'Q-P2' => 'ليلى', 'Q-P3' => 'نادر'] as $code => $name) {
            $f = $this->family($code, $name, '2026-03-05');
            $this->receipt($f, 'D-'.$code, '2026-04-1'.substr($code, -1), '5'.substr($code, -1).'.00');
            $this->receipt($f, 'E-'.$code, '2026-02-1'.substr($code, -1), '9.00');
        }
        $deleted = $this->family('Q-P9', 'محذوفة');
        $this->receipt($deleted, 'Gone', '2026-05-01', '1.00');
        DB::table('families')->where('id', $deleted)->update(['deleted_at' => now()]);

        foreach (TableRegistry::LISTS as $class) {
            foreach ([[], ['search' => 'Q-P'], ['sort' => 'code', 'dir' => 'desc']] as $state) {
                $table = app(TableQuery::class)->prepare($this->admin, app($class), $state);
                foreach ([1, 2] as $page) {
                    Paginator::currentPageResolver(fn () => $page);
                    $got = $table->paginate(2);
                    $this->assertSame($table->query()->count(), $got->total(), $class);
                    $this->assertEquals($table->query()->forPage($page, 2)->get()->all(), $got->getCollection()->all(), $class);
                }
            }
        }
    }

    public function test_pages_follow_capabilities_and_centers(): void
    {
        $other = $this->secondCenter();
        $outsider = $this->account('outsider', 'administrator', $other);
        $f = $this->family('Q-D1', 'سامر', '2026-03-05');
        $this->receipt($f, 'Mine', '2026-01-10', '10.00');

        Livewire::actingAs($outsider)->test(Active::class)->assertDontSee('Q-D1');
        Livewire::actingAs($outsider)->test(AidHistory::class)->assertDontSee('Mine');
        $nobody = $this->account('nobody', null);
        $this->actingAs($nobody)->get('/ar/families/active')->assertForbidden();
        $this->actingAs($nobody)->get('/ar/families/aid-history')->assertForbidden();
        $this->actingAs($this->admin)->get('/ar/families/active')->assertOk();
        $this->actingAs($this->admin)->get('/ar/families/aid-history')->assertOk();
    }

    public function test_amounts_need_the_distribution_capability(): void
    {
        $a = $this->family('Q-E1', 'سامر', '2026-03-05');
        $this->receipt($a, 'Jan', '2026-04-10', '50.00');
        $viewer = $this->account('reader', 'administrator', $this->center);
        DB::table('account_center_capabilities')->where('account_id', $viewer->id)->where('capability', 'distributions.view')->delete();

        Livewire::actingAs($viewer)->test(Active::class)->assertSee('Q-E1')->assertDontSee(__('desk.cols.aid_total'));
        $this->actingAs($viewer)->get('/ar/families/aid-history')->assertForbidden();
    }

    public function test_desk_cards_count_the_work_of_this_account_and_center(): void
    {
        $f = $this->family('Q-F1', 'سامر', '2026-03-05');
        $cid = fn (string $status, ?int $to) => DB::table('complaints')->insertGetId(['center_id' => $this->center, 'family_id' => $f, 'status' => $status, 'assigned_to' => $to, 'received_on' => now()->toDateString(), 'within_criteria' => 'not_studied'] + $this->now());
        $cid('new', $this->admin->id);
        $cid('under_review', null);
        $cid('closed', $this->admin->id);
        $this->receipt($f, 'Pend', now()->toDateString(), '5.00', received: false, approved: false);

        $cards = collect(app(DeskCards::class)->for($this->admin, $this->center))->pluck('count', 'key');
        $this->assertSame(1, $cards['my_complaints']);
        $this->assertSame(1, $cards['unassigned_complaints']);
        $this->assertSame(1, $cards['lists_pending']);
        $this->assertSame(1, $cards['active_families']);
        $this->assertSame(0, $cards['receipts_month']);
        $this->assertSame(0, app(DeskCards::class)->for($this->admin, $this->secondCenter()) === [] ? 0 : 1);

        $waiting = app(DeskCards::class)->waiting($this->admin, $this->center);
        $this->assertSame(['complaint', 'complaint'], array_column($waiting, 'type'));
        $this->assertSame('Q-F1', $waiting[0]['code']);
        $this->actingAs($this->admin)->get('/ar')->assertOk()->assertSee(__('desk.w.tasks'))->assertSee('Q-F1');
    }

    public function test_home_shows_only_cards_the_role_may_open(): void
    {
        $finance = $this->account('fin', 'finance', $this->center);
        $keys = collect(app(DeskCards::class)->for($finance, $this->center))->pluck('key')->all();
        $this->assertContains('lists_pending', $keys);
        $this->assertNotContains('denied_today', $keys);
        $this->assertNotContains('unassigned_complaints', $keys);

        $this->actingAs($this->admin)->get('/ar')->assertSee(__('desk.w.active_families'))->assertSee('/ar/families/active', false);
    }

    public function test_the_active_families_number_equals_the_page_it_opens(): void
    {
        $this->family('Q-G1', 'سامر', '2026-03-05');
        $this->family('Q-G2', 'ليلى', '2026-03-05');
        $gone = $this->family('Q-G3', 'نادر', '2026-03-05');
        DB::table('families')->where('id', $gone)->update(['deleted_at' => now()]);
        $ended = $this->family('Q-G4', 'هدى', '2026-03-05');
        DB::table('family_enrollments')->where('family_id', $ended)->update(['is_active' => false]);

        $this->assertSame(2, app(DeskWidgets::class)->stat('active_families', $this->admin, $this->center)['value']);
        $this->actingAs($this->admin)->get('/ar/families/active')->assertSee('Q-G1')->assertSee('Q-G2')->assertDontSee('Q-G3')->assertDontSee('Q-G4');
    }
}
