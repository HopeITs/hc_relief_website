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
        $source->table('partner_distribution_date')->insert(['id' => 1, 'partner_distribution_id' => 1, 'date' => '2026-12-05', 'time' => '05:30 PM']);
        $sample = new SamplePlan($source, 1);
        $preflight = app(Preflight::class)->inspect($source, $sample);
        $this->assertTrue($preflight['ready']);
        $this->assertCount(1, $preflight['duplicate_payout_rows']);
        $center = $this->secondCenter();
        $run = DB::table('migration_runs')->insertGetId(['center_id' => $center, 'source_database' => 'synthetic', 'archive_sha256' => str_repeat('a', 64), 'status' => 'running', 'started_at' => now()]);
        app(UnifiedImporter::class)->run($source, $sample, $run, $center);
        $this->assertDatabaseCount('families', 1);
        $this->assertDatabaseHas('distribution_slots', ['slot_time' => '05:30 PM', 'start_time' => '17:30']);
        $this->assertDatabaseHas('family_member_count_snapshots', ['beneficiaries_count' => null, 'members_count' => 1]);
        $this->assertDatabaseHas('person_statuses', ['is_active_member' => true]);
        $this->assertDatabaseCount('person_visit_needs', 1);
        $this->assertDatabaseHas('visit_devices', ['device' => 'electric_heater', 'state' => 'present']);
        $this->assertDatabaseHas('legacy_scoring_rules', ['factor' => 'workexp.Average', 'option_key' => '146', 'mark' => '1000000.0000']);
        $this->assertDatabaseHas('person_visit_records', ['has_disease' => true]);
        $this->assertDatabaseCount('payout_list_items', 1); // the repeated row of the same family on the same list is set aside (ق10)
        $this->assertSame('10.25', DB::table('payout_list_items')->sum('amount'));
        $this->assertSame('2026-12-02', DB::table('family_enrollments')->value('activated_on'));
        $this->assertTrue(Hash::check('synthetic-only-password', DB::table('accounts')->value('password')));
        $imported = Account::where('username', 'synthetic-admin')->firstOrFail();
        $this->assertTrue(app(AccountAccess::class)->check($imported, $center, 'accounts.manage'));
        $reconciler = app(Reconciler::class);
        $this->assertSame([], $reconciler->sourceChecks($sample, $center, $run)['differences']);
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
        // Neither case is covered by an approved decision, so both are still refused.
        $source->table('partner')->insert(['id' => 2, 'name' => 'Second synthetic partner']);
        $source->table('partner_donor')->insert(['id' => 2, 'partner_id' => 2, 'donor_id' => 1]);
        $source->table('family_partner')->insert([['id' => 2, 'family_id' => 1, 'partner_donor_id' => 2, 'IsActive' => 1], ['id' => 3, 'family_id' => null, 'partner_donor_id' => 1, 'IsActive' => 1]]);
        $sample = new SamplePlan($source, null);
        $this->assertSame([], $sample->excludedFamilies);
        $center = $this->secondCenter();
        $run = DB::table('migration_runs')->insertGetId(['center_id' => $center, 'source_database' => 'synthetic', 'archive_sha256' => str_repeat('a', 64), 'status' => 'running', 'started_at' => now()]);

        $result = app(UnifiedImporter::class)->dryRun($source, $sample, $run, $center);

        $refused = collect($result['refused']);
        $this->assertEqualsCanonicalizing(['2', '3'], $refused->flatMap(fn ($f) => $f['rows'])->all());
        $this->assertSame(1, $result['imported']['families']);
        $this->assertSame(1, $result['imported']['family_enrollments'], 'a row the database refused is not counted as imported');
        foreach (['families', 'accounts', 'payout_list_items', 'migration_exceptions'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
    }

    public function test_approved_decisions_archive_or_import_every_exception_without_refusals(): void
    {
        Storage::fake('local');
        $source = new SyntheticLegacySource;
        $source->seedSample();
        $source->table('signature_list')->insert([
            ['id' => 3, 'family_id' => 1, 'partner_distribution_id' => 999, 'NumberOfBeneficiaries' => 1, 'RecievedMoney' => 1],
            ['id' => 4, 'family_id' => null, 'partner_distribution_id' => 1, 'NumberOfBeneficiaries' => 1, 'RecievedMoney' => 1],
            ['id' => 5, 'family_id' => 777, 'partner_distribution_id' => 1, 'NumberOfBeneficiaries' => 1, 'RecievedMoney' => 0],
        ]);
        $source->table('family_partner')->insert([['id' => 2, 'family_id' => null, 'partner_donor_id' => 1, 'IsActive' => 0], ['id' => 3, 'family_id' => 1, 'partner_donor_id' => 1, 'IsActive' => 1]]);
        $source->table('family_visit')->where('id', 1)->update(['visitor1_id' => 5, 'visitor2_id' => 5]);
        $source->table('visitor')->insert(['id' => 5, 'name' => 'Synthetic visitor']);
        $source->table('person_visitdetails')->insert(['id' => 2, 'family_visit_id' => 1, 'person_id' => 1, 'needs/0' => 1, 'hasdisease' => 9]);
        $source->table('family_visitdetails')->insert([['id' => 2, 'family_visit_id' => 1], ['id' => 3, 'family_visit_id' => 888]]);
        $source->table('family_livingwith')->insert(['id' => 1, 'family_id1' => 1, 'family_id2' => 0, 'note' => 'synthetic cohabitation note']);
        $source->table('family_income')->insert(['id' => 1, 'family_id' => 777]);
        $source->table('tmarks')->insert(['Family_ID' => 777, 'Visit_ID' => 888]);
        $center = $this->secondCenter();
        $run = DB::table('migration_runs')->insertGetId(['center_id' => $center, 'source_database' => 'synthetic', 'archive_sha256' => str_repeat('a', 64), 'status' => 'running', 'started_at' => now()]);

        $this->assertSame([], app(UnifiedImporter::class)->dryRun($source, new SamplePlan($source, null), $run, $center)['refused']);
        app(UnifiedImporter::class)->run($source, new SamplePlan($source, null), $run, $center);

        // ق9/ق10: the repeated row (2) and the rows without a family (4, 5) are kept in migration_exceptions only.
        $this->assertEqualsCanonicalizing([1], DB::table('payout_list_items')->pluck('legacy_id')->all());
        $this->assertSame(0, DB::table('payout_list_items')->whereNull('family_id')->count());
        $this->assertEqualsCanonicalizing(['duplicate_payout', 'payout_without_family', 'payout_without_family'], DB::table('migration_exceptions')->where('source_table', 'signature_list')->whereIn('reason', ['duplicate_payout', 'payout_without_family'])->pluck('reason')->all());
        $this->assertDatabaseCount('family_enrollments', 1);
        $this->assertDatabaseCount('visit_visitors', 1);
        $this->assertDatabaseCount('person_visit_records', 1);
        $this->assertDatabaseCount('person_visit_needs', 1);
        $this->assertDatabaseCount('visit_households', 1);
        $this->assertDatabaseHas('visit_households', ['legacy_id' => 1]);
        $reasons = DB::table('migration_exceptions')->pluck('reason')->countBy()->all();
        foreach (['payout_list_missing' => 1, 'payout_without_family' => 2, 'duplicate_payout' => 1, 'enrollment_without_family' => 1, 'duplicate_active_enrollment' => 1, 'duplicate_visitor' => 1,
            'duplicate_person_record' => 1, 'duplicate_visit_details' => 1, 'orphan_row' => 3, 'cohabitation_invalid' => 1] as $reason => $count) {
            $this->assertSame($count, $reasons[$reason] ?? 0, $reason);
        }
        $this->assertSame(0, DB::table('migration_exceptions')->whereNull('resolution')->count());
        $this->assertStringContainsString('synthetic cohabitation note', DB::table('migration_exceptions')->where('reason', 'cohabitation_invalid')->value('value'));

        // T30: the full reconciliation accounts for every archived row, and notices an archive that no longer matches the source.
        $reconciler = app(Reconciler::class);
        $sample = new SamplePlan($source, null);
        $this->assertSame([], $reconciler->sourceChecks($sample, $center, $run)['differences']);
        $this->assertSame([], array_filter($reconciler->linkChecks(), fn ($c) => $c['target'] !== 0));
        DB::table('migration_exceptions')->where('reason', 'payout_list_missing')->delete();
        $this->assertContains('archive.signature_list.payout_list_missing', array_column($reconciler->sourceChecks($sample, $center, $run)['differences'], 'check'));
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

    public function test_report_oracle_refuses_a_source_that_is_not_a_throwaway_copy(): void
    {
        $this->artisan('f2f:report-oracle', ['--source-db' => 'hcsyria_f2f_ajudy'])->expectsOutputToContain('throwaway')->assertFailed();
        // A correctly named copy still needs a trial target, never the working database.
        $this->artisan('f2f:report-oracle', ['--source-db' => 'f2f_oracle_x'])->expectsOutputToContain('throwaway')->assertFailed();
    }

    public function test_production_checks_are_refused_before_opening_a_source(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        $this->artisan('f2f:transfer-check')->expectsOutputToContain('restricted')->assertFailed();
        $this->artisan('f2f:transfer')->expectsOutputToContain('restricted')->assertFailed();
    }

    public function test_approved_schema_loader_verifies_the_canonical_sha(): void
    {
        $this->assertSame('f2f-unified-v10', UnifiedSchema::load()['meta']['version']);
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
