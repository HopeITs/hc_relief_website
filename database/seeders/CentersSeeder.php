<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/** The one center of the approved schema (Aleppo) and the two programs of the desktop `donor` table. */
class CentersSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();
        DB::table('centers')->upsert([
            ['code' => 'ALP', 'name_ar' => 'حلب', 'name_en' => 'Aleppo', 'legacy_database' => 'hcsyria_f2f_ajudy', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
        ], ['code'], ['name_ar', 'name_en', 'legacy_database', 'updated_at']);
        DB::table('programs')->upsert([
            ['code' => 'F2F', 'name_ar' => 'عائلة لعائلة', 'name_en' => 'Family To Family', 'funder_name' => 'Caritas Poland', 'sort_order' => 1, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'MPC', 'name_ar' => 'المساعدات النقدية متعددة الأغراض', 'name_en' => 'Multi-Purpose Cash', 'funder_name' => 'MCC', 'sort_order' => 2, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
        ], ['code'], ['name_ar', 'name_en', 'funder_name', 'updated_at']);
    }
}
