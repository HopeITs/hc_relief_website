<?php

namespace Database\Seeders;

use App\Services\Eligibility\DefaultCriteria;
use Illuminate\Database\Seeder;

/** The four 2026 criteria from the plan (owner file). The values live in DefaultCriteria, shared with the migration that installs them on a live database. */
class EligibilityCriteriaSeeder extends Seeder
{
    public function run(): void
    {
        DefaultCriteria::install();
    }
}
