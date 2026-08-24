<?php

namespace Database\Seeders;

use App\Models\Parish;
use Illuminate\Database\Seeder;

/**
 * Seeds the parishes (الطوائف) from the legacy parish table.
 * Idempotent: upserts by id so it overwrites any placeholder rows and is safe to re-run.
 *
 * Run: php artisan db:seed --class=ParishSeeder
 */
class ParishSeeder extends Seeder
{
    public function run(): void
    {
        $parishes = [
            ['id' => 1, 'name' => 'الأرمن الكاثوليك', 'name_en' => 'Armenian Catholic'],
            ['id' => 2, 'name' => 'الأرمن الأرثوذوكس', 'name_en' => 'Armenian Orthodox'],
            ['id' => 3, 'name' => 'الروم الكاثوليك', 'name_en' => 'Greek Catholic'],
            ['id' => 4, 'name' => 'الروم الأرثوذوكس', 'name_en' => 'Greek Orthodox'],
            ['id' => 5, 'name' => 'السريان الكاثوليك', 'name_en' => 'Syriac Catholic'],
            ['id' => 6, 'name' => 'السريان الأرثوذوكس', 'name_en' => 'Syriac Orthodox'],
            ['id' => 7, 'name' => 'اللاتين', 'name_en' => 'Latin'],
            ['id' => 8, 'name' => 'الكلدان', 'name_en' => 'Chaldean'],
            ['id' => 9, 'name' => 'الموارنة', 'name_en' => 'Maronite'],
            ['id' => 10, 'name' => 'الإنجيلية', 'name_en' => 'Evangelic'],
            ['id' => 11, 'name' => 'مسلم', 'name_en' => 'Muslim'],
        ];

        Parish::upsert($parishes, uniqueBy: ['id'], update: ['name', 'name_en']);
    }
}
