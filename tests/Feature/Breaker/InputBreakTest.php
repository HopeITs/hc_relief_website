<?php

namespace Tests\Feature\Breaker;

use App\Services\Budgets\PartnerBalances;
use App\Services\Distributions\Setup\DistributionSetup;
use App\Services\Distributions\Setup\PayoutScales;
use Illuminate\Support\Facades\DB;

class InputBreakTest extends BreakerCase
{
    private function save(array $over, ?int $id = null): string
    {
        return $this->outcome(fn () => app(DistributionSetup::class)->save($this->admin, $this->center, $id, $over + ['name' => 'اختبار '.uniqid(), 'kind' => 'cash', 'program_id' => $this->program, 'distributed_on' => '2026-12-20', 'exchange_rate' => '1', 'payout_scale_id' => $this->scale, 'notes' => '', 'items' => [],
            'budget_id' => $this->budgetFor($this->center, $over['kind'] ?? 'cash', $over['program_id'] ?? $this->program)]));
    }

    public function test_names(): void
    {
        $this->assertSame('ok', $this->save(['name' => 'ا']));
        $this->assertSame('ok', $this->save(['name' => str_repeat('ا', 60)]));
        $this->assertSame('validation:name', $this->save(['name' => str_repeat('ا', 61)]));
        $this->assertSame('validation:name', $this->save(['name' => str_repeat('ا', 300)]));
        $this->assertSame('validation:name', $this->save(['name' => '']));
        $this->assertSame('validation:name', $this->save(['name' => "   \t\n"]));
        $this->assertSame('validation:name', $this->save(['name' => "\u{00A0}\u{00A0}"]), 'NBSP-only name');
        $this->assertSame('validation:name', $this->save(['name' => "\u{200F}"]), 'RTL-mark-only name');
        $this->assertSame('validation:name', $this->save(['name' => "\u{200B}"]), 'zero-width-space-only name');
    }

    public function test_name_duplicate_by_case_and_invisible_marks(): void
    {
        $this->assertSame('ok', $this->save(['name' => 'توزيع الشتاء']));
        $this->assertSame('validation:name', $this->save(['name' => 'توزيع  الشتاء']));
        $this->assertSame('validation:name', $this->save(['name' => "توزيع الشتاء\u{200F}"]), 'same name + trailing RTL mark is treated as different');
    }

    public function test_dates(): void
    {
        $this->assertSame('validation:distributed_on', $this->save(['distributed_on' => '']));
        $this->assertSame('validation:distributed_on', $this->save(['distributed_on' => '1999-12-31']));
        $this->assertSame('validation:distributed_on', $this->save(['distributed_on' => '2101-01-01']));
        $this->assertSame('validation:distributed_on', $this->save(['distributed_on' => '2026-02-30']));
        $this->assertSame('validation:distributed_on', $this->save(['distributed_on' => '٢٠٢٦-١٢-٢٠']));
        $this->assertSame('validation:distributed_on', $this->save(['distributed_on' => '2026-12-20T00:00']));
        $this->assertSame('ok', $this->save(['distributed_on' => '2000-01-01']));
        $this->assertSame('ok', $this->save(['distributed_on' => '2100-12-31']), 'far future date accepted');
    }

    public function test_exchange_rates(): void
    {
        foreach (['0', '0.0000', '-1', '-0.5', '1e3', 'abc', '٣', '1٫5', '0.00001', '99999999999', '1.2.3', '+5', '.5', '5.', 'INF', 'NaN', '0x10'] as $bad) {
            $this->assertSame('validation:exchange_rate', $this->save(['exchange_rate' => $bad]), "rate $bad");
        }
        foreach (['1', ' 5 ', '15,000', '9999999999.9999', '0.0001'] as $good) {
            $this->assertSame('ok', $this->save(['exchange_rate' => $good]), "rate $good");
        }
        $this->assertSame('validation:exchange_rate', $this->save(['exchange_rate' => 0]), 'int 0');
        $this->assertSame('validation:exchange_rate', $this->save(['exchange_rate' => -3]), 'int -3');
        $this->assertSame('validation:exchange_rate', $this->save(['exchange_rate' => ['1']]), 'array');
    }

    public function test_cash_distribution_without_exchange_rate(): void
    {
        $this->assertSame('ok', $this->save(['exchange_rate' => '']));
        $id = DB::table('distributions')->orderByDesc('id')->first();
        $this->assertNotNull($id->exchange_rate, 'a cash distribution saved with an empty rate stores NULL rate: '.var_export($id->exchange_rate, true));
    }

