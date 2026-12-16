<?php

namespace Tests\Feature;

use App\Services\Accounts\AccountPlan;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Breaker\BreakerCase;

class AccountPlanTest extends BreakerCase
{
    private function row(string $user, string $roles, string $partners = '', string $active = '1', string $center = 'ALP'): array
    {
        return ['username' => $user, 'name' => $user, 'active' => $active, 'center' => $center, 'roles' => $roles, 'partners' => $partners, 'note' => ''];
    }

    private function code(): string
    {
        return (string) DB::table('centers')->where('id', $this->center)->value('code');
    }

    public function test_export_then_apply_is_a_no_op_and_edits_roles_and_links(): void
    {
        $viewer = $this->account('vera', 'viewer', $this->center);
        $plan = app(AccountPlan::class);
        $rows = $plan->export();
        $this->assertSame([], $plan->apply($rows)['changes']);

        $partnerName = (string) DB::table('partners')->where('center_id', $this->center)->value('name_ar');
        $out = $plan->apply([$this->row('boss', 'administrator', center: $this->code()), $this->row('vera', 'partner_staff;viewer', $partnerName, center: $this->code())]);
        $this->assertSame([], $out['errors'], json_encode($out['errors']));
        $have = DB::table('account_center_roles')->where('account_id', $viewer->id)->whereNull('revoked_at')->pluck('role')->all();
        sort($have);
        $this->assertSame(['partner_staff', 'viewer'], $have);
        $this->assertSame(1, DB::table('account_partner_links')->where('account_id', $viewer->id)->count());
        // Dropping the role drops the links and the capability.
        $plan->apply([$this->row('boss', 'administrator', center: $this->code()), $this->row('vera', 'viewer', center: $this->code())]);
        $this->assertSame(0, DB::table('account_partner_links')->where('account_id', $viewer->id)->count());
        $this->assertNull(DB::table('account_center_capabilities')->where('account_id', $viewer->id)->where('capability', 'payouts.partner')->whereNull('revoked_at')->value('id'));
    }

    public function test_a_wrong_row_changes_nothing(): void
    {
        $viewer = $this->account('vera', 'viewer', $this->center);
        $plan = app(AccountPlan::class);
        $bad = $plan->apply([$this->row('vera', 'finance', center: $this->code()), $this->row('ghost', 'viewer', center: $this->code()), $this->row('vera', 'partner_staff', center: $this->code()), $this->row('vera', 'nope', center: $this->code())]);
        $this->assertCount(3, $bad['errors']);
        $this->assertSame(['viewer'], DB::table('account_center_roles')->where('account_id', $viewer->id)->whereNull('revoked_at')->pluck('role')->all());
    }

    public function test_it_refuses_to_leave_a_center_without_an_administrator_and_dry_run_saves_nothing(): void
    {
        $plan = app(AccountPlan::class);
        $out = $plan->apply([$this->row('boss', 'viewer', center: $this->code())]);
        $this->assertNotSame([], $out['errors']);
        $viewer = $this->account('vera', 'viewer', $this->center);
        $dry = $plan->apply([$this->row('vera', 'finance;viewer', center: $this->code())], true);
        $this->assertSame([], $dry['errors']);
        $this->assertNotSame([], $dry['changes']);
        $this->assertSame(['viewer'], DB::table('account_center_roles')->where('account_id', $viewer->id)->whereNull('revoked_at')->pluck('role')->all());
    }
}
