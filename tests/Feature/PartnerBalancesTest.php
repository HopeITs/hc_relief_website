<?php

namespace Tests\Feature;

use App\Livewire\Balances\Index;
use App\Models\Account;
use App\Services\Budgets\PartnerBalances;
use App\Services\Payouts\PayoutReceipts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class PartnerBalancesTest extends TestCase
{
    use RefreshDatabase;

    private int $center;

    private Account $admin;

    private int $partner;

    private int $link;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-15 10:00:00'); // the criteria and the dates below are of 2026
        $this->center = $this->seedBase();
        $this->admin = $this->account('boss', 'administrator', $this->center);
        $this->partner = (int) DB::table('partners')->insertGetId(['center_id' => $this->center, 'name_ar' => 'كنيسة الأمل', 'partner_group_id' => DB::table('partner_groups')->value('id'), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->link = (int) DB::table('partner_programs')->insertGetId(['center_id' => $this->center, 'partner_id' => $this->partner, 'program_id' => DB::table('programs')->where('code', 'CP')->value('id'), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** A distribution on the partner with its money; delivered = approved cash rows marked received. */
    private function list(string $date, ?string $received, ?string $cost, array $deliveredAmounts = [], string $kind = 'cash'): int
    {
        $d = (int) DB::table('distributions')->insertGetId(['center_id' => $this->center, 'name' => 'توزيع '.$date.mt_rand(), 'kind' => $kind, 'distributed_on' => $date, 'created_at' => now(), 'updated_at' => now()]);
        $dp = (int) DB::table('distribution_partners')->insertGetId(['center_id' => $this->center, 'distribution_id' => $d, 'partner_program_id' => $this->link, 'received_amount' => $received, 'admin_cost' => $cost,
            'list_approved' => true, 'created_at' => now(), 'updated_at' => now()]);
        foreach ($deliveredAmounts as $i => $amount) {
            $f = (int) DB::table('families')->insertGetId(['center_id' => $this->center, 'code' => 'F'.$dp.'-'.$i, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('payout_list_items')->insert(['center_id' => $this->center, 'distribution_partner_id' => $dp, 'family_id' => $f, 'members_count' => 2, 'amount' => $amount, 'is_received' => $amount !== '99', 'created_at' => now(), 'updated_at' => now()]);
        }

        return $dp;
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

    public function test_remaining_is_incoming_minus_delivered_minus_admin_with_a_running_balance(): void
    {
        $this->list('2026-02-10', '1000.10', '50.05', ['100.10', '200', '99']);
        $this->list('2026-06-01', '500', null, ['150.25']);
        $this->list('2026-07-01', null, null, [], 'in_kind');
        $this->list('2025-03-01', '77', null);
        $svc = app(PartnerBalances::class);
        $y = $svc->year($this->admin, $this->center, $this->partner, 2026);
        $this->assertSame(['0.00', '1500.10', '450.35', '50.05', '999.70'], [$y['opening'], $y['incoming'], $y['delivered'], $y['admin'], $y['closing']]);
        $this->assertSame(['649.95', '999.70', '999.70'], $y['lines']->map(fn ($l) => $l->running)->all());
        $svc->adjust($this->admin, $this->center, $this->partner, 2026, '-9.70', 'تصحيح');
        $this->assertSame('990.00', $svc->year($this->admin, $this->center, $this->partner, 2026)['closing']);
        $this->assertSame('77.00', $svc->year($this->admin, $this->center, $this->partner, 2025)['closing']);
        $rows = $svc->overview($this->admin, $this->center, 2026);
        $this->assertSame(1, $rows->count());
        $this->assertSame('990.00', $rows->first()->closing);
        $this->assertSame([2026, 2025], $svc->years($this->admin, $this->center)->all());
    }

    public function test_closing_carries_part_into_the_next_year_once_and_in_order(): void
    {
        $this->list('2025-03-01', '1000', '100');
        $this->list('2026-03-01', '500', null);
        $svc = app(PartnerBalances::class);
        $this->assertArrayHasKey('year', $this->errors(fn () => $svc->closeYear($this->admin, $this->center, $this->partner, 2026)));
        $this->assertArrayHasKey('carry', $this->errors(fn () => $svc->closeYear($this->admin, $this->center, $this->partner, 2025, '900.01')));
        $svc->closeYear($this->admin, $this->center, $this->partner, 2025, '600', 'نقل جزئي');
        $row = DB::table('partner_year_closings')->first();
        $this->assertSame(['900.00', '600.00', '300.00', '0.00'], [$row->closing_balance, $row->carried_amount, $row->kept_amount, $row->opening_balance]);
        $this->assertArrayHasKey('year', $this->errors(fn () => $svc->closeYear($this->admin, $this->center, $this->partner, 2025)));
        $y = $svc->year($this->admin, $this->center, $this->partner, 2026);
        $this->assertSame(['600.00', '1100.00'], [$y['opening'], $y['closing']]);
        $svc->closeYear($this->admin, $this->center, $this->partner, 2026);
        $this->assertSame('1100.00', DB::table('partner_year_closings')->where('fiscal_year', 2026)->value('carried_amount'));
        $this->assertDatabaseHas('account_audit_events', ['event_type' => 'balances.year_closed', 'subject_id' => $this->partner]);
        $this->assertArrayHasKey('year', $this->errors(fn () => $svc->closeYear($this->admin, $this->center, $this->partner, (int) now()->year + 1)));
    }

    public function test_a_negative_remaining_carries_nothing_and_a_closed_year_is_frozen(): void
    {
        $dp = $this->list('2025-03-01', '100', '300', ['50']);
        $svc = app(PartnerBalances::class);
        $svc->closeYear($this->admin, $this->center, $this->partner, 2025);
        $row = DB::table('partner_year_closings')->first();
        $this->assertSame(['-250.00', '0.00', '-250.00'], [$row->closing_balance, $row->carried_amount, $row->kept_amount]);
        $this->assertArrayHasKey('year', $this->errors(fn () => $svc->setFigures($this->admin, $this->center, $dp, ['received_amount' => '1'])));
        $this->assertArrayHasKey('year', $this->errors(fn () => $svc->adjust($this->admin, $this->center, $this->partner, 2025, '5', 'متأخر')));
        $this->assertTrue($svc->isClosedFor($this->center, $dp));
    }

    public function test_receipts_into_a_closed_year_are_refused(): void
    {
        $dp = $this->list('2025-03-01', '100', null, ['50']);
        DB::table('payout_list_items')->update(['is_received' => false]);
        app(PartnerBalances::class)->closeYear($this->admin, $this->center, $this->partner, 2025);
        $family = (int) DB::table('payout_list_items')->value('family_id');
        $this->assertArrayHasKey('state', $this->errors(fn () => app(PayoutReceipts::class)->receive($this->admin, $this->center, $dp, $family, ['method' => 'manual', 'reason' => 'سبب', 'date' => '2025-04-01'])));
    }

    public function test_figures_and_adjustments_are_validated_audited_and_not_duplicated(): void
    {
        $dp = $this->list('2026-03-01', null, null);
        $svc = app(PartnerBalances::class);
        $this->assertArrayHasKey('received_amount', $this->errors(fn () => $svc->setFigures($this->admin, $this->center, $dp, ['received_amount' => '-5'])));
        $this->assertArrayHasKey('admin_cost', $this->errors(fn () => $svc->setFigures($this->admin, $this->center, $dp, ['admin_cost' => '1.234'])));
        $svc->setFigures($this->admin, $this->center, $dp, ['received_amount' => '1,250.5', 'admin_cost' => '']);
        $this->assertSame(['1250.50', null], [DB::table('distribution_partners')->find($dp)->received_amount, DB::table('distribution_partners')->find($dp)->admin_cost]);
        $this->assertDatabaseHas('account_audit_events', ['event_type' => 'balances.figures_changed', 'subject_id' => $dp]);
        $this->assertArrayHasKey('amount', $this->errors(fn () => $svc->adjust($this->admin, $this->center, $this->partner, 2026, '0', 'صفر')));
        $this->assertArrayHasKey('reason', $this->errors(fn () => $svc->adjust($this->admin, $this->center, $this->partner, 2026, '5', 'ab')));
        $svc->adjust($this->admin, $this->center, $this->partner, 2026, '25', 'هبة');
        $this->assertArrayHasKey('reason', $this->errors(fn () => $svc->adjust($this->admin, $this->center, $this->partner, 2026, '25', 'هبة')));
        $this->assertSame(1, DB::table('partner_balance_adjustments')->count());
        $this->assertSame('1275.50', $svc->year($this->admin, $this->center, $this->partner, 2026)['closing']);
    }

    public function test_capabilities_and_center_isolation(): void
    {
        $dp = $this->list('2026-03-01', '10', null);
        $svc = app(PartnerBalances::class);
        $viewer = $this->account('look', 'viewer', $this->center);
        $this->assertSame(403, $this->codeOf(fn () => $svc->overview($viewer, $this->center, 2026)));
        $clerk = $this->account('clerk', 'data_entry', $this->center);
        $this->assertSame('10.00', $svc->year($clerk, $this->center, $this->partner, 2026)['closing']);
        $svc->setFigures($clerk, $this->center, $dp, ['admin_cost' => '1']);
        $this->assertSame(403, $this->codeOf(fn () => $svc->adjust($clerk, $this->center, $this->partner, 2026, '5', 'سبب')));
        $this->assertSame(403, $this->codeOf(fn () => $svc->closeYear($clerk, $this->center, $this->partner, 2026)));
        $finance = $this->account('fin', 'finance', $this->center);
        $svc->adjust($finance, $this->center, $this->partner, 2026, '5', 'سبب');
        $other = $this->secondCenter();
        $away = $this->account('away', 'administrator', $other);
        $this->assertSame(404, $this->codeOf(fn () => $svc->year($away, $other, $this->partner, 2026)));
        $this->assertSame(404, $this->codeOf(fn () => $svc->setFigures($away, $other, $dp, ['admin_cost' => '1'])));
        $this->assertSame(404, $this->codeOf(fn () => $svc->closeYear($away, $other, $this->partner, 2025)));
    }

    public function test_screen_renders_and_runs_the_flow(): void
    {
        $dp = $this->list('2026-03-01', '300', '20', ['100']);
        $this->actingAs($this->admin);
        $this->get('/ar/balances?year=2026')->assertOk()->assertSee('أرصدة الشركاء')->assertSee('كنيسة الأمل')->assertSee('180.00');
        $this->get('/en/balances?year=2026')->assertOk()->assertSee('Partner balances')->assertSee('dir="ltr"', false);
        $t = Livewire::test(Index::class)->set('year', 2026)->call('select', $this->partner)->assertSee('توزيع 2026');
        $t->set("figures.$dp.admin_cost", '30')->call('saveFigures', $dp)->assertHasNoErrors();
        $this->assertSame('30.00', DB::table('distribution_partners')->find($dp)->admin_cost);
        $t->set('adjust.amount', '10')->set('adjust.reason', 'هبة')->call('addAdjustment')->assertHasNoErrors();
        $t->set('close.carry', '999999')->call('closeYear')->assertHasErrors('carry');
        $t->set('close.carry', '')->call('closeYear')->assertHasNoErrors();
        $this->assertSame('180.00', DB::table('partner_year_closings')->value('carried_amount'));
    }
}