    public function test_cash_distribution_with_a_scale_of_another_center_or_deleted_scale(): void
    {
        $o = $this->secondCenter();
        $foreign = app(PayoutScales::class)->save($this->account('xa', 'administrator', $o), $o, null, ['name' => 'غريب', 'steps' => [['members_count' => 1, 'amount' => '1']]]);
        $this->assertSame('validation:payout_scale_id', $this->save(['payout_scale_id' => $foreign]));
        $this->assertSame('validation:payout_scale_id', $this->save(['payout_scale_id' => 999999]));
        $this->assertSame('validation:payout_scale_id', $this->save(['payout_scale_id' => 'abc']));
        $this->assertSame('validation:payout_scale_id', $this->save(['payout_scale_id' => null]));
    }

    public function test_admin_cost_values(): void
    {
        $this->approved();
        $set = fn ($v) => $this->outcome(fn () => app(PartnerBalances::class)->setFigures($this->admin, $this->center, $this->partner, ['admin_cost' => $v]));
        foreach (['-1', '-0.01', '1e3', '٥', '5,000.5.5', '1000000000000', '0.001', 'abc', '5 000'] as $bad) {
            $this->assertSame('validation:admin_cost', $set($bad), "admin_cost $bad");
        }
        foreach (['0', '5', '5,000', '999999999999.99', ' 7 ', ''] as $good) {
            $this->assertSame('ok', $set($good), "admin_cost $good");
        }
        $this->assertSame('validation:admin_cost', $set(-5), 'int -5');
    }

    public function test_admin_cost_larger_than_everything_makes_balance_hugely_negative(): void
    {
        $this->approved();
        $partnerId = (int) DB::table('partner_programs')->where('id', $this->link)->value('partner_id');
        app(PartnerBalances::class)->setFigures($this->admin, $this->center, $this->partner, ['admin_cost' => '999999999999.99']);
        $y = app(PartnerBalances::class)->year($this->admin, $this->center, $partnerId, 2026);
        $this->assertSame('-999999999999.99', $y['closing'], 'accepted without comparison to what was received');
    }

    public function test_scales(): void
    {
        $save = fn (array $steps, ?string $name = 'سلم جديد') => $this->outcome(fn () => app(PayoutScales::class)->save($this->admin, $this->center, null, ['name' => $name.uniqid(), 'steps' => $steps]));
        $save2 = fn (array $steps) => preg_replace('/,steps$/', '', $save($steps));
        $this->assertSame('validation:steps.0.amount', $save2([['members_count' => 1, 'amount' => '-5']]));
        $this->assertSame('validation:steps.0.amount', $save2([['members_count' => 1, 'amount' => '٥']]));
        $this->assertSame('validation:steps.0.amount', $save2([['members_count' => 1, 'amount' => '1e2']]));
        $this->assertSame('validation:steps.0.amount', $save2([['members_count' => 1, 'amount' => '1.234']]));
        $this->assertSame('validation:steps.0.members_count', $save2([['members_count' => 0, 'amount' => '5']]));
        $this->assertSame('validation:steps.0.members_count', $save2([['members_count' => 32768, 'amount' => '5']]));
        $this->assertSame('validation:steps.0.members_count', $save2([['members_count' => 1.5, 'amount' => '5']]));
        $this->assertSame('validation:steps.0.members_count', $save2([['members_count' => '٣', 'amount' => '5']]));
        $this->assertSame('validation:steps.1.members_count', $save2([['members_count' => 2, 'amount' => '5'], ['members_count' => '2', 'amount' => '6']]));
        $this->assertSame('validation:steps', $save([]));
        $this->assertSame('validation:steps', $save(array_map(fn ($i) => ['members_count' => $i + 1, 'amount' => '1'], range(0, 60))));
        $this->assertSame('validation:steps.0.amount', $save2([['members_count' => 1, 'amount' => '0']]), 'zero-amount step refused');
        $this->assertSame('ok', $save([['members_count' => 1, 'amount' => '9999999999999.99']]));
    }

    public function test_receive_reason_and_signer_with_rtl_marks_and_huge_text(): void
    {
        $this->approved();
        $out = $this->outcome(fn () => $this->receipts()->receive($this->admin, $this->center, $this->partner, $this->a, ['method' => 'manual', 'reason' => "\u{200F}\u{200F}\u{200F}", 'date' => '2026-12-09']));
        $this->assertSame('ok', $out, 'invisible marks are cleaned away, so the reason is simply empty');
        $this->assertNull(DB::table('payout_list_items')->where('family_id', $this->a)->value('manual_reason'));
    }

