<?php

namespace App\Console\Commands;

use App\Services\Payouts\OrphanRows;
use Illuminate\Console\Command;

class PayoutsApplyFixes extends Command
{
    protected $signature = 'payouts:apply-fixes {--dry-run : count what would be applied, change nothing}';

    protected $description = 'Re-apply the families the team entered for desktop payout rows that had none (run after every data reload)';

    public function handle(OrphanRows $rows): int
    {
        $r = $rows->reapply(null, (bool) $this->option('dry-run'));
        $this->info(($this->option('dry-run') ? 'Would apply: ' : 'Applied: ').$r['done'].'; could not apply: '.$r['failed']);

        return self::SUCCESS;
    }
}
