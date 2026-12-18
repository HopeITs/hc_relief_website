<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class VisitsSettleOld extends Command
{
    protected $signature = 'visits:settle-old {--before= : only visits scheduled before this date (default: today)} {--dry-run}';

    protected $description = 'Owner rule 2026-12-18: an imported visit still "scheduled" whose date has passed and that was never marked cancelled counts as done (run after every desktop data reload)';

    public function handle(): int
    {
        $before = (string) ($this->option('before') ?: now()->toDateString());
        $rows = DB::table('visits')->whereNull('deleted_at')->whereNotNull('legacy_id')->where('state', 'scheduled')->whereNotNull('scheduled_on')->where('scheduled_on', '<', $before);
        $count = (clone $rows)->count();
        $this->line('Imported visits still scheduled with a past date: '.$count);
        if ($this->option('dry-run')) {
            $this->info('Nothing changed.');

            return self::SUCCESS;
        }
        // The visit date is the one the desktop recorded, or the scheduled day when there is none.
        $done = $rows->update(['state' => 'done', 'visited_on' => DB::raw('COALESCE(visited_on, scheduled_on)'), 'updated_at' => now()]);
        $this->info('Marked done: '.$done);

        return self::SUCCESS;
    }
}
