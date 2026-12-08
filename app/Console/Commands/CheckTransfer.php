<?php

namespace App\Console\Commands;

use App\Services\Transfer\LegacySource;
use App\Services\Transfer\Preflight;
use App\Services\Transfer\SamplePlan;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Storage;
use Throwable;

class CheckTransfer extends Command
{
    protected $signature = 'f2f:transfer-check {center=ALP} {--source-db= : Restored legacy database} {--archive= : Local source archive} {--sample=500 : Number of families (1–500)}';

    protected $description = 'Read-only M3 preflight and deterministic sample plan; writes a private report, never imports data';

    public function handle(LegacySource $source, Preflight $preflight): int
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->error('Transfer checks are restricted to local/testing environments.');

            return self::FAILURE;
        }
        $limit = filter_var($this->option('sample'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 500]]);
        if (strtoupper($this->argument('center')) !== 'ALP' || $limit === false || ! $this->option('source-db') || ! is_file((string) $this->option('archive'))) {
            $this->error('Provide center ALP, --source-db, an existing --archive file, and --sample between 1 and 500.');

            return self::FAILURE;
        }
        try {
            $source->open($this->option('source-db'));
            $sample = new SamplePlan($source, $limit);
            $report = $preflight->inspect($source, $sample);
            $report['source_database'] = $this->option('source-db');
            $report['archive_sha256'] = hash_file('sha256', $this->option('archive'));
            $report['checked_at'] = now()->toIso8601String();
            $path = 'transfer/preflight-'.now()->format('Ymd-His').'-'.bin2hex(random_bytes(3)).'.json';
            if (! Storage::disk('local')->put($path, json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR))) {
                throw new \RuntimeException('Could not write the private preflight report.');
            }
            $this->info("Sample: {$report['sample']['families']} families, {$report['sample']['people']} people, {$report['sample']['visits']} visits.");
            $this->line('Blocking conflicts: '.count($report['blockers']).'; duplicate payout groups (preserve): '.count($report['duplicate_payout_rows']));
            $this->line('Private report: '.Storage::disk('local')->path($path));

            return $report['ready'] ? self::SUCCESS : self::FAILURE;
        } catch (Throwable $e) {
            // SQL exceptions may contain real values and credentials; keep them out of terminal/CI logs.
            $this->error($e instanceof QueryException ? 'Database check failed; verify source connectivity and schema.' : $e->getMessage());

            return self::FAILURE;
        } finally {
            $source->close();
        }
    }
}
