<?php

namespace App\Console\Commands;

use App\Services\Transfer\LegacySource;
use App\Services\Transfer\Preflight;
use App\Services\Transfer\Reconciler;
use App\Services\Transfer\SamplePlan;
use App\Services\Transfer\UnifiedImporter;
use App\Support\UnifiedSchema;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class TransferSample extends Command
{
    protected $signature = 'f2f:transfer {center=ALP} {--source-db=} {--archive=} {--sample=500} {--full : the whole source (T30)} {--reconcile-only}';

    protected $description = 'Import and reconcile legacy families (a sample of up to 500, or --full) into an empty local trial database';

    public function handle(LegacySource $source, Preflight $preflight, UnifiedImporter $importer, Reconciler $reconciler): int
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->error('Transfer is restricted to local/testing environments.');

            return self::FAILURE;
        }
        // attachment_categories is seeded by its migration (it has no desktop source).
        // Never allow the sample importer to modify the working application or a production database.
        $database = (string) DB::connection()->getDatabaseName();
        if (! preg_match('/^f2f_m3_trial_[a-zA-Z0-9_]+$/D', $database)) {
            $this->error('M3 requires a dedicated target named f2f_m3_trial_<name>. Set DB_DATABASE for this command only.');

            return self::FAILURE;
        }
        $run = null;
        try {
            $schema = UnifiedSchema::load();
            $code = strtoupper($this->argument('center'));
            if ($code !== 'ALP') {
                throw new RuntimeException('Only the approved ALP center can be transferred.');
            }
            if ($this->option('reconcile-only')) {
                return $this->reconcile($reconciler, $source);
            }
            $full = (bool) $this->option('full');
            $limit = $full ? null : filter_var($this->option('sample'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 500]]);
            $archive = (string) $this->option('archive');
            if ($limit === false || ! is_file($archive) || ! $this->option('source-db')) {
                throw new RuntimeException('Provide --source-db, an existing --archive file and --sample between 1 and 500.');
            }
            foreach ($schema['tables'] as $table => $_) {
                if (! in_array($table, ['centers', 'migration_runs', 'migration_exceptions', 'attachment_categories'], true) && DB::table($table)->exists()) {
                    throw new RuntimeException("Target contains {$table} data; use a new empty trial database.");
                }
            }
            if ($full) {
                ini_set('memory_limit', '4G');
            }
            $source->open($this->option('source-db'));
            $sample = new SamplePlan($source, $limit);
            $report = $preflight->inspect($source, $sample);
            // In a full run the preflight conflicts are the cases the T28 decisions settle; anything else stops the importer.
            if (! $full && ! $report['ready']) {
                throw new RuntimeException('Preflight found blocking conflicts. Run f2f:transfer-check to inspect the private report.');
            }
            if (! $full && $report['sample']['families'] !== $limit) {
                throw new RuntimeException('Source has fewer families than the requested sample.');
            }
            $center = DB::table('centers')->where('code', $code)->value('id');
            $center ??= DB::table('centers')->insertGetId(['code' => $code, 'name_ar' => 'حلب', 'name_en' => 'Aleppo', 'legacy_database' => $this->option('source-db'), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
            $run = DB::table('migration_runs')->insertGetId(['center_id' => $center, 'source_database' => $this->option('source-db'),
                'archive_sha256' => hash_file('sha256', $archive), 'status' => 'running', 'started_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
            $report['import'] = $importer->run($source, $sample, $run, $center, fn ($table) => $this->line("Imported {$table}"));
            $report['full'] = $full;
            $this->line('Reconciling');
            $report['source_reconciliation'] = $reconciler->sourceChecks($sample, $center, $run);
            $links = $reconciler->linkChecks();
            $report['link_checks'] = count($links);
            $report['source_reconciliation']['differences'] = array_merge($report['source_reconciliation']['differences'], array_values(array_filter($links, fn ($c) => $c['target'] !== 0)));
            $report['fingerprints'] = $reconciler->fingerprint();
            $report['unresolved_exceptions'] = DB::table('migration_exceptions')->where('migration_run_id', $run)->whereNull('resolution')->count();
            $report['gate_passed'] = $report['source_reconciliation']['differences'] === [] && $report['unresolved_exceptions'] === 0;
            $this->save($run, $report, $report['gate_passed'] ? 'succeeded' : 'failed');
            $this->info("Trial run {$run}: {$report['sample']['families']} families. Exceptions recorded: {$report['import']['exception_count']}.");
            $this->line('Source checks: '.count($report['source_reconciliation']['checks']).', link checks: '.$report['link_checks'].', unresolved exceptions: '.$report['unresolved_exceptions']);
            $this->line('Reconciliation differences: '.count($report['source_reconciliation']['differences']));

            return $report['gate_passed'] ? self::SUCCESS : self::FAILURE;
        } catch (Throwable $e) {
            // Do not leak PDO bindings (which may contain names, passwords or source values) to terminal/logs.
            if ($e instanceof QueryException) {
                preg_match('/(?:insert into|update) [`"]?([a-z_]+)[`"]?/i', $e->getSql(), $match);
                $table = isset($match[1]) && isset($schema['tables'][$match[1]]) ? $match[1] : 'unknown';
                $reason = 'Database failure in '.$table.' (driver code '.(int) ($e->errorInfo[1] ?? 0).'); no source values printed.';
            } else {
                $reason = $e->getMessage();
            }
            if ($run !== null) {
                $this->save($run, ['gate_passed' => false, 'error' => $reason], 'failed');
            }
            $this->error($reason);

            return self::FAILURE;
        } finally {
            $source->close();
        }
    }

    private function save(int $run, array $report, string $status): void
    {
        DB::table('migration_runs')->where('id', $run)->update(['status' => $status, 'report' => json_encode($report, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), 'finished_at' => now(), 'updated_at' => now()]);
        $database = DB::connection()->getDatabaseName();
        $path = "transfer/{$database}/run-{$run}.json";
        if (! Storage::disk('local')->put($path, json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR))) {
            throw new RuntimeException('Could not write private report. Database migration_runs.report retains it.');
        }
        $this->line('Private report: '.Storage::disk('local')->path($path));
    }

    private function reconcile(Reconciler $reconciler, LegacySource $source): int
    {
        $run = DB::table('migration_runs')->orderByDesc('id')->first();
        $report = $run ? json_decode($run->report ?? '{}', true, flags: JSON_THROW_ON_ERROR) : [];
        if (empty($report['fingerprints'])) {
            throw new RuntimeException('No completed sample import is available to reconcile.');
        }
        $differences = $reconciler->compare($report['fingerprints'], $report['import']['files'] ?? []);
        $source->open($run->source_database);
        $full = $report['full'] ?? false;
        $full && ini_set('memory_limit', '4G');
        $sample = new SamplePlan($source, $full ? null : $report['sample']['families']);
        if ($sample->summary()['family_ids_sha256'] !== $report['sample']['family_ids_sha256']) {
            $differences[] = ['reason' => 'source_sample_changed'];
        }
        $sourceChecks = $reconciler->sourceChecks($sample, $run->center_id, $run->id);
        $differences = array_merge($differences, $sourceChecks['differences'], array_values(array_filter($reconciler->linkChecks(), fn ($c) => $c['target'] !== 0)));
        $report['recheck'] = ['checked_at' => now()->toIso8601String(), 'differences' => $differences, 'source_reconciliation' => $sourceChecks];
        $passed = $differences === [] && ($report['gate_passed'] ?? false);
        $this->save($run->id, $report, $passed ? 'succeeded' : 'failed');
        $this->line('Recheck differences: '.count($differences));

        return $passed ? self::SUCCESS : self::FAILURE;
    }
}
