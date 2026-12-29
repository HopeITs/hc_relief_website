<?php

namespace Tests\Feature;

use App\Livewire\Complaints\Index as Complaints;
use App\Livewire\Desk\Active;
use App\Livewire\Desk\AidHistory;
use App\Livewire\Families\Index as Families;
use App\Livewire\People\Index as People;
use App\Livewire\Search\Index as Search;
use App\Livewire\Visits\Index as Visits;
use App\Services\AccessRoles;
use App\Support\TableTools\ExportSnapshot;
use App\Support\TableTools\TableQuery;
use App\Support\TableTools\TableRegistry;
use App\Support\TableTools\TableSearch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use Livewire\Livewire;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use Tests\Support\FamilyListComponent;
use Tests\Support\FamilyListFixture;
use Tests\TestCase;

class TableToolsTest extends TestCase
{
    use RefreshDatabase;

    private int $center;

    private int $other;

    /** @var array<string, int> */
    private array $areas = [];

    protected function setUp(): void
    {
        parent::setUp();
        View::addNamespace('tests', base_path('tests/Support/views'));
        TableRegistry::register(FamilyListFixture::class);
        $this->center = $this->seedBase();
        $this->other = $this->secondCenter();
        $now = now();
        foreach (['north' => [$this->center, 'الشمال'], 'south' => [$this->center, 'الجنوب'], 'foreign' => [$this->other, 'منطقة أخرى']] as $key => [$center, $name]) {
            $this->areas[$key] = (int) DB::table('areas')->insertGetId(['center_id' => $center, 'name_ar' => $name, 'created_at' => $now, 'updated_at' => $now]);
        }
        $rows = [
            [$this->center, 'A001', 'north', 'شارع أحمد شوقي', 3, '0944111222', false],
            [$this->center, 'A002', 'south', 'حي فاطمة الزهراء', 12, '0944333444', true],
            [$this->center, 'A003', 'north', '=HYPERLINK("http://x")', null, null, false],
            [$this->center, 'A004', 'south', 'محذوفة', 1, null, false],
            [$this->other, 'B001', 'foreign', 'شارع احمد في مركز آخر', 5, '0944999999', false],
        ];
        foreach ($rows as [$center, $code, $area, $address, $building, $mobile, $shared]) {
            DB::table('families')->insert(['center_id' => $center, 'code' => $code, 'area_id' => $this->areas[$area], 'address' => $address,
                'building_no' => $building, 'mobile' => $mobile, 'lives_with_other_family' => $shared, 'created_at' => $now, 'updated_at' => $now,
                'deleted_at' => $code === 'A004' ? $now : null]);
        }
    }

    protected function tearDown(): void
    {
        TableRegistry::forget();
        parent::tearDown();
    }

    /** @return list<string> */
    private function codes(object $component): array
    {
        return array_map(fn ($row) => $row->code, $component->viewData('rows')->items());
    }

    public function test_search_folds_arabic_letters_digits_and_marks(): void
    {
        $this->assertSame('احمد فاطمه 123', TableSearch::normalize('  أَحمـد فاطمة ١٢٣ '));
        $this->assertSame(['ا', 'ب'], array_slice(TableSearch::words('ا ب ج د ه و ز ح'), 0, 2));
        $this->assertCount(TableSearch::MAX_WORDS, TableSearch::words('ا ب ج د ه و ز ح'));
        $this->assertTrue(TableSearch::matches('شارع أحمد شوقي', 'احمد شوقي'));
        $this->assertFalse(TableSearch::matches('شارع أحمد شوقي', 'احمد سعيد'));
    }

