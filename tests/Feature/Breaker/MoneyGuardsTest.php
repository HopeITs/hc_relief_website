<?php

namespace Tests\Feature\Breaker;

use App\Services\Budgets\PartnerBalances;
use App\Services\Distributions\Setup\DistributionSetup;
use App\Services\Distributions\Setup\PayoutScales;
use Illuminate\Support\Facades\DB;

/** Guards found by the adversarial pass on the distribution lifecycle: money must not move after approval or after a year is closed. */
class MoneyGuardsTest extends BreakerCase
{
    private function setupInput(array $over = []): array
    {
        return array_merge(['name' => 'نقدي', 'kind' => 'cash', 'program_id' => $this->program, 'distributed_on' => '2026-12-20', 'exchange_rate' => '1', 'payout_scale_id' => $this->scale, 'notes' => '', 'items' => []], $over);
    }

    public function test_editing_a_scale_in_use_is_stored_as_a_new_scale_and_the_old_one_stays(): void
    {
        $this->approved();
        $scales = app(PayoutScales::class);
        $before = DB::table('payout_scales')->whereNull('deleted_at')->count();
        $new = $scales->save($this->admin, $this->center, $this->scale, ['name' => 'سلّم', 'steps' => [['members_count' => 2, 'amount' => '999']]]);

        $this->assertNotSame($this->scale, $new);
        $this->assertSame([$this->scale, DB::table('payout_scales')->where('id', $new)->value('name')], $scales->forked);
        $this->assertSame($before + 1, DB::table('payout_scales')->whereNull('deleted_at')->count());
        $this->assertSame('10.00', DB::table('payout_scale_steps')->where('payout_scale_id', $this->scale)->whereNull('deleted_at')->value('amount'), 'the old scale keeps its amounts');
        $this->assertSame('999.00', DB::table('payout_scale_steps')->where('payout_scale_id', $new)->whereNull('deleted_at')->value('amount'));
        $this->assertSame($this->scale, (int) DB::table('distributions')->where('id', $this->dist)->value('payout_scale_id'), 'the distribution still points to the old scale');

        $c = $this->family('C', $this->link);
        $this->lists()->addLate($this->admin, $this->center, $this->partner, $c);
        $this->assertSame('10.00', DB::table('payout_list_items')->where('family_id', $c)->value('amount'), 'a late family is priced like the rest of the frozen list');
    }

    public function test_renaming_a_scale_in_use_without_changing_amounts_edits_it_in_place(): void
    {
        $this->approved();
        $scales = app(PayoutScales::class);
        $id = $scales->save($this->admin, $this->center, $this->scale, ['name' => 'اسم جديد', 'steps' => [['members_count' => 2, 'amount' => '10']]]);
        $this->assertSame($this->scale, $id);
        $this->assertNull($scales->forked);
    }

    public function test_a_late_family_cannot_join_a_list_of_a_closed_year(): void
    {
        $this->approved();
        $partnerId = (int) DB::table('partner_programs')->where('id', $this->link)->value('partner_id');
        app(PartnerBalances::class)->closeYear($this->admin, $this->center, $partnerId, 2026);
        $c = $this->family('C', $this->link);
        $this->assertSame('validation:state', $this->outcome(fn () => $this->lists()->addLate($this->admin, $this->center, $this->partner, $c)));
    }

    public function test_the_date_cannot_leave_or_enter_a_closed_year(): void
    {
        $this->approved();
        $this->receive($this->a);
        $partnerId = (int) DB::table('partner_programs')->where('id', $this->link)->value('partner_id');
        app(PartnerBalances::class)->setFigures($this->admin, $this->center, $this->partner, ['received_amount' => '100']);
        app(PartnerBalances::class)->closeYear($this->admin, $this->center, $partnerId, 2026);
        $out = $this->outcome(fn () => app(DistributionSetup::class)->save($this->admin, $this->center, $this->dist, $this->setupInput(['distributed_on' => '2027-01-02'])));
        $this->assertSame('validation:distributed_on', $out);
        // A change inside the same year is still fine.
        $this->assertSame('ok', $this->outcome(fn () => app(DistributionSetup::class)->save($this->admin, $this->center, $this->dist, $this->setupInput(['distributed_on' => '2026-12-28']))));
    }

    public function test_the_exchange_rate_of_an_approved_cash_distribution_does_not_change_without_a_foreign_budget(): void
    {
        $this->approved();
        $out = $this->outcome(fn () => app(DistributionSetup::class)->save($this->admin, $this->center, $this->dist, $this->setupInput(['exchange_rate' => '15000'])));
        $this->assertStringStartsWith('validation', $out);
    }
}
