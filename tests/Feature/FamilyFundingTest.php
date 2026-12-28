<?php

namespace Tests\Feature;

use App\Livewire\Funding\Panel;
use App\Services\Funding\FamilyFunding;
use App\Services\Partners\PartnerDirectory;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class FamilyFundingTest extends TestCase
{
    use RefreshDatabase;

    private function program(string $code): int
    {
        $id = DB::table('programs')->where('code', $code)->value('id');

        return (int) ($id ?? DB::table('programs')->insertGetId(['code' => $code, 'name_ar' => 'برنامج '.$code, 'sort_order' => 9, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]));
    }

    private function link(int $center, string $partner, string $program): int
    {
        $p = (int) DB::table('partners')->insertGetId(['center_id' => $center, 'name_ar' => $partner, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);

        return (int) DB::table('partner_programs')->insertGetId(['center_id' => $center, 'partner_id' => $p, 'program_id' => $this->program($program), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function family(int $center, string $code = 'A-1'): int
    {
        return (int) DB::table('families')->insertGetId(['center_id' => $center, 'code' => $code, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function errorsOf(callable $callback): array
    {
        try {
            $callback();
        } catch (ValidationException $e) {
            return $e->errors();
        }
        $this->fail('Expected a validation error.');
    }

    private function httpStatus(callable $callback): int
    {
        try {
            $callback();
        } catch (HttpException $e) {
            return $e->getStatusCode();
        }
        $this->fail('Expected an HTTP error.');
    }

    public function test_activation_stores_the_entered_date_and_imported_dates_are_reported_as_inferred(): void
    {
        $center = $this->seedBase();
        $clerk = $this->account('clerk', 'data_entry', $center);
        $funding = app(FamilyFunding::class);
        $f2f = $this->link($center, 'كنيسة أ', 'CP');
        $family = $this->family($center);
        DB::table('family_enrollments')->insert(['center_id' => $center, 'legacy_id' => 7, 'family_id' => $family, 'partner_program_id' => $f2f, 'is_active' => false,
            'activated_on' => '2019-03-01', 'first_received_on' => '2019-03-01', 'deactivated_on' => null, 'created_at' => now(), 'updated_at' => now()]);

        $id = $funding->activate($clerk, $center, $family, $f2f, '2026-11-15');
        $row = DB::table('family_enrollments')->find($id);
        $this->assertSame('2026-11-15', substr($row->activated_on, 0, 10));
        $this->assertNull($row->first_received_on);
        $this->assertSame($clerk->id, (int) $row->created_by);
        $this->assertDatabaseHas('account_audit_events', ['event_type' => 'funding.activated', 'subject_id' => $id, 'account_id' => $clerk->id]);

        $overview = $funding->overview($clerk, $center, $family);
        $this->assertSame($id, $overview['active']->id);
        $this->assertSame('stored', $overview['active']->activated_source);
        $legacy = $overview['history']->firstWhere('legacy_id', 7);
        $this->assertSame('derived', $legacy->activated_source);
        $this->assertSame('derived', $legacy->first_received_source);
        $this->assertNull($legacy->deactivated_on, 'An imported end date that was never recorded stays empty.');

        $this->assertArrayHasKey('activated_on', $this->errorsOf(fn () => $funding->activate($clerk, $center, $this->family($center, 'B'), $f2f, today()->addDay()->toDateString())));
        $this->assertArrayHasKey('activated_on', $this->errorsOf(fn () => $funding->activate($clerk, $center, $this->family($center, 'C'), $f2f, '15/11/2026')));
    }

    public function test_a_family_is_active_in_one_program_and_moving_it_is_explicit_and_atomic(): void
    {
        $center = $this->seedBase();
        $clerk = $this->account('clerk', 'data_entry', $center);
        $funding = app(FamilyFunding::class);
        $f2f = $this->link($center, 'كنيسة أ', 'CP');
        $mpc = $this->link($center, 'جمعية ب', 'MCC');
        $family = $this->family($center);
        $first = $funding->activate($clerk, $center, $family, $f2f, '2026-01-10');

        $this->assertArrayHasKey('partner_program_id', $this->errorsOf(fn () => $funding->activate($clerk, $center, $family, $f2f, '2026-02-01')));
        $conflict = $this->errorsOf(fn () => $funding->activate($clerk, $center, $family, $mpc, '2026-02-01'));
        $this->assertStringContainsString('كنيسة أ', $conflict['conflict'][0]);
        $this->assertStringContainsString('CP', $conflict['conflict'][0]);
        $this->assertSame(1, DB::table('family_enrollments')->where('family_id', $family)->count());

        // The switch cannot end the current funding before it began; nothing changes then.
        $this->assertArrayHasKey('deactivated_on', $this->errorsOf(fn () => $funding->activate($clerk, $center, $family, $mpc, '2025-12-31', true)));
        $this->assertTrue((bool) DB::table('family_enrollments')->where('id', $first)->value('is_active'));

        $second = $funding->activate($clerk, $center, $family, $mpc, '2026-02-01', true);
        $old = DB::table('family_enrollments')->find($first);
        $this->assertFalse((bool) $old->is_active);
        $this->assertSame('2026-02-01', substr($old->deactivated_on, 0, 10));
        $this->assertSame($second, app(FamilyFunding::class)->overview($clerk, $center, $family)['active']->id);
        $this->assertSame(1, DB::table('family_enrollments')->where('family_id', $family)->where('is_active', true)->count());
        $this->assertDatabaseHas('account_audit_events', ['event_type' => 'funding.deactivated', 'subject_id' => $first]);

        // T09 now lets the old link be switched off, since no family is active on it.
        app(PartnerDirectory::class)->setLinkActive($clerk, $center, $f2f, false);

        // The database guard holds even if the service is bypassed.
        $this->expectException(UniqueConstraintViolationException::class);
        DB::table('family_enrollments')->insert(['center_id' => $center, 'family_id' => $family, 'partner_program_id' => $f2f, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_only_usable_links_of_the_same_center_can_be_chosen(): void
    {
        $center = $this->seedBase();
        $other = $this->secondCenter();
        $clerk = $this->account('clerk', 'data_entry', $center);
        $funding = app(FamilyFunding::class);
        $family = $this->family($center);
        $inactiveLink = $this->link($center, 'رابط معطل', 'CP');
        DB::table('partner_programs')->where('id', $inactiveLink)->update(['is_active' => false]);
        $inactivePartner = $this->link($center, 'جهة معطلة', 'CP');
        DB::table('partners')->where('id', DB::table('partner_programs')->where('id', $inactivePartner)->value('partner_id'))->update(['is_active' => false]);
        $inactiveProgram = $this->link($center, 'جهة ج', 'OLD');
        DB::table('programs')->where('code', 'OLD')->update(['is_active' => false]);
        $foreign = $this->link($other, 'جهة بعيدة', 'CP');
        foreach ([$inactiveLink, $inactivePartner, $inactiveProgram, $foreign, 999999, null] as $link) {
            $this->assertArrayHasKey('partner_program_id', $this->errorsOf(fn () => $funding->activate($clerk, $center, $family, $link)));
        }
        $this->assertSame([], $funding->options($center)->all());
        $this->assertSame(0, DB::table('family_enrollments')->count());

        $usable = $this->link($center, 'جهة صالحة', 'CP');
        $this->assertSame([$usable], $funding->options($center)->pluck('id')->all());
        $this->assertSame(404, $this->httpStatus(fn () => $funding->activate($clerk, $center, $this->family($other, 'Z'), $usable)));
    }

    public function test_deactivation_dates_and_permissions(): void
    {
        $center = $this->seedBase();
        $clerk = $this->account('clerk', 'data_entry', $center);
        $funding = app(FamilyFunding::class);
        $link = $this->link($center, 'كنيسة أ', 'CP');
        $family = $this->family($center);
        $id = $funding->activate($clerk, $center, $family, $link, '2026-05-01');

        $viewer = $this->account('reader', 'viewer', $center);
        $this->assertSame($id, $funding->overview($viewer, $center, $family)['active']->id);
        $this->assertFalse($funding->overview($viewer, $center, $family)['can_manage']);
        $this->assertSame(403, $this->httpStatus(fn () => $funding->deactivate($viewer, $center, $id)));
        $this->assertSame(403, $this->httpStatus(fn () => $funding->activate($viewer, $center, $family, $link)));
        $outsider = $this->account('outsider', 'administrator', $this->secondCenter());
        $this->assertSame(403, $this->httpStatus(fn () => $funding->overview($outsider, $center, $family)));

        $this->assertArrayHasKey('deactivated_on', $this->errorsOf(fn () => $funding->deactivate($clerk, $center, $id, '2026-04-30')));
        $this->assertArrayHasKey('deactivated_on', $this->errorsOf(fn () => $funding->deactivate($clerk, $center, $id, today()->addDay()->toDateString())));
        $funding->deactivate($clerk, $center, $id, '2026-06-01');
        $this->assertSame('2026-06-01', substr(DB::table('family_enrollments')->where('id', $id)->value('deactivated_on'), 0, 10));
        $this->assertArrayHasKey('enrollment', $this->errorsOf(fn () => $funding->deactivate($clerk, $center, $id, '2026-06-02')));
        $this->assertNull($funding->overview($clerk, $center, $family)['active']);

        // Re-activating the same link later is a new period; the ended one is kept.
        $funding->activate($clerk, $center, $family, $link, '2026-07-01');
        $this->assertSame(2, DB::table('family_enrollments')->where('family_id', $family)->count());
    }

    public function test_first_receipt_is_recorded_once_and_never_over_imported_dates(): void
    {
        $center = $this->seedBase();
        $clerk = $this->account('clerk', 'data_entry', $center);
        $funding = app(FamilyFunding::class);
        $link = $this->link($center, 'كنيسة أ', 'CP');
        $family = $this->family($center);
        $id = $funding->activate($clerk, $center, $family, $link, '2026-05-01');
        $funding->noteReceipt($center, $family, $link, '2026-05-20');
        $funding->noteReceipt($center, $family, $link, '2026-06-20');
        $this->assertSame('2026-05-20', substr(DB::table('family_enrollments')->where('id', $id)->value('first_received_on'), 0, 10));
        $this->assertSame('stored', $funding->overview($clerk, $center, $family)['active']->first_received_source);
    }

    public function test_the_funder_is_chosen_first_and_only_its_partners_are_offered(): void
    {
        $center = $this->seedBase();
        $clerk = $this->account('clerk', 'data_entry', $center);
        $cp = $this->link($center, 'كنيسة أ', 'CP');
        $this->link($center, 'جمعية ب', 'MCC');
        $family = $this->family($center);
        Livewire::actingAs($clerk)->test(Panel::class, ['centerId' => $center, 'familyId' => $family])
            ->assertSee(__('funding.program_first'))->assertDontSee('كنيسة أ')->assertDontSee('جمعية ب')
            ->set('program', 'CP')->assertSee('كنيسة أ')->assertDontSee('جمعية ب')
            ->set('link', (string) $cp)->set('program', 'MCC')->assertSet('link', '')->assertSee('جمعية ب')->assertDontSee('كنيسة أ')
            ->call('activate')->assertHasErrors('partner_program_id')
            ->set('program', 'CP')->set('link', (string) $cp)->call('activate')->assertHasNoErrors()->assertSet('program', '');
        $this->assertTrue((bool) DB::table('family_enrollments')->where('family_id', $family)->where('partner_program_id', $cp)->value('is_active'));
    }

    public function test_panel_offers_the_switch_only_after_the_server_names_the_current_funding(): void
    {
        $center = $this->seedBase();
        $clerk = $this->account('clerk', 'data_entry', $center);
        $f2f = $this->link($center, 'كنيسة أ', 'CP');
        $mpc = $this->link($center, 'جمعية ب', 'MCC');
        $family = $this->family($center);
        $component = Livewire::actingAs($clerk)->test(Panel::class, ['centerId' => $center, 'familyId' => $family])
            ->assertSee(__('funding.none'))
            ->set('link', (string) $f2f)->set('activatedOn', '2026-03-01')->call('activate')
            ->assertHasNoErrors()->assertSee(__('funding.activated'))->assertSee('كنيسة أ');

        // A forged "switch" before any warning is ignored.
        $component->set('link', (string) $mpc)->call('activate', true)->assertHasErrors('conflict')->assertSet('confirmSwitch', true)->assertSee(__('funding.switch'));
        $this->assertTrue((bool) DB::table('family_enrollments')->where('partner_program_id', $f2f)->value('is_active'));
        $component->call('activate', true)->assertHasNoErrors()->assertSee('جمعية ب')->assertSet('confirmSwitch', false);
        $this->assertTrue((bool) DB::table('family_enrollments')->where('partner_program_id', $mpc)->value('is_active'));

        $component->call('startEnding')->set('deactivatedOn', '2026-02-01')->call('deactivate', (int) DB::table('family_enrollments')->where('partner_program_id', $mpc)->value('id'))
            ->assertHasErrors('deactivated_on');

        $viewer = $this->account('reader', 'viewer', $center);
        Livewire::actingAs($viewer)->test(Panel::class, ['centerId' => $center, 'familyId' => $family])
            ->assertSee('جمعية ب')->assertDontSee('wire:submit="activate"', false)->call('activate')->assertForbidden();
        Livewire::actingAs($clerk)->test(Panel::class, ['centerId' => $center, 'familyId' => $this->family($this->secondCenter(), 'X')])->assertNotFound();
    }
}
