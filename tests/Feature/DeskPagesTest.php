<?php

namespace Tests\Feature;

use App\Livewire\Desk\Active;
use App\Livewire\Desk\AidHistory;
use App\Models\Account;
use App\Services\Desk\DeskCards;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
        $this->program = (int) DB::table('programs')->where('code', 'F2F')->value('id');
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
        $a = $this->family('A1', 'سامر', '2026-03-05');
        $this->family('A2', 'ليلى', '2025-12-01', active: false);
        $this->family('A3', 'نادر');
        $this->receipt($a, 'Jan', '2026-04-10', '50.00');
        $this->receipt($a, 'Feb', '2026-05-10', '70.00');
        $this->receipt($a, 'Mar', '2026-06-10', '99.00', received: false);

        Livewire::actingAs($this->admin)->test(Active::class)->assertSee('A1')->assertDontSee('A2')->assertDontSee('A3')->assertSee('سامر')->assertSee('2026-03')
            ->assertSee('2026-04-10')->assertSee('2026-05-10')->assertSee('120');
    }

    public function test_first_aid_prefers_the_stored_date_and_the_filters_work(): void
    {
        $a = $this->family('B1', 'أحمد', '2026-03-05', first: '2026-03-20');
        $b = $this->family('B2', 'منى', '2026-04-02');
        $this->receipt($b, 'Jan', '2026-05-01', '10.00');
        $this->family('B3', 'رنا', '2026-04-15');

        $c = Livewire::actingAs($this->admin)->test(Active::class)->assertSee('2026-03-20');
        $c->set('filters.month', '2026-04')->assertSee('B2')->assertSee('B3')->assertDontSee('B1');
        $c->set('filters', ['aid' => 'none'])->assertSee('B3')->assertDontSee('B2')->assertDontSee('B1');
        $c->set('filters', ['aid' => 'received'])->assertSee('B1')->assertSee('B2')->assertDontSee('B3');
        $c->set('filters', [])->set('search', 'منى')->assertSee('B2')->assertDontSee('B1');
    }

    public function test_aid_history_shows_only_received_items_newest_first(): void
    {
        $a = $this->family('C1', 'سامر', '2026-03-05');
        $this->receipt($a, 'OldDist', '2026-01-10', '10.00');
        $this->receipt($a, 'NewDist', '2026-02-10', '20.00');
        $this->receipt($a, 'LastYear', '2025-02-10', '5.00');
        $this->receipt($a, 'Pending', '2026-03-10', '30.00', received: false);

        Livewire::actingAs($this->admin)->test(AidHistory::class)->assertSeeInOrder(['NewDist', 'OldDist'])->assertDontSee('Pending')
            ->set('filters.year', '2026')->assertSee('NewDist')->assertDontSee('LastYear')->set('filters', ['year' => '2025'])->assertDontSee('NewDist')->assertSee('LastYear');
    }

    public function test_pages_follow_capabilities_and_centers(): void
    {
        $other = $this->secondCenter();
        $outsider = $this->account('outsider', 'administrator', $other);
        $f = $this->family('D1', 'سامر', '2026-03-05');
        $this->receipt($f, 'Mine', '2026-01-10', '10.00');

        Livewire::actingAs($outsider)->test(Active::class)->assertDontSee('D1');
        Livewire::actingAs($outsider)->test(AidHistory::class)->assertDontSee('Mine');
        $nobody = $this->account('nobody', null);
        $this->actingAs($nobody)->get('/ar/families/active')->assertForbidden();
        $this->actingAs($nobody)->get('/ar/families/aid-history')->assertForbidden();
        $this->actingAs($this->admin)->get('/ar/families/active')->assertOk();
        $this->actingAs($this->admin)->get('/ar/families/aid-history')->assertOk();
    }

    public function test_amounts_need_the_distribution_capability(): void
    {
        $a = $this->family('E1', 'سامر', '2026-03-05');
        $this->receipt($a, 'Jan', '2026-04-10', '50.00');
        $viewer = $this->account('reader', 'administrator', $this->center);
        DB::table('account_center_capabilities')->where('account_id', $viewer->id)->where('capability', 'distributions.view')->delete();

        Livewire::actingAs($viewer)->test(Active::class)->assertSee('E1')->assertDontSee(__('desk.cols.aid_total'));
        $this->actingAs($viewer)->get('/ar/families/aid-history')->assertForbidden();
    }

    public function test_desk_cards_count_the_work_of_this_account_and_center(): void
    {
        $f = $this->family('F1', 'سامر', '2026-03-05');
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
    }

    public function test_home_shows_only_cards_the_role_may_open(): void
    {
        $finance = $this->account('fin', 'finance', $this->center);
        $keys = collect(app(DeskCards::class)->for($finance, $this->center))->pluck('key')->all();
        $this->assertContains('lists_pending', $keys);
        $this->assertNotContains('denied_today', $keys);
        $this->assertNotContains('unassigned_complaints', $keys);

        $this->actingAs($this->admin)->get('/ar')->assertSee('data-desk="active_families"', false)->assertSee('/ar/families/active', false);
    }
}
