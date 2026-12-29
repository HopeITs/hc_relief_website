<?php

namespace Tests\Feature;

use App\Livewire\Distributions\Directory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class DistributionListsTest extends TestCase
{
    use RefreshDatabase;

    public function test_directory_filters_by_month_and_exports_all_a_month_or_picked_lists(): void
    {
        $center = $this->seedBase();
        $admin = $this->account('admin', 'administrator', $center);
        $now = ['created_at' => now(), 'updated_at' => now()];
        $partner = DB::table('partners')->insertGetId(['center_id' => $center, 'name_ar' => 'جهة الاختبار', 'is_active' => true] + $now);
        $program = (int) DB::table('programs')->value('id');
        $link = DB::table('partner_programs')->insertGetId(['center_id' => $center, 'partner_id' => $partner, 'program_id' => $program, 'is_active' => true] + $now);
        $list = function (string $name, string $date) use ($center, $link, $now) {
            $d = DB::table('distributions')->insertGetId(['center_id' => $center, 'name' => $name, 'kind' => 'cash', 'distributed_on' => $date] + $now);

            return (int) DB::table('distribution_partners')->insertGetId(['center_id' => $center, 'distribution_id' => $d, 'partner_program_id' => $link, 'list_approved' => true, 'receipt_approved' => false] + $now);
        };
        $march = $list('آذار', '2026-03-10');
        $list('نيسان', '2026-04-10');

        $page = Livewire::actingAs($admin)->test(Directory::class)->assertSee('آذار')->assertSee('نيسان')->assertSee(__('distributions.lists_title'))
            ->set('month', '3')->assertSee('جهة الاختبار')->assertSee(__('distributions.export_all'))->assertSeeHtml("export('xlsx', false)")->assertSeeHtml("export('pdf', false)");
        $this->assertSame(1, $page->viewData('rows')->total());
        // The same two buttons act on the picked lists once one is ticked.
        $page->set('selected', [(string) $march])->assertSee(__('distributions.export_picked', ['count' => 1]))->assertSeeHtml("export('xlsx', true)")->assertSeeHtml("export('pdf', true)")
            ->call('export', 'xlsx', true)->assertRedirectContains('lists%5B0%5D='.$march);

        $base = "/ar/reports/finance/export?center={$center}";
        $this->actingAs($admin)->get($base.'&all=1')->assertOk();
        $this->actingAs($admin)->get($base.'&year=2026&month=3')->assertOk()->assertDownload();
        $printed = $this->actingAs($admin)->get($base."&lists[]={$march}&rows=pending&format=pdf")->assertOk()->streamedContent();
        $this->assertStringContainsString('آذار', $printed);
        $this->assertStringNotContainsString('نيسان', $printed);
        $this->actingAs($admin)->get($base.'&year=2026&month=5')->assertNotFound();
        $this->actingAs($admin)->get($base.'&month=3')->assertNotFound();
    }
}
