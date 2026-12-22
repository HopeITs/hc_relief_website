<?php

namespace App\Console\Commands;

use App\Services\Eligibility\CriteriaYearCopy;
use Illuminate\Console\Command;

class CriteriaCopyYear extends Command
{
    protected $signature = 'criteria:copy-year {from : year to copy, for example 2026} {to : new year, for example 2027}';

    protected $description = 'Copy the eligibility criteria of one year to another year that has none yet';

    public function handle(): int
    {
        $this->info('Criteria copied: '.CriteriaYearCopy::run((int) $this->argument('from'), (int) $this->argument('to')));

        return self::SUCCESS;
    }
}
