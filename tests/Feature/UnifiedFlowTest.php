<?php

namespace Tests\Feature;

use App\Livewire\Distributions\ListBoard;
use App\Livewire\Partners\Portal;
use App\Livewire\Payouts\Lists;
use App\Models\Account;
use App\Services\Budgets\Budgets;
use App\Services\Budgets\PartnerBalances;
use App\Services\Distributions\Setup\DistributionSetup;
use App\Services\Payouts\DistributionBoard;
use App\Services\Payouts\PartnerPortal;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Feature\Breaker\BreakerCase;

/** From the budget to the closed list (2026-12-23): every list at once, every step can be taken back, and the partner sees only its own. */
class UnifiedFlowTest extends BreakerCase
{
    private int $second;

    private int $c;

    private function secondList(): void
    {
        $link = $this->newLink('جهة ثانية');
        $this->second = app(DistributionSetup::class)->addPartner($this->admin, $this->center, $this->dist, $link);
        $this->c = $this->family('C', $link);
    }

    private function staff(): Account
    {
        $staff = $this->account('field', 'partner_staff', $this->center);
        DB::table('account_partner_links')->insert(['account_id' => $staff->id, 'center_id' => $this->center, 'partner_id' => $this->partnerId(), 'created_at' => now(), 'updated_at' => now()]);

        return $staff;
    }

    private function partnerId(): int
    {
        return (int) DB::table('partner_programs')->where('id', $this->link)->value('partner_id');
    }

    private function runOn(string $action, int $list, string $reason = '', ?Account $who = null): array
    {
        return app(DistributionBoard::class)->run($who ?? $this->admin, $this->center, $this->dist, $action, $list, $reason);
    }

    private function list(int $id): object
    {
        return app(DistributionBoard::class)->view($this->admin, $this->center, $this->dist)['lists']->firstWhere('id', $id);
    }

    public function test_every_list_is_prepared_approved_and_closed_from_one_page(): void
    {
        $this->secondList();
        $empty = app(DistributionSetup::class)->addPartner($this->admin, $this->center, $this->dist, $this->newLink('بلا عائلات'));
        $this->assertNotContains('approve', $this->list($this->partner)->do, 'an empty list is not approved');
        foreach ([$this->partner, $this->second, $empty] as $id) {
            $this->assertTrue($this->runOn('prepare', $id)['ok']);
        }
        $this->assertSame([2, 1, 0], [$this->list($this->partner)->rows, $this->list($this->second)->rows, $this->list($empty)->rows]);
        // One refusal is a message, and the others go on.
        $this->assertFalse($this->runOn('approve', $empty)['ok']);
        $this->assertTrue($this->runOn('approve', $this->partner)['ok']);
        $this->assertTrue($this->runOn('approve', $this->second)['ok']);
        $this->receive($this->c, null, $this->second);
        $this->assertSame(['close'], $this->list($this->second)->do);
        $this->assertTrue($this->runOn('close', $this->second)['ok']);
        $this->assertSame('receipt_approved', $this->list($this->second)->state);
        $this->assertTrue($this->runOn('reopen', $this->second, 'أُغلقت بالخطأ')['ok']);
        $this->assertSame('approved', $this->list($this->second)->state);
        // A list of another distribution is not reached through this one.
        $other = app(DistributionSetup::class)->addPartner($this->admin, $this->center, $this->newDistribution('أخرى'), $this->link);
        $this->assertSame('http:404', $this->outcome(fn () => $this->runOn('prepare', $other)));
        $this->assertSame('http:422', $this->outcome(fn () => $this->runOn('delete', $this->partner)));
    }

    public function test_an_approval_is_taken_back_only_before_anyone_receives(): void
    {
        $this->approved();
        $this->assertArrayHasKey('undo_reason', $this->errors(fn () => $this->lists()->unapprove($this->admin, $this->center, $this->partner, ' ')));
        $entry = $this->account('entry', 'data_entry', $this->center);
        $this->assertSame('http:403', $this->outcome(fn () => $this->lists()->unapprove($entry, $this->center, $this->partner, 'خطأ')));
        $this->lists()->unapprove($this->admin, $this->center, $this->partner, 'سعر خاطئ');
        $row = DB::table('distribution_partners')->find($this->partner);
        $this->assertSame([0, null, null], [(int) $row->list_approved, $row->list_approved_at, $row->list_approved_by]);
        $this->assertStringContainsString('سعر خاطئ', (string) DB::table('account_audit_events')->where('event_type', 'payouts.unapproved')->value('details'));
        // A draft again: it can be corrected and approved once more.
        $this->lists()->removeFromDraft($this->admin, $this->center, $this->partner, $this->b);
        $this->approve();
        $this->receive($this->a);
        $this->assertSame('validation:state', $this->outcome(fn () => $this->lists()->unapprove($this->admin, $this->center, $this->partner, 'متأخر')));
        $this->assertNotContains('unapprove', $this->list($this->partner)->do);
    }

