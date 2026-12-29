<?php

namespace Tests\Feature;

use App\Livewire\Payouts\Lists;
use App\Livewire\Scan\Index;
use App\Services\FamilyCards\FamilyCards;
use App\Services\FamilyCards\QrReceipts;
use App\Support\FamilyCodes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/** The city letter before a family code, the receipt card with its QR, and receipt by scanning. */
class FamilyCardTest extends TestCase
{
    use RefreshDatabase;

    private int $center;

    private int $family;

    private int $other;

    private int $list;

    protected function setUp(): void
    {
        parent::setUp();
        $this->center = $this->seedBase();
        $admin = $this->account('card', 'administrator', $this->center);
        $this->actingAs($admin);
        $now = ['created_at' => now(), 'updated_at' => now()];
        $program = (int) DB::table('programs')->where('code', 'CP')->value('id');
        $partner = (int) DB::table('partners')->insertGetId(['center_id' => $this->center, 'name_ar' => 'جهة', 'partner_group_id' => DB::table('partner_groups')->value('id'), 'is_active' => true] + $now);
        $link = (int) DB::table('partner_programs')->insertGetId(['center_id' => $this->center, 'partner_id' => $partner, 'program_id' => $program, 'is_active' => true] + $now);
        $aleppo = (int) DB::table('cities')->where('code', 'A')->value('id');
        $mk = function (string $code) use ($link, $aleppo, $now) {
            $f = (int) DB::table('families')->insertGetId(['center_id' => $this->center, 'code' => $code, 'city_id' => $aleppo] + $now);
            $p = (int) DB::table('people')->insertGetId(['center_id' => $this->center, 'first_name' => 'ف'.$code, 'birth_date' => '1980-01-01', 'sex' => 'male'] + $now);
            DB::table('family_members')->insert(['center_id' => $this->center, 'family_id' => $f, 'person_id' => $p, 'is_receiver' => true] + $now);
            DB::table('family_enrollments')->insert(['center_id' => $this->center, 'family_id' => $f, 'partner_program_id' => $link, 'is_active' => true] + $now);

            return $f;
        };
        [$this->family, $this->other] = [$mk('A0001'), $mk('A0002')];
        $d = (int) DB::table('distributions')->insertGetId(['center_id' => $this->center, 'name' => 'كانون', 'kind' => 'cash', 'distributed_on' => now()->toDateString(), 'program_id' => $program] + $now);
        $this->list = (int) DB::table('distribution_partners')->insertGetId(['center_id' => $this->center, 'distribution_id' => $d, 'partner_program_id' => $link, 'list_approved' => true] + $now);
        foreach ([$this->family, $this->other] as $f) {
            DB::table('payout_list_items')->insert(['center_id' => $this->center, 'distribution_partner_id' => $this->list, 'family_id' => $f, 'members_count' => 1, 'amount' => '10.00', 'is_received' => false] + $now);
        }
    }

    public function test_the_city_letter_is_shown_before_the_stored_code_and_either_form_is_found(): void
    {
        $city = (int) DB::table('families')->where('id', $this->family)->value('city_id');
        $this->assertSame('AA0001', FamilyCodes::show('A0001', $city));
        $this->assertSame($this->family, FamilyCodes::resolve($this->center, 'A0001'));
        $this->assertSame($this->family, FamilyCodes::resolve($this->center, 'AA0001'));
        $this->assertNull(FamilyCodes::resolve($this->center, 'ZZ9999'));
        $this->assertSame('A0001', DB::table('families')->where('id', $this->family)->value('code'), 'the stored code never changes');
    }

