<?php

namespace Tests\Feature\Breaker;

use App\Livewire\Payouts\Lists;
use App\Services\Budgets\PartnerBalances;
use App\Services\Distributions\Setup\DistributionSetup;
use App\Services\Distributions\Setup\PayoutScales;
use App\Services\Reports\Finance\FinanceReport;
use App\Services\Signatures\PayoutSignatures;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

class LifecycleBreakTest extends BreakerCase
{
    public function test_approve_twice_is_refused_and_does_not_change_the_approver_or_time(): void
    {
        $this->approved();
        $first = DB::table('distribution_partners')->find($this->partner);
        $this->travel(1)->hours();
        $other = $this->account('fin', 'finance', $this->center);
        $e = $this->errors(fn () => $this->lists()->approve($other, $this->center, $this->partner));
        $this->assertArrayHasKey('locked', $e);
        $after = DB::table('distribution_partners')->find($this->partner);
        $this->assertSame($first->list_approved_by, $after->list_approved_by);
        $this->assertSame($first->list_approved_at, $after->list_approved_at);
    }

    public function test_approve_a_list_with_zero_families_is_refused(): void
    {
        // Nothing generated at all.
        $this->assertArrayHasKey('rows', $this->errors(fn () => $this->approve()));
        // Generated but every family loses funding before approval.
        $this->generate();
        DB::table('family_enrollments')->update(['is_active' => false]);
        $this->assertArrayHasKey('rows', $this->errors(fn () => $this->approve()));
        $this->assertFalse((bool) DB::table('distribution_partners')->where('id', $this->partner)->value('list_approved'));
        // Zero-family refusal is atomic: the draft rows that approve() dropped came back (transaction rolled back).
        $this->assertCount(2, $this->rows());
    }

    public function test_receipt_before_approval_is_refused_and_leaves_the_row_unreceived(): void
    {
        $this->generate();
        $this->assertArrayHasKey('state', $this->errors(fn () => $this->receive($this->a)));
        $this->assertSame(0, DB::table('payout_list_items')->where('is_received', true)->count());
    }

    public function test_receipt_twice_does_not_double_count_in_header_balances_or_finance(): void
    {
        $this->approved();
        $this->receive($this->a);
        $this->assertArrayHasKey('family_id', $this->errors(fn () => $this->receive($this->a)));
        $this->assertArrayHasKey('family_id', $this->errors(fn () => $this->receive($this->a, null, null, '2026-12-10')));
        $h = $this->receipts()->header($this->admin, $this->center, $this->partner);
        $this->assertSame(1, (int) $h->received);
        $this->assertSame('10.00', number_format((float) $h->received_total, 2, '.', ''));
        $year = $this->balances();
        $this->assertSame('10.00', $year['delivered']);
        $fin = app(FinanceReport::class)->report($this->admin, $this->center, 'partner');
        $this->assertEquals(10, collect($fin['rows'])->sum('cash_delivered'));
    }

    protected function balances(): array
    {
        $partnerId = (int) DB::table('partner_programs')->where('id', $this->link)->value('partner_id');

        return app(PartnerBalances::class)->year($this->admin, $this->center, $partnerId, 2026);
    }

    public function test_two_stale_screens_racing_for_the_same_family_record_one_receipt(): void
    {
        $this->approved();
        $this->actingAs($this->account('clerk', 'data_entry', $this->center));
        $t1 = Livewire::test(Lists::class, ['center' => $this->center, 'partner' => $this->partner]);
        $t2 = Livewire::test(Lists::class, ['center' => $this->center, 'partner' => $this->partner]);
        $t1->call('openReceive', $this->a)->set('reason', 'تبويب أول')->call('receive')->assertHasNoErrors();
        $t2->call('openReceive', $this->a)->set('reason', 'تبويب ثان')->call('receive')->assertHasErrors('family_id');
        $row = DB::table('payout_list_items')->where('family_id', $this->a)->first();
        $this->assertSame('تبويب أول', $row->manual_reason);
        $this->assertSame(1, DB::table('payout_list_items')->where('is_received', true)->count());
    }

