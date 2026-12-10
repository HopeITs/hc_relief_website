<?php

namespace Tests\Feature;

use App\Livewire\Balances\Index;
use App\Models\Account;
use App\Services\AccessRoles;
use App\Services\Budgets\PartnerBalances;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class BalanceScreenTest extends TestCase
{
    use RefreshDatabase;

    private int $center;

    private Account $admin;

    private int $partner;

    private int $link;

    private int $line;

    private int $secondLine;

    protected function setUp(): void
    {
        parent::setUp();
        $this->center = $this->seedBase();
        $this->admin = $this->account('balance-design', 'administrator', $this->center);
        $this->partner = $this->partner('جهة الكشف', 'Statement partner');
        $this->link = $this->link($this->partner);
        $this->line = $this->line('January distribution', $this->link, '2671640048.00', '18240000.00', '2652400000.00');
        $this->secondLine = $this->line('February distribution', $this->link);
        $this->actingAs($this->admin);
    }

    private function base(?int $center = null): array
    {
        return ['center_id' => $center ?? $this->center, 'created_at' => now(), 'updated_at' => now()];
    }

    private function partner(string $ar, string $en, ?int $center = null): int
    {
        return (int) DB::table('partners')->insertGetId($this->base($center) + ['name_ar' => $ar, 'name_en' => $en, 'is_active' => true]);
    }

    private function link(int $partner): int
    {
        return (int) DB::table('partner_programs')->insertGetId($this->base() + ['partner_id' => $partner, 'program_id' => DB::table('programs')->value('id'), 'is_active' => true]);
    }

    private function line(string $name, int $link, ?string $incoming = null, ?string $admin = null, ?string $delivered = null, string $date = '2026-03-01'): int
    {
        $distribution = (int) DB::table('distributions')->insertGetId($this->base() + ['name' => $name, 'kind' => 'cash', 'distributed_on' => $date]);
        $id = (int) DB::table('distribution_partners')->insertGetId($this->base() + ['distribution_id' => $distribution, 'partner_program_id' => $link,
            'received_amount' => $incoming, 'admin_cost' => $admin, 'list_approved' => true]);
        if ($delivered !== null) {
            $family = (int) DB::table('families')->insertGetId($this->base() + ['code' => 'BL'.$id]);
            DB::table('payout_list_items')->insert($this->base() + ['distribution_partner_id' => $id, 'family_id' => $family,
                'amount' => $delivered, 'members_count' => 1, 'is_received' => true, 'received_at' => $date.' 10:00:00']);
        }

        return $id;
    }

    private function screen()
    {
        return Livewire::test(Index::class)->set('year', 2026)->call('select', $this->partner);
    }

    public function test_bilingual_deep_links_open_a_full_page_statement_with_complete_real_amounts(): void
    {
        foreach (['ar' => 'جهة الكشف', 'en' => 'Statement partner'] as $locale => $name) {
            $page = $this->get('/'.$locale.'/balances?year=2026&partner='.$this->partner)->assertOk()->assertSee($name)
                ->assertSee('class="balance-statement"', false)->assertSee('role="tablist"', false)
                ->assertSee('<bdi dir="ltr">2,671,640,048.00</bdi>', false)
                ->assertSee('<bdi dir="ltr">2,652,400,000.00</bdi>', false)
                ->assertSee('<bdi dir="ltr">18,240,000.00</bdi>', false)
                ->assertSee('<bdi dir="ltr">1,000,048.00</bdi>', false)
                ->assertDontSee('balance-drawer')->assertDontSee('class="hc-table balance-overview"', false);
            $page->assertSee(__('balances.back'))->assertSee(__('balances.statement'));
        }
        app(PartnerBalances::class)->adjust($this->admin, $this->center, $this->partner, 2026, '-2000000', 'Negative balance check');
        $this->get('/en/balances?year=2026&partner='.$this->partner)->assertOk()
            ->assertSee('<bdi dir="ltr">-999,952.00</bdi>', false)->assertSee('-2,000,000.00');
        $this->get('/en/balances?year=2026')->assertOk()->assertSee('class="hc-table balance-overview"', false)->assertSee('Statement partner');
    }

    public function test_only_one_inline_editor_opens_cancel_discards_and_save_recomputes_real_totals(): void
    {
        $page = $this->screen()->assertDontSee('id="balance-line-editor"', false)->call('startEdit', $this->line)
            ->assertSet('editingId', $this->line)->assertSee('id="balance-line-editor"', false);
        $page->set('figures.'.$this->line.'.received_amount', '100')->call('cancelEdit')
            ->assertSet('editingId', null)->assertSet('figures.'.$this->line.'.received_amount', '2671640048.00')
            ->assertDontSee('id="balance-line-editor"', false);
        $this->assertSame('2671640048.00', DB::table('distribution_partners')->where('id', $this->line)->value('received_amount'));
        $page->call('startEdit', $this->line)->set('figures.'.$this->line.'.admin_cost', '1')->call('startEdit', $this->secondLine)
            ->assertSet('editingId', $this->secondLine)->assertSet('figures.'.$this->line.'.admin_cost', '18240000.00');
        $page->call('startEdit', $this->line)->set('figures.'.$this->line.'.admin_cost', '18240048.00')->call('saveFigures', $this->line)
            ->assertHasNoErrors()->assertSet('editingId', null)->assertSee('1,000,000.00')->assertSee(__('balances.figures_saved'));
        $this->assertSame('1000000.00', app(PartnerBalances::class)->year($this->admin, $this->center, $this->partner, 2026)['closing']);
    }

    public function test_validation_stays_with_the_active_form_and_adjustments_and_closing_use_existing_rules(): void
    {
        $page = $this->screen()->call('startEdit', $this->line)->set('figures.'.$this->line.'.admin_cost', '-1')->call('saveFigures', $this->line)
            ->assertHasErrors('admin_cost')->assertSet('tab', 'distributions')->assertSee(__('balances.errors.amount'));
        $page->call('selectTab', 'adjustments')->assertSet('editingId', null)->assertHasNoErrors()
            ->set('adjust.amount', '-48')->set('adjust.reason', 'a')->call('addAdjustment')->assertHasErrors('reason')
            ->assertSet('tab', 'adjustments')->set('adjust.reason', 'Rounding adjustment')->call('addAdjustment')
            ->assertHasNoErrors()->assertSee('Rounding adjustment')->assertSee('1,000,000.00')->assertSee(__('balances.adjusted'));
        $page->call('selectTab', 'closing')->set('close.carry', '1000001')->call('closeYear')->assertHasErrors('carry')->assertSet('tab', 'closing');
        $page->set('close.carry', '')->call('closeYear')->assertHasNoErrors()->assertSee(__('balances.year_closed'))
            ->assertDontSee('wire:submit="closeYear"', false)->assertDontSee('wire:submit="addAdjustment"', false);
        $this->assertDatabaseHas('partner_year_closings', ['partner_id' => $this->partner, 'fiscal_year' => 2026, 'carried_amount' => '1000000.00', 'kept_amount' => '0.00']);
    }

    public function test_year_center_partner_and_back_navigation_reset_stale_forms_and_editor(): void
    {
        $page = $this->screen()->call('startEdit', $this->line)->set('figures.'.$this->line.'.admin_cost', '1')
            ->call('selectTab', 'adjustments')->set('adjust.amount', '-9')->set('adjust.reason', 'Draft adjustment')
            ->call('closeDetails')->assertSet('partnerId', null)->assertSet('tab', 'distributions')->assertSet('editingId', null)
            ->assertSet('adjust', ['amount' => '', 'reason' => ''])->assertSet('figures', []);
        $page->call('select', $this->partner)->call('selectTab', 'closing')->set('close.note', 'Draft note')->set('year', 2025)
            ->assertSet('partnerId', null)->assertSet('tab', 'distributions')->assertSet('close', ['carry' => '', 'note' => '']);
        $other = $this->secondCenter();
        app(AccessRoles::class)->assign($this->admin, $other, 'administrator');
        $page->set('year', 2026)->call('select', $this->partner)->call('startEdit', $this->line)->set('centerId', $other)
            ->assertSet('partnerId', null)->assertSet('editingId', null)->assertSet('figures', []);
    }

    public function test_edit_actions_cannot_target_another_partner_year_or_center(): void
    {
        $otherPartner = $this->partner('جهة أخرى', 'Other partner');
        $otherLine = $this->line('Other partner line', $this->link($otherPartner), '42.00');
        $oldLine = $this->line('Older line', $this->link, '10.00', date: '2025-01-01');
        foreach ([$otherLine, $oldLine] as $id) {
            $this->screen()->call('startEdit', $id)->assertNotFound();
            $this->screen()->set('figures.'.$id, ['received_amount' => '999', 'admin_cost' => '1'])->call('saveFigures', $id)->assertNotFound();
        }
        $foreign = $this->partner('خارج المركز', 'Foreign partner', $this->secondCenter());
        $this->screen()->call('select', $foreign)->assertNotFound();
        $this->assertSame('42.00', DB::table('distribution_partners')->where('id', $otherLine)->value('received_amount'));
        $this->screen()->call('selectTab', 'invented')->assertStatus(422);
    }

    public function test_closed_years_hide_editing_and_direct_actions_are_still_refused(): void
    {
        app(PartnerBalances::class)->closeYear($this->admin, $this->center, $this->partner, 2026);
        $page = $this->screen()->assertDontSee('wire:click="startEdit(', false)->assertDontSee('wire:submit="addAdjustment"', false)
            ->assertDontSee('wire:submit="closeYear"', false)->call('startEdit', $this->line)->assertHasErrors('year');
        $page->set('figures.'.$this->line.'.admin_cost', '1')->call('saveFigures', $this->line)->assertHasErrors('year')->assertSet('tab', 'distributions');
        $page->set('adjust.amount', '2')->set('adjust.reason', 'Too late')->call('addAdjustment')->assertHasErrors('year')->assertSet('tab', 'adjustments');
        $this->assertSame('18240000.00', DB::table('distribution_partners')->where('id', $this->line)->value('admin_cost'));
    }

    public function test_read_only_and_revoked_permissions_are_enforced_for_every_action(): void
    {
        $reader = $this->account('balance-reader', 'administrator', $this->center);
        DB::table('account_center_capabilities')->where('account_id', $reader->id)->whereIn('capability', ['distributions.manage', 'balances.close_year'])->delete();
        $this->actingAs($reader);
        $this->screen()->assertDontSee('wire:click="startEdit(', false)->assertDontSee('id="balance-tab-closing"', false)
            ->assertDontSee('wire:submit="addAdjustment"', false)->call('selectTab', 'adjustments')->assertSet('tab', 'adjustments');
        $this->screen()->call('startEdit', $this->line)->assertForbidden();
        $this->screen()->call('saveFigures', $this->line)->assertForbidden();
        $this->screen()->call('selectTab', 'closing')->assertForbidden();
        $this->screen()->set('adjust.amount', '1')->set('adjust.reason', 'Forbidden')->call('addAdjustment')->assertForbidden();
        $this->screen()->call('closeYear')->assertForbidden();
        $this->actingAs($this->admin);
        $editing = $this->screen()->call('startEdit', $this->line);
        DB::table('account_center_capabilities')->where('account_id', $this->admin->id)->where('capability', 'distributions.manage')->delete();
        $editing->set('figures.'.$this->line.'.admin_cost', '1')->call('saveFigures', $this->line)->assertForbidden();
        $this->assertSame('18240000.00', DB::table('distribution_partners')->where('id', $this->line)->value('admin_cost'));
    }
}
