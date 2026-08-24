<?php

namespace Database\Seeders;

use App\Models\Donor;
use App\Models\Partner;
use App\Models\PartnerGroup;
use Illuminate\Database\Seeder;

/**
 * Seeds the funder (donor) and partners visible in the legacy family screen:
 * donor "F2F" and the partner churches/denominations, under one partner group.
 *
 * Idempotent (firstOrCreate), so it is safe to re-run.
 *
 * Run: php artisan db:seed --class=PartnerDonorSeeder
 */
class PartnerDonorSeeder extends Seeder
{
    public function run(): void
    {
        // Funder / الممول
        Donor::firstOrCreate(
            ['name' => 'F2F'],
            ['name_en' => 'F2F', 'is_active' => true],
        );

        // A group to hold the partner churches / الكنائس الشريكة
        $group = PartnerGroup::firstOrCreate(
            ['name' => 'الكنائس الشريكة'],
            ['name_en' => 'Partner Churches'],
        );

        // Partners / الشركاء (from the legacy dropdown). [Arabic name, English name|null]
        $partners = [
            ['الروم الأرثوذكس', 'Greek Orthodox'],
            ['السريان الأرثوذكس - مار أفرام', 'Syriac Orthodox - Mar Aphram'],
            ['المريميين', null],
            ['الأرمن الأرثوذكس', 'Armenian Orthodox'],
            ['AGBU', 'AGBU'],
            ['الموارنة', 'Maronite'],
            ['السريان الكاثوليك', 'Syriac Catholic'],
            ['الأرمن الكاثوليك', 'Armenian Catholic'],
        ];

        foreach ($partners as [$name, $nameEn]) {
            Partner::firstOrCreate(
                ['name' => $name],
                [
                    'name_en' => $nameEn,
                    'partner_group_id' => $group->id,
                    'is_active' => true,
                ],
            );
        }
    }
}
