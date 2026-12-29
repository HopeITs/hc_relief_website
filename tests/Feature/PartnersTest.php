<?php

namespace Tests\Feature;

use App\Livewire\Partners\Index;
use App\Services\Partners\PartnerDirectory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class PartnersTest extends TestCase
{
    use RefreshDatabase;

    private function group(): int
    {
        return (int) DB::table('partner_groups')->where('is_active', true)->value('id');
    }

    private function program(string $code = 'CP'): int
    {
        $id = DB::table('programs')->where('code', $code)->value('id');

        return (int) ($id ?? DB::table('programs')->insertGetId(['code' => $code, 'name_ar' => 'برنامج '.$code, 'sort_order' => 9, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]));
    }

    private function partner(int $center, string $name = 'كنيسة الأمل'): int
    {
        return (int) DB::table('partners')->insertGetId(['center_id' => $center, 'name_ar' => $name, 'partner_group_id' => $this->group(), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** An active family funding on the link (the minimum family row the schema needs). */
    private function fund(int $center, int $link): int
    {
        $family = (int) DB::table('families')->insertGetId(['center_id' => $center, 'code' => 'T'.random_int(100000, 999999), 'created_at' => now(), 'updated_at' => now()]);

        return (int) DB::table('family_enrollments')->insertGetId(['center_id' => $center, 'family_id' => $family, 'partner_program_id' => $link, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function denied(callable $callback, int $status = 403): void
    {
        try {
            $callback();
            $this->fail('Expected HTTP '.$status);
        } catch (HttpException $e) {
            $this->assertSame($status, $e->getStatusCode());
        }
    }

    private function invalid(callable $callback, string $key): void
    {
        try {
            $callback();
            $this->fail('Expected a validation error on '.$key);
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($key, $e->errors());
        }
    }

    public function test_page_is_bilingual_in_the_menu_and_limited_to_partner_viewers(): void
    {
        $center = $this->seedBase();
        $this->partner($center, 'كنيسة مار إلياس');
        $viewer = $this->account('reader', 'viewer', $center);
        $this->actingAs($viewer)->get('/ar/partners')->assertOk()->assertSee('الشركاء')->assertSee('كنيسة مار إلياس')->assertDontSee('إضافة شريك');
        $this->get('/en/partners')->assertOk()->assertSee('Partners')->assertSee('dir="ltr"', false);
        $this->get('/ar')->assertSee(route('partners.index', ['locale' => 'ar']), false);

        $none = $this->account('nobody', null);
        $this->actingAs($none)->get('/ar/partners')->assertForbidden();
    }

    public function test_create_and_update_validate_audit_and_stay_in_the_center(): void
    {
        $center = $this->seedBase();
        $other = $this->secondCenter();
        $clerk = $this->account('clerk', 'data_entry', $center);
        $partners = app(PartnerDirectory::class);
        $input = ['name_ar' => '  جمعية   البشارة ', 'name_en' => 'Annunciation Society', 'partner_group_id' => $this->group(), 'is_active' => true];
        $id = $partners->save($clerk, $center, null, $input);
        $row = DB::table('partners')->find($id);
        $this->assertSame('جمعية البشارة', $row->name_ar);
        $this->assertSame($center, (int) $row->center_id);
        $this->assertSame($clerk->id, (int) $row->created_by);
        $this->assertDatabaseHas('account_audit_events', ['event_type' => 'partners.created', 'subject_id' => $id]);

        $this->invalid(fn () => $partners->save($clerk, $center, null, $input), 'name_ar');
        $this->invalid(fn () => $partners->save($clerk, $center, $id, [...$input, 'name_en' => 'جمعية']), 'name_en');
        $this->invalid(fn () => $partners->save($clerk, $center, null, [...$input, 'name_ar' => 'جديدة', 'partner_group_id' => '']), 'partner_group_id');

        $partners->save($clerk, $center, $id, [...$input, 'name_en' => 'Annunciation']);
        $this->assertDatabaseHas('account_audit_events', ['event_type' => 'partners.updated', 'subject_id' => $id]);
        $this->assertSame(2, DB::table('account_audit_events')->where('subject_type', 'partners')->count());
        $partners->save($clerk, $center, $id, [...$input, 'name_en' => 'Annunciation']);
        $this->assertSame(2, DB::table('account_audit_events')->where('subject_type', 'partners')->count(), 'An unchanged save is not audited.');

        // The same name is allowed in another center, but the clerk cannot write there or reach that partner through this center.
        $foreign = $this->partner($other, 'جمعية البشارة');
        $this->denied(fn () => $partners->save($clerk, $other, $foreign, $input));
        $this->denied(fn () => $partners->save($clerk, $center, $foreign, $input), 404);
        $viewer = $this->account('reader', 'viewer', $center);
        $this->denied(fn () => $partners->save($viewer, $center, $id, $input));
    }

    public function test_search_folds_arabic_letters_and_filters_by_group_program_and_status(): void
    {
        $center = $this->seedBase();
        $clerk = $this->account('clerk', 'data_entry', $center);
        $partners = app(PartnerDirectory::class);
        $hope = $this->partner($center, 'كنيسة الأمل');
        $this->partner($center, 'جمعية الإخاء');
        DB::table('partners')->insert(['center_id' => $center, 'name_ar' => 'جهة قديمة', 'partner_group_id' => $this->group(), 'is_active' => false, 'created_at' => now(), 'updated_at' => now()]);
        $partners->link($clerk, $center, $hope, $this->program());

        $names = fn (array $filters) => collect($partners->list($clerk, $center, $filters)->items())->pluck('name_ar')->all();
        $this->assertSame(['كنيسة الأمل'], $names(['search' => 'امل']));
        $this->assertSame(['جمعية الإخاء'], $names(['search' => 'الاخاء']));
        $this->assertSame(['كنيسة الأمل'], $names(['program' => $this->program()]));
        $this->assertSame(['جهة قديمة'], $names(['status' => 'inactive']));
        $this->assertCount(3, $names(['status' => 'all']));
        $this->assertSame([], $names(['group' => 999999]));
    }

    public function test_program_links_are_unique_restorable_and_protect_family_funding(): void
    {
        $center = $this->seedBase();
        $clerk = $this->account('clerk', 'data_entry', $center);
        $partners = app(PartnerDirectory::class);
        $partner = $this->partner($center);
        $link = $partners->link($clerk, $center, $partner, $this->program());
        $this->invalid(fn () => $partners->link($clerk, $center, $partner, $this->program()), 'program_id');
        $inactive = $this->program('OLD');
        DB::table('programs')->where('id', $inactive)->update(['is_active' => false]);
        $this->invalid(fn () => $partners->link($clerk, $center, $partner, $inactive), 'program_id');

        // An unused link can be removed and comes back as the same row (the pair is unique).
        $partners->unlink($clerk, $center, $link);
        $this->assertTrue($partners->availablePrograms($partner)->contains('id', $this->program()));
        $this->assertSame($link, $partners->link($clerk, $center, $partner, $this->program()));

        $this->fund($center, $link);
        $this->invalid(fn () => $partners->setLinkActive($clerk, $center, $link, false), 'link');
        $this->invalid(fn () => $partners->unlink($clerk, $center, $link), 'link');
        $this->invalid(fn () => $partners->save($clerk, $center, $partner, ['name_ar' => 'كنيسة الأمل', 'partner_group_id' => $this->group(), 'is_active' => false]), 'is_active');
        $this->invalid(fn () => $partners->delete($clerk, $center, $partner), 'record');
        $this->assertSame(1, (int) DB::table('partner_programs')->where('id', $link)->value('is_active'));

        // Once the family has moved, the link may be switched off, but its history keeps it from being removed.
        DB::table('family_enrollments')->where('partner_program_id', $link)->update(['is_active' => false]);
        $partners->setLinkActive($clerk, $center, $link, false);
        $this->assertSame(0, (int) DB::table('partner_programs')->where('id', $link)->value('is_active'));
        $this->invalid(fn () => $partners->unlink($clerk, $center, $link), 'link');
        $this->assertDatabaseHas('account_audit_events', ['event_type' => 'partners.link_updated', 'subject_id' => $link]);

        $outsider = $this->account('outsider', 'administrator', $this->secondCenter());
        $this->denied(fn () => $partners->setLinkActive($outsider, $center, $link, true));
    }

    public function test_delete_is_a_soft_delete_for_unused_partners_only(): void
    {
        $center = $this->seedBase();
        $clerk = $this->account('clerk', 'data_entry', $center);
        $partners = app(PartnerDirectory::class);
        $unused = $this->partner($center, 'جهة للحذف');
        $partners->delete($clerk, $center, $unused);
        $this->assertNotNull(DB::table('partners')->where('id', $unused)->value('deleted_at'));
        $this->assertDatabaseHas('account_audit_events', ['event_type' => 'partners.deleted', 'subject_id' => $unused]);
        $this->denied(fn () => $partners->find($clerk, $center, $unused), 404);
        // The name is free again once the partner is deleted.
        $partners->save($clerk, $center, null, ['name_ar' => 'جهة للحذف', 'partner_group_id' => $this->group()]);

        $closed = $this->partner($center, 'جهة بأرصدة');
        DB::table('partner_year_closings')->insert(['center_id' => $center, 'partner_id' => $closed, 'fiscal_year' => 2025, 'opening_balance' => 0, 'closing_balance' => 0,
            'carried_amount' => 0, 'kept_amount' => 0, 'closed_at' => now(), 'closed_by' => $clerk->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->invalid(fn () => $partners->delete($clerk, $center, $closed), 'record');
    }

    public function test_the_file_of_a_partner_is_a_page_beside_its_balance_and_only_for_who_may_see_it(): void
    {
        $center = $this->seedBase();
        $id = $this->partner($center, 'كنيسة الملف');
        $balance = '/ar/balances?center='.$center.'&amp;partner='.$id;
        $this->actingAs($this->account('boss', 'administrator', $center))->get('/ar/partners?center='.$center.'&partner='.$id)->assertOk()
            ->assertSee('كنيسة الملف')->assertSee(__('partners.file', [], 'ar'))->assertSee($balance, false)->assertSee('delete('.$id.')', false);
        $this->actingAs($this->account('reader', 'viewer', $center))->get('/ar/partners?center='.$center.'&partner='.$id)->assertOk()
            ->assertSee('كنيسة الملف')->assertDontSee($balance, false)->assertDontSee('delete('.$id.')', false);
    }

    public function test_component_creates_links_and_edits_with_forged_requests_rechecked(): void
    {
        $center = $this->seedBase();
        $other = $this->secondCenter();
        $clerk = $this->account('clerk', 'data_entry', $center);
        $component = Livewire::actingAs($clerk)->test(Index::class)
            ->call('create')
            ->set('form.name_ar', 'كنيسة السلام')->set('form.partner_group_id', (string) $this->group())
            ->call('save')->assertHasNoErrors()->assertSet('open', true)->assertSee(__('partners.created'));
        $id = (int) DB::table('partners')->where('name_ar', 'كنيسة السلام')->value('id');
        $component->assertSet('editingId', $id)->set('newProgram', (string) $this->program())->call('link')->assertHasNoErrors();
        $this->assertTrue(DB::table('partner_programs')->where('partner_id', $id)->exists());
        $component->call('close')->set('search', 'السلام')->assertSee('كنيسة السلام')->assertSee('CP');

        $viewer = $this->account('reader', 'viewer', $center);
        Livewire::actingAs($viewer)->test(Index::class)->assertDontSee(__('partners.add'))->call('create')->assertForbidden();
        Livewire::actingAs($viewer)->test(Index::class)->call('delete', $id)->assertForbidden();
        $this->assertNull(DB::table('partners')->where('id', $id)->value('deleted_at'));

        $foreign = $this->partner($other, 'جهة أخرى');
        Livewire::actingAs($clerk)->test(Index::class)->call('edit', $foreign)->assertNotFound();
        Livewire::actingAs($clerk)->test(Index::class)->set('centerId', $other)->assertForbidden();
    }
}