    public function test_an_approval_of_a_closed_year_stays(): void
    {
        $this->approved();
        app(PartnerBalances::class)->closeYear($this->admin, $this->center, $this->partnerId(), 2026, '0');
        $this->assertSame('validation:state', $this->outcome(fn () => $this->lists()->unapprove($this->admin, $this->center, $this->partner, 'سبب كاف')));
    }

    public function test_a_receipt_is_undone_with_a_reason_and_its_traces_go_with_it(): void
    {
        $this->approved();
        $this->receive($this->a);
        $first = fn () => DB::table('family_enrollments')->where('family_id', $this->a)->value('first_received_on');
        $this->assertNotNull($first());
        $undo = fn (?Account $who = null, string $reason = 'سُجّل بالخطأ') => $this->receipts()->undoReceive($who ?? $this->admin, $this->center, $this->partner, $this->a, $reason);
        $this->assertSame('validation:undo_reason', $this->outcome(fn () => $undo(null, 'x')));
        // Someone who neither recorded it nor approves lists cannot.
        $entry = $this->account('entry', 'data_entry', $this->center);
        $this->assertSame('http:403', $this->outcome(fn () => $undo($entry)));
        $undo();
        $row = DB::table('payout_list_items')->where('family_id', $this->a)->first();
        $this->assertSame([0, null, null, null], [(int) $row->is_received, $row->received_at, $row->received_by, $row->manual_reason]);
        $this->assertNull($first());
        $this->assertSame('0.00', app(PartnerBalances::class)->year($this->admin, $this->center, $this->partnerId(), 2026)['delivered']);
        $this->assertSame('validation:family_id', $this->outcome($undo));
        // Whoever recorded it may correct it the same day, not later.
        $this->receive($this->a, $entry);
        $this->assertSame('ok', $this->outcome(fn () => $undo($entry)));
        $this->receive($this->a, $entry);
        DB::table('payout_list_items')->where('family_id', $this->a)->update(['updated_at' => now()->subDay()]);
        $this->assertSame('http:403', $this->outcome(fn () => $undo($entry)));
        // Closed: nothing moves.
        $this->receipts()->approveReceipt($this->admin, $this->center, $this->partner);
        $this->assertSame('validation:state', $this->outcome($undo));
        $this->assertSame(2, DB::table('account_audit_events')->where('event_type', 'payouts.receipt_undone')->count());
    }

    public function test_a_partner_hands_its_list_in_and_the_center_returns_or_closes_it(): void
    {
        $this->secondList();
        $staff = $this->staff();
        $this->generate();
        $this->assertSame('validation:state', $this->outcome(fn () => $this->receipts()->submit($staff, $this->center, $this->partner)), 'a draft is not handed in');
        $this->approve();
        $this->generate($this->second);
        $this->approve($this->second);
        $this->receive($this->a, $staff);
        $this->assertSame('http:403', $this->outcome(fn () => $this->receipts()->submit($staff, $this->center, $this->second)));
        $this->assertSame('http:403', $this->outcome(fn () => $this->receipts()->unsubmit($staff, $this->center, $this->second)));
        $this->receipts()->submit($staff, $this->center, $this->partner);
        // Handed in: the partner stops, the center does not.
        $this->assertFalse($this->receipts()->header($staff, $this->center, $this->partner)->can_receive);
        $this->assertSame('validation:state', $this->outcome(fn () => $this->receive($this->b, $staff)));
        $this->assertSame('validation:state', $this->outcome(fn () => $this->receipts()->undoReceive($staff, $this->center, $this->partner, $this->a, 'سبب كاف')));
        $this->assertTrue($this->list($this->partner)->submitted);
        $this->assertTrue($this->runOn('return', $this->partner)['ok']);
        $this->assertSame('ok', $this->outcome(fn () => $this->receive($this->b, $staff)));
        $this->receipts()->submit($staff, $this->center, $this->partner);
        $this->assertTrue($this->runOn('close', $this->partner)['ok']);
        $this->assertSame('validation:state', $this->outcome(fn () => $this->receipts()->unsubmit($staff, $this->center, $this->partner)), 'closed is closed');
        foreach (DistributionBoard::ACTIONS as $action) {
            $this->assertNotSame('ok', $this->outcome(function () use ($action, $staff) {
                $r = $this->runOn($action, $this->second, 'سبب كاف', $staff);
                $r['ok'] || abort(403);
            }), $action);
        }
        $this->assertSame('http:403', $this->outcome(fn () => app(DistributionBoard::class)->view($staff, $this->center, $this->dist)));
    }

