<?php

namespace Tests\Feature;

use App\Livewire\Payouts\Lists;
use App\Models\Account;
use App\Services\Distributions\Setup\DistributionSetup;
use App\Services\Distributions\Setup\PayoutScales;
use App\Services\Payouts\PayoutLists;
use App\Services\Payouts\PayoutReceipts;
use App\Services\Signatures\PayoutSignatures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class PayoutSignaturesTest extends TestCase
{
    use RefreshDatabase;

    private int $center;

    private Account $admin;

    private int $partner;

    private int $family;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->center = $this->seedBase();
        $this->admin = $this->account('boss', 'administrator', $this->center);
        $program = (int) DB::table('programs')->where('code', 'CP')->value('id');
        $pid = (int) DB::table('partners')->insertGetId(['center_id' => $this->center, 'name_ar' => 'كنيسة الأمل', 'partner_group_id' => DB::table('partner_groups')->value('id'), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $link = (int) DB::table('partner_programs')->insertGetId(['center_id' => $this->center, 'partner_id' => $pid, 'program_id' => $program, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $scale = app(PayoutScales::class)->save($this->admin, $this->center, null, ['name' => 'سلّم', 'steps' => [['members_count' => 2, 'amount' => '10']]]);
        $dist = app(DistributionSetup::class)->save($this->admin, $this->center, null, ['name' => 'نقدي', 'kind' => 'cash', 'program_id' => $program, 'distributed_on' => '2026-12-20', 'exchange_rate' => '1', 'payout_scale_id' => $scale, 'notes' => '', 'items' => [], 'budget_id' => $this->budgetFor($this->center, 'cash', $program)]);
        $this->partner = app(DistributionSetup::class)->addPartner($this->admin, $this->center, $dist, $link);
        $this->family = (int) DB::table('families')->insertGetId(['center_id' => $this->center, 'code' => 'A', 'created_at' => now(), 'updated_at' => now()]);
        foreach ([0, 1] as $i) {
            $p = (int) DB::table('people')->insertGetId(['center_id' => $this->center, 'first_name' => 'فرد'.$i, 'last_name' => 'A', 'is_beneficiary' => true, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('family_members')->insert(['center_id' => $this->center, 'family_id' => $this->family, 'person_id' => $p, 'is_receiver' => $i === 0, 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('family_enrollments')->insert(['center_id' => $this->center, 'family_id' => $this->family, 'partner_program_id' => $link, 'is_active' => true, 'activated_on' => '2026-01-01', 'created_at' => now(), 'updated_at' => now()]);
        app(PayoutLists::class)->generate($this->admin, $this->center, $this->partner);
        app(PayoutLists::class)->approve($this->admin, $this->center, $this->partner);
    }

    /** A real PNG data URL with a diagonal stroke (GD is not required to build it: raw chunks). */
    private function png(int $w = 300, int $h = 100, bool $blank = false): string
    {
        $raw = '';
        for ($y = 0; $y < $h; $y++) {
            $raw .= "\x00";
            for ($x = 0; $x < $w; $x++) {
                $on = ! $blank && abs($x - $y * 3) < 4;
                $raw .= $on ? "\x00\x00\x00\xff" : "\x00\x00\x00\x00";
            }
        }
        $chunk = fn (string $type, string $data) => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));
        $bytes = "\x89PNG\r\n\x1a\n".$chunk('IHDR', pack('NNCCCCC', $w, $h, 8, 6, 0, 0, 0)).$chunk('IDAT', gzcompress($raw)).$chunk('IEND', '');

        return 'data:image/png;base64,'.base64_encode($bytes);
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

    public function test_signing_stores_a_private_png_and_confirms_the_receipt_atomically(): void
    {
        $clerk = $this->account('clerk', 'data_entry', $this->center);
        app(PayoutSignatures::class)->sign($clerk, $this->center, $this->partner, $this->family, $this->png(), 'الجدّة', '2026-12-09');
        $row = DB::table('payout_list_items')->where('family_id', $this->family)->first();
        $this->assertTrue((bool) $row->is_received);
        $this->assertSame(['signature', null], [$row->receipt_method, $row->manual_reason]);
        $this->assertSame($clerk->id, (int) $row->received_by);
        $this->assertStringStartsWith("signatures/{$this->center}/{$this->partner}/{$this->family}-", $row->signature_path);
        Storage::disk('local')->assertExists($row->signature_path);
        $this->assertStringStartsWith("\x89PNG", Storage::disk('local')->get($row->signature_path));
        $this->assertSame('2026-12-09', DB::table('family_enrollments')->where('family_id', $this->family)->value('first_received_on'));
        $event = DB::table('account_audit_events')->where('event_type', 'payouts.signed')->first();
        $this->assertNotNull($event);
        $this->assertStringContainsString('الجدّة', (string) $event->details);
    }

    public function test_bad_images_and_states_store_nothing(): void
    {
        $svc = app(PayoutSignatures::class);
        $go = fn ($data, $family = null) => $svc->sign($this->admin, $this->center, $this->partner, $family ?? $this->family, $data);
        foreach (['', 'data:image/jpeg;base64,AAAA', 'data:image/png;base64,@@@', 'data:image/png;base64,'.base64_encode('not a png at all'), 'data:image/png;base64,'.base64_encode(str_repeat('x', 400000))] as $bad) {
            $this->assertArrayHasKey('signature', $this->errors(fn () => $go($bad)));
        }
        $this->assertArrayHasKey('signature', $this->errors(fn () => $go($this->png(20, 10))));
        $this->assertArrayHasKey('signature', $this->errors(fn () => $go($this->png(2000, 100))));
        $this->assertArrayHasKey('signer', $this->errors(fn () => $svc->sign($this->admin, $this->center, $this->partner, $this->family, $this->png(), str_repeat('ا', 101))));
        $this->assertArrayHasKey('family_id', $this->errors(function () use ($go) {
            $go($this->png());
            $go($this->png());
        }));
        $this->assertCount(1, Storage::disk('local')->allFiles('signatures'));
        DB::table('distribution_partners')->where('id', $this->partner)->update(['receipt_approved' => true]);
        DB::table('payout_list_items')->update(['is_received' => false, 'receipt_method' => null, 'signature_path' => null]);
        $this->assertArrayHasKey('state', $this->errors(fn () => $go($this->png())));
        $this->assertCount(1, Storage::disk('local')->allFiles('signatures'));
        $this->assertSame(404, $this->codeOf(function () use ($svc) {
            DB::table('distribution_partners')->where('id', $this->partner)->update(['receipt_approved' => false]);
            $svc->sign($this->admin, $this->center, $this->partner, 999999, $this->png());
        }));
        $this->assertCount(1, Storage::disk('local')->allFiles('signatures'));
    }

    public function test_only_receivers_can_sign_and_viewers_can_read_in_their_center(): void
    {
        $svc = app(PayoutSignatures::class);
        $viewer = $this->account('look', 'viewer', $this->center);
        $this->assertSame(403, $this->codeOf(fn () => $svc->sign($viewer, $this->center, $this->partner, $this->family, $this->png())));
        $svc->sign($this->admin, $this->center, $this->partner, $this->family, $this->png());
        $this->assertSame(200, $svc->image($viewer, $this->center, $this->partner, $this->family)->getStatusCode());
        $this->assertSame(403, $this->codeOf(fn () => $svc->image($this->account('nobody', null, $this->center), $this->center, $this->partner, $this->family)));
        $other = $this->secondCenter();
        $away = $this->account('away', 'administrator', $other);
        $this->assertSame(404, $this->codeOf(fn () => $svc->image($away, $other, $this->partner, $this->family)));
        $this->actingAs($viewer)->get("/ar/distributions/{$this->center}/{$this->partner}/signature/{$this->family}")->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertDatabaseHas('account_audit_events', ['event_type' => 'payouts.signature_viewed', 'subject_id' => $this->partner]);
    }

    public function test_manual_receipts_have_no_signature_image(): void
    {
        app(PayoutReceipts::class)->receive($this->admin, $this->center, $this->partner, $this->family, ['method' => 'manual', 'reason' => 'وكيل']);
        $this->assertSame(404, $this->codeOf(fn () => app(PayoutSignatures::class)->image($this->admin, $this->center, $this->partner, $this->family)));
    }

    public function test_screen_signs_and_the_print_sheet_shows_the_signature(): void
    {
        $this->actingAs($this->admin);
        $t = Livewire::test(Lists::class, ['center' => $this->center, 'partner' => $this->partner])->call('openReceive', $this->family)->assertSee('توقيع إلكتروني')->assertSee('signaturePad', false);
        $t->call('signWith', 'data:image/png;base64,AAAA', '')->assertHasErrors('signature');
        $this->assertFalse((bool) DB::table('payout_list_items')->where('family_id', $this->family)->value('is_received'));
        $t->call('signWith', $this->png(), 'الأم')->assertHasNoErrors()->assertSee('عرض التوقيع');
        $this->assertSame('signature', DB::table('payout_list_items')->where('family_id', $this->family)->value('receipt_method'));
        $this->get("/ar/distributions/{$this->center}/{$this->partner}/print")->assertOk()->assertSee("signature/{$this->family}", false);
    }

    /* Schema v10: someone other than the registered receiver collects, this one time. */

    private function member(string $name, bool $current = true): int
    {
        $relation = (int) DB::table('relations')->insertGetId(['name_ar' => 'ابن', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $person = (int) DB::table('people')->insertGetId(['center_id' => $this->center, 'first_name' => $name, 'last_name' => 'A', 'is_beneficiary' => true, 'created_at' => now(), 'updated_at' => now()]);

        return (int) DB::table('family_members')->insertGetId(['center_id' => $this->center, 'family_id' => $this->family, 'person_id' => $person, 'relation_id' => $relation,
            'is_receiver' => false, 'left_on' => $current ? null : '2026-01-01', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function payoutRow(): object
    {
        return DB::table('payout_list_items')->where('family_id', $this->family)->first();
    }

    private function receiveAs(?array $proxy): void
    {
        app(PayoutReceipts::class)->receive($this->admin, $this->center, $this->partner, $this->family, ['method' => 'manual', 'reason' => 'تعذّر التوقيع', 'proxy' => $proxy]);
    }

    public function test_the_registered_receiver_leaves_the_proxy_empty(): void
    {
        $this->receiveAs(null);
        $this->assertSame([null, null, null], [$this->payoutRow()->proxy_name, $this->payoutRow()->proxy_relation, $this->payoutRow()->proxy_outside]);
        $this->assertSame('', PayoutReceipts::proxyText($this->payoutRow()));
    }

    public function test_a_family_member_is_read_from_the_file_and_not_from_the_form(): void
    {
        $this->receiveAs(['member' => $this->member('سامي'), 'name' => 'اسم آخر', 'relation' => 'جار']);
        $this->assertSame(['سامي A', 'ابن', 0], [$this->payoutRow()->proxy_name, $this->payoutRow()->proxy_relation, (int) $this->payoutRow()->proxy_outside]);
        $this->assertStringNotContainsString(__('payouts.proxy_outside'), PayoutReceipts::proxyText($this->payoutRow()));
    }

    public function test_someone_outside_the_family_is_allowed_and_marked(): void
    {
        $this->receiveAs(['member' => 0, 'name' => '  أم   جورج ', 'relation' => 'جارة']);
        $this->assertSame(['أم جورج', 'جارة', 1], [$this->payoutRow()->proxy_name, $this->payoutRow()->proxy_relation, (int) $this->payoutRow()->proxy_outside]);
        $this->assertStringContainsString(__('payouts.proxy_outside'), PayoutReceipts::proxyText($this->payoutRow()));
        $event = DB::table('account_audit_events')->where('event_type', 'payouts.received')->value('details');
        $this->assertStringContainsString('proxy_name', (string) $event);
        $this->actingAs($this->admin)->get("/ar/distributions/{$this->center}/{$this->partner}/print")->assertOk()->assertSee('أم جورج')->assertSee(__('payouts.proxy_outside', [], 'ar'));
    }

    public function test_a_proxy_needs_a_name_and_a_relation_and_must_be_a_current_member_when_picked(): void
    {
        $this->assertSame(['proxy_name', 'proxy_relation'], array_keys($this->errors(fn () => $this->receiveAs(['name' => ' ', 'relation' => '']))));
        foreach ([$this->member('غادر', false), 999999] as $member) {
            $this->assertArrayHasKey('proxy_member', $this->errors(fn () => $this->receiveAs(['member' => $member])));
        }
        $this->assertFalse((bool) $this->payoutRow()->is_received);
    }

    public function test_the_screen_signs_for_a_proxy_and_offers_only_other_current_members(): void
    {
        $member = $this->member('سامي');
        $this->member('غادر', false);
        $this->actingAs($this->admin);
        $t = Livewire::test(Lists::class, ['center' => $this->center, 'partner' => $this->partner])->call('openReceive', $this->family)->assertSee('من استلم؟')
            ->set('who', 'other')->assertSee('سامي A (ابن)')->assertDontSee('غادر A')->assertDontSee('فرد0 A (');
        $this->assertCount(2, app(PayoutReceipts::class)->proxyCandidates($this->admin, $this->center, $this->family));
        $t->set('proxyMember', (string) $member)->call('signWith', $this->png())->assertHasNoErrors()->assertSee('استلم بالنيابة: سامي A (ابن)');
        $this->assertStringContainsString('سامي', (string) DB::table('account_audit_events')->where('event_type', 'payouts.signed')->value('details'));
    }
}
