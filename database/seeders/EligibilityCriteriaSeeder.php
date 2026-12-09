<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * The four 2026 criteria from the plan (owner file), as starting values for the editor: the values are editable, the owner confirms them.
 * Only runs when the year has no criteria yet, so edits made on the site are never overwritten.
 */
class EligibilityCriteriaSeeder extends Seeder
{
    public function run(): void
    {
        if (DB::table('eligibility_criteria')->where('year', 2026)->exists()) {
            return;
        }
        $marital = DB::table('marital_statuses')->where(fn ($q) => $q->where('name_ar', 'like', 'أعزب%')->orWhere('name_ar', 'like', 'أرمل%'))->pluck('id')->map(fn ($i) => (string) $i)->all();
        $exclusions = [
            ['owned_properties', 'gte', 2, 'لا ملكية ثانية'],
            ['has_small_project', 'is_true', null, 'لا مشروع صغير'],
            ['has_solar_not_charity', 'is_true', null, 'لا طاقة شمسية إلا من جهة كنسية أو جمعية خيرية'],
        ];
        $criteria = [
            ['رب أسرة مسنّ (75 سنة فما فوق)', 'Elderly head of family (75 or older)', [['head_age', 'gte', 75, null]], $exclusions],
            ['امرأة معيلة وحيدة', 'Single woman head of family', array_values(array_filter([['head_sex', 'eq', 'female', null], $marital === [] ? null : ['head_marital', 'in', $marital, 'عزباء أو أرملة']])), $exclusions],
            ['مسنّ وحيد (68–74 سنة)', 'Elderly person living alone (68–74)', [['members_count', 'eq', 1, null], ['head_age', 'between', [68, 74], null]], $exclusions],
            ['مرض خبيث أو إعاقة أو فشل كلوي', 'Malignant illness, disability or kidney failure', [['has_severe_illness', 'is_true', null, null]], [['has_small_project', 'is_true', null, 'لا مشروع صغير']]],
        ];
        $now = now();
        foreach ($criteria as $i => [$ar, $en, $conditions, $excluded]) {
            $id = DB::table('eligibility_criteria')->insertGetId(['year' => 2026, 'name_ar' => $ar, 'name_en' => $en, 'sort_order' => $i + 1, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
            foreach ([[$conditions, false], [$excluded, true]] as [$list, $exclusion]) {
                foreach ($list as [$field, $operator, $value, $note]) {
                    DB::table('eligibility_conditions')->insert(['criterion_id' => $id, 'field' => $field, 'operator' => $operator, 'value' => $value === null ? null : json_encode($value),
                        'is_exclusion' => $exclusion, 'note' => $note, 'created_at' => $now, 'updated_at' => $now]);
                }
            }
        }
    }
}