    public function test_a_card_makes_one_token_and_marks_the_months_of_the_family(): void
    {
        $user = auth()->user();
        $cards = app(FamilyCards::class);
        $year = (int) now()->year;
        $card = $cards->card($user, $this->center, $this->family, $year, 'ar');
        $this->assertSame(['cp', 'AA0001', 'جهة'], [$card->design, $card->code, $card->partner]);
        $this->assertStringStartsWith('<svg', $card->svg);
        $token = DB::table('families')->where('id', $this->family)->value('qr_token');
        $this->assertSame(24, strlen($token));
        $this->assertSame([now()->month], array_keys($card->months));
        $this->assertNull($card->months[now()->month]->date, 'no appointment yet: the date is left for the pen');
        $this->assertFalse($card->months[now()->month]->received);

        $slot = ['center_id' => $this->center, 'distribution_partner_id' => $this->list, 'slot_date' => now()->toDateString(), 'start_time' => '15:30', 'created_at' => now(), 'updated_at' => now()];
        DB::table('distribution_slots')->insert($slot);
        DB::table('payout_list_items')->where('family_id', $this->family)->update(['is_received' => true]);
        $month = $cards->card($user, $this->center, $this->family, $year, 'ar')->months[now()->month];
        $this->assertSame([now()->toDateString(), '15:30', true], [$month->date, $month->time, $month->received]);
        DB::table('distribution_slots')->insert(['slot_date' => now()->addDay()->toDateString()] + $slot);
        $this->assertNull($cards->card($user, $this->center, $this->family, $year, 'ar')->months[now()->month]->date, 'two appointments: which one is the family\'s is not known');

        $this->assertSame([], $cards->card($user, $this->center, $this->family, $year + 1, 'ar')->months);
        $this->assertSame($token, DB::table('families')->where('id', $this->family)->value('qr_token'), 'the token is made once');
        DB::table('families')->where('id', $this->family)->update(['mobile' => '0999111222']);
        $this->get('/ar/families/'.$this->center.'/'.$this->family.'/card')->assertOk()->assertDontSee('الرقم:')->assertDontSee('0999111222');
        $this->get('/ar/families/'.$this->center.'/'.$this->family.'/card?note='.urlencode('ساحة <b>فرحات'))->assertOk()->assertSee('AA0001')->assertSee('كانون الثاني')
            ->assertSee('caritas-poland.png')->assertSee('105mm 148mm')->assertSee('ساحة <b>فرحات');
    }

