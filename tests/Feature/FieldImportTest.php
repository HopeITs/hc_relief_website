<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Services\Forms\StandardForms;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Entering surveyed families and their signed lists from a prepared folder (made-up people). */
class FieldImportTest extends TestCase
{
    use RefreshDatabase;

    private int $center;

    private Account $admin;

    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->center = $this->seedBase();
        $this->admin = $this->account('boss', 'administrator', $this->center);
        foreach (['denominations' => ['طائفة تجربة'], 'relations' => ['ابن/ة تجربة']] as $table => $names) {
            foreach ($names as $name) {
                DB::table($table)->insert(['name_ar' => $name, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
        DB::table('programs')->where('code', 'CP')->exists() || DB::table('programs')->insert(['code' => 'CP', 'name_ar' => 'كاريتاس', 'created_at' => now(), 'updated_at' => now()]);
        $this->folder = storage_path('framework/testing/field-'.uniqid());
        File::makeDirectory($this->folder, 0755, true);
        File::put($this->folder.'/list.pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF");
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->folder);
        parent::tearDown();
    }

    private function survey(string $ref, string $name, ?string $number, array $over = []): array
    {
        return $over + ['ref' => $ref, 'city' => 'H', 'denomination' => 'طائفة تجربة', 'letter' => 'C', 'area' => 'قرية', 'booklet' => null, 'mobile' => '900000001', 'mobile_2' => null, 'notes' => null, 'expected' => null,
            'existing' => null, 'held' => false, 'head_name' => $name, 'filled_on' => '2025-11-04', 'filled_by' => 'فلان',
            'members' => [['first' => $name, 'father' => null, 'last' => 'تجربة', 'birth' => '1970-01-01', 'sex' => 'male', 'relation' => null, 'head' => true, 'national_number' => $number],
                ['first' => 'ولد', 'father' => $name, 'last' => 'تجربة', 'birth' => '2000-01-01', 'sex' => 'male', 'relation' => 'ابن/ة تجربة', 'head' => false, 'national_number' => null]],
            'relief' => ['housing' => 'إعارة', 'property' => ['أرض', 'منزل']], 'medical' => ['has_chronic' => 'yes', 'chronic_count' => '1', 'chronic_types' => ['السكري']]];
    }

    private function line(string $ref, int $n, array $over = []): array
    {
        return $over + ['ref' => $ref, 'printed' => 'H000'.$n, 'page' => 1, 'line' => $n, 'received' => true, 'note' => null, 'proxy' => null];
    }

    private function run_(array $families, array $rows, bool $dry = false): void
    {
        File::put($this->folder.'/data.json', json_encode(['last' => ['C' => 10], 'ignore_codes' => ['C9000'], 'families' => $families, 'distributions' => [
            ['city' => 'H', 'name' => 'سلال تجربة', 'budget' => 'ميزانية تجربة', 'month' => '2025-12-01', 'lists' => [['title' => 'قرية', 'date' => '2025-12-04', 'pdf' => 'list.pdf', 'pdf_name' => 'قائمة قرية.pdf', 'rows' => $rows]]],
        ]]));
        $this->artisan('families:import-field', ['folder' => $this->folder, '--by' => 'boss', '--center' => $this->center, '--dry-run' => $dry])->assertSuccessful();
    }

    public function test_enters_families_lists_and_forms_once_and_completes_a_held_family_later(): void
    {
        foreach (['C0020', 'C9000'] as $code) {
            DB::table('families')->insert(['center_id' => $this->center, 'code' => $code, 'created_at' => now(), 'updated_at' => now()]);
        }
        $known = (int) DB::table('families')->where('code', 'C0020')->value('id');
        DB::table('people')->insert(['center_id' => $this->center, 'first_name' => 'معروف', 'national_number' => '5000000001', 'created_at' => now(), 'updated_at' => now()]);
        $families = [$this->survey('a', 'أحمد', '05000000002'), $this->survey('b', 'بشار', '05000000003', ['held' => true]), $this->survey('c', 'كمال', '05000000004', ['existing' => 'C0020']),
            $this->survey('d', 'داود', '05000000001')];
        $rows = [$this->line('a', 1, ['proxy' => ['name' => 'ولد', 'relation' => 'ابن', 'outside' => false]]), $this->line('b', 2), $this->line('c', 3, ['received' => false]), $this->line('d', 4)];

        $this->run_($families, $rows, true);
        $this->assertSame(0, DB::table('forms')->count() + DB::table('distributions')->count());

        $this->run_($families, $rows);
        // The numbering continues after the last real code; the odd one is ignored. The number known without its zero is not entered twice.
        $this->assertSame(['C0020', 'C0021', 'C9000'], DB::table('families')->orderBy('code')->pluck('code')->all());
        $new = DB::table('families')->where('code', 'C0021')->first();
        $this->assertSame('H', DB::table('cities')->where('id', $new->city_id)->value('code'));
        $this->assertSame(2, DB::table('family_members')->where('family_id', $new->id)->count());
        $list = DB::table('payout_list_items')->orderBy('id')->get();
        $this->assertSame([(int) $new->id, null, $known, null], $list->pluck('family_id')->map(fn ($v) => $v === null ? null : (int) $v)->all());
        $this->assertSame([1, 1, 0, 1], $list->pluck('is_received')->map(fn ($v) => (int) $v)->all());
        $this->assertSame('ولد', $list[0]->proxy_name);
        $this->assertStringContainsString('صفحة 1، سطر 2 · H0002', $list[1]->manual_reason);
        $relief = StandardForms::form($this->center, 'relief');
        $this->assertSame(['أرض', 'منزل'], DB::table('form_answers')->where('form_question_id', $relief['questions']['property'])->orderBy('id')->limit(2)->pluck('value')->all());
        $this->assertSame(1, DB::table('attachments')->whereNotNull('distribution_partner_id')->count());

        // The answer came: only the held family is new, and its signed row gets it.
        $families[1]['held'] = false;
        $this->run_($families, $rows);
        $this->run_($families, $rows);
        $this->assertSame(4, DB::table('payout_list_items')->count());
        $this->assertSame('C0022', DB::table('families')->where('id', DB::table('payout_list_items')->where('id', $list[1]->id)->value('family_id'))->value('code'));
        $this->assertSame([1, 1, 1, 3], [DB::table('distributions')->count(), DB::table('budgets')->count(), DB::table('attachments')->count(), DB::table('distribution_targets')->count()]);
        $this->assertSame(4, DB::table('families')->count());
    }

    public function test_the_ready_forms_are_added_once_and_an_edited_one_is_left_alone(): void
    {
        $this->artisan('forms:standard', ['--by' => 'boss', '--center' => $this->center])->assertSuccessful();
        DB::table('forms')->where('form_key', 'medical')->update(['name' => 'اسم الفريق']);
        $this->artisan('forms:standard', ['--by' => 'boss', '--center' => $this->center])->assertSuccessful();
        $this->assertSame(3, DB::table('forms')->count());
        $this->assertSame('اسم الفريق', DB::table('forms')->where('form_key', 'medical')->value('name'));
        $this->artisan('forms:standard', ['--by' => 'nobody'])->assertFailed();
    }
}
