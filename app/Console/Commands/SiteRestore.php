<?php

namespace App\Console\Commands;

use App\Models\Account;
use App\Services\SiteSave\SiteRestorer;
use Illuminate\Console\Command;

/** After the desktop data was loaded again and the other steps of the sync day: bring back what `site:save` kept, then check it. */
class SiteRestore extends Command
{
    protected $signature = 'site:restore {folder : the folder site:save wrote} {--by= : username the restore is recorded under} {--dry-run : do everything, then take it back} {--skip-problems : save the rest when some rows cannot be placed}';

    protected $description = 'Bring back the forms, answers, distributions, receipts, budgets and files saved before a data reload';

    public function handle(SiteRestorer $restorer): int
    {
        $folder = rtrim((string) $this->argument('folder'), '/\\');
        $actor = Account::query()->where('username', (string) $this->option('by'))->first();
        if ($actor === null) {
            $this->error('Give an existing username with --by=');

            return self::FAILURE;
        }
        $dry = (bool) $this->option('dry-run');
        try {
            $saved = $restorer->restore($folder, $actor, $dry, (bool) $this->option('skip-problems'));
        } catch (\RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $this->table(['table', 'added', 'replaced', 'already here', 'restored before', 'of them changed since', 'left out'],
            collect($restorer->counts)->filter(fn ($c) => array_sum($c) > 0)->map(fn ($c, $table) => [$table, ...array_values($c)])->values()->all());
        if ($restorer->replaced !== []) {
            $file = fopen($folder.'/replaced.csv', 'wb');
            foreach ([['table', 'row', 'column', 'was', 'became'], ...$restorer->replaced] as $line) {
                fputcsv($file, $line, ',', '"', '');
            }
            fclose($file);
            $this->line(count($restorer->replaced).' values '.($saved ? 'were' : 'would be').' replaced by what the site had: see replaced.csv in that folder.');
        }
        foreach ($restorer->notes as $line => $n) {
            $this->line("Note: $line ($n)");
        }
        foreach ($restorer->problems as $line => $n) {
            $this->warn("Problem: $line ($n)");
        }
        $problems = $restorer->problems !== [];
        if (! $saved) {
            $this->line('Nothing was saved'.($problems && ! $dry ? ': solve the problems, or accept to leave those rows out with --skip-problems.' : '.'));

            return $problems ? self::FAILURE : self::SUCCESS;
        }

        // Going through the whole save again must find every row in its place.
        $since = array_map(fn ($c) => $c['differs'], $restorer->counts);
        $restorer->restore($folder, $actor, true, true);
        // Rows restored earlier and changed by the team since are not a fault of this run.
        $wrong = array_filter($restorer->counts, fn ($c, $table) => $c['added'] + $c['changed'] > 0 || $c['differs'] !== $since[$table], ARRAY_FILTER_USE_BOTH);
        if ($wrong !== []) {
            $this->error('Saved, but the check found differences in: '.implode(', ', array_keys($wrong)));

            return self::FAILURE;
        }
        $this->info($problems ? 'Saved and checked, except the rows named above.' : 'Saved and checked: everything in the save is in its place.');

        return self::SUCCESS;
    }
}
