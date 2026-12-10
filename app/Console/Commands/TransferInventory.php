<?php

namespace App\Console\Commands;

use App\Services\Transfer\LegacySource;
use App\Services\Transfer\Preflight;
use App\Services\Transfer\SamplePlan;
use App\Services\Transfer\UnifiedImporter;
use App\Support\UnifiedSchema;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * T28: inventory of everything in the full legacy database that the importer would refuse or convert. It runs the real import
 * over the whole source and rolls it back, so nothing is kept. The report with legacy row ids stays in private storage; the
 * terminal shows counts only.
 */
class TransferInventory extends Command
{
    protected $signature = 'f2f:transfer-inventory {center=ALP} {--source-db=} {--archive=} {--keep : import for real, as the target of the T29 report oracle}';

    protected $description = 'T28: dry run of the full transfer; lists every refused or converted record and keeps nothing';

    public function handle(LegacySource $source, Preflight $preflight, UnifiedImporter $importer): int
    {
        $database = (string) DB::connection()->getDatabaseName();
        if (! app()->environment(['local', 'testing']) || ! preg_match('/^f2f_m3_trial_[a-zA-Z0-9_]+$/D', $database)) {
            $this->error('The inventory runs only locally, against an empty target named f2f_m3_trial_<name>.');

            return self::FAILURE;
        }
        $archive = (string) $this->option('archive');
        if (strtoupper($this->argument('center')) !== 'ALP' || ! $this->option('source-db') || ! is_file($archive)) {
            $this->error('Provide center ALP, --source-db and an existing --archive file.');

            return self::FAILURE;
        }
        try {
            foreach (UnifiedSchema::load()['tables'] as $table => $_) {
                if (! in_array($table, ['centers', 'migration_runs', 'migration_exceptions', 'attachment_categories'], true) && DB::table($table)->exists()) {
                    throw new RuntimeException("Target contains {$table} data; use a new empty trial database.");
                }
            }
            ini_set('memory_limit', '4G');
            $source->open($this->option('source-db'));
            $sample = new SamplePlan($source, null);
            $checks = $preflight->inspect($source, $sample);
            $keep = (bool) $this->option('keep');
            $keep || DB::beginTransaction();
            try {
                $center = DB::table('centers')->where('code', 'ALP')->value('id')
                    ?? DB::table('centers')->insertGetId(['code' => 'ALP', 'name_ar' => 'حلب', 'name_en' => 'Aleppo', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
                $run = DB::table('migration_runs')->insertGetId(['center_id' => $center, 'source_database' => $this->option('source-db'),
                    'archive_sha256' => hash_file('sha256', $archive), 'status' => 'running', 'started_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
                $progress = fn ($table) => $this->line("Checked {$table}");
                if ($keep) {
                    $imported = $importer->run($source, $sample, $run, $center, $progress);
                    DB::table('migration_runs')->where('id', $run)->update(['status' => 'succeeded', 'finished_at' => now()]);
                    $this->info('Imported and kept. Exceptions recorded: '.$imported['exception_count'].'. Not reconciled (T30).');

                    return self::SUCCESS;
                }
                $result = $importer->dryRun($source, $sample, $run, $center, $progress);
            } finally {
                $keep || DB::rollBack();
            }
            $report = ['checked_at' => now()->toIso8601String(), 'source_database' => $this->option('source-db'), 'archive_sha256' => hash_file('sha256', $archive),
                'counts' => $checks['counts'], 'preflight_blockers' => $checks['blockers'], 'duplicate_payout_groups' => count($checks['duplicate_payout_rows'])] + $result;
            $path = 'transfer/inventory-'.now()->format('Ymd-His').'.json';
            if (! Storage::disk('local')->put($path, json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR))) {
                throw new RuntimeException('Could not write the private inventory report.');
            }
            foreach ($result['refused'] as $class => $failure) {
                $this->line('REFUSED '.count($failure['rows']).'  '.$class);
            }
            foreach ($result['converted'] as $class => $count) {
                $this->line('converted '.$count.'  '.$class);
            }
            $this->info('Private report: '.Storage::disk('local')->path($path));

            return self::SUCCESS;
        } catch (Throwable $e) {
            // SQL exceptions may contain real values; keep them out of the terminal.
            $this->error($e instanceof QueryException ? 'Inventory failed on a database error (driver code '.(int) ($e->errorInfo[1] ?? 0).').' : $e->getMessage());

            return self::FAILURE;
        } finally {
            $source->close();
        }
    }
}
