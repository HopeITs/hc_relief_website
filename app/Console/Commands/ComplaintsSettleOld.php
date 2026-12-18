<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ComplaintsSettleOld extends Command
{
    protected $signature = 'complaints:settle-old {--dry-run}';

    protected $description = 'Owner rule 2026-12-18: every imported desktop complaint is closed, assigned to the account named like its desktop reporter (run after every desktop data reload)';

    public function handle(): int
    {
        $base = fn () => DB::table('complaints')->whereNull('complaints.deleted_at')->whereNotNull('complaints.legacy_id');
        $toClose = $base()->where('complaints.status', '!=', 'closed')->count();
        $toAssign = $base()->whereNull('complaints.assigned_to')->whereNotNull('complaints.legacy_reported_by')->whereIn('complaints.legacy_reported_by', DB::table('accounts')->select('username'))->count();
        $nameless = $base()->whereNull('complaints.assigned_to')->whereNotNull('complaints.legacy_reported_by')->whereNotIn('complaints.legacy_reported_by', DB::table('accounts')->select('username'))
            ->selectRaw('legacy_reported_by as n, count(*) as c')->groupBy('legacy_reported_by')->pluck('c', 'n');
        $this->line("Imported complaints to close: $toClose; to assign to their reporter: $toAssign");
        foreach ($nameless as $name => $count) {
            $this->line("  no account named \"$name\": $count stay unassigned");
        }
        if ($this->option('dry-run')) {
            $this->info('Nothing changed.');

            return self::SUCCESS;
        }
        DB::transaction(function () use ($base) {
            // The desktop reporter is the account with the same user name; names with no account stay unassigned.
            $base()->whereNull('complaints.assigned_to')->whereNotNull('complaints.legacy_reported_by')
                ->join('accounts as a', 'a.username', '=', 'complaints.legacy_reported_by')
                ->update(['complaints.assigned_to' => DB::raw('a.id')]);
            $base()->where('complaints.status', '!=', 'closed')->update([
                'status' => 'closed', 'resolved_by' => DB::raw('assigned_to'),
                'resolved_at' => DB::raw('COALESCE(resolved_at, CAST(received_on AS DATETIME), created_at, NOW())'), 'updated_at' => now(),
            ]);
        });
        $this->info("Closed: $toClose; assigned: $toAssign.");

        return self::SUCCESS;
    }
}
