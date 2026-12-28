<?php

namespace App\Console\Commands;

use App\Services\SiteSave\SiteSaver;
use Illuminate\Console\Command;

/** Before the desktop data is loaded again: keep what the team entered on the site. `site:restore` brings it back. */
class SiteSave extends Command
{
    protected $signature = 'site:save {folder : a new folder in private storage; it will hold beneficiary data}';

    protected $description = 'Save the forms, answers, distributions, receipts, budgets and files entered on the site, before a data reload';

    public function handle(SiteSaver $saver): int
    {
        $folder = rtrim((string) $this->argument('folder'), '/\\');
        $public = realpath(public_path());
        $parent = realpath(dirname($folder));
        if ($parent === false || ($public !== false && str_starts_with($parent.DIRECTORY_SEPARATOR, $public.DIRECTORY_SEPARATOR))) {
            $this->error('Give a folder inside an existing private folder, never under public.');

            return self::FAILURE;
        }
        try {
            $counts = $saver->save($folder);
        } catch (\RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $this->table(['table', 'entered here', 'changed here'], collect($counts)->filter(fn ($c) => array_sum($c) > 0)->map(fn ($c, $table) => [$table, $c['new'], $c['edited']])->values()->all());
        foreach ($saver->warnings as $line) {
            $this->warn($line);
        }
        $this->info('Saved. Keep the folder private and delete it once the restore is checked.');

        return self::SUCCESS;
    }
}