    public function test_list_reads_only_permitted_centers_and_applies_search_filter_and_sort(): void
    {
        $clerk = $this->account('clerk', 'data_entry', $this->center);
        $list = Livewire::actingAs($clerk)->test(FamilyListComponent::class);
        $this->assertSame(['A001', 'A002', 'A003'], $this->codes($list));
        $list->assertSee('A001')->assertDontSee('B001')->assertDontSee('محذوفة');

        $list->set('search', 'احمد شوقى');
        $this->assertSame(['A001'], $this->codes($list));
        $list->set('search', '%');
        $this->assertSame([], $this->codes($list));
        $list->set('search', '٠٩٤٤٣٣٣');
        $this->assertSame(['A002'], $this->codes($list));

        $list->set('search', '')->set('filters.area', (string) $this->areas['north']);
        $this->assertSame(['A001', 'A003'], $this->codes($list));
        $list->set('filters.area', (string) $this->areas['foreign']);
        $this->assertSame(['A001', 'A002', 'A003'], $this->codes($list));
        $this->assertSame([], $list->get('filters'));

        $list->call('sortBy', 'code')->call('sortBy', 'code');
        $this->assertSame(['A003', 'A002', 'A001'], $this->codes($list));
        $list->call('sortBy', 'code');
        $this->assertSame(['A001', 'A002', 'A003'], $this->codes($list));
        $list->call('sortTo', '-building');
        $this->assertSame([['A002', 'A001', 'A003'], 'desc'], [$this->codes($list), $list->get('dir')]);
        $list->set('sort', 'f.code desc; drop table families')->set('dir', 'sideways');
        $this->assertSame([null, 'asc', ['A001', 'A002', 'A003']], [$list->get('sort'), $list->get('dir'), $this->codes($list)]);
    }

    public function test_capability_columns_are_hidden_and_never_searched_without_the_capability(): void
    {
        $viewer = $this->account('viewer', 'viewer', $this->center);
        $list = Livewire::actingAs($viewer)->test(FamilyListComponent::class);
        $list->assertDontSee('0944111222')->assertDontSee(__('tables.export_xlsx'));
        $this->assertNotContains('mobile', $list->viewData('table')->state->columns);
        $list->set('search', '0944111222');
        $this->assertSame([], $this->codes($list));
        $list->call('toggleColumn', 'mobile');
        $this->assertNotContains('mobile', $list->viewData('table')->state->columns);

        $clerk = $this->account('clerk', 'data_entry', $this->center);
        Livewire::actingAs($clerk)->test(FamilyListComponent::class)->assertSee('0944111222')->assertSee(__('tables.export_xlsx'));
    }

    public function test_columns_can_be_chosen_but_never_all_removed(): void
    {
        $clerk = $this->account('clerk', 'data_entry', $this->center);
        $list = Livewire::actingAs($clerk)->test(FamilyListComponent::class);
        $this->assertSame(['code', 'area', 'address', 'mobile', 'shared'], $list->viewData('table')->state->columns);
        $list->call('toggleColumn', 'building')->call('toggleColumn', 'address')->call('toggleColumn', 'nonsense');
        $this->assertSame(['code', 'area', 'building', 'mobile', 'shared'], $list->get('columns'));
        foreach (['code', 'area', 'building', 'mobile', 'shared'] as $key) {
            $list->call('toggleColumn', $key);
        }
        $this->assertSame(['shared'], $list->get('columns'));
        $list->call('resetColumns');
        $this->assertSame(['code', 'area', 'address', 'mobile', 'shared'], $list->viewData('table')->state->columns);
    }

