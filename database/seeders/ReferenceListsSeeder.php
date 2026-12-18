<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * A small set of list values for local work and tests. The real lists come from the desktop through the transfer
 * (with lookup_legacy_map); these are not a copy of them.
 */
class ReferenceListsSeeder extends Seeder
{
    public function run(): void
    {
        $center = DB::table('centers')->where('code', 'ALP')->value('id');
        $this->lookup('relations', [['رب الأسرة', 'Head of family'], ['زوج/زوجة', 'Spouse'], ['ابن/ابنة', 'Child'], ['أب/أم', 'Parent'], ['أخ/أخت', 'Sibling'], ['حفيد/حفيدة', 'Grandchild']]);
        $this->lookup('marital_statuses', [['أعزب/عزباء', 'Single'], ['متزوج/متزوجة', 'Married'], ['أرمل/أرملة', 'Widowed'], ['مطلق/مطلقة', 'Divorced']]);
        $this->lookup('denominations', [['روم أرثوذكس', 'Greek Orthodox'], ['روم كاثوليك', 'Melkite Catholic'], ['أرمن أرثوذكس', 'Armenian Orthodox'], ['سريان كاثوليك', 'Syriac Catholic'], ['لاتين', 'Latin'], ['موارنة', 'Maronite']]);
        $this->lookup('partner_groups', [['المجموعة الأولى', 'Group 1'], ['المجموعة الثانية', 'Group 2']]);
        $this->lookup('person_statuses', [['مقيم مع العائلة', 'Living with the family', true], ['مسافر', 'Travelling', false], ['متوفى', 'Deceased', false], ['مقيم مؤقتاً', 'Temporarily resident', true]], 'is_active_member');
        $this->lookup('visit_types', [['قصة', 'Story', 'story'], ['فيديو', 'Video', 'video'], ['متابعة وتقييم', 'M&E', 'me'], ['متابعة', 'Follow-up', 'follow_up'], ['مقال الميلاد', 'Christmas article', 'christmas_article'], ['مقال الفصح', 'Easter article', 'easter_article'], ['زيارة فريق', 'Team visit', 'team'], ['زيارة متبرع', 'Donor visit', 'donor']], 'code');
        $this->lookup('areas', [['العزيزية', 'Azizieh'], ['السليمانية', 'Sulaymaniyah'], ['الميدان', 'Midan'], ['الجميلية', 'Jamiliyah'], ['السريان', 'Syriac quarter']], null, $center);
        $this->lookup('visitors', [['زائر تجريبي 1', 'Test visitor 1'], ['زائر تجريبي 2', 'Test visitor 2'], ['زائر تجريبي 3', 'Test visitor 3']], null, $center);
    }

    /** @param list<array{0:string,1:string,2?:mixed}> $rows */
    private function lookup(string $table, array $rows, ?string $extra = null, ?int $center = null): void
    {
        if (DB::table($table)->exists()) {
            return;
        }
        $now = now();
        foreach ($rows as $i => $row) {
            DB::table($table)->insert(array_filter([
                'center_id' => $center, 'name_ar' => $row[0], 'name_en' => $row[1], 'sort_order' => $i + 1, 'is_active' => true,
                'created_at' => $now, 'updated_at' => $now,
            ], fn ($v) => $v !== null) + ($extra ? [$extra => $row[2]] : []));
        }
    }
}
