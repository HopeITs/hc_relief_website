<?php

namespace Tests\Feature;

use App\Services\Exports\SpreadsheetWriter;
use App\Services\Families\FamilyService;
use App\Services\People\PersonService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use OpenSpout\Reader\XLSX\Reader;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\TestCase;

class ExportTemplateTest extends TestCase
{
    use RefreshDatabase;

    private function body(StreamedResponse $response): string
    {
        ob_start();
        $response->sendContent();

        return (string) ob_get_clean();
    }

    public function test_excel_carries_the_hope_heading_above_the_table(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($file, $this->body(app(SpreadsheetWriter::class)->stream('xlsx', 'demo', 'قائمة', ['الرمز', 'العدد'], [['A1', '3']], [1], true)));
        $reader = new Reader;
        $reader->open($file);
        $rows = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $row->toArray();
            }
        }
        $reader->close();
        unlink($file);

        $this->assertStringContainsString(__('hc.organization'), $rows[0][0]);
        $this->assertStringContainsString('قائمة', $rows[0][0]);
        $this->assertSame(['الرمز', 'العدد'], $rows[count($rows) - 2]);
        $this->assertSame(['A1', 3], $rows[count($rows) - 1]);
    }

    public function test_pdf_page_has_the_letterhead_and_escapes_values(): void
    {
        $response = app(SpreadsheetWriter::class)->stream('pdf', 'demo', 'قائمة', ['الاسم'], [['<script>x</script>']]);
        $html = $this->body($response);

        $this->assertStringContainsString('hope-relief-light.svg', $html);
        $this->assertStringContainsString('&lt;script&gt;x&lt;/script&gt;', $html);
        $this->assertNull($response->headers->get('Content-Disposition'));
    }

    public function test_family_and_person_files_export_with_the_screen_permissions(): void
    {
        $center = $this->seedBase();
        $admin = $this->account('boss', 'administrator', $center);
        $viewer = $this->account('reader', 'viewer', $center);
        $family = app(FamilyService::class)->save($admin, $center, null, ['code' => 'F0008', 'mobile' => 'PRIVATE-PHONE-008']);
        $status = DB::table('person_statuses')->where('is_active', true)->value('id');
        $person = app(PersonService::class)->create($admin, $center, $family, ['person' => ['first_name' => 'سامر', 'last_name' => 'حداد'], 'status' => ['person_status_id' => $status]]);

        foreach (['family' => $family, 'person' => $person] as $type => $id) {
            foreach (['ar', 'en'] as $locale) {
                $this->actingAs($admin)->get("/{$locale}/records/{$type}/{$center}/{$id}/export?format=xlsx")->assertOk()->assertDownload();
                $html = $this->actingAs($admin)->get("/{$locale}/records/{$type}/{$center}/{$id}/export?format=pdf")->assertOk()->streamedContent();
                $this->assertStringContainsString('hope-relief-light.svg', $html);
                $this->assertDoesNotMatchRegularExpression('/(people|family-ui|tables|visits|families)\.[a-z_]+\.?[a-z_]*</', $html);
            }
        }
        $this->assertDatabaseHas('account_audit_events', ['event_type' => 'exports.record', 'outcome' => 'succeeded']);
        $this->actingAs($viewer)->get("/ar/records/family/{$center}/{$family}/export")->assertForbidden();
        $this->actingAs($admin)->get("/ar/families/{$center}/{$family}")->assertOk()->assertSee('records/family', false);
    }
}
