<?php

namespace Tests\Feature;

use App\Livewire\Families\Index;
use App\Models\Account;
use App\Services\AccountAccess;
use App\Support\Navigation;
use App\Support\TableTools\ExportSnapshot;
use App\Support\TableTools\TableQuery;
use App\Tables\FamiliesTable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class UnifiedFamiliesTest extends TestCase
{
    use RefreshDatabase;

    private int $center;

    private Account $admin;

    private int $program;

    private int $partner;

    private int $link;

    private int $active;

    private int $inactive;

    private int $otherProgram;

    protected function setUp(): void
    {
        parent::setUp();
        $this->center = $this->seedBase();
        $this->admin = $this->account('unified-admin', 'administrator', $this->center);
        $this->program = (int) DB::table('programs')->where('code', 'CP')->value('id');
        $this->partner = (int) DB::table('partners')->insertGetId($this->base() + ['name_ar' => 'جهة حالية', 'name_en' => 'Current partner', 'is_active' => true]);
        $this->link = $this->link($this->program);
        $this->active = $this->family('UF-A');
        $this->enroll($this->active, $this->link, true, '2026-03-05', '2026-03-20');
        $this->enroll($this->active, $this->link, false, '2025-01-01');
        $oldLink = $this->link((int) DB::table('programs')->where('id', '!=', $this->program)->value('id'));
        $this->enroll($this->active, $oldLink, false, '2024-01-01');
        $this->inactive = $this->family('UF-B');
        $this->enroll($this->inactive, $this->link, false, '2025-06-01', '2025-06-02');
        $this->family('UF-C');
        $this->otherProgram = $this->family('UF-D');
        $this->enroll($this->otherProgram, $oldLink, true, '2026-04-02');
        $person = (int) DB::table('people')->insertGetId($this->base() + ['first_name' => 'سامر', 'last_name' => 'موحد']);
        DB::table('family_members')->insert($this->base() + ['family_id' => $this->active, 'person_id' => $person, 'is_receiver' => true]);
        $this->receipt($this->active, $this->link, '50.00', '2026-04-10');
        $this->receipt($this->active, $this->link, '20.00', '2026-05-10');
        $this->receipt($this->active, $this->link, '999.00', null);
        $this->receipt($this->active, $oldLink, '666.00', '2025-01-10');
        $deleted = $this->receipt($this->active, $this->link, '555.00', '2026-06-10');
        DB::table('payout_list_items')->where('id', $deleted)->update(['deleted_at' => now()]);
    }

    private function base(?int $center = null): array
    {
        return ['center_id' => $center ?? $this->center, 'created_at' => now(), 'updated_at' => now()];
    }

    private function family(string $code, ?int $center = null): int
    {
        return (int) DB::table('families')->insertGetId($this->base($center) + ['code' => $code]);
    }

    private function link(int $program): int
    {
        return (int) DB::table('partner_programs')->insertGetId($this->base() + ['partner_id' => $this->partner, 'program_id' => $program, 'is_active' => true]);
    }

    private function enroll(int $family, int $link, bool $active, string $on, ?string $first = null): void
    {
        DB::table('family_enrollments')->insert($this->base() + ['family_id' => $family, 'partner_program_id' => $link,
            'is_active' => $active, 'activated_on' => $on, 'deactivated_on' => $active ? null : '2025-12-01', 'first_received_on' => $first]);
    }

    private function receipt(int $family, int $link, string $amount, ?string $on): int
    {
        $distribution = (int) DB::table('distributions')->insertGetId($this->base() + ['name' => 'Receipt-'.DB::table('distributions')->count(), 'kind' => 'cash', 'program_id' => $this->program]);
        $partner = (int) DB::table('distribution_partners')->insertGetId($this->base() + ['distribution_id' => $distribution, 'partner_program_id' => $link, 'list_approved' => true]);

        return (int) DB::table('payout_list_items')->insertGetId($this->base() + ['family_id' => $family, 'distribution_partner_id' => $partner,
            'members_count' => 1, 'amount' => $amount, 'is_received' => $on !== null, 'received_at' => $on ? $on.' 10:00:00' : null]);
    }

    private function table(array $input = [])
    {
        return app(TableQuery::class)->prepare(auth()->user(), new FamiliesTable, $input);
    }

    public function test_one_row_per_family_with_current_funding_and_link_specific_receipts(): void
    {
        $foreign = $this->family('UF-FOREIGN', $this->secondCenter());
        $this->actingAs($this->admin);
        $table = $this->table();
        $rows = $table->query()->get()->keyBy('id');
        $this->assertCount(4, $rows);
        $this->assertFalse($rows->has($foreign));
        $this->assertSame('CP', $rows[$this->active]->program);
        $this->assertSame('سامر موحد', $rows[$this->active]->receiver);
        $this->assertSame('2026-03', $rows[$this->active]->month);
        $this->assertSame('2026-03-20', $rows[$this->active]->first_aid);
        $this->assertSame('2026-05-10', $rows[$this->active]->last_aid);
        $this->assertSame(2, (int) $rows[$this->active]->aid_count);
        $this->assertSame('70.00', $rows[$this->active]->aid_total);
        foreach (['program', 'partner', 'activated', 'first_aid', 'last_aid', 'aid_count', 'aid_total'] as $key) {
            $this->assertNull($rows[$this->inactive]->{$key});
        }
        $this->assertSame(0, (int) $rows[$this->inactive]->active);
        $this->assertNotContains('aid_total', array_map(fn ($column) => $column->key, $table->visible));
        $this->assertSame(4, $table->query()->paginate(25)->total());
        $this->assertSame([$this->active, $this->inactive, $rows->firstWhere('code', 'UF-C')->id, $this->otherProgram], $rows->keys()->all());
    }

    public function test_active_program_partner_month_and_aid_filters_work_with_sort_and_search(): void
    {
        $this->actingAs($this->admin);
        $codes = fn (array $filters) => $this->table(['filters' => $filters])->query()->pluck('f.code')->all();
        $this->assertSame(['UF-A', 'UF-D'], $codes(['active' => 'yes']));
        $this->assertSame(['UF-B', 'UF-C'], $codes(['active' => 'no']));
        // funder and partner also find inactive families, by their last enrollment
        $this->assertSame(['UF-A', 'UF-B'], $codes(['program' => (string) $this->program]));
        $this->assertSame(['UF-A', 'UF-B', 'UF-D'], $codes(['partner' => (string) $this->partner]));
        $this->assertSame(['UF-D'], $codes(['month' => '2026-04']));
        $this->assertSame(['UF-A'], $codes(['aid' => 'received']));
        $this->assertSame(['UF-B', 'UF-C', 'UF-D'], $codes(['aid' => 'none']));
        $this->assertSame(['UF-A'], $this->table(['search' => 'سامر'])->query()->pluck('f.code')->all());
        $this->assertSame($this->active, (int) $this->table(['sort' => 'aid_total', 'dir' => 'desc'])->query()->first()->id);
        // Without a stored first date, use the earliest receipt of the current link.
        DB::table('family_enrollments')->where('family_id', $this->active)->where('is_active', true)->update(['first_received_on' => null]);
        $this->assertSame('2026-04-10', $this->table()->query()->where('f.id', $this->active)->first()->first_aid);
    }

    public function test_ticks_are_applied_together_and_an_unknown_word_in_a_sentence_does_not_empty_the_list(): void
    {
        \Livewire\Livewire::actingAs($this->admin)->test(\App\Livewire\Families\Index::class)
            ->call('applyChoices', ['filters.active' => ['no'], 'filters.program' => [(string) $this->program], 'filters.nope' => ['1']])
            ->assertSet('filters.active', 'no')->assertSee('UF-B')->assertDontSee('UF-C')
            ->call('clearTable')->set('search', 'العائلات غير الفعالة قزحية')->call('runSearchBox')
            ->assertSet('search', '')->assertSet('askUnknown', ['قزحية'])->assertSee('UF-C')->assertDontSee('UF-D');
    }

    public function test_export_uses_selected_funding_columns_filters_and_amount_permissions(): void
    {
        $state = ['columns' => ['code', 'receiver', 'program', 'activated', 'first_aid', 'aid_count', 'aid_total'], 'filters' => ['active' => 'yes', 'program' => (string) $this->program]];
        $this->actingAs($this->admin);
        $token = ExportSnapshot::put($this->admin->id, 'families', $state);
        $csv = $this->get('/en/exports/families?snapshot='.$token.'&format=csv')->assertOk()->streamedContent();
        $this->assertStringContainsString('UF-A', $csv);
        $this->assertStringContainsString('70.00', $csv);
        $this->assertStringNotContainsString('UF-B', $csv);
        $this->assertStringNotContainsString('UF-D', $csv);
        $restricted = $this->account('restricted', 'administrator', $this->center);
        DB::table('account_center_capabilities')->where('account_id', $restricted->id)->where('capability', 'distributions.view')->delete();
        AccountAccess::forget();
        $this->actingAs($restricted);
        $table = $this->table($state + ['sort' => 'aid_total']);
        $this->assertNotContains('aid_total', array_map(fn ($column) => $column->key, $table->columns));
        $this->assertNull($table->state->sort);
        $this->assertFalse(property_exists($table->query()->first(), 'aid_total'));
        $token = ExportSnapshot::put($restricted->id, 'families', $state);
        $csv = $this->get('/en/exports/families?snapshot='.$token.'&format=csv')->assertOk()->streamedContent();
        $this->assertStringNotContainsString('70.00', $csv);
        $this->assertStringNotContainsString(__('desk.cols.aid_total'), $csv);
    }

    public function test_old_active_url_opens_the_unified_screen_and_preserves_query_filters(): void
    {
        $this->actingAs($this->admin);
        foreach (['ar', 'en'] as $locale) {
            $this->get('/'.$locale.'/families/active')->assertOk()->assertSeeLivewire(Index::class)
                ->assertSee('UF-A')->assertSee('UF-D')->assertDontSee('UF-B')->assertDontSee('UF-C');
            $this->get('/'.$locale.'/families/active?'.http_build_query(['filters' => ['month' => '2026-04']]))
                ->assertOk()->assertSee('UF-D')->assertDontSee('UF-A');
            $this->get('/'.$locale.'/families?'.http_build_query(['filters' => ['active' => 'no']]))
                ->assertOk()->assertSee('UF-B')->assertSee('UF-C')->assertDontSee('UF-A')->assertDontSee('UF-D');
            $this->get('/'.$locale.'/families/active?'.http_build_query(['filters' => ['active' => 'no']]))
                ->assertOk()->assertSee('UF-B')->assertDontSee('UF-A');
        }
        Livewire::test(Index::class)->assertSee('UF-A')->assertSee('UF-B')->set('filters.active', 'yes')->assertDontSee('UF-B')
            ->set('filters.active', 'no')->assertSee('UF-B')->assertDontSee('UF-A');
        $keys = collect(Navigation::for($this->admin))->flatten(1)->pluck('key')->all();
        $this->assertContains('families', $keys);
        $this->assertNotContains('active_families', $keys);
        $this->get('/ar')->assertSee('/ar/families/active', false);
    }

    public function test_unified_and_legacy_routes_enforce_center_scope_and_permissions(): void
    {
        $outsider = $this->account('outsider', 'administrator', $this->secondCenter());
        $this->actingAs($outsider)->get('/en/families')->assertOk()->assertDontSee('UF-A')->assertDontSee('UF-B');
        $this->get('/en/families/active')->assertOk()->assertDontSee('UF-A');
        $nobody = $this->account('nobody', null);
        $this->actingAs($nobody)->get('/ar/families/active')->assertForbidden();
        $this->actingAs($nobody)->get('/ar/families')->assertForbidden();
    }
}
