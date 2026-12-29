<?php

namespace Tests\Feature;

use App\Models\Family;
use App\Models\FamilyEnrollment;
use App\Models\FamilyMember;
use App\Models\Partner;
use App\Models\PartnerProgram;
use App\Models\Person;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** The database is the approved schema, table by table and column by column, and its guards hold. */
class SchemaTest extends TestCase
{
    use RefreshDatabase;

    private function schema(): array
    {
        $approved = require base_path('database/schema/approved.php');

        return [$approved, json_decode(file_get_contents(base_path($approved['file'])), true)];
    }

    public function test_the_schema_file_is_the_approved_one(): void
    {
        [$approved, $schema] = $this->schema();
        $this->assertSame('v11', $approved['version']);
        $this->assertSame($approved['sha256'], $schema['sha256']);
        $this->assertSame([], $schema['validation_errors']);
    }

    public function test_every_table_and_column_of_the_schema_exists(): void
    {
        [, $schema] = $this->schema();
        $this->assertCount(100, $schema['tables']);
        foreach ($schema['tables'] as $table => $t) {
            $this->assertTrue(Schema::hasTable($table), "missing table {$table}");
            // Columns added after the approved schema: a stored generated guard (loaders leave it out), the second mobile number, the unified flow (2026-12-23) the city of a budget (2026-12-28) and the follow-up date of a complaint (2026-12-29).
            $guards = ['payout_list_items' => ['live_family_guard'], 'families' => ['mobile_2'], 'complaints' => ['follow_up_on'],
                'budgets' => ['program_id', 'kind', 'payout_scale_id', 'kit_id', 'city_id'], 'distribution_partners' => ['submitted_at', 'submitted_by']][$table] ?? [];
            $this->assertSame(array_column($t['columns'], 'name'), array_values(array_diff(Schema::getColumnListing($table), $guards)), "columns of {$table}");
        }
    }

    public function test_every_foreign_key_exists(): void
    {
        [, $schema] = $this->schema();
        $expected = 0;
        $found = 0;
        foreach ($schema['tables'] as $table => $t) {
            $expected += count(array_filter($t['columns'], fn ($c) => isset($c['references'])));
            $found += count(Schema::getForeignKeys($table));
        }
        $this->assertSame(297, $expected);
        // Plus the four of the unified flow: the budget's funder, scale and basket, who handed a list in; and the city of a budget.
        $this->assertSame($expected + 5, $found);
    }

    public function test_a_family_is_active_in_one_program_only(): void
    {
        $center = $this->seedBase();
        $family = Family::create(['center_id' => $center, 'code' => 'X1', 'lives_with_other_family' => false]);
        $programs = DB::table('programs')->pluck('id')->all();
        $links = [];
        foreach ($programs as $program) {
            $partner = Partner::create(['center_id' => $center, 'name_ar' => 'جهة '.$program, 'is_active' => true]);
            $links[] = PartnerProgram::create(['center_id' => $center, 'partner_id' => $partner->id, 'program_id' => $program, 'is_active' => true]);
        }
        FamilyEnrollment::create(['center_id' => $center, 'family_id' => $family->id, 'partner_program_id' => $links[0]->id, 'is_active' => true]);
        // An inactive enrollment elsewhere is allowed (a family can belong to several programs over time).
        FamilyEnrollment::create(['center_id' => $center, 'family_id' => $family->id, 'partner_program_id' => $links[1]->id, 'is_active' => false]);

        $this->expectException(QueryException::class);
        FamilyEnrollment::create(['center_id' => $center, 'family_id' => $family->id, 'partner_program_id' => $links[1]->id, 'is_active' => true]);
    }

    public function test_a_family_has_one_receiver_only(): void
    {
        $center = $this->seedBase();
        $family = Family::create(['center_id' => $center, 'code' => 'X2', 'lives_with_other_family' => false]);
        $people = collect([1, 2])->map(fn ($i) => Person::create(['center_id' => $center, 'first_name' => 'تجربة '.$i, 'is_beneficiary' => true]));
        FamilyMember::create(['center_id' => $center, 'family_id' => $family->id, 'person_id' => $people[0]->id, 'is_receiver' => true]);

        $this->expectException(QueryException::class);
        FamilyMember::create(['center_id' => $center, 'family_id' => $family->id, 'person_id' => $people[1]->id, 'is_receiver' => true]);
    }

    public function test_a_soft_deleted_enrollment_frees_the_family(): void
    {
        $center = $this->seedBase();
        $family = Family::create(['center_id' => $center, 'code' => 'X3', 'lives_with_other_family' => false]);
        $partner = Partner::create(['center_id' => $center, 'name_ar' => 'جهة', 'is_active' => true]);
        $link = PartnerProgram::create(['center_id' => $center, 'partner_id' => $partner->id, 'program_id' => DB::table('programs')->value('id'), 'is_active' => true]);
        $first = FamilyEnrollment::create(['center_id' => $center, 'family_id' => $family->id, 'partner_program_id' => $link->id, 'is_active' => true]);
        $first->delete();
        $second = FamilyEnrollment::create(['center_id' => $center, 'family_id' => $family->id, 'partner_program_id' => $link->id, 'is_active' => true]);
        $this->assertSame($family->id, (int) DB::table('family_enrollments')->where('id', $second->id)->value('active_guard'));
        $this->assertNull(DB::table('family_enrollments')->where('id', $first->id)->value('active_guard'));
    }
}
