<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** The reference figures of the reports: recorded, compared, and never a family's name or code in the file. */
class ReportsReferenceTest extends TestCase
{
    use RefreshDatabase;

    private const FILE = 'phpunit-reference';

    protected function tearDown(): void
    {
        File::delete(storage_path('app/private/reference/'.self::FILE.'.json'));
        parent::tearDown();
    }

    public function test_it_records_the_figures_and_reports_one_that_changed(): void
    {
        $center = $this->seedBase();
        $this->account('boss', 'administrator', $center);
        $family = fn (string $code) => DB::table('families')->insert(['center_id' => $center, 'code' => $code, 'created_at' => now(), 'updated_at' => now()]);
        $family('SECRET1');
        $sections = ['file' => self::FILE, '--only' => ['desk', 'lists', 'operations', 'finance', 'complaints']];

        $this->artisan('reports:reference', ['action' => 'record', '--date' => '2026-07-01'] + $sections)->expectsOutputToContain('as of 2026-07-01')->assertSuccessful();
        $file = (string) File::get(storage_path('app/private/reference/'.self::FILE.'.json'));
        $this->assertSame(1, json_decode($file, true)['figures']['lists/families']['value']);
        $this->assertStringNotContainsString('SECRET1', $file);
        $this->artisan('reports:reference', ['action' => 'compare'] + $sections)->expectsOutputToContain('The same')->assertSuccessful();

        $family('SECRET2');
        $this->artisan('reports:reference', ['action' => 'compare'] + $sections)->expectsOutputToContain('figures differ')->assertFailed();
    }

    public function test_a_file_outside_its_folder_or_an_unknown_section_is_refused(): void
    {
        $this->artisan('reports:reference', ['action' => 'record', 'file' => '../x'])->assertFailed();
        $this->artisan('reports:reference', ['action' => 'record', 'file' => 'x', '--only' => ['nothing']])->assertFailed();
        $this->artisan('reports:reference', ['action' => 'compare', 'file' => 'never-recorded'])->assertFailed();
    }
}