    public function test_export_matches_the_screen_and_is_audited_without_the_search_text(): void
    {
        $clerk = $this->account('clerk', 'data_entry', $this->center);
        $this->account('admin2', 'administrator', $this->other);
        $list = Livewire::actingAs($clerk)->test(FamilyListComponent::class)
            ->set('search', 'شارع')->call('toggleColumn', 'building')->call('sortBy', 'code')->call('exportList', 'xlsx');
        $url = $list->effects['redirect'];
        $this->assertStringNotContainsString(rawurlencode('شارع'), $url);
        $this->assertStringNotContainsString('شارع', urldecode($url));

        $response = $this->actingAs($clerk)->get($url);
        $response->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->assertStringContainsString('test_families-', $response->headers->get('Content-Disposition'));
        $file = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($file, $response->streamedContent());
        $reader = new XlsxReader;
        $reader->open($file);
        $sheet = [];
        foreach ($reader->getSheetIterator() as $s) {
            foreach ($s->getRowIterator() as $row) {
                $sheet[] = $row->toArray();
            }
        }
        $reader->close();
        unlink($file);
        $sheet = array_slice($sheet, 2); // the Hope heading and the export date (the reader skips the empty line)
        $this->assertSame([__('tables.search'), __('tables.columns'), __('tables.export'), __('tables.sort_by'), __('tables.actions'), __('tables.any')], $sheet[0]);
        $this->assertSame([['A001', 'الشمال', 'شارع أحمد شوقي', 3, '0944111222', __('tables.no')]], array_slice($sheet, 1));

        $event = DB::table('account_audit_events')->where('event_type', 'exports.table')->sole();
        $this->assertSame(['succeeded', $clerk->id, $this->center], [$event->outcome, (int) $event->account_id, (int) $event->center_id]);
        $this->assertStringNotContainsString('شارع', $event->details);
        $details = collect(json_decode($event->details, true))->keyBy('field');
        $this->assertSame(['test_families', 'xlsx', '1', 'code,area,address,building,mobile,shared', 'code asc'],
            [$details['list']['after'], $details['format']['after'], $details['rows']['after'], $details['columns']['after'], $details['sort']['after']]);
        $this->assertTrue($details['search']['hidden']);

        $this->actingAs($clerk)->get($url)->assertNotFound();
    }

    public function test_ticked_rows_are_exported_alone_and_never_reach_another_center(): void
    {
        $clerk = $this->account('clerk', 'data_entry', $this->center);
        $id = fn (string $code) => (int) DB::table('families')->where('code', $code)->value('id');
        $list = Livewire::actingAs($clerk)->test(FamilyListComponent::class);
        $list->call('exportList', 'csv', true)->assertStatus(422);

        $list = Livewire::test(FamilyListComponent::class)->set('picked', [(string) $id('A002'), $id('A003'), (string) $id('B001'), 'x'])->call('exportList', 'csv', true);
        $csv = $this->get($list->effects['redirect'])->assertOk()->streamedContent();
        $this->assertStringContainsString('A002', $csv);
        $this->assertStringContainsString('A003', $csv);
        $this->assertStringNotContainsString('A001', $csv);
        $this->assertStringNotContainsString('B001', $csv);
        $details = json_decode((string) DB::table('account_audit_events')->where('event_type', 'exports.table')->value('details'), true);
        $this->assertSame('3', collect($details)->firstWhere('field', 'picked')['after'] ?? null);

        // Another search starts a new choice, so nothing hidden is exported by mistake; sorting and columns keep it.
        $list->call('sortBy', 'code')->assertCount('picked', 4)->set('search', 'A001')->assertCount('picked', 0);
        // Ids that are not numbers narrow the list to nothing, never to everything.
        $this->assertSame(0, app(TableQuery::class)->prepare($clerk, app(FamilyListFixture::class), ['only' => ['x']])->count());
    }

    public function test_the_eight_lists_carry_the_same_bar(): void
    {
        $this->actingAs($this->account('boss', 'administrator', $this->center));
        app()->setLocale('ar');
        $screens = [[Families::class, []], [People::class, []], [Visits::class, []], [Complaints::class, []], [Active::class, []], [AidHistory::class, []], [Search::class, ['scope' => 'partners']], [Search::class, ['scope' => 'distributions']]];
        $seen = [];
        foreach ($screens as [$class, $query]) {
            $page = Livewire::withQueryParams($query)->test($class);
            foreach (['smart_go', 'filters', 'columns', 'export_xlsx', 'export_pdf', 'export_csv'] as $piece) {
                $page->assertSee(__('tables.'.$piece));
            }
            $seen[] = $page->viewData('table')->definition::class;
            $page->call('sortBy', $page->viewData('table')->columns[0]->key)->set('search', 'zz')->assertOk();
        }
        $this->assertEqualsCanonicalizing(TableRegistry::LISTS, $seen);
    }

