<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class PartnerDonorSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();

        DB::table('donors')->upsert(
            [
                [
                    'id' => 1,
                    'name' => 'F2F',
                    'name_en' => 'F2F',
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'id' => 2,
                    'name' => 'Donor #2',
                    'name_en' => null,
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            ],
            uniqueBy: ['id'],
            update: ['name', 'name_en', 'is_active', 'updated_at'],
        );

        DB::table('partner_groups')->upsert(
            [
                ['id' => 1, 'name' => 'A', 'name_en' => ''],
                ['id' => 2, 'name' => 'B', 'name_en' => ''],
                ['id' => 3, 'name' => 'C', 'name_en' => ''],
                ['id' => 4, 'name' => 'D', 'name_en' => ''],
                ['id' => 5, 'name' => 'E', 'name_en' => ''],
                ['id' => 6, 'name' => 'F', 'name_en' => ''],
                ['id' => 7, 'name' => 'G', 'name_en' => ''],
                ['id' => 8, 'name' => 'H', 'name_en' => ''],
                ['id' => 9, 'name' => 'J', 'name_en' => ''],
                ['id' => 10, 'name' => 'K', 'name_en' => ''],
                ['id' => 11, 'name' => 'L', 'name_en' => ''],
                ['id' => 12, 'name' => 'M', 'name_en' => null],
                ['id' => 13, 'name' => 'N', 'name_en' => null],
            ],
            uniqueBy: ['id'],
            update: ['name', 'name_en'],
        );

        $groupId = 1;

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

        $partners[13] = ['Partner #13', null];
        $partners[14] = ['Partner #14', null];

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

        DB::table('partners')->upsert(
            $rows,
            uniqueBy: ['id'],
            update: ['name', 'name_en', 'partner_group_id', 'is_active', 'updated_at'],
        );
    }
}
