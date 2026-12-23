<?php

namespace Tests\Feature;

use App\Livewire\Payouts\Lists;
use App\Models\Account;
use App\Services\Distributions\Setup\DistributionSetup;
use App\Services\Distributions\Setup\PayoutScales;
use App\Services\Payouts\PayoutLists;
use App\Services\Payouts\PayoutReceipts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class PayoutReceiptsTest extends TestCase
{
    use RefreshDatabase;

    private int $center;

    private Account $admin;

    private int $partner;

    private int $a;

    private int $b;

    protected function setUp(): void
    {
        parent::setUp();
        $this->center = $this->seedBase();
        $this->admin = $this->account('boss', 'administrator', $this->center);
        $program = (int) DB::table('programs')->where('code', 'CP')->value('id');
        $pid = (int) DB::table('partners')->insertGetId(['center_id' => $this->center, 'name_ar' => 'كنيسة الأمل', 'partner_group_id' => DB::table('partner_groups')->value('id'), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $link = (int) DB::table('partner_programs')->insertGetId(['center_id' => $this->center, 'partner_id' => $pid, 'program_id' => $program, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $scale = app(PayoutScales::class)->save($this->admin, $this->center, null, ['name' => 'سلّم', 'steps' => [['members_count' => 2, 'amount' => '10']]]);
        $dist = app(DistributionSetup::class)->save($this->admin, $this->center, null, ['name' => 'نقدي', 'kind' => 'cash', 'program_id' => $program, 'distributed_on' => '2026-12-20', 'exchange_rate' => '1', 'payout_scale_id' => $scale, 'notes' => '', 'items' => [], 'budget_id' => $this->budgetFor($this->center, 'cash', $program)]);
        $this->partner = app(DistributionSetup::class)->addPartner($this->admin, $this->center, $dist, $link);
        $this->a = $this->family('A', $link);
        $this->b = $this->family('B', $link);
    }

    private function family(string $code, int $link): int
    {
        $id = (int) DB::table('families')->insertGetId(['center_id' => $this->center, 'code' => $code, 'created_at' => now(), 'updated_at' => now()]);
        foreach ([0, 1] as $i) {
            $p = (int) DB::table('people')->insertGetId(['center_id' => $this->center, 'first_name' => 'فرد'.$i, 'last_name' => $code, 'is_beneficiary' => true, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('family_members')->insert(['center_id' => $this->center, 'family_id' => $id, 'person_id' => $p, 'is_receiver' => $i === 0, 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('family_enrollments')->insert(['center_id' => $this->center, 'family_id' => $id, 'partner_program_id' => $link, 'is_active' => true, 'activated_on' => '2026-01-01', 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    private function approved(): void
    {
        app(PayoutLists::class)->generate($this->admin, $this->center, $this->partner);
        app(PayoutLists::class)->approve($this->admin, $this->center, $this->partner);
    }

    private function errors(callable $callback): array
    {
        try {
            $callback();
        } catch (ValidationException $e) {
            return $e->errors();
        }
        $this->fail('Expected a validation error.');
    }

    private function codeOf(callable $callback): int
    {
        try {
            $callback();
        } catch (HttpException $e) {
            return $e->getStatusCode();
        }
        $this->fail('Expected an HTTP error.');
    }

    public function test_manual_receipt_needs_an_approved_list_and_a_valid_date_and_the_reason_is_optional(): void
    {
        $svc = app(PayoutReceipts::class);
        $clerk = $this->account('clerk', 'data_entry', $this->center);
        app(PayoutLists::class)->generate($this->admin, $this->center, $this->partner);
        $this->assertArrayHasKey('state', $this->errors(fn () => $svc->receive($clerk, $this->center, $this->partner, $this->a, ['method' => 'manual', 'reason' => 'وكيل'])));
        app(PayoutLists::class)->approve($this->admin, $this->center, $this->partner);
        $this->assertArrayHasKey('reason', $this->errors(fn () => $svc->receive($clerk, $this->center, $this->partner, $this->a, ['method' => 'manual', 'reason' => str_repeat('ا', 256)])));
        $this->assertArrayHasKey('date', $this->errors(fn () => $svc->receive($clerk, $this->center, $this->partner, $this->a, ['method' => 'manual', 'reason' => 'وكيل', 'date' => now()->addDay()->toDateString()])));
        $this->assertArrayHasKey('date', $this->errors(fn () => $svc->receive($clerk, $this->center, $this->partner, $this->a, ['method' => 'manual', 'reason' => 'وكيل', 'date' => '2026-02-30'])));
        $this->assertArrayHasKey('signature_path', $this->errors(fn () => $svc->receive($clerk, $this->center, $this->partner, $this->a, ['method' => 'signature'])));
        $this->assertArrayHasKey('method', $this->errors(fn () => $svc->receive($clerk, $this->center, $this->partner, $this->a, ['method' => 'sms'])));
        $svc->receive($clerk, $this->center, $this->partner, $this->a, ['method' => 'manual', 'reason' => 'الوكيل استلم', 'date' => '2026-12-09']);
        $row = DB::table('payout_list_items')->where('family_id', $this->a)->first();
        $this->assertTrue((bool) $row->is_received);
        $this->assertSame($clerk->id, (int) $row->received_by);
        $this->assertSame('manual', $row->receipt_method);
        $this->assertSame('الوكيل استلم', $row->manual_reason);
        $this->assertStringStartsWith('2026-12-09', $row->received_at);
        $this->assertSame('2026-12-09', DB::table('family_enrollments')->where('family_id', $this->a)->value('first_received_on'));
        $this->assertArrayHasKey('family_id', $this->errors(fn () => $svc->receive($clerk, $this->center, $this->partner, $this->a, ['method' => 'manual', 'reason' => 'مرة ثانية'])));
        $this->assertSame(404, $this->codeOf(fn () => $svc->receive($clerk, $this->center, $this->partner, 999999, ['method' => 'manual', 'reason' => 'غائبة'])));
        $this->assertDatabaseHas('account_audit_events', ['event_type' => 'payouts.received', 'subject_id' => $this->partner]);
    }

    public function test_signature_method_stores_the_path_for_t18(): void
    {
        $this->approved();
        app(PayoutReceipts::class)->receive($this->admin, $this->center, $this->partner, $this->b, ['method' => 'signature', 'signature_path' => 'signatures/1/b.png']);
        $row = DB::table('payout_list_items')->where('family_id', $this->b)->first();
        $this->assertSame(['signature', 'signatures/1/b.png', null], [$row->receipt_method, $row->signature_path, $row->manual_reason]);
    }

    public function test_receipt_approval_closes_the_list_and_needs_payouts_approve(): void
    {
        $svc = app(PayoutReceipts::class);
        $this->assertArrayHasKey('state', $this->errors(fn () => $svc->approveReceipt($this->admin, $this->center, $this->partner)));
        $this->approved();
        $this->assertSame(403, $this->codeOf(fn () => $svc->approveReceipt($this->account('clerk', 'data_entry', $this->center), $this->center, $this->partner)));
        $svc->receive($this->admin, $this->center, $this->partner, $this->a, ['method' => 'manual', 'reason' => 'سبب']);
        $svc->approveReceipt($this->admin, $this->center, $this->partner);
        $row = DB::table('distribution_partners')->find($this->partner);
        $this->assertTrue((bool) $row->receipt_approved);
        $this->assertSame($this->admin->id, (int) $row->receipt_approved_by);
        $this->assertArrayHasKey('state', $this->errors(fn () => $svc->receive($this->admin, $this->center, $this->partner, $this->b, ['method' => 'manual', 'reason' => 'متأخر'])));
        $this->assertArrayHasKey('state', $this->errors(fn () => $svc->approveReceipt($this->admin, $this->center, $this->partner)));
        $this->assertArrayHasKey('state', $this->errors(fn () => app(PayoutLists::class)->addLate($this->admin, $this->center, $this->partner, $this->b)));
        $this->assertSame('1', (string) $svc->header($this->admin, $this->center, $this->partner)->received);
    }

    public function test_reading_and_receiving_respect_capability_and_center(): void
    {
        $this->approved();
        $svc = app(PayoutReceipts::class);
        $viewer = $this->account('look', 'viewer', $this->center);
        $this->assertSame(2, $svc->page($viewer, $this->center, $this->partner)->total());
        $this->assertFalse($svc->header($viewer, $this->center, $this->partner)->can_receive);
        $this->assertSame(403, $this->codeOf(fn () => $svc->receive($viewer, $this->center, $this->partner, $this->a, ['method' => 'manual', 'reason' => 'سبب'])));
        $other = $this->secondCenter();
        $away = $this->account('away', 'administrator', $other);
        $this->assertSame(403, $this->codeOf(fn () => $svc->header($away, $this->center, $this->partner)));
        $this->assertSame(404, $this->codeOf(fn () => $svc->header($away, $other, $this->partner)));
        $this->assertSame('الاسم', $svc->page($viewer, $this->center, $this->partner, ['search' => 'zzz'])->total() === 0 ? 'الاسم' : 'x');
        $rows = $svc->all($viewer, $this->center, $this->partner);
        $this->assertSame(['A', 'B'], $rows->pluck('code')->all());
        $this->assertSame('فرد0 A', $rows->first()->receiver);
    }

    public function test_screen_and_print_sheet_render_in_both_languages(): void
    {
        $this->approved();
        $clerk = $this->account('clerk', 'data_entry', $this->center);
        $this->actingAs($clerk);
        $this->get("/ar/distributions/{$this->center}/{$this->partner}")->assertOk()->assertSee('قائمة الصرف')->assertSee('A')->assertSee('تأكيد الاستلام');
        $this->get("/en/distributions/{$this->center}/{$this->partner}")->assertOk()->assertSee('Payout list')->assertSee('dir="ltr"', false);
        $this->get("/ar/distributions/{$this->center}/{$this->partner}/print")->assertOk()->assertSee('نقدي')->assertSee('كنيسة الأمل')->assertSee('التوقيع')->assertSee('20.00');
        $this->assertDatabaseHas('account_audit_events', ['event_type' => 'payouts.printed', 'subject_id' => $this->partner]);
        $this->actingAs($this->account('nobody', null, $this->center))->get("/ar/distributions/{$this->center}/{$this->partner}")->assertForbidden();
        $this->actingAs($this->account('nobody2', null, $this->center))->get("/ar/distributions/{$this->center}/{$this->partner}/print")->assertForbidden();
    }

    public function test_livewire_flow_generate_approve_receive_and_close(): void
    {
        $finance = $this->account('fin', 'finance', $this->center);
        $this->actingAs($finance);
        $t = Livewire::test(Lists::class, ['center' => $this->center, 'partner' => $this->partner])->call('generate')->assertSee('A')->assertSee('B');
        $t->call('approveList')->assertSee('معتمدة');
        $t->call('openReceive', $this->a)->set('reason', str_repeat('ا', 256))->call('receive')->assertHasErrors('reason');
        $t->set('reason', 'الأب مسافر')->call('receive')->assertHasNoErrors()->assertSee('الأب مسافر');
        $this->assertTrue((bool) DB::table('payout_list_items')->where('family_id', $this->a)->value('is_received'));
        $t->call('approveReceipt')->assertSee('مغلقة');
        $this->assertTrue((bool) DB::table('distribution_partners')->where('id', $this->partner)->value('receipt_approved'));
    }

    public function test_select_all_pending_and_confirm_selected_manually(): void
    {
        $this->actingAs($this->account('fin', 'finance', $this->center));
        $t = Livewire::test(Lists::class, ['center' => $this->center, 'partner' => $this->partner])->call('generate')->call('approveList');
        $t->call('openReceive', $this->a)->set('reason', 'الأب مسافر')->call('receive');
        $t->call('selectAllPending');
        $this->assertSame([$this->b], array_map('intval', $t->get('selected')));
        $t->call('openBulk')->set('reason', str_repeat('ا', 256))->call('receiveSelected')->assertHasErrors('reason');
        $t->set('reason', 'قائمة ورقية')->call('receiveSelected')->assertHasNoErrors();
        $this->assertSame([], $t->get('selected'));
        $this->assertTrue((bool) DB::table('payout_list_items')->where('family_id', $this->b)->value('is_received'));
        $this->assertSame('manual', DB::table('payout_list_items')->where('family_id', $this->b)->value('receipt_method'));
    }

    public function test_deliver_all_selects_every_pending_family_and_confirms_without_a_reason(): void
    {
        $this->actingAs($this->account('fin', 'finance', $this->center));
        $t = Livewire::test(Lists::class, ['center' => $this->center, 'partner' => $this->partner])->call('generate')->call('approveList');
        $t->call('openReceive', $this->a)->set('reason', 'الأب مسافر')->call('receive');
        $t->call('deliverAll')->assertSet('bulk', true);
        $this->assertSame([$this->b], array_map('intval', $t->get('selected')));
        $t->call('receiveSelected')->assertHasNoErrors();
        $this->assertTrue((bool) DB::table('payout_list_items')->where('family_id', $this->b)->value('is_received'));
        $this->assertNull(DB::table('payout_list_items')->where('family_id', $this->b)->value('manual_reason'));
    }

    public function test_family_profile_tab_shows_receipt_details(): void
    {
        $this->approved();
        app(PayoutReceipts::class)->receive($this->admin, $this->center, $this->partner, $this->a, ['method' => 'manual', 'reason' => 'سبب', 'date' => '2026-12-09']);
        $this->actingAs($this->admin)->get("/ar/families/{$this->center}/{$this->a}?tab=payouts")->assertOk()->assertSee('2026-12-09')->assertSee('يدوي');
    }
}
