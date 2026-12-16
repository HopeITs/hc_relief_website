<?php

namespace App\Console\Commands;

use App\Services\Accounts\AccountPlan;
use Illuminate\Console\Command;

class AccountsPlan extends Command
{
    protected $signature = 'accounts:plan {action : export or apply} {file : CSV path} {--dry-run : check and show the changes without saving}';

    protected $description = 'Export the accounts with their roles and partner links to a CSV, or apply an edited CSV (roles, active flag, partner links) by user name';

    public function handle(AccountPlan $plan): int
    {
        $file = (string) $this->argument('file');
        if ($this->argument('action') === 'export') {
            $out = fopen($file, 'wb');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, AccountPlan::HEADER);
            foreach ($plan->export() as $row) {
                fputcsv($out, array_map(fn ($k) => $row[$k], AccountPlan::HEADER));
            }
            fclose($out);
            $this->info("Written {$file}");

            return self::SUCCESS;
        }
        if ($this->argument('action') !== 'apply' || ! is_file($file)) {
            $this->error('Use "export <file>" or "apply <existing file>".');

            return self::FAILURE;
        }
        $handle = fopen($file, 'rb');
        $header = fgetcsv($handle);
        $header = array_map(fn ($h) => trim(ltrim((string) $h, "\xEF\xBB\xBF")), $header ?: []);
        if (array_diff(AccountPlan::HEADER, $header) !== []) {
            $this->error('The header must have: '.implode(', ', AccountPlan::HEADER));

            return self::FAILURE;
        }
        $rows = [];
        while (($cells = fgetcsv($handle)) !== false) {
            if ($cells === [null]) {
                continue;
            }
            $rows[] = array_combine($header, array_pad($cells, count($header), ''));
        }
        fclose($handle);
        $result = $plan->apply($rows, (bool) $this->option('dry-run'));
        foreach ($result['errors'] as $error) {
            $this->error($error);
        }
        if ($result['errors'] !== []) {
            $this->error('Nothing was changed.');

            return self::FAILURE;
        }
        foreach ($result['changes'] as $change) {
            $this->line($change);
        }
        $this->info(($this->option('dry-run') ? 'Dry run, nothing saved. ' : '').count($result['changes']).' change(s).');

        return self::SUCCESS;
    }
}
