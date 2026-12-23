<?php

namespace Tests\Feature;

use App\Livewire\Reports\Finance\Index;
use App\Services\Reports\Finance\FinanceReport;
use App\Services\Reports\Operations\OperationsReports;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class FinanceReportTest extends TestCase
{
    use RefreshDatabase;

    private int $center;

    private int $partnerA;

    private int $partnerB;

    private int $linkA;

    private int $linkB;

    private int $program2;

    protected function setUp(): void
    {
        parent::setUp();
        $this->center = $this->seedBase();
        $group = DB::table('partner_groups')->value('id');
        $program1 = (int) DB::table('programs')->where('code', 'CP')->value('id');
        $this->program2 = (int) DB::table('programs')->insertGetId(['code' => 'X2', 'name_ar' => 'برنامج ثانٍ', 'sort_order' => 9, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->partnerA = (int) DB::table('partners')->insertGetId(['center_id' => $this->center, 'name_ar' => 'أ كنيسة', 'partner_group_id' => $group, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->partnerB = (int) DB::table('partners')->insertGetId(['center_id' => $this->center, 'name_ar' => 'ب جمعية', 'partner_group_id' => $group, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->linkA = (int) DB::table('partner_programs')->insertGetId(['center_id' => $this->center, 'partner_id' => $this->partnerA, 'program_id' => $program1, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->linkB = (int) DB::table('partner_programs')->insertGetId(['center_id' => $this->center, 'partner_id' => $this->partnerB, 'program_id' => $this->program2, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** @param list<array{string, bool}> $rows amount (cash) or items JSON (in kind) and received flag */
    private function list(int $link, string $date, string $kind, array $rows, ?string $incoming = null, ?string $admin = null, bool $approved = true, string $name = 'توزيع'): array
    {
        $d = (int) DB::table('distributions')->insertGetId(['center_id' => $this->center, 'name' => $name.mt_rand(), 'kind' => $kind, 'distributed_on' => $date, 'created_at' => now(), 'updated_at' => now()]);
        $dp = (int) DB::table('distribution_partners')->insertGetId(['center_id' => $this->center, 'distribution_id' => $d, 'partner_program_id' => $link, 'received_amount' => $incoming, 'admin_cost' => $admin, 'list_approved' => $approved, 'created_at' => now(), 'updated_at' => now()]);
        foreach ($rows as $i => [$value, $received]) {
            $f = (int) DB::table('families')->insertGetId(['center_id' => $this->center, 'code' => 'R'.$dp.'-'.$i, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('payout_list_items')->insert(['center_id' => $this->center, 'distribution_partner_id' => $dp, 'family_id' => $f, 'members_count' => 3, 'amount' => $kind === 'cash' ? $value : null,
                'items' => $kind === 'in_kind' ? $value : null, 'is_received' => $received, 'received_at' => $received ? '2026-03-05 10:00:00' : null, 'receipt_method' => $received ? 'manual' : null, 'manual_reason' => $received ? 'سبب' : null, 'created_at' => now(), 'updated_at' => now()]);
        }

        return [$d, $dp];
    }

    private function items(string $total): string
    {
        return json_encode([['item_name' => 'أرز', 'unit' => 'كغ', 'quantity' => '5.00', 'basis' => 'per_family', 'total' => $total]], JSON_UNESCAPED_UNICODE);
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

    private function seedData(): void
    {
        $this->list($this->linkA, '2026-02-01', 'cash', [['10.50', true], ['20', true], ['30', false]], '100', '5.25');
        $this->list($this->linkA, '2025-06-01', 'cash', [['7', true]], '50', null);
        $this->list($this->linkB, '2026-04-01', 'cash', [['40', true]], '60', '10');
        $this->list($this->linkA, '2026-05-01', 'in_kind', [[$this->items('5.00'), true], [$this->items('5.00'), false]]);
        $this->list($this->linkA, '2026-06-01', 'cash', [['999', true]], '999', '999', false);
    }

    public function test_groups_keep_cash_and_in_kind_apart_and_count_list_money_once(): void
    {
        $this->seedData();
        $admin = $this->account('boss', 'administrator', $this->center);
        $svc = app(FinanceReport::class);
        $r = $svc->report($admin, $this->center, 'partner', ['year' => 2026]);
        $a = $r['rows']->firstWhere('key', $this->partnerA);
        $b = $r['rows']->firstWhere('key', $this->partnerB);
        $this->assertSame([2, 5, 3, '60.50', '30.50', '30.00', '100.00', '5.25'], [$a->lists, $a->families, $a->received_families, $a->cash_planned, $a->cash_delivered, $a->cash_pending, $a->incoming, $a->admin]);
        $this->assertSame(['40.00', '40.00', '60.00', '10.00'], [$b->cash_planned, $b->cash_delivered, $b->incoming, $b->admin]);
        $this->assertSame(['100.50', '70.50', '160.00', '15.25', 3, 6], [$r['totals']['cash_planned'], $r['totals']['cash_delivered'], $r['totals']['incoming'], $r['totals']['admin'], $r['totals']['lists'], $r['totals']['families']]);
        $this->assertSame(1, $r['in_kind']->count());
        $this->assertSame(['أرز', 'كغ', '10.00', '5.00'], [$r['in_kind'][0]->item_name, $r['in_kind'][0]->unit, $r['in_kind'][0]->planned, $r['in_kind'][0]->delivered]);
        $this->assertCount(2, $svc->report($admin, $this->center, 'partner', [])['rows']);
        $this->assertSame([2026, 2025], $svc->years($admin, $this->center)->all());
    }

    public function test_other_groupings_filters_and_unapproved_lists(): void
    {
        $this->seedData();
        $admin = $this->account('boss', 'administrator', $this->center);
        $svc = app(FinanceReport::class);
        $byYear = $svc->report($admin, $this->center, 'year');
        $this->assertSame([2026, 2025], $byYear['rows']->pluck('key')->map(fn ($k) => (int) $k)->all());
        $this->assertSame('7.00', $byYear['rows']->firstWhere('key', 2025)->cash_planned);
        $byProgram = $svc->report($admin, $this->center, 'program');
        $this->assertSame('برنامج ثانٍ', $byProgram['rows']->firstWhere('key', $this->program2)->label);
        $this->assertSame('40.00', $byProgram['rows']->firstWhere('key', $this->program2)->cash_planned);
        $this->assertSame('67.50', collect($byProgram['rows'])->sum(fn ($r) => (float) $r->cash_planned) - 40.0 === 67.5 ? '67.50' : 'x');
        $one = $svc->report($admin, $this->center, 'partner', ['program' => $this->program2]);
        $this->assertCount(1, $one['rows']);
        $this->assertSame('invalid', $svc->report($admin, $this->center, 'bogus')['by'] === 'partner' ? 'invalid' : 'x');
        $this->assertSame('107.50', $svc->report($admin, $this->center, 'year')['totals']['cash_planned']);
    }

    public function test_grouping_by_kind_and_a_second_grouping_add_up(): void
    {
        $this->seedData();
        $admin = $this->account('boss', 'administrator', $this->center);
        $svc = app(FinanceReport::class);
        $kinds = $svc->report($admin, $this->center, 'kind');
        $this->assertSame(['cash', 'in_kind'], $kinds['rows']->pluck('key')->sort()->values()->all());
        $this->assertSame('0.00', $kinds['rows']->firstWhere('key', 'in_kind')->cash_planned);
        $this->assertCount(1, $svc->report($admin, $this->center, 'kind', ['kind' => 'cash'])['rows']);
        $fields = ['lists', 'families', 'received_families', 'cash_planned', 'cash_delivered', 'cash_pending', 'incoming', 'admin'];
        foreach (FinanceReport::GROUPS as $by) {
            foreach (FinanceReport::GROUPS as $then) {
                $report = $svc->report($admin, $this->center, $by, [], $then);
                foreach ($report['rows'] as $row) {
                    foreach ($by === $then ? [] : $fields as $f) {
                        $this->assertEqualsWithDelta((float) $row->$f, $row->parts->sum(fn ($p) => (float) $p->$f), 0.001, "$by > $then: $f");
                    }
                    $this->assertSame($by === $then, $row->parts->isEmpty());
                }
            }
        }
        $this->actingAs($admin)->get('/ar/reports/finance?by=program&then=partner')->assertOk()->assertSee('hc-fin-part', false);
        $this->get('/en/reports/finance?by=partner&then=kind')->assertOk()->assertSee('Then by');
        Livewire::test(Index::class)->set('by', 'program')->set('then', 'program')->assertSet('then', '');
    }

    public function test_reconcile_with_the_ledger_and_its_differences(): void
    {
        $this->seedData();
        $admin = $this->account('boss', 'administrator', $this->center);
        $svc = app(FinanceReport::class);
        $this->assertTrue($svc->reconcile($admin, $this->center, 2025)->isEmpty());
        // The unapproved list's money is in the ledger but not in the report: the difference is shown.
        $mismatch = $svc->reconcile($admin, $this->center, 2026);
        $this->assertSame(1, $mismatch->count());
        $this->assertSame($this->partnerA, $mismatch[0]->partner_id);
        $this->assertArrayHasKey('incoming', $mismatch[0]->differences);
        DB::table('distribution_partners')->update(['list_approved' => true]);
        $this->assertTrue($svc->reconcile($admin, $this->center, 2026)->isEmpty());
    }

    public function test_report_needs_reports_and_balances_capabilities(): void
    {
        $this->seedData();
        $svc = app(FinanceReport::class);
        $this->assertSame(403, $this->codeOf(fn () => $svc->report($this->account('look', 'viewer', $this->center), $this->center)));
        $this->assertSame(403, $this->codeOf(fn () => $svc->report($this->account('mon', 'monitoring', $this->center), $this->center)));
        $this->assertCount(2, $svc->report($this->account('fin', 'finance', $this->center), $this->center, 'partner', ['year' => 2026])['rows']);
        $other = $this->secondCenter();
        $away = $this->account('away', 'administrator', $other);
        $this->assertSame(0, $svc->report($away, $other)['rows']->count());
        $this->assertSame(403, $this->codeOf(fn () => $svc->report($away, $this->center)));
    }

    private function sheetNames(string $content): array
    {
        $file = tempnam(sys_get_temp_dir(), 'x');
        file_put_contents($file, $content);
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($file));
        preg_match_all('/<sheet [^>]*name="([^"]+)"/', $zip->getFromName('xl/workbook.xml'), $m);
        $sheets = array_map(fn ($n) => html_entity_decode($n), $m[1]);
        $sharedAndSheets = '';
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $sharedAndSheets .= $zip->getFromIndex($i);
        }
        $zip->close();
        unlink($file);

        return [$sheets, $sharedAndSheets];
    }

    public function test_workbook_has_a_sheet_per_approved_list_and_is_audited(): void
    {
        $this->seedData();
        [$d] = $this->list($this->linkB, '2026-07-01', 'cash', [['15', true]], null, null, true, 'خاصة');
        $this->actingAs($this->account('fin', 'finance', $this->center));
        $year = $this->get("/ar/reports/finance/export?center={$this->center}&year=2026");
        $year->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        [$sheets, $all] = $this->sheetNames($year->streamedContent());
        $this->assertCount(4, $sheets);
        $this->assertCount(4, array_unique(array_map('mb_strtolower', $sheets)));
        $this->assertStringContainsString('أ كنيسة', implode('|', $sheets));
        $this->assertStringContainsString('10.5', $all);
        $one = $this->get("/ar/reports/finance/export?center={$this->center}&distribution={$d}");
        [$sheets2] = $this->sheetNames($one->streamedContent());
        $this->assertCount(1, $sheets2);
        $this->assertSame(2, DB::table('account_audit_events')->where('event_type', 'exports.payouts')->where('outcome', 'succeeded')->count());
        $this->get("/ar/reports/finance/export?center={$this->center}&year=1999")->assertNotFound();
        $this->get("/ar/reports/finance/export?center={$this->center}")->assertNotFound();
    }

    public function test_the_report_itself_is_exported_as_it_is_grouped_and_filtered(): void
    {
        $this->seedData();
        $this->actingAs($this->account('fin', 'finance', $this->center));
        $url = "/ar/reports/finance/summary?center={$this->center}&by=program&then=partner";
        [$sheets, $all] = $this->sheetNames($this->get($url)->assertOk()->streamedContent());
        $this->assertCount(2, $sheets);
        $this->assertStringContainsString('107.5', $all);
        [$filtered, $text] = $this->sheetNames($this->get($url.'&program[]='.$this->program2.'&kind=cash')->assertOk()->streamedContent());
        $this->assertCount(2, $filtered);
        $this->assertStringContainsString('برنامج ثانٍ', $text);
        $this->assertStringNotContainsString('107.5', $text);
        $csv = $this->get($url.'&format=csv')->assertOk()->streamedContent();
        $this->assertStringContainsString('الممول', $csv);
        $this->assertStringContainsString('107.50', $csv);
        $this->assertStringContainsString('107.50', $this->get("/en/reports/finance/summary?center={$this->center}&format=pdf&then[]=x&by=bogus")->assertOk()->streamedContent());
        $this->get($url.'&format=exe')->assertNotFound();
        $this->assertSame(4, DB::table('account_audit_events')->where('event_type', 'exports.finance')->where('outcome', 'succeeded')->count());
        $this->get('/ar/reports/finance?by=program&then=partner')->assertOk()->assertSee('reports/finance/summary?center='.$this->center.'&amp;by=program&amp;then=partner', false);
    }

    public function test_every_report_opens_again_from_the_cache_the_site_uses(): void
    {
        $this->seedData();
        config(['cache.default' => 'database']);
        $this->actingAs($this->account('fin', 'administrator', $this->center));
        $pages = ['reports/finance', 'reports/finance?by=program&then=partner'];
        foreach (OperationsReports::REPORTS as $report) {
            $pages[] = 'reports?report='.$report.'&year[]=2026';
        }
        foreach (['family', ...\App\Livewire\Reports\Statistics\Index::PERSON_GROUPS] as $group) {
            $pages[] = 'reports/statistics?group='.$group;
        }
        foreach ($pages as $page) {
            $this->get('/ar/'.$page)->assertOk();
            $kept = DB::table('cache')->where('key', 'like', '%report-text:%')->count();
            $this->assertGreaterThan(0, $kept, $page);
            $this->get('/ar/'.$page)->assertOk();
            $this->assertSame($kept, DB::table('cache')->where('key', 'like', '%report-text:%')->count(), $page);
        }
    }

    public function test_export_is_limited_by_capability_and_center(): void
    {
        $this->seedData();
        $this->actingAs($this->account('look2', 'viewer', $this->center))->get("/ar/reports/finance/summary?center={$this->center}")->assertForbidden();
        $this->assertDatabaseHas('account_audit_events', ['event_type' => 'exports.finance', 'outcome' => 'denied']);
        $this->actingAs($this->account('away0', 'administrator', $this->secondCenter()))->get("/ar/reports/finance/summary?center={$this->center}")->assertForbidden();
        DB::table('centers')->where('code', 'TST')->update(['code' => 'TS0']);
        $this->actingAs($this->account('look', 'viewer', $this->center))->get("/ar/reports/finance/export?center={$this->center}&year=2026")->assertForbidden();
        $this->assertDatabaseHas('account_audit_events', ['event_type' => 'exports.payouts', 'outcome' => 'denied']);
        $other = $this->secondCenter();
        $this->actingAs($this->account('away', 'administrator', $other))->get("/ar/reports/finance/export?center={$this->center}&year=2026")->assertForbidden();
        $this->actingAs($this->account('away2', 'administrator', $other))->get("/ar/reports/finance/export?center={$other}&year=2026")->assertNotFound();
    }

    public function test_screen_renders_and_filters(): void
    {
        $this->seedData();
        $this->actingAs($this->account('boss', 'administrator', $this->center));
        $this->get('/ar/reports/finance?year=2026')->assertOk()->assertSee('التقارير المالية')->assertSee('أ كنيسة')->assertSee('100.50')->assertSee('العيني (كميات)');
        $this->get('/en/reports/finance')->assertOk()->assertSee('Finance reports')->assertSee('dir="ltr"', false);
        $this->get('/ar')->assertSee(route('reports.finance', ['locale' => 'ar']), false);
        Livewire::test(Index::class)->set('by', 'year')->assertSee('2025')->set('year', '2025')->assertSee('7.00')->assertSee('مطابقة مع دفتر الأرصدة');
        $this->actingAs($this->account('look', 'viewer', $this->center))->get('/ar/reports/finance')->assertForbidden();
    }
}