    public function test_receipt_and_late_family_after_receipt_approval_are_refused(): void
    {
        $this->approved();
        $c = $this->family('C', $this->link);
        $this->receive($this->a);
        $this->receipts()->approveReceipt($this->admin, $this->center, $this->partner);
        $this->assertArrayHasKey('state', $this->errors(fn () => $this->receive($this->b)));
        $this->assertArrayHasKey('state', $this->errors(fn () => $this->lists()->addLate($this->admin, $this->center, $this->partner, $c)));
        $this->assertArrayHasKey('locked', $this->errors(fn () => $this->generate()));
        $this->assertArrayHasKey('locked', $this->errors(fn () => $this->lists()->removeFromDraft($this->admin, $this->center, $this->partner, $this->b)));
        // A signature after receipt approval must leave no orphan file.
        Storage::fake('local');
        $before = count(Storage::disk('local')->allFiles());
        $this->assertArrayHasKey('state', $this->errors(fn () => app(PayoutSignatures::class)->sign($this->admin, $this->center, $this->partner, $this->b, $this->png())));
        $this->assertSame($before, count(Storage::disk('local')->allFiles()));
    }

    public function test_receipt_approval_with_nothing_received_is_accepted(): void
    {
        // Documented behaviour probe: approving the receipt of a list where nobody received anything.
        $this->approved();
        $out = $this->outcome(fn () => $this->receipts()->approveReceipt($this->admin, $this->center, $this->partner));
        $this->assertSame('ok', $out, 'receipt approval with 0 receipts is accepted');
        $this->assertSame(0, DB::table('payout_list_items')->where('is_received', true)->count());
    }

