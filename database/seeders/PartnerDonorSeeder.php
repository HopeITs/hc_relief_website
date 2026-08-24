<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Seeds the funder (donor) and partners the family screen needs, with fixed ids
 * so the partner_donors pivot (PartnerDonorPivotSeeder) resolves cleanly:
 *   - donor id 1  = F2F
 *   - partners ids 1..12 (8 known churches + placeholders for 9..12)
 *
 * Uses insertOrIgnore, so existing rows are never overwritten — on a database
 * that already has the real partners/donors, this is a no-op; on a fresh one it
 * creates the ids the pivot references. Rename any placeholder in the Partners
 * screen. Safe to re-run.
 *
 * Run: php artisan db:seed --class=PartnerDonorSeeder
 */
class PartnerDonorSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();

        // Funder / الممول — id 1 (referenced by the pivot as donor_id = 1).
        DB::table('donors')->insertOrIgnore([
            'id' => 1,
            'name' => 'F2F',
            'name_en' => 'F2F',
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        // A group to hold the partner churches / الكنائس الشريكة.
        $groupId = DB::table('partner_groups')->where('name', 'الكنائس الشريكة')->value('id')
            ?? DB::table('partner_groups')->insertGetId([
                'name' => 'الكنائس الشريكة',
                'name_en' => 'Partner Churches',
            ]);

        // Partners / الشركاء with fixed ids 1..12. [id => [ar, en|null]]
        $partners = [
            1 => ['الروم الأرثوذكس', 'Greek Orthodox'],
            2 => ['السريان الأرثوذكس - مار أفرام', 'Syriac Orthodox - Mar Aphram'],
            3 => ['المريميين', null],
            4 => ['الأرمن الأرثوذكس', 'Armenian Orthodox'],
            5 => ['AGBU', 'AGBU'],
            6 => ['الموارنة', 'Maronite'],
            7 => ['السريان الكاثوليك', 'Syriac Catholic'],
            8 => ['الأرمن الكاثوليك', 'Armenian Catholic'],
            9 => ['شريك #9', null],
            10 => ['شريك #10', null],
            11 => ['شريك #11', null],
            12 => ['شريك #12', null],
        ];

        $rows = [];

        foreach ($partners as $id => [$name, $nameEn]) {
            $rows[] = [
                'id' => $id,
                'name' => $name,
                'name_en' => $nameEn,
                'partner_group_id' => $groupId,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        DB::table('partners')->insertOrIgnore($rows);
    }
}
