<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Services\Distributions\Setup\DistributionSetup;
use App\Services\Distributions\Setup\PayoutScales;
use App\Services\Payouts\PayoutLists;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class PayoutListsTest extends TestCase
{
    use RefreshDatabase;

    private int $center;

    private Account $admin;

    private int $link;

    protected function setUp(): void
    {
        parent::setUp();
        $this->center = $this->seedBase();
        $this->admin = $this->account('boss', 'administrator', $this->center);
        $program = (int) DB::table('programs')->where('code', 'F2F')->value('id');
        $partner = (int) DB::table('partners')->insertGetId(['center_id' => $this->center, 'name_ar' => 'كنيسة الأمل', 'partner_group_id' => DB::table('partner_groups')->value('id'), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->link = (int) DB::table('partner_programs')->insertGetId(['center_id' => $this->center, 'partner_id' => $partner, 'program_id' => $program, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function family(string $code, int $members, ?int $link = null): int
    {
        $id = (int) DB::table('families')->insertGetId(['center_id' => $this->center, 'code' => $code, 'created_at' => now(), 'updated_at' => now()]);
        for ($i = 0; $i < $members; $i++) {
            $p = (int) DB::table('people')->insertGetId(['center_id' => $this->center, 'first_name' => 'فرد'.$i, 'last_name' => $code, 'is_beneficiary' => true, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('family_members')->insert(['center_id' => $this->center, 'family_id' => $id, 'person_id' => $p, 'is_receiver' => false, 'created_at' => now(), 'updated_at' => now()]);
        }
        if ($link !== null) {
            DB::table('family_enrollments')->insert(['center_id' => $this->center, 'family_id' => $id, 'partner_program_id' => $link, 'is_active' => true, 'activated_on' => '2026-01-01', 'created_at' => now(), 'updated_at' => now()]);
        }

        return $id;
    }

    /** @return array{0: int, 1: int} distribution and its partner row */
    private function cashList(?int $link = null): array
    {
        $scale = app(PayoutScales::class)->save($this->admin, $this->center, null, ['name' => 'سلّم', 'steps' => [['members_count' => 2, 'amount' => '10'], ['members_count' => 4, 'amount' => '25.50']]]);

        return $this->distribution(['name' => 'نقدي', 'kind' => 'cash', 'payout_scale_id' => $scale, 'exchange_rate' => '13500', 'items' => []], $link);
    }

    private function distribution(array $input, ?int $link = null): array
    {
        $svc = app(DistributionSetup::class);
        $id = $svc->save($this->admin, $this->center, null, $input + ['program_id' => DB::table('programs')->value('id'), 'distributed_on' => '2026-12-20', 'notes' => '']);

        return [$id, $svc->addPartner($this->admin, $this->center, $id, $link ?? $this->link)];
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

    private function amounts(int $partner): array
    {
        return DB::table('payout_list_items as pl')->join('families as f', 'f.id', '=', 'pl.family_id')->where('pl.distribution_partner_id', $partner)->whereNull('pl.deleted_at')
            ->orderBy('f.code')->pluck('pl.amount', 'f.code')->all();
    }

    public function test_generate_lists_funded_families_priced_by_the_scale_and_last_step(): void
    {
        [, $partner] = $this->cashList();
        $this->family('A', 2, $this->link);
        $this->family('B', 3, $this->link);
        $this->family('C', 7, $this->link);
        $this->family('D', 1, $this->link);
        $this->family('E', 0, $this->link);
        $this->family('F', 4);
        $result = app(PayoutLists::class)->generate($this->admin, $this->center, $partner);
        $this->assertSame(2, $result['added']);
        $this->assertSame(['no_step' => 2, 'no_members' => 1], $result['skipped']);
        $this->assertSame(['A' => '10.00', 'C' => '25.50'], $this->amounts($partner));
        $this->assertSame(7, (int) DB::table('payout_list_items')->where('distribution_partner_id', $partner)->where('family_id', DB::table('families')->where('code', 'C')->value('id'))->value('members_count'));
        $this->assertDatabaseHas('account_audit_events', ['event_type' => 'payouts.generated', 'subject_id' => $partner]);
        $again = app(PayoutLists::class)->generate($this->admin, $this->center, $partner);
        $this->assertSame(0, $again['added'] + $again['updated'] + $again['removed']);
    }

    public function test_draft_is_refreshed_and_dropped_families_leave_the_list(): void
    {
        [, $partner] = $this->cashList();
        $a = $this->family('A', 2, $this->link);
        $b = $this->family('B', 2, $this->link);
        $svc = app(PayoutLists::class);
        $svc->generate($this->admin, $this->center, $partner);
        $person = (int) DB::table('people')->insertGetId(['center_id' => $this->center, 'first_name' => 'جديد', 'last_name' => 'A', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('family_members')->insert(['center_id' => $this->center, 'family_id' => $a, 'person_id' => $person, 'is_receiver' => false, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('family_members')->insert(['center_id' => $this->center, 'family_id' => $a, 'person_id' => DB::table('people')->insertGetId(['center_id' => $this->center, 'first_name' => 'آخر', 'last_name' => 'A', 'created_at' => now(), 'updated_at' => now()]), 'is_receiver' => false, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('family_enrollments')->where('family_id', $b)->update(['is_active' => false]);
        $result = $svc->generate($this->admin, $this->center, $partner);
        $this->assertSame(1, $result['updated']);
        $this->assertSame(1, $result['removed']);
        $this->assertSame(['A' => '25.50'], $this->amounts($partner));
        $this->assertSame(1, DB::table('payout_list_items')->where('family_id', $b)->whereNotNull('deleted_at')->count());
    }

    public function test_in_kind_rows_carry_scaled_quantities_and_need_items(): void
    {
        [, $empty] = $this->distribution(['name' => 'عيني فارغ', 'kind' => 'in_kind', 'payout_scale_id' => null, 'exchange_rate' => null, 'items' => [['item_name' => 'أرز', 'unit' => 'كغ', 'quantity' => '5', 'basis' => 'per_family']]]);
        $this->family('A', 3, $this->link);
        DB::table('distribution_items')->insert(['center_id' => $this->center, 'distribution_id' => DB::table('distribution_partners')->where('id', $empty)->value('distribution_id'), 'item_name' => 'زيت', 'unit' => 'ل', 'quantity' => '1.50', 'basis' => 'per_member', 'created_at' => now(), 'updated_at' => now()]);
        app(PayoutLists::class)->generate($this->admin, $this->center, $empty);
        $row = DB::table('payout_list_items')->where('distribution_partner_id', $empty)->first();
        $this->assertNull($row->amount);
        $items = collect(json_decode($row->items, true))->keyBy('item_name');
        $this->assertSame('5.00', $items['أرز']['total']);
        $this->assertSame('4.50', $items['زيت']['total']);
        $this->assertSame('per_member', $items['زيت']['basis']);
    }

    public function test_cash_without_scale_steps_cannot_be_generated(): void
    {
        $scale = app(PayoutScales::class)->save($this->admin, $this->center, null, ['name' => 'فارغ', 'steps' => [['members_count' => 1, 'amount' => '1']]]);
        [, $partner] = $this->distribution(['name' => 'بلا درجات', 'kind' => 'cash', 'payout_scale_id' => $scale, 'exchange_rate' => '1', 'items' => []]);
        DB::table('payout_scale_steps')->where('payout_scale_id', $scale)->update(['deleted_at' => now()]);
        $this->assertArrayHasKey('not_ready', $this->errors(fn () => app(PayoutLists::class)->generate($this->admin, $this->center, $partner)));
    }

    public function test_approval_freezes_amounts_and_is_atomic(): void
    {
        [, $partner] = $this->cashList();
        $a = $this->family('A', 2, $this->link);
        $svc = app(PayoutLists::class);
        $finance = $this->account('fin', 'finance', $this->center);
        $this->assertArrayHasKey('rows', $this->errors(fn () => $svc->approve($finance, $this->center, $partner)));
        $this->assertFalse((bool) DB::table('distribution_partners')->where('id', $partner)->value('list_approved'));
        $this->assertSame(403, $this->codeOf(fn () => $svc->approve($this->account('entry', 'data_entry', $this->center), $this->center, $partner)));
        $this->family('B', 4, $this->link);
        $svc->generate($this->admin, $this->center, $partner);
        $svc->approve($finance, $this->center, $partner);
        $row = DB::table('distribution_partners')->find($partner);
        $this->assertTrue((bool) $row->list_approved);
        $this->assertSame($finance->id, (int) $row->list_approved_by);
        $this->assertNotNull($row->list_approved_at);
        $this->assertSame(['A' => '10.00', 'B' => '25.50'], $this->amounts($partner));
        // Frozen: member and scale changes never touch the rows; regenerating, removing and re-approving are refused.
        DB::table('payout_scale_steps')->update(['amount' => '99']);
        DB::table('family_enrollments')->where('family_id', $a)->update(['is_active' => false]);
        $this->assertSame(['A' => '10.00', 'B' => '25.50'], $this->amounts($partner));
        $this->assertArrayHasKey('locked', $this->errors(fn () => $svc->generate($this->admin, $this->center, $partner)));
        $this->assertArrayHasKey('locked', $this->errors(fn () => $svc->approve($finance, $this->center, $partner)));
        $this->assertArrayHasKey('locked', $this->errors(fn () => $svc->removeFromDraft($this->admin, $this->center, $partner, $a)));
        $this->assertDatabaseHas('account_audit_events', ['event_type' => 'payouts.approved', 'subject_id' => $partner]);
        $this->assertTrue(app(DistributionSetup::class)->isLocked((int) $row->distribution_id));
    }

    public function test_a_family_is_listed_once_per_distribution_and_archive_duplicates_survive(): void
    {
        [$dist, $first] = $this->cashList();
        $partner2 = (int) DB::table('partners')->insertGetId(['center_id' => $this->center, 'name_ar' => 'جهة ثانية', 'partner_group_id' => DB::table('partner_groups')->value('id'), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $other = (int) DB::table('partner_programs')->insertGetId(['center_id' => $this->center, 'partner_id' => $partner2, 'program_id' => DB::table('programs')->where('code', 'F2F')->value('id'), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $second = app(DistributionSetup::class)->addPartner($this->admin, $this->center, $dist, $other);
        $a = $this->family('A', 2, $this->link);
        $svc = app(PayoutLists::class);
        $svc->generate($this->admin, $this->center, $first);
        // The family moves to the second partner's funding after it was listed under the first.
        DB::table('family_enrollments')->where('family_id', $a)->update(['is_active' => false]);
        DB::table('family_enrollments')->insert(['center_id' => $this->center, 'family_id' => $a, 'partner_program_id' => $other, 'is_active' => true, 'activated_on' => '2026-12-01', 'created_at' => now(), 'updated_at' => now()]);
        // Archive duplicate rows (imported) sit in both lists and are never deleted.
        DB::table('payout_list_items')->insert([['center_id' => $this->center, 'legacy_id' => 11, 'distribution_partner_id' => $first, 'family_id' => $a, 'members_count' => 2, 'amount' => '5', 'created_at' => now(), 'updated_at' => now()],
            ['center_id' => $this->center, 'legacy_id' => 12, 'distribution_partner_id' => $first, 'family_id' => $a, 'members_count' => 2, 'amount' => '5', 'created_at' => now(), 'updated_at' => now()]]);
        $result = $svc->generate($this->admin, $this->center, $second);
        $this->assertSame(0, $result['added']);
        $this->assertSame(1, $result['skipped']['already_listed'] ?? 0);
        $this->assertSame(0, DB::table('payout_list_items')->where('distribution_partner_id', $second)->count());
        $this->assertSame(2, DB::table('payout_list_items')->whereNotNull('legacy_id')->whereNull('deleted_at')->count());
        $svc->generate($this->admin, $this->center, $first);
        $this->assertSame(2, DB::table('payout_list_items')->whereNotNull('legacy_id')->whereNull('deleted_at')->count());
    }

    public function test_late_additions_after_approval_are_priced_now_and_guarded(): void
    {
        [, $partner] = $this->cashList();
        $this->family('A', 2, $this->link);
        $svc = app(PayoutLists::class);
        $finance = $this->account('fin', 'finance', $this->center);
        $this->assertArrayHasKey('state', $this->errors(fn () => $svc->addLate($this->admin, $this->center, $partner, 999)));
        $this->family('B', 4, $this->link);
        $svc->generate($this->admin, $this->center, $partner);
        $svc->approve($finance, $this->center, $partner);
        $this->assertSame(['A' => '10.00', 'B' => '25.50'], $this->amounts($partner));
        $late = $this->family('L', 5, $this->link);
        $svc->addLate($this->admin, $this->center, $partner, $late);
        $this->assertSame('25.50', $this->amounts($partner)['L']);
        $this->assertArrayHasKey('family_id', $this->errors(fn () => $svc->addLate($this->admin, $this->center, $partner, $late)));
        $unfunded = $this->family('U', 3);
        $this->assertArrayHasKey('family_id', $this->errors(fn () => $svc->addLate($this->admin, $this->center, $partner, $unfunded)));
        $this->assertSame(403, $this->codeOf(fn () => $svc->addLate($this->account('look', 'viewer', $this->center), $this->center, $partner, $late)));
        DB::table('distribution_partners')->where('id', $partner)->update(['receipt_approved' => true]);
        $another = $this->family('M', 2, $this->link);
        $this->assertArrayHasKey('state', $this->errors(fn () => $svc->addLate($this->admin, $this->center, $partner, $another)));
        $this->assertDatabaseHas('account_audit_events', ['event_type' => 'payouts.late_added', 'subject_id' => $partner]);
    }

    public function test_center_isolation_and_overview(): void
    {
        [, $partner] = $this->cashList();
        $this->family('A', 2, $this->link);
        $svc = app(PayoutLists::class);
        $other = $this->secondCenter();
        $outsider = $this->account('away', 'administrator', $other);
        $this->assertSame(403, $this->codeOf(fn () => $svc->generate($outsider, $this->center, $partner)));
        $this->assertSame(404, $this->codeOf(fn () => $svc->overview($outsider, $other, $partner)));
        $viewer = $this->account('look', 'viewer', $this->center);
        $this->assertSame(403, $this->codeOf(fn () => $svc->generate($viewer, $this->center, $partner)));
        $view = $svc->overview($viewer, $this->center, $partner);
        $this->assertSame(['draft', 0, 1, false], [$view['state'], $view['rows'], $view['eligible'], $view['can_generate']]);
        $svc->generate($this->admin, $this->center, $partner);
        $view = $svc->overview($this->admin, $this->center, $partner);
        $this->assertSame(['draft', 1, '10.00', true, true], [$view['state'], $view['rows'], $view['total'], $view['can_generate'], $view['can_approve']]);
    }
}
