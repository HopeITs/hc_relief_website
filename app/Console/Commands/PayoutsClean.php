<?php

namespace App\Console\Commands;

use App\Services\Payouts\PayoutCleanup;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PayoutsClean extends Command
{
    protected $signature = 'payouts:clean {--duplicates : archive the repeated rows of one family on one list (the fuller row stays)} {--no-family : archive payout rows that have no family} {--dry-run}';

    protected $description = 'Archive (soft-delete) repeated payout rows and payout rows without a family; shows what it would do with --dry-run';

    public function handle(PayoutCleanup $cleanup): int
    {
        $plan = $cleanup->plan();
        $drop = array_sum(array_map(fn ($g) => count($g['drop']), $plan['keep']));
        $amount = (float) DB::table('payout_list_items')->whereIn('id', $plan['no_family'] ?: [0])->sum('amount');
        $received = DB::table('payout_list_items')->whereIn('id', $plan['no_family'] ?: [0])->where('is_received', true)->count();
        $this->line('Repeated rows (one family twice on one list): '.$drop.' in '.count($plan['keep']).' group(s)');
        $this->line('Rows without a family: '.count($plan['no_family']).' (received: '.$received.', amount: '.number_format($amount, 2).')');
        if ($this->option('dry-run') || (! $this->option('duplicates') && ! $this->option('no-family'))) {
            $this->info('Nothing changed. Choose --duplicates and/or --no-family to archive.');

            return self::SUCCESS;
        }
        $done = $cleanup->apply((bool) $this->option('duplicates'), (bool) $this->option('no-family'));
        $this->info('Archived: '.$done['duplicates'].' repeated, '.$done['no_family'].' without family.');

        return self::SUCCESS;
    }
}