    public function test_csv_export_neutralises_formulas_and_keeps_arabic(): void
    {
        $clerk = $this->account('clerk', 'data_entry', $this->center);
        $token = ExportSnapshot::put($clerk->id, 'test_families', ['filters' => ['area' => (string) $this->areas['north']], 'columns' => ['code', 'address']]);
        $response = $this->actingAs($clerk)->get("/ar/exports/test_families?snapshot={$token}&format=csv");
        $response->assertOk();
        $this->assertStringStartsWith('text/csv', $response->headers->get('Content-Type'));
        $file = tempnam(sys_get_temp_dir(), 'csv');
        file_put_contents($file, $response->streamedContent());
        $reader = new CsvReader;
        $reader->open($file);
        $rows = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $row->toArray();
            }
        }
        $reader->close();
        unlink($file);
        $this->assertSame([['A001', 'شارع أحمد شوقي'], ['A003', '\'=HYPERLINK("http://x")']], array_slice($rows, 1));
    }

    public function test_export_is_refused_without_permission_and_tokens_are_bound(): void
    {
        $viewer = $this->account('viewer', 'viewer', $this->center);
        $list = Livewire::actingAs($viewer)->test(FamilyListComponent::class)->call('exportList', 'xlsx');
        $list->assertNoRedirect()->assertSet('exportError', __('tables.export_denied'));

        $token = ExportSnapshot::put($viewer->id, 'test_families', []);
        $this->actingAs($viewer)->get("/en/exports/test_families?snapshot={$token}")->assertForbidden();
        $this->assertDatabaseHas('account_audit_events', ['event_type' => 'exports.table', 'outcome' => 'denied', 'account_id' => $viewer->id, 'details' => null]);

        $clerk = $this->account('clerk', 'data_entry', $this->center);
        $foreign = ExportSnapshot::put($viewer->id, 'test_families', []);
        $this->actingAs($clerk)->get("/en/exports/test_families?snapshot={$foreign}")->assertNotFound();
        $other = ExportSnapshot::put($clerk->id, 'other_list', []);
        $this->actingAs($clerk)->get("/en/exports/test_families?snapshot={$other}")->assertNotFound();
        $this->actingAs($clerk)->get('/en/exports/test_families')->assertNotFound();
        $this->actingAs($clerk)->get('/en/exports/unknown_list?snapshot='.ExportSnapshot::put($clerk->id, 'unknown_list', []))->assertNotFound();
        $bad = ExportSnapshot::put($clerk->id, 'test_families', []);
        $this->actingAs($clerk)->get("/en/exports/test_families?snapshot={$bad}&format=xml")->assertNotFound();

        $outsider = $this->account('outsider', 'administrator', $this->other);
        $token = ExportSnapshot::put($outsider->id, 'test_families', []);
        $file = $this->actingAs($outsider)->get("/en/exports/test_families?snapshot={$token}&format=csv")->streamedContent();
        $this->assertStringContainsString('B001', $file);
        $this->assertStringNotContainsString('A001', $file);
    }

    public function test_export_centers_need_both_the_list_and_export_capability(): void
    {
        $account = $this->account('mixed', 'viewer', $this->center);
        app(AccessRoles::class)->assign($account, $this->other, 'data_entry');
        $this->actingAs($account);
        $tables = app(TableQuery::class);
        $definition = new FamilyListFixture;
        $this->assertSame([$this->center, $this->other], $tables->centers($account, $definition));
        $this->assertSame([$this->other], $tables->centers($account, $definition, export: true));
        // contacts.view is held in only one of the two centers: the phone column is not usable on the combined list.
        $this->assertNotContains('mobile', array_map(fn ($c) => $c->key, $tables->prepare($account, $definition, [])->columns));
        $this->assertContains('mobile', array_map(fn ($c) => $c->key, $tables->prepare($account, $definition, [], export: true)->columns));
    }
}
