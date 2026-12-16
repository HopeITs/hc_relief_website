<?php

namespace Tests\Feature\Breaker;

use App\Services\Distributions\Setup\DistributionSetup;
use App\Services\Payouts\PayoutCleanup;
use Illuminate\Support\Facades\DB;

class PayoutCleanupTest extends BreakerCase
{
    public function test_a_repeated_row_is_archived_keeping_the_fuller_one_and_rows_without_family_follow_on_request(): void
    {
        $this->generate();
        $keep = (int) DB::table('payout_list_items')->where('family_id', $this->a)->value('id');
        // The guard refuses a second live row, so the repeat is built the way old data had it: a soft-deleted twin is restored by hand.
        DB::statement('ALTER TABLE payout_list_items DROP INDEX payout_list_items_live_family_uq');
        $twin = (array) DB::table('payout_list_items')->where('id', $keep)->first();
        unset($twin['id'], $twin['live_family_guard']);
        $twin['is_received'] = true;
        $twin['receipt_method'] = 'legacy';
        $twinId = (int) DB::table('payout_list_items')->insertGetId($twin);
        DB::table('payout_list_items')->insert(['center_id' => $this->center, 'distribution_partner_id' => $this->partner, 'family_id' => null, 'members_count' => 1, 'amount' => '5.00', 'created_at' => now(), 'updated_at' => now()]);

        $plan = app(PayoutCleanup::class)->plan();
        $this->assertSame([['keep' => $twinId, 'drop' => [$keep]]], $plan['keep'], 'the received row is the fuller one');
        $this->assertCount(1, $plan['no_family']);

        $this->assertSame(['duplicates' => 1, 'no_family' => 0], app(PayoutCleanup::class)->apply(true, false));
        $this->assertNotNull(DB::table('payout_list_items')->where('id', $keep)->value('deleted_at'));
        $this->assertNull(DB::table('payout_list_items')->where('id', $twinId)->value('deleted_at'));
        $this->assertSame(1, DB::table('payout_list_items')->whereNull('family_id')->whereNull('deleted_at')->count(), 'rows without family are untouched unless asked');
        $this->assertSame(['duplicates' => 0, 'no_family' => 1], app(PayoutCleanup::class)->apply(true, true));
        $this->assertSame(0, DB::table('payout_list_items')->whereNull('family_id')->whereNull('deleted_at')->count());
    }

    public function test_a_family_cannot_be_added_to_a_second_partner_of_the_same_distribution_and_the_notice_names_the_partner(): void
    {
        $link2 = $this->newLink('جهة ثانية');
        $partner2 = app(DistributionSetup::class)->addPartner($this->admin, $this->center, $this->dist, $link2);
        $c = $this->family('C', $link2);
        $this->approved();
        $this->lists()->generate($this->admin, $this->center, $partner2);
        $this->lists()->approve($this->admin, $this->center, $partner2);
        DB::table('payout_list_items')->where('distribution_partner_id', $partner2)->where('family_id', $c)->update(['distribution_partner_id' => $this->partner]);
        $errors = $this->errors(fn () => $this->lists()->addLate($this->admin, $this->center, $partner2, $c));
        $this->assertStringContainsString('كنيسة الأمل', $errors['family_id'][0] ?? json_encode($errors, JSON_UNESCAPED_UNICODE));
    }
}
