<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ComplaintsSettleOld extends Command
{
    /** Desktop reporter spelled differently from the account (owner, 2026-12-18: Mayla is Maila). */
    private const ALIASES = ['Mayla' => 'Maila'];

    protected $signature = 'complaints:settle-old {--dry-run}';

    protected $description = 'Owner rule 2026-12-18: every imported desktop complaint is closed, assigned to the account named like its desktop reporter (run after every desktop data reload)';

    public function handle(): int
    {
        // The account user name a complaint's desktop reporter maps to.
        $whens = implode(' ', array_map(fn ($from, $to) => 'WHEN '.DB::getPdo()->quote($from).' THEN '.DB::getPdo()->quote($to), array_keys(self::ALIASES), self::ALIASES));
        $name = "CASE complaints.legacy_reported_by $whens ELSE complaints.legacy_reported_by END";
        $base = fn () => DB::table('complaints')->whereNull('complaints.deleted_at')->whereNotNull('complaints.legacy_id');
        $unassigned = fn () => $base()->whereNull('complaints.assigned_to')->whereNotNull('complaints.legacy_reported_by');
        $accounts = DB::table('accounts')->select('username');

        $toClose = $base()->where('complaints.status', '!=', 'closed')->count();
        $toAssign = $unassigned()->whereRaw("($name) IN (SELECT username FROM accounts)")->count();
        $nameless = $unassigned()->whereRaw("($name) NOT IN (SELECT username FROM accounts)")->selectRaw('legacy_reported_by as n, count(*) as c')->groupBy('legacy_reported_by')->pluck('c', 'n');
        $this->line("Imported complaints to close: $toClose; to assign to their reporter: $toAssign");
        foreach ($nameless as $reporter => $count) {
            $this->line("  no account named \"$reporter\": $count stay unassigned");
        }
        if ($this->option('dry-run')) {
            $this->info('Nothing changed.');

            return self::SUCCESS;
        }
        DB::transaction(function () use ($base, $unassigned, $name) {
            $unassigned()->join('accounts as a', fn ($j) => $j->whereRaw("a.username = ($name)"))->update(['complaints.assigned_to' => DB::raw('a.id')]);
            $base()->where('complaints.status', '!=', 'closed')->update([
                'status' => 'closed', 'resolved_by' => DB::raw('assigned_to'),
                'resolved_at' => DB::raw('COALESCE(resolved_at, CAST(received_on AS DATETIME), created_at, NOW())'), 'updated_at' => now(),
            ]);
            // A complaint closed by an earlier run and assigned only now gets its closer too.
            $base()->where('complaints.status', 'closed')->whereNull('complaints.resolved_by')->whereNotNull('complaints.assigned_to')->update(['resolved_by' => DB::raw('assigned_to')]);
        });
        $this->info("Closed: $toClose; assigned: $toAssign.");

        return self::SUCCESS;
    }
}
