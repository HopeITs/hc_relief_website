<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $this->call([
            ParishSeeder::class,
            StreetSeeder::class,
            PartnerDonorSeeder::class,
            PartnerDonorPivotSeeder::class,
            legacyFamilySeeder::class,
        ]);
    }
}
