<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Local and test data only: synthetic, never real families. Real data comes in through the transfer tool (M3/M5).
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            CentersSeeder::class,
            ReferenceListsSeeder::class,
            VisitSurveyListsSeeder::class,
            EligibilityCriteriaSeeder::class,
            RoleAccountsSeeder::class,
            SyntheticDataSeeder::class,
        ]);
    }
}