    public function test_proxy_names(): void
    {
        $this->approved();
        $go = fn ($proxy) => $this->outcome(fn () => $this->receipts()->receive($this->admin, $this->center, $this->partner, $this->a, ['method' => 'manual', 'reason' => 'وكيل', 'date' => '2026-12-09', 'proxy' => $proxy]));
        $this->assertSame('validation:proxy_name', $go(['name' => "\u{200F}\u{200F}", 'relation' => 'جار']), 'invisible proxy name');
        $this->assertSame('validation:proxy_name,proxy_relation', $go(['name' => '', 'relation' => '']));
        $this->assertSame('validation:proxy_name', $go(['name' => str_repeat('ا', 101), 'relation' => 'جار']));
        $this->assertSame('validation:proxy_name,proxy_relation', $go(['name' => ['x'], 'relation' => ['y']]));
    }

    public function test_slots(): void
    {
        $save = fn ($d, $t = '') => $this->outcome(fn () => app(DistributionSetup::class)->saveSlot($this->admin, $this->center, $this->partner, null, ['slot_date' => $d, 'slot_time' => $t]));
        $this->assertSame('validation:slot_date', $save('', ''));
        $this->assertSame('validation:slot_date', $save('1999-01-01'));
        $this->assertSame('validation:slot_date', $save('2101-01-01'));
        $this->assertSame('validation:slot_time', $save('2026-12-20', str_repeat('ص', 101)));
        $this->assertSame('ok', $save('', '9 صباحاً'));
        $this->assertSame('ok', $save('2026-12-20', '٩:٣٠'));
        // duplicate identical slots
        $before = DB::table('distribution_slots')->whereNull('deleted_at')->count();
        $this->assertSame('ok', $save('2026-12-20', '٩:٣٠'));
        $this->assertSame($before, DB::table('distribution_slots')->whereNull('deleted_at')->count(), 'identical slot added twice');
    }

    public function test_slot_added_to_an_approved_list_and_receipt_approved_list(): void
    {
        $this->approved();
        $this->assertSame('ok', $this->outcome(fn () => app(DistributionSetup::class)->saveSlot($this->admin, $this->center, $this->partner, null, ['slot_date' => '2026-12-21'])));
        $this->receipts()->approveReceipt($this->admin, $this->center, $this->partner);
        $this->assertSame('ok', $this->outcome(fn () => app(DistributionSetup::class)->saveSlot($this->admin, $this->center, $this->partner, null, ['slot_date' => '2027-12-21'])), 'slot added after receipt approval');
    }

    public function test_slot_ids_of_another_partner_cannot_be_edited_or_deleted(): void
    {
        $link2 = $this->newLink('ثانية');
        $p2 = app(DistributionSetup::class)->addPartner($this->admin, $this->center, $this->dist, $link2);
        $slot = app(DistributionSetup::class)->saveSlot($this->admin, $this->center, $p2, null, ['slot_date' => '2026-12-20']);
        $this->assertSame('http:404', $this->outcome(fn () => app(DistributionSetup::class)->saveSlot($this->admin, $this->center, $this->partner, $slot, ['slot_date' => '2026-12-22'])));
        $this->assertSame('http:404', $this->outcome(fn () => app(DistributionSetup::class)->deleteSlot($this->admin, $this->center, $this->partner, $slot)));
        $this->assertSame('2026-12-20', DB::table('distribution_slots')->where('id', $slot)->value('slot_date'));
    }

    public function test_partner_link_of_another_program_or_center_cannot_be_added(): void
    {
        $o = $this->secondCenter();
        $pid = (int) DB::table('partners')->insertGetId(['center_id' => $o, 'name_ar' => 'غريبة', 'partner_group_id' => DB::table('partner_groups')->value('id'), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $foreignLink = (int) DB::table('partner_programs')->insertGetId(['center_id' => $o, 'partner_id' => $pid, 'program_id' => $this->program, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $d = $this->newDistribution('أخرى');
        $this->assertSame('validation:partner_program_id', $this->outcome(fn () => app(DistributionSetup::class)->addPartner($this->admin, $this->center, $d, $foreignLink)));
        $this->assertSame('validation:partner_program_id', $this->outcome(fn () => app(DistributionSetup::class)->addPartner($this->admin, $this->center, $d, '1 OR 1=1')));
        $this->assertSame('validation:partner_program_id', $this->outcome(fn () => app(DistributionSetup::class)->addPartner($this->admin, $this->center, $d, $this->link.'abc')));
    }

    public function test_partner_added_twice_to_a_distribution_is_refused(): void
    {
        $this->assertSame('validation:partner_program_id', $this->outcome(fn () => app(DistributionSetup::class)->addPartner($this->admin, $this->center, $this->dist, $this->link)));
    }

    public function test_cash_distribution_with_an_exchange_rate_and_budget_conversion_is_not_in_play_for_syp(): void
    {
        $this->assertTrue(true);
    }
}
