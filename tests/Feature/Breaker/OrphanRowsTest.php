<?php

namespace Tests\Feature\Breaker;

use App\Services\Payouts\OrphanRows;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;

class OrphanRowsTest extends BreakerCase
{
    private function orphan(int $legacy): int
    {
        return (int) DB::table('payout_list_items')->insertGetId(['center_id' => $this->center, 'legacy_id' => $legacy, 'distribution_partner_id' => $this->partner, 'family_id' => null,
            'members_count' => 3, 'amount' => '15.00', 'is_received' => true, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_a_row_without_family_is_filled_by_code_and_remembered_for_the_next_reload(): void
    {
        $row = $this->orphan(900);
        $svc = app(OrphanRows::class);
        $this->assertSame(['count' => 1, 'received' => 1, 'amount' => '15.00'], $svc->totals($this->admin, $this->center));

        $this->assertArrayHasKey('code', $this->errors(fn () => $svc->assign($this->admin, $this->center, $row, 'NOPE')));
        $svc->assign($this->admin, $this->center, $row, 'A');
        $this->assertSame($this->a, (int) DB::table('payout_list_items')->where('id', $row)->value('family_id'));
        $this->assertSame(0, $svc->totals($this->admin, $this->center)['count']);
        $this->assertSame('A', DB::table('payout_family_fixes')->where('legacy_id', 900)->value('family_code'));

        // A reload brings the row back without a family: the saved choice is applied again.
        DB::table('payout_list_items')->where('id', $row)->update(['family_id' => null]);
        $this->assertSame(['done' => 1, 'failed' => 0], $svc->reapply());
        $this->assertSame($this->a, (int) DB::table('payout_list_items')->where('id', $row)->value('family_id'));
    }

    public function test_the_same_family_cannot_be_put_twice_on_one_list(): void
    {
        $this->generate();
        $row = $this->orphan(901);
        $errors = $this->errors(fn () => app(OrphanRows::class)->assign($this->admin, $this->center, $row, 'A'));
        $this->assertArrayHasKey('code', $errors);
        $this->assertNull(DB::table('payout_list_items')->where('id', $row)->value('family_id'));
    }

    public function test_the_file_round_trip_fills_rows_and_reports_bad_lines(): void
    {
        $r1 = $this->orphan(902);
        $this->orphan(903);
        $svc = app(OrphanRows::class);
        $csv = $svc->csv($this->admin, $this->center);
        $this->assertStringContainsString('row_id,distribution,date,partner,members,amount,received,family_code', $csv);

        $file = tempnam(sys_get_temp_dir(), 'orph');
        file_put_contents($file, "row_id,family_code\n{$r1},B\n999999,B\n".($r1 + 1).",ZZZ\n");
        $result = $svc->import($this->admin, $this->center, $file);
        unlink($file);
        $this->assertSame(1, $result['done']);
        $this->assertCount(2, $result['errors']);
        $this->assertSame($this->b, (int) DB::table('payout_list_items')->where('id', $r1)->value('family_id'));
    }

    public function test_a_viewer_without_manage_cannot_fill_rows(): void
    {
        $row = $this->orphan(904);
        $viewer = $this->account('looker', 'viewer', $this->center);
        $this->expectException(HttpException::class);
        app(OrphanRows::class)->assign($viewer, $this->center, $row, 'A');
    }

    public function test_the_page_and_the_notice_render_and_a_row_can_be_saved_from_it(): void
    {
        $row = $this->orphan(905);
        $this->actingAs($this->admin);
        Livewire::test(\App\Livewire\Distributions\OrphanRows::class, ['center' => $this->center])
            ->set('centerId', $this->center)->assertSee('orph-'.$row, false)
            ->set('codes.'.$row, 'A')->call('save', $row)->assertSet('problems', []);
        $this->assertSame($this->a, (int) DB::table('payout_list_items')->where('id', $row)->value('family_id'));
        $this->orphan(906);
        $this->get('/ar/distribution-lists?center='.$this->center)->assertOk()->assertSee('distributions/orphans', false);
    }

    public function test_the_receipts_log_and_these_rows_are_two_tabs_of_one_place_with_the_number_waiting(): void
    {
        $this->orphan(907);
        $this->actingAs($this->admin);
        $waiting = __('orphans.title', [], 'ar').' (1)';
        $this->get('/ar/families/aid-history')->assertOk()->assertSee($waiting)->assertSee('distributions/orphans', false);
        $this->get('/ar/distributions/orphans?center='.$this->center)->assertOk()->assertSee($waiting)->assertSee('families/aid-history', false);
    }
}