    public function test_an_mcc_family_gets_the_mcc_card_without_the_other_funders_payments(): void
    {
        $mcc = (int) DB::table('programs')->where('code', 'MCC')->value('id');
        $link = DB::table('partner_programs')->insertGetId(['center_id' => $this->center, 'partner_id' => DB::table('partners')->value('id'), 'program_id' => $mcc, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('family_enrollments')->where('family_id', $this->family)->update(['partner_program_id' => $link]);
        $card = app(FamilyCards::class)->card(auth()->user(), $this->center, $this->family, (int) now()->year, 'ar');
        $this->assertSame(['mcc', []], [$card->design, $card->payments]);
        $this->get('/ar/families/'.$this->center.'/'.$this->family.'/card')->assertOk()->assertSee('Cash Aid Program')->assertSee('الدفعة التاسعة')->assertDontSee('caritas-poland.png')->assertSee('105mm 74mm');
    }

    public function test_all_the_cards_of_a_partner_are_printed_together_by_center(): void
    {
        $link = (int) DB::table('partner_programs')->value('id');
        $url = '/ar/families/cards?center='.$this->center.'&link='.$link;
        $this->get('/ar/families/cards')->assertOk()->assertSee('جهة')->assertDontSee('AA0001');
        $this->get($url)->assertOk()->assertSee('210mm 297mm')->assertSeeInOrder(['AA0001', 'AA0002']);
        $this->assertSame(2, DB::table('families')->whereNotNull('qr_token')->count());
        $this->assertSame(1, DB::table('account_audit_events')->where('event_type', 'families.cards_printed')->count());

        DB::table('family_enrollments')->where('family_id', $this->other)->update(['is_active' => false]);
        $this->get($url)->assertOk()->assertDontSee('AA0002');

        $foreign = $this->secondCenter();
        $this->get('/ar/families/cards?center='.$foreign.'&link='.$link)->assertForbidden();
        $this->actingAs($this->account('elsewhere', 'administrator', $foreign));
        $this->get($url)->assertForbidden();
        $this->get('/ar/families/cards?center='.$foreign.'&link='.$link)->assertOk()->assertDontSee('AA0001');
    }

    public function test_a_family_without_an_active_program_gets_no_card(): void
    {
        DB::table('family_enrollments')->where('family_id', $this->family)->update(['is_active' => false]);
        $this->get('/ar/families/'.$this->center.'/'.$this->family.'/card')->assertNotFound();
    }

    public function test_scanning_records_the_receipt_in_the_open_list_once(): void
    {
        $token = app(FamilyCards::class)->tokenFor(auth()->user(), $this->center, $this->family);
        $scan = app(QrReceipts::class);
        $this->assertSame('ready', $scan->scan(auth()->user(), url('/ar/scan/'.$token), 0, dry: true)['status']);
        $this->assertFalse((bool) DB::table('payout_list_items')->where('family_id', $this->family)->value('is_received'), 'a preview records nothing');

        $r = $scan->scan(auth()->user(), url('/ar/scan/'.$token));
        $this->assertSame(['received', 'AA0001', 'كانون'], [$r['status'], $r['code'], $r['list']]);
        $row = DB::table('payout_list_items')->where('family_id', $this->family)->first();
        $this->assertTrue((bool) $row->is_received);
        $this->assertSame('manual', $row->receipt_method);
        $this->assertSame('already', $scan->scan(auth()->user(), $token)['status']);
        $this->assertSame('unknown', $scan->scan(auth()->user(), 'nonsense')['status']);
        $this->assertSame('received', $scan->scan(auth()->user(), 'AA0002')['status'], 'a typed code works too');
    }

    public function test_a_card_at_an_open_event_adds_the_family_and_receives_it_and_the_shown_code_is_accepted(): void
    {
        $now = ['created_at' => now(), 'updated_at' => now()];
        $scale = (int) DB::table('payout_scales')->insertGetId(['center_id' => $this->center, 'name' => 'سلّم'] + $now);
        DB::table('payout_scale_steps')->insert(['payout_scale_id' => $scale, 'center_id' => $this->center, 'members_count' => 1, 'amount' => '10.00'] + $now);
        $d = (int) DB::table('distributions')->insertGetId(['center_id' => $this->center, 'name' => 'مفتوح', 'kind' => 'cash', 'audience' => 'open_event', 'payout_scale_id' => $scale, 'distributed_on' => now()->toDateString()] + $now);
        $list = (int) DB::table('distribution_partners')->insertGetId(['center_id' => $this->center, 'distribution_id' => $d, 'title' => 'الحضور', 'list_approved' => true] + $now);
        $token = app(FamilyCards::class)->tokenFor(auth()->user(), $this->center, $this->family);
        Livewire::test(Lists::class, ['center' => $this->center, 'partner' => $list])->call('scanCard', url('/ar/scan/'.$token))->assertSet('scanned.status', 'received')
            ->call('scanCard', $token)->assertSet('scanned.status', 'already');
        $this->assertSame([1], DB::table('payout_list_items')->where('distribution_partner_id', $list)->pluck('is_received')->map(fn ($v) => (int) $v)->all());
        $this->assertFalse((bool) DB::table('payout_list_items')->where('distribution_partner_id', $this->list)->where('family_id', $this->family)->value('is_received'), 'the other open list is left alone');
        Livewire::test(Lists::class, ['center' => $this->center, 'partner' => $list])->set('code', 'AA0002')->call('register')->assertHasNoErrors()->assertSet('receivingFamily', $this->other);
    }

    public function test_the_scan_page_confirms_a_link_and_a_viewer_cannot_record(): void
    {
        $token = app(FamilyCards::class)->tokenFor(auth()->user(), $this->center, $this->family);
        Livewire::test(Index::class, ['token' => $token])->assertSee('كانون')->call('submit')->assertSee('سُجّل استلام');
        $this->assertTrue((bool) DB::table('payout_list_items')->where('family_id', $this->family)->value('is_received'));

        $viewer = $this->account('viewer', 'viewer', $this->center);
        $this->actingAs($viewer);
        $this->assertSame('forbidden', app(QrReceipts::class)->scan($viewer, app(FamilyCards::class)->tokenFor($this->account('adm2', 'administrator', $this->center), $this->center, $this->other))['status']);
        $this->assertSame('unknown', app(QrReceipts::class)->scan($viewer, 'AA0002')['status'], 'a typed code reveals nothing to someone who cannot receive');
        $this->assertFalse((bool) DB::table('payout_list_items')->where('family_id', $this->other)->value('is_received'));
    }
}
