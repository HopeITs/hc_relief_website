<?php

namespace Database\Seeders;

use App\Models\PartnerDonor;
use Illuminate\Database\Seeder;

/**
 * Seeds the partner_donors pivot — which partner (الشريك) belongs to which
 * funder (الممول). The family form uses these links so the partner dropdown
 * only shows partners tied to the selected funder.
 *
 * Requires the referenced partners and donors to exist.
 * Idempotent: upserts by id.
 *
 * Run: php artisan db:seed --class=PartnerDonorPivotSeeder
 */
class PartnerDonorPivotSeeder extends Seeder
{
    public function run(): void
    {
        // [id, partner_id, donor_id]
        $links = [
            [1, 1, 1],
            [2, 2, 1],
            [3, 3, 1],
            [4, 4, 1],
            [5, 5, 1],
            [6, 6, 1],
            [7, 8, 1],
            [8, 9, 1],
            [9, 10, 1],
            [10, 11, 1],
            [11, 12, 1],
            [12, 1, 2],
            [13, 2, 2],
            [14, 3, 2],
            [15, 4, 2],
            [16, 6, 2],
            [17, 8, 2],
            [18, 9, 2],
            [19, 10, 2],
            [20, 11, 2],
            [21, 12, 2],
            [22, 13, 2],
            [23, 14, 2],
            [24, 7, 1],
        ];

        $rows = array_map(
            static fn (array $link): array => [
                'id' => $link[0],
                'partner_id' => $link[1],
                'donor_id' => $link[2],
            ],
            $links,
        );

        PartnerDonor::upsert($rows, uniqueBy: ['id'], update: ['partner_id', 'donor_id']);
    }
}
