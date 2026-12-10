<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Services\AccountAccess;
use App\Services\Transfer\Preflight;
use App\Services\Transfer\Reconciler;
use App\Services\Transfer\SamplePlan;
use App\Services\Transfer\Transforms;
use App\Services\Transfer\UnifiedImporter;
use App\Support\UnifiedSchema;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\Support\SyntheticLegacySource;
use Tests\TestCase;

class TransferTest extends TestCase
{
    use RefreshDatabase;

    public function test_trial_round_trip_preserves_unknown_counts_zero_options_and_duplicate_payouts(): void
    {
        Storage::fake('local');
        $source = new SyntheticLegacySource;
        $source->seedSample();
        $sample = new SamplePlan($source, 1);
        $preflight = app(Preflight::class)->inspect($source, $sample);
        $this->assertTrue($preflight['ready']);
        $this->assertCount(1, $preflight['duplicate_payout_rows']);
        $center = $this->secondCenter();
        $run = DB::table('migration_runs')->insertGetId(['center_id' => $center, 'source_database' => 'synthetic', 'archive_sha256' => str_repeat('a', 64), 'status' => 'running', 'started_at' => now()]);
        app(UnifiedImporter::class)->run($source, $sample, $run, $center);
        $this->assertDatabaseCount('families', 1);
        $this->assertDatabaseHas('family_member_count_snapshots', ['beneficiaries_count' => null, 'members_count' => 1]);
        $this->assertDatabaseHas('person_statuses', ['is_active_member' => true]);
        $this->assertDatabaseCount('person_visit_needs', 1);
        $this->assertDatabaseHas('visit_devices', ['device' => 'electric_heater', 'state' => 'present']);
        $this->assertDatabaseHas('legacy_scoring_rules', ['factor' => 'workexp.Average', 'option_key' => '146', 'mark' => '1000000.0000']);
        $this->assertDatabaseHas('person_visit_records', ['has_disease' => true]);
        $this->assertDatabaseCount('payout_list_items', 2);
        $this->assertSame('20.50', DB::table('payout_list_items')->sum('amount'));
        $this->assertSame('2026-12-02', DB::table('family_enrollments')->value('activated_on'));
        $this->assertTrue(Hash::check('synthetic-only-password', DB::table('accounts')->value('password')));
        $imported = Account::where('username', 'synthetic-admin')->firstOrFail();
        $this->assertTrue(app(AccountAccess::class)->check($imported, $center, 'accounts.manage'));
        $reconciler = app(Reconciler::class);
        $this->assertSame([], $reconciler->sourceChecks($sample, $center)['differences']);
        $fingerprints = $reconciler->fingerprint();
        $this->assertSame([], $reconciler->compare($fingerprints));
        DB::table('payout_list_items')->where('legacy_id', 1)->update(['amount' => '99.00']);
        $this->assertCount(1, $reconciler->compare($fingerprints));
    }

    public function test_preflight_reports_conflicting_active_enrollments_without_writing_the_target(): void
    {
        $source = new SyntheticLegacySource;
        $source->seedSample();
        $sample = new SamplePlan($source, 1);
        $source->table('family_partner')->insert(['id' => 2, 'family_id' => 1, 'partner_donor_id' => 2, 'IsActive' => 1]);
        $report = app(Preflight::class)->inspect($source, $sample);
        $this->assertFalse($report['ready']);
        $this->assertSame('multiple_active_enrollments', $report['blockers'][0]['reason']);
        $this->assertDatabaseCount('families', 0);
    }