    public function test_the_partner_page_shows_only_its_own_money_and_lists(): void
    {
        $this->secondList();
        $this->approved();
        $this->generate($this->second);
        $this->approve($this->second);
        $this->receive($this->a);
        app(PartnerBalances::class)->setFigures($this->admin, $this->center, $this->partner, ['received_amount' => '77', 'admin_cost' => '3']);
        app(PartnerBalances::class)->setFigures($this->admin, $this->center, $this->second, ['received_amount' => '98765']);
        $staff = $this->staff();
        $view = app(PartnerPortal::class)->view($staff, $this->center, 2026);
        $this->assertSame([$this->partner], $view['lists']->pluck('id')->map(fn ($v) => (int) $v)->all());
        $this->assertSame(['77.00', '10.00', '3.00', '64.00'], [$view['partners'][0]->money['incoming'], $view['partners'][0]->money['delivered'], $view['partners'][0]->money['admin'], $view['partners'][0]->money['closing']]);
        $this->assertCount(1, $view['budgets']);
        $this->assertSame([20.0, 10.0], [$view['budgets'][0]->planned, $view['budgets'][0]->delivered]);

        foreach (['ar', 'en'] as $locale) {
            $this->actingAs($staff)->get("/$locale/my-distributions")->assertOk()->assertSee('>77<', false)->assertDontSee('جهة ثانية')->assertDontSee('98,765')->assertDontSee('1,000,000');
        }
        Livewire::actingAs($staff)->test(Portal::class)->call('hand', $this->partner, true)->assertHasNoErrors()->assertSee(__('payouts.submit_done'))
            ->call('hand', $this->partner, false)->assertHasNoErrors()->call('hand', $this->second, true)->assertForbidden();
        // Not theirs: another partner's money, other centers, and the page for everyone else.
        $other = (int) DB::table('distribution_partners as dp')->join('partner_programs as pp', 'pp.id', '=', 'dp.partner_program_id')->where('dp.id', $this->second)->value('pp.partner_id');
        $this->assertSame('http:403', $this->outcome(fn () => app(PartnerBalances::class)->ownYear($staff, $this->center, $other, 2026)));
        $this->assertSame('http:403', $this->outcome(fn () => app(PartnerPortal::class)->view($staff, $this->secondCenter(), 2026)));
        $this->actingAs($this->admin)->get('/ar/my-distributions')->assertForbidden();
        $lost = $this->account('lost', 'partner_staff', $this->center);
        $this->actingAs($lost)->get('/ar/my-distributions')->assertOk()->assertSee(__('partner_portal.no_partner'))->assertDontSee('جهة ثانية');
    }

    public function test_the_screens_carry_the_actions(): void
    {
        $this->generate();
        $url = "/ar/distributions?center={$this->center}&distribution={$this->dist}";
        $this->actingAs($this->admin)->get($url)->assertOk()->assertSee('data-board', false)->assertDontSee('id="dist-form"', false);
        $this->get($url.'&stage=setup')->assertOk()->assertSee('id="dist-form"', false);
        $viewer = $this->account('reader', 'viewer', $this->center);
        $this->actingAs($viewer)->get($url)->assertOk()->assertSee(__('board.waiting'));
        Livewire::actingAs($viewer)->test(ListBoard::class, ['center' => $this->center, 'distribution' => $this->dist])->call('run', 'approve', $this->partner)->assertForbidden();
        Livewire::actingAs($this->admin)->test(ListBoard::class, ['center' => $this->center, 'distribution' => $this->dist])->call('run', 'approve', $this->partner)->assertReturned(['ok' => true, 'message' => '']);
        $this->assertSame(1, (int) DB::table('distribution_partners')->where('id', $this->partner)->value('list_approved'));
        Livewire::actingAs($this->admin)->test(Lists::class, ['center' => $this->center, 'partner' => $this->partner])->assertSee(__('payouts.unapprove_title'))
            ->set('undoReason', 'x')->call('unapprove')->assertHasErrors('undo_reason')->set('undoReason', 'خطأ بالأسماء')->call('unapprove')->assertHasNoErrors();
        $this->approve();
        $this->receive($this->a);
        Livewire::test(Lists::class, ['center' => $this->center, 'partner' => $this->partner])->assertSee(__('payouts.undo'))->call('openUndo', $this->a)
            ->set('undoReason', 'غير صحيح')->call('undoReceive')->assertHasNoErrors()->assertSet('undoFamily', null);
        $this->assertSame(0, (int) DB::table('payout_list_items')->where('family_id', $this->a)->value('is_received'));
    }

