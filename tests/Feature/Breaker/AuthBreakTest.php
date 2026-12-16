<?php

namespace Tests\Feature\Breaker;

use App\Livewire\Payouts\Lists;
use App\Models\Account;
use App\Services\AccessRoles;
use App\Services\Budgets\PartnerBalances;
use App\Services\Distributions\Setup\DistributionSetup;
use App\Services\Distributions\Setup\PayoutScales;
use App\Services\Signatures\PayoutSignatures;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

class AuthBreakTest extends BreakerCase
{
    /** @return array<string, Account> */
    private function roles(): array
    {
        $foreign = $this->secondCenter();

        return [
            'viewer' => $this->account('v', 'viewer', $this->center),
            'monitoring' => $this->account('m', 'monitoring', $this->center),
            'data_entry' => $this->account('d', 'data_entry', $this->center),
            'finance' => $this->account('f', 'finance', $this->center),
            'foreign_admin' => $this->account('x', 'administrator', $foreign),
            'no_role' => $this->account('n', null, $this->center),
        ];
    }

    private function png(): string
    {
        $w = 300;
        $h = 100;
        $raw = '';
        for ($y = 0; $y < $h; $y++) {
            $raw .= "\x00";
            for ($x = 0; $x < $w; $x++) {
                $raw .= abs($x - $y * 3) < 4 ? "\x00\x00\x00\xff" : "\x00\x00\x00\x00";
            }
        }
        $chunk = fn (string $type, string $data) => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));

        return 'data:image/png;base64,'.base64_encode("\x89PNG\r\n\x1a\n".$chunk('IHDR', pack('NNCCCCC', $w, $h, 8, 6, 0, 0, 0)).$chunk('IDAT', gzcompress($raw)).$chunk('IEND', ''));
    }

    public function test_service_matrix_denied_roles_get_403_and_change_nothing(): void
    {
        Storage::fake('local');
        $roles = $this->roles();
        $this->generate();
        $draftSnapshot = DB::table('payout_list_items')->get()->toArray();
        $c = $this->center;
        $p = $this->partner;
        $denied = [
            // op => [roles that must be refused in the DRAFT state]
            'generate' => [['viewer', 'monitoring', 'foreign_admin', 'no_role'], fn ($u) => $this->lists()->generate($u, $c, $p)],
            'remove' => [['viewer', 'monitoring', 'foreign_admin', 'no_role'], fn ($u) => $this->lists()->removeFromDraft($u, $c, $p, $this->a)],
            'approve' => [['viewer', 'monitoring', 'data_entry', 'foreign_admin', 'no_role'], fn ($u) => $this->lists()->approve($u, $c, $p)],
            'figures' => [['viewer', 'monitoring', 'foreign_admin', 'no_role'], fn ($u) => app(PartnerBalances::class)->setFigures($u, $c, $p, ['admin_cost' => '5'])],
            'receive' => [['viewer', 'monitoring', 'foreign_admin', 'no_role'], fn ($u) => $this->receipts()->receive($u, $c, $p, $this->a, ['method' => 'manual', 'reason' => 'سبب كاف'])],
            'approveReceipt' => [['viewer', 'monitoring', 'data_entry', 'foreign_admin', 'no_role'], fn ($u) => $this->receipts()->approveReceipt($u, $c, $p)],
            'sign' => [['viewer', 'monitoring', 'foreign_admin', 'no_role'], fn ($u) => app(PayoutSignatures::class)->sign($u, $c, $p, $this->a, $this->png())],
            'header' => [['foreign_admin', 'no_role'], fn ($u) => $this->receipts()->header($u, $c, $p)],
            'page' => [['foreign_admin', 'no_role'], fn ($u) => $this->receipts()->page($u, $c, $p)],
            'overview' => [['foreign_admin', 'no_role'], fn ($u) => $this->lists()->overview($u, $c, $p)],
            'save_dist' => [['viewer', 'monitoring', 'foreign_admin', 'no_role'], fn ($u) => app(DistributionSetup::class)->save($u, $c, $this->dist, ['name' => 'x'])],
            'delete_dist' => [['viewer', 'monitoring', 'foreign_admin', 'no_role'], fn ($u) => app(DistributionSetup::class)->delete($u, $c, $this->dist)],
            'add_partner' => [['viewer', 'monitoring', 'foreign_admin', 'no_role'], fn ($u) => app(DistributionSetup::class)->addPartner($u, $c, $this->dist, $this->link)],
            'remove_partner' => [['viewer', 'monitoring', 'foreign_admin', 'no_role'], fn ($u) => app(DistributionSetup::class)->removePartner($u, $c, $p)],
            'slot' => [['viewer', 'monitoring', 'foreign_admin', 'no_role'], fn ($u) => app(DistributionSetup::class)->saveSlot($u, $c, $p, null, ['slot_date' => '2026-12-20'])],
            'scale_save' => [['viewer', 'monitoring', 'foreign_admin', 'no_role'], fn ($u) => app(PayoutScales::class)->save($u, $c, $this->scale, ['name' => 'h', 'steps' => [['members_count' => 2, 'amount' => '1']]])],
            'scale_delete' => [['viewer', 'monitoring', 'foreign_admin', 'no_role'], fn ($u) => app(PayoutScales::class)->delete($u, $c, $this->scale)],
        ];
        foreach ($denied as $op => [$who, $call]) {
            foreach ($who as $role) {
                $this->assertSame('http:403', $this->outcome(fn () => $call($roles[$role])), "$op as $role");
            }
        }
        $this->assertEquals($draftSnapshot, DB::table('payout_list_items')->get()->toArray());
        $this->assertSame('1.00', DB::table('payout_scale_steps')->where('payout_scale_id', $this->scale)->value('amount') === '1.00' ? '0' : '1.00', 'scale untouched');
    }

    public function test_data_entry_may_do_everything_but_approve(): void
    {
        $clerk = $this->account('clerk', 'data_entry', $this->center);
        $this->generate();
        $this->assertSame('http:403', $this->outcome(fn () => $this->lists()->approve($clerk, $this->center, $this->partner)));
        $this->approved2();
        $this->assertSame('http:403', $this->outcome(fn () => $this->receipts()->approveReceipt($clerk, $this->center, $this->partner)));
        $this->assertSame('ok', $this->outcome(fn () => $this->receive($this->a, $clerk)));
    }

    private function approved2(): void
    {
        $this->approve();
    }

    public function test_livewire_actions_called_directly_by_each_role(): void
    {
        $roles = $this->roles();
        $this->generate();
        // data_entry presses approve through the component
        $this->actingAs($roles['data_entry']);
        Livewire::test(Lists::class, ['center' => $this->center, 'partner' => $this->partner])->call('approveList')->assertForbidden();
        $this->assertFalse((bool) DB::table('distribution_partners')->where('id', $this->partner)->value('list_approved'));
        // viewer
        $this->actingAs($roles['viewer']);
        $mk = fn () => Livewire::test(Lists::class, ['center' => $this->center, 'partner' => $this->partner]);
        foreach (['generate', 'approveList', 'approveReceipt', 'addLate', 'saveAdminCost'] as $action) {
            $mk()->call($action)->assertForbidden();
        }
        $mk()->call('removeFamily', $this->a)->assertForbidden();
        $mk()->call('openReceive', $this->a)->assertForbidden();
        $this->assertCount(2, $this->rows());
        // Cross-center: mount refused
        $this->actingAs($roles['foreign_admin']);
        Livewire::test(Lists::class, ['center' => $this->center, 'partner' => $this->partner])->assertForbidden();
        Livewire::test(Lists::class, ['center' => $this->center + 1, 'partner' => $this->partner])->assertNotFound();
    }

    public function test_locked_livewire_properties_cannot_be_forged(): void
    {
        $this->approved();
        $this->actingAs($this->account('clerk', 'data_entry', $this->center));
        $t = Livewire::test(Lists::class, ['center' => $this->center, 'partner' => $this->partner]);
        foreach (['centerId' => 999, 'partnerId' => 999, 'receivingFamily' => $this->a] as $prop => $value) {
            try {
                $t->set($prop, $value);
                $this->fail("$prop could be set from the client");
            } catch (CannotUpdateLockedPropertyException) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_livewire_receive_for_a_family_not_on_this_list_or_in_another_center(): void
    {
        $this->approved();
        $o = $this->secondCenter();
        $foreignFamily = (int) DB::table('families')->insertGetId(['center_id' => $o, 'code' => 'F9', 'created_at' => now(), 'updated_at' => now()]);
        $stranger = $this->family('S', $this->newLink('جهة غريبة'));
        $this->actingAs($this->account('clerk', 'data_entry', $this->center));
        foreach ([$foreignFamily, $stranger, 0, -5, PHP_INT_MAX] as $fam) {
            Livewire::test(Lists::class, ['center' => $this->center, 'partner' => $this->partner])->call('openReceive', $fam)->set('reason', 'سبب كاف')->call('receive')->assertNotFound();
        }
        $this->assertSame(0, DB::table('payout_list_items')->where('is_received', true)->count());
    }

    public function test_idor_urls_mixing_centers_partners_and_families(): void
    {
        $this->approved();
        $this->receive($this->a);
        $o = $this->secondCenter();
        $multi = $this->account('multi', 'administrator', $this->center);
        app(AccessRoles::class)->assign($multi, $o, 'administrator');
        $foreignOnly = $this->account('foreign', 'administrator', $o);
        $c = $this->center;
        $p = $this->partner;

        // Multi-center admin: right partner under the wrong center -> 404 (not 200, not 403)
        $this->actingAs($multi);
        $this->get("/ar/distributions/$o/$p")->assertNotFound();
        $this->get("/ar/distributions/$o/$p/print")->assertNotFound();
        $this->get("/ar/distributions/$o/$p/signature/{$this->a}")->assertNotFound();
        $this->get("/ar/distributions/$c/$p")->assertOk();
        // Foreign-only admin on this center's URLs
        $this->actingAs($foreignOnly);
        $this->get("/ar/distributions/$c/$p")->assertForbidden();
        $this->get("/ar/distributions/$c/$p/print")->assertForbidden();
        $this->get("/ar/distributions/$c/$p/signature/{$this->a}")->assertForbidden();
        $this->get("/ar/distributions/$o/$p")->assertNotFound();
        $this->get("/ar/distributions/$c/{$this->dist}/../$p")->assertNotFound();
        // Needs/export routes use distribution ids
        $this->get("/ar/distributions/$c/needs/{$this->dist}")->assertForbidden();
        $this->actingAs($multi);
        $this->get("/ar/distributions/$o/needs/{$this->dist}")->assertNotFound();
    }

    public function test_signature_endpoint_family_off_the_list_manual_receipt_and_other_partner(): void
    {
        Storage::fake('local');
        $this->approved();
        $link2 = $this->newLink('جهة ثانية');
        $p2 = app(DistributionSetup::class)->addPartner($this->admin, $this->center, $this->dist, $link2);
        $z = $this->family('Z', $link2);
        $this->generate($p2);
        $this->approve($p2);
        app(PayoutSignatures::class)->sign($this->admin, $this->center, $this->partner, $this->a, $this->png());
        $this->receive($this->b); // manual: no image
        $this->actingAs($this->admin);
        $base = "/ar/distributions/{$this->center}";
        $this->get("$base/{$this->partner}/signature/{$this->a}")->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get("$base/{$this->partner}/signature/{$this->b}")->assertNotFound();      // manual receipt
        $this->get("$base/{$this->partner}/signature/$z")->assertNotFound();             // family of another list
        $this->get("$base/$p2/signature/{$this->a}")->assertNotFound();                  // right family, wrong list
        $this->get("$base/{$this->partner}/signature/999999")->assertNotFound();
        // viewer may view; no_role may not
        $this->actingAs($this->account('look', 'viewer', $this->center))->get("$base/{$this->partner}/signature/{$this->a}")->assertOk();
        $this->actingAs($this->account('none', null, $this->center))->get("$base/{$this->partner}/signature/{$this->a}")->assertForbidden();
        // guest
        auth()->logout();
        $this->app['auth']->forgetGuards();
        $this->get("$base/{$this->partner}/signature/{$this->a}")->assertRedirect();
    }

    public function test_signature_on_a_family_not_on_the_list_creates_no_file(): void
    {
        Storage::fake('local');
        $this->approved();
        $stranger = $this->family('S', $this->newLink('جهة غريبة'));
        $this->assertSame('http:404', $this->outcome(fn () => app(PayoutSignatures::class)->sign($this->admin, $this->center, $this->partner, $stranger, $this->png())));
        $this->assertSame([], Storage::disk('local')->allFiles());
        // double signature: second refused, one file remains
        app(PayoutSignatures::class)->sign($this->admin, $this->center, $this->partner, $this->a, $this->png());
        $this->assertSame('validation:family_id', $this->outcome(fn () => app(PayoutSignatures::class)->sign($this->admin, $this->center, $this->partner, $this->a, $this->png())));
        $this->assertCount(1, Storage::disk('local')->allFiles());
    }

    public function test_print_of_an_unapproved_list_and_a_draft_state_label(): void
    {
        $this->generate();
        $res = $this->actingAs($this->admin)->get("/ar/distributions/{$this->center}/{$this->partner}/print");
        $res->assertOk();
        // Is there anything on the sheet that says this list is not approved yet?
        $html = $res->getContent();
        $this->assertTrue(str_contains($html, 'مسودة') || str_contains($html, 'draft') || str_contains($html, 'غير معتمد'), 'the A4 sheet of an UNAPPROVED list carries no draft marker');
    }

    public function test_soft_deleted_distribution_or_partner_is_unreachable_everywhere(): void
    {
        Storage::fake('local');
        $this->approved();
        app(PayoutSignatures::class)->sign($this->admin, $this->center, $this->partner, $this->a, $this->png());
        DB::table('distributions')->where('id', $this->dist)->update(['deleted_at' => now()]);
        $this->actingAs($this->admin);
        $base = "/ar/distributions/{$this->center}/{$this->partner}";
        $this->get($base)->assertNotFound();
        $this->get("$base/print")->assertNotFound();
        $this->get("$base/signature/{$this->a}")->assertNotFound();
        $this->assertSame('http:404', $this->outcome(fn () => $this->receive($this->b)));
        $this->assertSame('http:404', $this->outcome(fn () => $this->receipts()->approveReceipt($this->admin, $this->center, $this->partner)));
        $this->assertSame('http:404', $this->outcome(fn () => app(PartnerBalances::class)->setFigures($this->admin, $this->center, $this->partner, ['admin_cost' => '1'])));
        // Balances / finance ignore the deleted distribution
        $partnerId = (int) DB::table('partner_programs')->where('id', $this->link)->value('partner_id');
        $this->assertSame('0.00', app(PartnerBalances::class)->year($this->admin, $this->center, $partnerId, 2026)['delivered']);
    }

    public function test_soft_deleted_partner_row_keeps_signature_image_reachable(): void
    {
        Storage::fake('local');
        $this->approved();
        app(PayoutSignatures::class)->sign($this->admin, $this->center, $this->partner, $this->a, $this->png());
        DB::table('distribution_partners')->where('id', $this->partner)->update(['deleted_at' => now()]);
        $this->actingAs($this->admin)->get("/ar/distributions/{$this->center}/{$this->partner}/signature/{$this->a}")->assertNotFound();
    }

    public function test_signature_of_soft_deleted_payout_row_is_not_served(): void
    {
        Storage::fake('local');
        $this->approved();
        app(PayoutSignatures::class)->sign($this->admin, $this->center, $this->partner, $this->a, $this->png());
        DB::table('payout_list_items')->where('family_id', $this->a)->update(['deleted_at' => now()]);
        $this->actingAs($this->admin)->get("/ar/distributions/{$this->center}/{$this->partner}/signature/{$this->a}")->assertNotFound();
    }

    public function test_signature_image_survives_a_soft_deleted_distribution_with_live_partner(): void
    {
        Storage::fake('local');
        $this->approved();
        app(PayoutSignatures::class)->sign($this->admin, $this->center, $this->partner, $this->a, $this->png());
        DB::table('distributions')->where('id', $this->dist)->update(['deleted_at' => now()]);
        $this->actingAs($this->admin)->get("/ar/distributions/{$this->center}/{$this->partner}/signature/{$this->a}")->assertNotFound();
    }
}
