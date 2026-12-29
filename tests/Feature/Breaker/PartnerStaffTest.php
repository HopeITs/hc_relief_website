<?php

namespace Tests\Feature\Breaker;

use App\Livewire\Payouts\Lists;
use App\Models\Account;
use App\Services\Accounts\AccountManager;
use App\Services\Distributions\ListDirectory;
use App\Services\Distributions\Setup\DistributionSetup;
use App\Services\FamilyCards\QrReceipts;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/** Partner staff: receipts on the lists of their own partners only, nothing else. */
class PartnerStaffTest extends BreakerCase
{
    private int $partner2;

    private int $c;

    private Account $staff;

    private function twoPartners(): void
    {
        $link2 = $this->newLink('جهة ثانية');
        $this->partner2 = app(DistributionSetup::class)->addPartner($this->admin, $this->center, $this->dist, $link2);
        $this->c = $this->family('C', $link2);
        $this->approved();
        $this->lists()->generate($this->admin, $this->center, $this->partner2);
        $this->lists()->approve($this->admin, $this->center, $this->partner2);
        $this->staff = $this->account('field', 'partner_staff', $this->center);
        $partnerId = (int) DB::table('partner_programs as pp')->join('distribution_partners as dp', 'dp.partner_program_id', '=', 'pp.id')->where('dp.id', $this->partner)->value('pp.partner_id');
        DB::table('account_partner_links')->insert(['account_id' => $this->staff->id, 'center_id' => $this->center, 'partner_id' => $partnerId, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_staff_reads_and_receives_only_on_their_partner(): void
    {
        $this->twoPartners();
        $h = $this->receipts()->header($this->staff, $this->center, $this->partner);
        $this->assertTrue($h->can_receive);
        $this->assertFalse($h->can_approve_receipt);
        $this->assertSame('ok', $this->outcome(fn () => $this->receive($this->a, $this->staff)));
        $this->assertSame(1, (int) DB::table('payout_list_items')->where('family_id', $this->a)->value('is_received'));

        $this->assertSame('http:403', $this->outcome(fn () => $this->receipts()->header($this->staff, $this->center, $this->partner2)));
        $this->assertSame('http:403', $this->outcome(fn () => $this->receipts()->page($this->staff, $this->center, $this->partner2)));
        $this->assertSame('http:403', $this->outcome(fn () => $this->receive($this->c, $this->staff, $this->partner2)));
        $this->assertSame(0, (int) DB::table('payout_list_items')->where('family_id', $this->c)->value('is_received'));
    }

    public function test_staff_scans_only_for_their_own_partner(): void
    {
        $this->twoPartners();
        $scan = app(QrReceipts::class);
        $this->assertSame([$this->partner], $scan->openLists($this->staff)->pluck('id')->map(fn ($i) => (int) $i)->all());
        $this->assertSame([$this->partner2, $this->partner], $scan->openLists($this->admin)->pluck('id')->map(fn ($i) => (int) $i)->sortDesc()->values()->all());
        $this->assertSame(['status' => 'none'], $scan->scan($this->staff, 'C'), 'a family of another partner is not named');
        $this->assertSame(0, (int) DB::table('payout_list_items')->where('family_id', $this->c)->value('is_received'));
        $this->assertSame('received', $scan->scan($this->staff, 'A')['status']);
    }

    public function test_a_card_is_scanned_on_the_list_itself(): void
    {
        $this->twoPartners();
        $page = fn (Account $who, ?int $list = null) => Livewire::actingAs($who)->test(Lists::class, ['center' => $this->center, 'partner' => $list ?? $this->partner]);
        $page($this->staff)->call('scanCard', 'A')->assertSet('scanned.status', 'received')->call('scanCard', 'A')->assertSet('scanned.status', 'already')->call('scanCard', 'nothing')->assertSet('scanned.status', 'unknown');
        $page($this->admin)->call('scanCard', 'C')->assertSet('scanned.status', 'not_here')->assertSee('ليست في هذه القائمة');
        $this->assertSame(0, (int) DB::table('payout_list_items')->where('family_id', $this->c)->value('is_received'), 'a card of another list is not received from here');
        $page($this->admin)->call('openReceive', $this->b)->call('scanCard', 'B')->assertSet('scanned', null);
        $this->assertSame(0, (int) DB::table('payout_list_items')->where('family_id', $this->b)->value('is_received'), 'an open window waits for its own answer');
        $page($this->account('looks', 'viewer', $this->center))->call('scanCard', 'B')->assertForbidden();
        $this->receipts()->approveReceipt($this->admin, $this->center, $this->partner);
        $page($this->admin)->call('scanCard', 'B')->assertForbidden();
    }

    public function test_staff_cannot_approve_generate_add_late_or_reopen(): void
    {
        $this->twoPartners();
        foreach ([
            fn () => $this->lists()->generate($this->staff, $this->center, $this->partner),
            fn () => $this->lists()->approve($this->staff, $this->center, $this->partner),
            fn () => $this->lists()->addLate($this->staff, $this->center, $this->partner, $this->b),
            fn () => $this->receipts()->approveReceipt($this->staff, $this->center, $this->partner),
            fn () => $this->receipts()->reopenReceipt($this->staff, $this->center, $this->partner, 'سبب كاف'),
            fn () => $this->lists()->removeFromDraft($this->staff, $this->center, $this->partner, $this->a),
        ] as $i => $action) {
            $this->assertSame('http:403', $this->outcome($action), 'action #'.$i);
        }
        $this->assertSame(1, (int) DB::table('distribution_partners')->where('id', $this->partner)->value('list_approved'));
    }

    public function test_an_account_without_a_link_sees_nothing(): void
    {
        $this->twoPartners();
        $lost = $this->account('lost', 'partner_staff', $this->center);
        $this->assertSame('http:403', $this->outcome(fn () => $this->receipts()->header($lost, $this->center, $this->partner)));
        $this->assertSame([], app(ListDirectory::class)->view($lost, $this->center, [])['rows']->items());
    }

    public function test_the_directory_shows_only_their_lists(): void
    {
        $this->twoPartners();
        $out = app(ListDirectory::class)->view($this->staff, $this->center, []);
        $this->assertSame([$this->partner], collect($out['rows']->items())->pluck('id')->map(fn ($id) => (int) $id)->all());
        $this->assertCount(1, $out['partners']);
        $this->assertSame('http:404', $this->outcome(fn () => app(ListDirectory::class)->view($this->staff, $this->center, ['partner' => [(string) DB::table('partner_programs')->where('id', DB::table('distribution_partners')->where('id', $this->partner2)->value('partner_program_id'))->value('partner_id')]])));
    }

    public function test_pages_staff_lands_on_their_lists_and_is_refused_elsewhere(): void
    {
        $this->twoPartners();
        $this->actingAs($this->staff)->get('/ar')->assertOk()->assertSee(__('desk.w.partner_lists'))->assertSee(route('distribution-lists.index', ['locale' => 'ar']), false);
        $this->actingAs($this->staff)->get('/ar/distribution-lists')->assertOk();
        $this->actingAs($this->staff)->get("/ar/distributions/{$this->center}/{$this->partner}")->assertOk();
        $this->actingAs($this->staff)->get("/ar/distributions/{$this->center}/{$this->partner2}")->assertForbidden();
        $this->actingAs($this->staff)->get("/ar/distributions/{$this->center}/{$this->partner}/print")->assertOk();
        $this->actingAs($this->staff)->get("/ar/distributions/{$this->center}/{$this->partner2}/print")->assertForbidden();
        $this->actingAs($this->staff)->get('/ar/distributions')->assertForbidden();
        $this->actingAs($this->staff)->get('/ar/families')->assertForbidden();
        foreach (['reports/finance', 'reports', 'people', 'visits', 'partners', 'balances', 'budgets', 'complaints', 'distributions/calendar', 'distributions/scales', 'distributions/catalogue', 'admin/accounts', 'admin/audit', 'search'] as $path) {
            $status = $this->actingAs($this->staff)->get('/ar/'.$path)->getStatusCode();
            $this->assertContains($status, [403, 404], $path.' answered '.$status);
        }
    }

    public function test_an_administrator_must_link_at_least_one_partner_to_partner_staff(): void
    {
        $partnerId = (int) DB::table('partner_programs')->where('id', $this->link)->value('partner_id');
        $base = ['name' => 'موظف', 'username' => 'staff1', 'email' => '', 'is_active' => true, 'password' => 'Str0ng-pass-1234', 'password_confirmation' => 'Str0ng-pass-1234', 'grants' => [$this->center => ['partner_staff']]];
        $this->assertArrayHasKey('partner_links', $this->errors(fn () => app(AccountManager::class)->save($this->admin, null, $base + ['partner_links' => [$this->center => []]])));
        $account = app(AccountManager::class)->save($this->admin, null, $base + ['partner_links' => [$this->center => [$partnerId]]]);
        $this->assertSame([$partnerId], DB::table('account_partner_links')->where('account_id', $account->id)->pluck('partner_id')->map(fn ($v) => (int) $v)->all());
        // Changing the role away from partner_staff drops the links.
        app(AccountManager::class)->save($this->admin, $account->id, ['name' => 'موظف', 'username' => 'staff1', 'email' => '', 'is_active' => true, 'grants' => [$this->center => ['viewer']], 'partner_links' => [$this->center => [$partnerId]]]);
        $this->assertSame(0, DB::table('account_partner_links')->where('account_id', $account->id)->count());
    }
}