    public function test_full_inventory_dry_run_lists_refused_rows_and_keeps_nothing(): void
    {
        Storage::fake('local');
        $source = new SyntheticLegacySource;
        $source->seedSample();
        $source->table('signature_list')->insert(['id' => 3, 'family_id' => 1, 'partner_distribution_id' => 999, 'NumberOfBeneficiaries' => 1, 'RecievedMoney' => 0]);
        $source->table('family_partner')->insert(['id' => 2, 'family_id' => 1, 'partner_donor_id' => 1, 'IsActive' => 1]);
        $sample = new SamplePlan($source, null);
        $this->assertSame([], $sample->excludedFamilies);
        $center = $this->secondCenter();
        $run = DB::table('migration_runs')->insertGetId(['center_id' => $center, 'source_database' => 'synthetic', 'archive_sha256' => str_repeat('a', 64), 'status' => 'running', 'started_at' => now()]);

        $result = app(UnifiedImporter::class)->dryRun($source, $sample, $run, $center);

        $refused = collect($result['refused']);
        $this->assertSame(['3'], $refused->firstWhere('table', 'signature_list > payout_list_items')['rows']);
        $this->assertSame(['2'], $refused->firstWhere('table', 'family_partner > family_enrollments')['rows']);
        $this->assertSame(1, $result['imported']['families']);
        $this->assertSame(1, $result['imported']['family_enrollments'], 'a row the database refused is not counted as imported');
        foreach (['families', 'accounts', 'payout_list_items', 'migration_exceptions'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
    }

    public function test_sample_excludes_a_whole_incomplete_family_without_dropping_its_source_rows(): void
    {
        $source = new SyntheticLegacySource;
        $source->seedSample();
        $source->table('signature_list')->insert(['id' => 3, 'family_id' => 1, 'partner_distribution_id' => 999]);
        $source->table('family')->insert(['id' => 2, 'code' => 'S002']);
        $sample = new SamplePlan($source, 1);
        $this->assertSame(['2'], $sample->families);
        $this->assertSame(['1'], $sample->excludedFamilies);
        $this->assertSame(3, $source->table('signature_list')->count());
    }

    public function test_import_failure_rolls_back_accounts_lookups_and_family_data(): void
    {
        Storage::fake('local');
        $source = new SyntheticLegacySource;
        $source->seedSample();
        $source->table('family')->where('id', 1)->update(['code' => str_repeat('X', 11)]);
        $center = $this->secondCenter();
        $run = DB::table('migration_runs')->insertGetId(['center_id' => $center, 'source_database' => 'synthetic', 'archive_sha256' => str_repeat('a', 64), 'status' => 'running', 'started_at' => now()]);
        try {
            app(UnifiedImporter::class)->run($source, new SamplePlan($source, 1), $run, $center);
            $this->fail('Import should refuse truncation.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('refuses to truncate', $e->getMessage());
        }
        $this->assertDatabaseCount('accounts', 0);
        $this->assertDatabaseCount('lookup_legacy_map', 0);
        $this->assertDatabaseCount('families', 0);
    }

    public function test_sample_excludes_a_family_whose_payout_has_no_matching_scale_step(): void
    {
        $source = new SyntheticLegacySource;
        $source->seedSample();
        $source->table('signature_list')->update(['NumberOfBeneficiaries' => 0]);
        $source->table('family')->insert(['id' => 2, 'code' => 'S002']);
        $sample = new SamplePlan($source, 1);
        $this->assertSame(['2'], $sample->families);
        $this->assertSame(['1'], $sample->excludedFamilies);
    }

    public function test_transfer_refuses_the_working_database(): void
    {
        $this->artisan('f2f:transfer')->expectsOutputToContain('dedicated target')->assertFailed();
    }

    public function test_production_checks_are_refused_before_opening_a_source(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        $this->artisan('f2f:transfer-check')->expectsOutputToContain('restricted')->assertFailed();
        $this->artisan('f2f:transfer')->expectsOutputToContain('restricted')->assertFailed();
    }

    public function test_approved_schema_loader_verifies_the_canonical_sha(): void
    {
        $this->assertSame('f2f-unified-v5', UnifiedSchema::load()['meta']['version']);
    }

    public function test_source_float_is_converted_from_its_stored_value_before_php_formats_it(): void
    {
        DB::statement('CREATE TEMPORARY TABLE transfer_float_regression (amount FLOAT)');
        try {
            DB::table('transfer_float_regression')->insert(['amount' => 182175000]);
            $exact = DB::table('transfer_float_regression')->selectRaw('CAST(amount AS DECIMAL(65,20)) AS exact_amount')->value('exact_amount');
            $this->assertSame(['182175008.00', null], Transforms::apply('money', $exact));
        } finally {
            DB::statement('DROP TEMPORARY TABLE transfer_float_regression');
        }
    }
}