    public function test_a_budget_fixes_the_funder_and_kind_of_its_distributions(): void
    {
        $mcc = (int) DB::table('programs')->where('code', '!=', 'CP')->value('id');
        $input = ['name' => 'جديدة', 'kind' => 'cash', 'distributed_on' => '2026-12-20', 'exchange_rate' => '1', 'payout_scale_id' => $this->scale, 'items' => []];
        $save = fn (array $over, ?int $id = null) => app(DistributionSetup::class)->save($this->admin, $this->center, $id, $over + $input);
        $this->assertArrayHasKey('budget_id', $this->errors(fn () => $save(['program_id' => $this->program])));
        $budget = $this->budgetFor($this->center, 'cash', $mcc);
        $id = $save(['budget_id' => $budget, 'program_id' => $this->program]);
        $this->assertSame($mcc, (int) DB::table('distributions')->where('id', $id)->value('program_id'), 'the funder is the budget\'s');
        // Moving to a budget of another funder is refused; one made before budgets stays editable without one.
        $this->assertArrayHasKey('budget_id', $this->errors(fn () => $save(['budget_id' => $this->budgetFor($this->center, 'cash', $this->program), 'program_id' => $mcc], $id)));
        DB::table('distributions')->where('id', $id)->update(['budget_id' => null]);
        $this->assertSame('ok', $this->outcome(fn () => $save(['name' => 'قديمة', 'program_id' => $mcc, 'budget_id' => ''], $id)));
        // The funder of a budget in use changes only with its distributions.
        app(Budgets::class)->link($this->admin, $this->center, $budget, $id);
        $this->assertArrayHasKey('program_id', $this->errors(fn () => app(Budgets::class)->save($this->admin, $this->center, $budget, ['name' => 'م', 'program_id' => $this->program, 'kind' => 'cash', 'amount' => '5', 'currency' => 'SYP', 'starts_on' => '2026-01-01'])));
        $this->assertSame('ok', $this->outcome(fn () => app(Budgets::class)->save($this->admin, $this->center, $budget, ['name' => 'مصححة', 'program_id' => $mcc, 'kind' => 'cash', 'payout_scale_id' => $this->scale, 'amount' => '5', 'currency' => 'SYP', 'starts_on' => '2026-01-01'])));
    }

    public function test_old_distributions_get_yearly_budgets_and_it_can_be_undone(): void
    {
        $this->approved();
        $this->receive($this->a);
        app(PartnerBalances::class)->setFigures($this->admin, $this->center, $this->partner, ['received_amount' => '15', 'admin_cost' => '3']);
        $old = $this->newDistribution('قديمة', ['distributed_on' => '2025-05-01']);
        $kept = $this->newDistribution('لها ميزانية');
        $own = (int) DB::table('distributions')->where('id', $kept)->value('budget_id');
        DB::table('distributions')->whereIn('id', [$this->dist, $old])->update(['budget_id' => null]);
        $before = DB::table('budgets')->count();

        $this->artisan('budgets:from-history', ['--dry-run' => true])->assertSuccessful();
        $this->assertSame($before, DB::table('budgets')->count());
        $this->artisan('budgets:from-history')->assertSuccessful();
        $b = DB::table('budgets')->where('name', 'ميزانية CP 2026')->first();
        // Lists 20 + admin 3 is more than the 15 that came in.
        $this->assertSame(['23.00', $this->program, 'cash'], [$b->amount, (int) $b->program_id, $b->kind]);
        $this->assertSame((int) $b->id, (int) DB::table('distributions')->where('id', $this->dist)->value('budget_id'));
        $this->assertSame($own, (int) DB::table('distributions')->where('id', $kept)->value('budget_id'));
        $this->assertSame('0.00', DB::table('budgets')->where('name', 'ميزانية CP 2025')->value('amount'));

        // Again: nothing doubles, and an amount a person corrected is kept.
        DB::table('budgets')->where('id', $b->id)->update(['amount' => 500, 'updated_by' => $this->admin->id]);
        DB::table('distributions')->where('id', $this->dist)->update(['budget_id' => null]);
        $this->artisan('budgets:from-history')->assertSuccessful();
        $this->assertSame([$before + 2, '500.00'], [DB::table('budgets')->count(), DB::table('budgets')->where('id', $b->id)->value('amount')]);

        $this->artisan('budgets:from-history', ['--undo' => true])->assertSuccessful();
        $this->assertSame([null, null, $own], [DB::table('distributions')->where('id', $this->dist)->value('budget_id'), DB::table('distributions')->where('id', $old)->value('budget_id'), (int) DB::table('distributions')->where('id', $kept)->value('budget_id')]);
        $this->assertNotNull(DB::table('budgets')->where('name', 'ميزانية CP 2025')->value('deleted_at'));
        $this->assertNull(DB::table('budgets')->where('id', $b->id)->value('deleted_at'), 'an edited budget is not removed');
        $this->artisan('budgets:from-history')->assertSuccessful();
        $this->assertNull(DB::table('budgets')->where('name', 'ميزانية CP 2025')->value('deleted_at'));
    }
}