    public function test_deleting_or_deactivating_after_approval_keeps_frozen_rows(): void
    {
        $this->approved();
        $before = $this->rows()->map(fn ($r) => [$r->family_id, $r->amount, $r->members_count])->all();
        // Family soft-deleted, enrolment deactivated, a member added: the frozen row stays.
        DB::table('families')->where('id', $this->a)->update(['deleted_at' => now()]);
        DB::table('family_enrollments')->where('family_id', $this->b)->update(['is_active' => false]);
        $p = (int) DB::table('people')->insertGetId(['center_id' => $this->center, 'first_name' => 'x', 'last_name' => 'B', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('family_members')->insert(['center_id' => $this->center, 'family_id' => $this->b, 'person_id' => $p, 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame($before, $this->rows()->map(fn ($r) => [$r->family_id, $r->amount, $r->members_count])->all());
        // Deactivated partner link / partner.
        DB::table('partner_programs')->where('id', $this->link)->update(['is_active' => false]);
        DB::table('partners')->update(['is_active' => false]);
        $this->assertSame('ok', $this->outcome(fn () => $this->receive($this->b)));
        $this->assertSame('ok', $this->outcome(fn () => $this->receive($this->a)), 'a soft-deleted family can still be paid on a frozen list');
        $this->assertSame('20.00', number_format((float) $this->balances()['delivered'], 2, '.', ''));
    }

    public function test_changing_the_scale_after_approval_does_not_touch_frozen_rows_but_prices_late_families(): void
    {
        $this->approved();
        app(PayoutScales::class)->save($this->admin, $this->center, $this->scale, ['name' => 'سلّم', 'steps' => [['members_count' => 2, 'amount' => '999']]]);
        $this->assertSame(['10.00', '10.00'], $this->rows()->pluck('amount')->all());
        $c = $this->family('C', $this->link);
        $this->lists()->addLate($this->admin, $this->center, $this->partner, $c);
        $late = DB::table('payout_list_items')->where('family_id', $c)->value('amount');
        $this->assertSame('10.00', $late, 'late family should be priced like the rest of the frozen list');
    }

    public function test_changing_the_scale_to_another_after_approval_is_refused(): void
    {
        $this->approved();
        $s2 = app(PayoutScales::class)->save($this->admin, $this->center, null, ['name' => 'ثان', 'steps' => [['members_count' => 2, 'amount' => '500']]]);
        $this->assertArrayHasKey('locked', $this->errors(fn () => app(DistributionSetup::class)->save($this->admin, $this->center, $this->dist, ['name' => 'نقدي', 'kind' => 'cash', 'program_id' => $this->program, 'distributed_on' => '2026-12-20', 'exchange_rate' => '1', 'payout_scale_id' => $s2, 'notes' => '', 'items' => []])));
    }

    public function test_exchange_rate_after_approval(): void
    {
        $this->approved();
        $out = $this->outcome(fn () => app(DistributionSetup::class)->save($this->admin, $this->center, $this->dist, ['name' => 'نقدي', 'kind' => 'cash', 'program_id' => $this->program, 'distributed_on' => '2026-12-20', 'exchange_rate' => '15000', 'payout_scale_id' => $this->scale, 'notes' => '', 'items' => []]));
        $this->assertStringStartsWith('validation', $out, 'exchange rate 1 -> 15000 on an approved cash list: '.$out);
    }

    public function test_exchange_rate_change_after_approval_when_rate_was_not_one(): void
    {
        $d = $this->newDistribution('ثانية', ['exchange_rate' => '15000']);
        $this->assertSame('15000.0000', DB::table('distributions')->where('id', $d)->value('exchange_rate'));
        $p = app(DistributionSetup::class)->addPartner($this->admin, $this->center, $d, $this->newLink('جهة ٢'));
        $this->assertGreaterThan(0, $p);
    }

    public function test_date_change_after_approval_moves_balance_year(): void
    {
        $this->approved();
        $this->receive($this->a);
        $this->assertSame('10.00', $this->balances()['delivered']);
        $out = $this->outcome(fn () => app(DistributionSetup::class)->save($this->admin, $this->center, $this->dist, ['name' => 'نقدي', 'kind' => 'cash', 'program_id' => $this->program, 'distributed_on' => '2027-01-02', 'exchange_rate' => '1', 'payout_scale_id' => $this->scale, 'notes' => '', 'items' => []]));
        $this->assertSame('ok', $out);
        $this->assertSame('0.00', $this->balances()['delivered'], 'delivered cash left the 2026 balance after a date edit on an approved + received list');
    }

    public function test_date_change_after_year_closing_is_unchecked(): void
    {
        $this->approved();
        $this->receive($this->a);
        $partnerId = (int) DB::table('partner_programs')->where('id', $this->link)->value('partner_id');
        app(PartnerBalances::class)->setFigures($this->admin, $this->center, $this->partner, ['received_amount' => '100']);
        app(PartnerBalances::class)->closeYear($this->admin, $this->center, $partnerId, 2026);
        $out = $this->outcome(fn () => app(DistributionSetup::class)->save($this->admin, $this->center, $this->dist, ['name' => 'نقدي', 'kind' => 'cash', 'program_id' => $this->program, 'distributed_on' => '2027-01-02', 'exchange_rate' => '1', 'payout_scale_id' => $this->scale, 'notes' => '', 'items' => []]));
        $this->assertStringStartsWith('validation', $out, 'moving a distribution out of a CLOSED year: '.$out);
    }

    public function test_admin_cost_and_received_amount_after_receipt_approval(): void
    {
        $this->approved();
        $this->receive($this->a);
        $this->receipts()->approveReceipt($this->admin, $this->center, $this->partner);
        $out = $this->outcome(fn () => app(PartnerBalances::class)->setFigures($this->admin, $this->center, $this->partner, ['admin_cost' => '5', 'received_amount' => '100']));
        $this->assertSame('ok', $out, 'figures are still editable after receipt approval (documented probe)');
    }

    public function test_scale_without_step_for_the_family_size(): void
    {
        $this->family('ONE', $this->link, 1);
        $this->family('THREE', $this->link, 3);
        $this->family('THIRTY', $this->link, 30);
        $this->family('ZERO', $this->link, 0);
        $r = $this->generate();
        $codes = DB::table('payout_list_items as pl')->join('families as f', 'f.id', '=', 'pl.family_id')->where('pl.distribution_partner_id', $this->partner)->whereNull('pl.deleted_at')->pluck('pl.amount', 'f.code')->all();
        ksort($codes);
        $this->assertSame(['A' => '10.00', 'B' => '10.00', 'THIRTY' => '10.00', 'THREE' => '10.00'], $codes);
        $this->assertSame(['no_step' => 1, 'no_members' => 1], $r['skipped']);
    }

    public function test_zero_amount_step_is_refused_so_no_zero_payout_row_exists(): void
    {
        $out = $this->outcome(fn () => app(PayoutScales::class)->save($this->admin, $this->center, $this->scale, ['name' => 'سلّم', 'steps' => [['members_count' => 2, 'amount' => '0']]]));
        $this->assertSame('validation:steps.0.amount,steps', $out);
    }

    public function test_family_without_recipient_is_listed_and_can_be_paid_and_printed(): void
    {
        $this->family('NORCV', $this->link, 2, false);
        $this->approved();
        $this->assertCount(3, $this->rows());
        $row = $this->receipts()->all($this->admin, $this->center, $this->partner)->firstWhere('code', 'NORCV');
        $this->assertNull($row->receiver);
        $no = DB::table('families')->where('code', 'NORCV')->value('id');
        $this->assertSame('ok', $this->outcome(fn () => $this->receive($no)));
    }

    public function test_family_moves_partner_between_generation_and_approval(): void
    {
        $link2 = $this->newLink('جهة ثانية');
        $p2 = app(DistributionSetup::class)->addPartner($this->admin, $this->center, $this->dist, $link2);
        $this->generate();
        $this->generate($p2);
        $this->assertCount(0, $this->rows($p2));
        DB::table('family_enrollments')->where('family_id', $this->b)->update(['is_active' => false]);
        $this->enrol($this->b, $link2);
        $this->approve();
        $this->assertSame([$this->a], $this->rows()->pluck('family_id')->all(), 'B dropped from partner 1 at approval');
        // Partner 2 never got B: its list is empty and cannot be approved until it is regenerated.
        $this->assertArrayHasKey('rows', $this->errors(fn () => $this->approve($p2)));
        $this->generate($p2);
        $this->assertSame([$this->b], $this->rows($p2)->pluck('family_id')->all());
        $this->approve($p2);
    }

    public function test_same_family_cannot_be_active_in_two_partner_links_and_never_listed_twice(): void
    {
        $link2 = $this->newLink('جهة ثانية');
        $p2 = app(DistributionSetup::class)->addPartner($this->admin, $this->center, $this->dist, $link2);
        try {
            $this->enrol($this->a, $link2);
            $this->fail('expected the unique guard');
        } catch (UniqueConstraintViolationException) {
            $this->assertTrue(true);
        }
        $this->generate();
        DB::table('family_enrollments')->where('family_id', $this->a)->update(['is_active' => false]);
        $this->enrol($this->a, $link2);
        $r2 = $this->generate($p2);
        $this->assertSame(1, $r2['skipped']['already_listed'] ?? 0);
        $this->assertSame(1, DB::table('payout_list_items')->where('family_id', $this->a)->whereNull('deleted_at')->count());
    }

    public function test_no_database_uniqueness_on_family_per_list(): void
    {
        $this->generate();
        $row = (array) DB::table('payout_list_items')->where('family_id', $this->a)->first();
        unset($row['id']);
        DB::table('payout_list_items')->insert($row);
        $this->assertSame(2, DB::table('payout_list_items')->where('family_id', $this->a)->count());
        $this->assertSame('30.00', number_format((float) $this->lists()->overview($this->admin, $this->center, $this->partner)['total'], 2, '.', ''));
    }

    public function test_generate_twice_is_idempotent_no_duplicate_rows(): void
    {
        $this->generate();
        $this->generate();
        $this->assertCount(2, $this->rows());
        $this->assertSame(2, DB::table('payout_list_items')->count());
    }

    public function test_late_family_already_paid_in_another_distribution_is_priced_again(): void
    {
        $this->approved();
        $this->receive($this->a);
        $d2 = $this->newDistribution('توزيعة ثانية');
        $p2 = app(DistributionSetup::class)->addPartner($this->admin, $this->center, $d2, $this->link);
        $this->generate($p2);
        // Family A already received in distribution 1; it is listed again in distribution 2 (different distribution: legitimate?).
        $this->assertContains($this->a, $this->rows($p2)->pluck('family_id')->all());
    }

    public function test_late_family_already_on_a_list_of_this_distribution_is_refused(): void
    {
        $this->approved();
        $this->assertArrayHasKey('family_id', $this->errors(fn () => $this->lists()->addLate($this->admin, $this->center, $this->partner, $this->a)));
        // A family of ANOTHER center cannot be added late.
        $o = $this->secondCenter();
        $fam = (int) DB::table('families')->insertGetId(['center_id' => $o, 'code' => 'X1', 'created_at' => now(), 'updated_at' => now()]);
        $this->assertArrayHasKey('family_id', $this->errors(fn () => $this->lists()->addLate($this->admin, $this->center, $this->partner, $fam)));
    }

    public function test_late_family_with_enrolment_in_another_partner_is_refused_on_a_partner_list(): void
    {
        $this->approved();
        $link2 = $this->newLink('جهة ٣');
        $z = $this->family('Z', $link2);
        $this->assertArrayHasKey('family_id', $this->errors(fn () => $this->lists()->addLate($this->admin, $this->center, $this->partner, $z)));
    }

    public function test_removing_a_family_from_an_approved_list_is_refused(): void
    {
        $this->approved();
        $this->assertArrayHasKey('locked', $this->errors(fn () => $this->lists()->removeFromDraft($this->admin, $this->center, $this->partner, $this->a)));
    }

    public function test_removing_partner_or_deleting_distribution_after_approval_is_refused(): void
    {
        $this->approved();
        $setup = app(DistributionSetup::class);
        $this->assertArrayHasKey('partner', $this->errors(fn () => $setup->removePartner($this->admin, $this->center, $this->partner)));
        $this->assertArrayHasKey('record', $this->errors(fn () => $setup->delete($this->admin, $this->center, $this->dist)));
    }

    public function test_deleting_a_draft_generated_distribution_is_refused_but_removal_of_partner_deletes_drafts(): void
    {
        $this->generate();
        $this->assertArrayHasKey('record', $this->errors(fn () => app(DistributionSetup::class)->delete($this->admin, $this->center, $this->dist)));
        app(DistributionSetup::class)->removePartner($this->admin, $this->center, $this->partner);
        $this->assertSame(0, $this->rows()->count());
        $this->assertSame(404, $this->codeOf(fn () => $this->generate()));
    }

    public function test_scale_deletion_while_in_use_is_refused(): void
    {
        $this->assertArrayHasKey('record', $this->errors(fn () => app(PayoutScales::class)->delete($this->admin, $this->center, $this->scale)));
    }

    public function test_distribution_that_loses_its_scale_steps_cannot_generate(): void
    {
        DB::table('payout_scale_steps')->update(['deleted_at' => now()]);
        $this->assertArrayHasKey('not_ready', $this->errors(fn () => $this->generate()));
    }

    public function test_receipt_in_a_closed_year_is_refused(): void
    {
        $this->approved();
        $partnerId = (int) DB::table('partner_programs')->where('id', $this->link)->value('partner_id');
        app(PartnerBalances::class)->closeYear($this->admin, $this->center, $partnerId, 2026);
        $this->assertArrayHasKey('state', $this->errors(fn () => $this->receive($this->a)));
    }

    public function test_approve_receipt_in_closed_year_and_late_family_in_closed_year(): void
    {
        $this->approved();
        $partnerId = (int) DB::table('partner_programs')->where('id', $this->link)->value('partner_id');
        app(PartnerBalances::class)->closeYear($this->admin, $this->center, $partnerId, 2026);
        $c = $this->family('C', $this->link);
        $this->assertSame('validation:state', $this->outcome(fn () => $this->lists()->addLate($this->admin, $this->center, $this->partner, $c)), 'late family into a closed-year list');
    }

    public function test_receive_date_edge_cases(): void
    {
        $this->approved();
        foreach (['١٢٣٤-١٠-١٠', '2026-12-09 ', "2026-12-09\n", '2026-1-9', '1999-12-31', '0000-00-00'] as $bad) {
            $this->assertArrayHasKey('date', $this->errors(fn () => $this->receive($this->a, null, null, $bad)), $bad);
        }
        // Date before the distribution's own date is accepted.
        $this->assertSame('ok', $this->outcome(fn () => $this->receive($this->a, null, null, '2020-01-01')), 'receipt dated years before the distribution date');
    }

    public function test_reason_edge_cases(): void
    {
        $this->approved();
        foreach (['', '  ', 'ab', str_repeat('ا', 256), "\u{200F}\u{200F}\u{200F}"] as $reason) {
            $out = $this->outcome(fn () => $this->receipts()->receive($this->admin, $this->center, $this->partner, $this->a, ['method' => 'manual', 'reason' => $reason, 'date' => '2026-12-09']));
            $this->assertSame('validation:reason', $out, 'reason of length '.mb_strlen($reason));
            $this->assertFalse((bool) DB::table('payout_list_items')->where('family_id', $this->a)->value('is_received'));
        }
    }

    public function test_proxy_member_of_another_family_is_refused(): void
    {
        $this->approved();
        $bMember = (int) DB::table('family_members')->where('family_id', $this->b)->where('is_receiver', false)->value('id');
        $out = $this->outcome(fn () => $this->receipts()->receive($this->admin, $this->center, $this->partner, $this->a, ['method' => 'manual', 'reason' => 'وكيل', 'date' => '2026-12-09', 'proxy' => ['member' => $bMember]]));
        $this->assertSame('validation:proxy_member', $out);
        $this->assertFalse((bool) DB::table('payout_list_items')->where('family_id', $this->a)->value('is_received'));
    }

    protected function png(): string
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
}
