<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * The visit questionnaire lists (T13), with the desktop ids in lookup_legacy_map so new answers share the slots of imported ones.
 * Only list names (no family data), copied from the M3 trial import. A list that already has rows is left alone.
 */
class VisitSurveyListsSeeder extends Seeder
{
    /** table => [desktop lookup table, [[desktop id or null, Arabic, English], ...]] */
    public const LISTS = [
        'aid_types' => ['aid', [[1, 'ادوية', 'Medications'], [2, 'أقساط مدارس', 'School fees'], [3, 'أقساط منزل', 'House Loan payments'], [4, 'بدل أمبير', 'Generator Fees'], [5, 'آجار', 'Rent Cost'], [6, 'حفاضات أطفال', 'Children Diapers'], [7, 'حفاضات كبار سن', 'Elders Diapers'], [8, 'حليب', 'Milk'], [9, 'دعم طلاب', 'Students Aid'], [10, 'دفع بدل لعسكري', 'Military Service fees'], [11, 'سلة غذائية', 'Food Basket'], [12, 'سلة منظفات', 'Hygiene Basket'], [13, 'عمليات جراحية', 'Medical Operations'], [14, 'بدل محروقات', 'Fuel Aid'], [15, 'مشاريع صغيرة', 'Micro Projects'], [16, 'أخرى', 'Other'], [17, 'ترميم', 'repairing'], [19, 'رواتب مسنين', 'Elders Salaries'], [20, 'طعام', 'Food'], [21, 'علب أدوية', 'medicine boxes'], [22, 'عدة / بضاعة', 'equipment'], [23, 'مواصلات', 'transportation'], [null, 'بدل طاقة شمسية', 'Solar allowance']]],
        'aid_sources' => ['aidsource', [[1, 'طائفة المستفيد', 'The beneficiary\'s Parish'], [2, 'المريميين', 'The Blue Marists'], [3, 'اللجنة المارونية', 'The Maronite Committee'], [4, 'اليسوعية', 'Jesuit Refugee Service'], [5, 'ACN', 'Aid for church in need'], [6, 'اللاتين', 'Latin Church'], [7, 'SALT', 'Serving And Learning Together'], [8, 'دوركاس', 'Dorcas'], [9, 'المستشفيات المفتوحة', 'Open Hospitals'], [10, 'كاريتاس سوريا', 'Caritas Syria'], [11, 'GOPA', 'GOPA DERD'], [12, 'الخدمة الاجتماعية', 'Social Service MJO'], [13, 'منح رئاسية', 'Presidential grants'], [14, 'الانجليين', 'Presbyterian'], [15, 'جينيشيان', 'Jinishian'], [16, 'كنيسة سيدة البشارة', 'AL Bishara Church - Latin'], [17, 'Hope Center', 'Hope Center'], [18, 'الأمانة السورية', 'Syria Trust'], [19, 'راهبات يسوع ومريم', 'Congregation of Jesus and Mary'], [21, 'طائفة السريان الأرثوذكس', 'Syriac Orthodox Church'], [22, 'أخرى', 'Other'], [23, 'SOS', 'SOS'], [24, 'الهلال الأحمر', 'The red crescent'], [25, 'جمعية الصليب لإعانة الأرمن', 'The Armenian Red Cross'], [26, 'نقطة حليب', null], [27, 'مار منصور', 'Saint Vincent De Paul'], [28, 'النقابات', 'Unions'], [29, 'مساعدة اولاد', 'Kids Help'], [30, 'مساعدة أصدقاء \\ أقارب', 'Relatives Help'], [31, 'مستوصف مار آسيا', 'St Asia Hospital'], [32, 'جمعية نور الاحسان', 'Noor al Ihsan'], [33, 'مشفى فريشو', null], [34, 'نبني و نستمر', 'Buliding and Cont'], [35, 'مؤسسة جورج سالم الخيرية', 'George Salem'], [36, 'كره كوزيان', 'Karakozian'], [37, 'جمعية التآلف', 'Taalof'], [38, 'مجلس أساقفة الكاثوليك', null], [39, 'MCC', null]]],
        'aid_periods' => ['aidperiod', [[1, 'شهرياً', 'Monthly'], [2, 'مرة كل شهرين', 'Every two months'], [3, 'كل ستة أشهر', 'Every six months'], [4, 'مرة سنوياً', 'once a year'], [5, 'لمرة واحدة فقط', 'Only for one time'], [6, 'يومياً', 'Daily'], [7, 'اسبوعياً', 'Weekly']]],
        'expense_types' => ['expenses', [[1, 'طعام', 'Food expenses'], [2, 'مواصلات', 'Transportation'], [3, 'مصاريف الهاتف والانترنت', 'Phone and internet expenses'], [4, 'حفاضات', 'Diapers'], [5, 'حليب أطفال', 'children formula'], [6, 'آجار', 'Rent'], [7, 'اشتراك أمبير', 'Generator'], [8, 'أقساط مدرسة', 'School fees'], [9, 'ادوية', 'Medications'], [10, 'أخرى', 'Other'], [11, 'دين', 'Debt'], [12, 'اقساط', 'Installment'], [14, 'عمليات جراحية', 'Medical Operations'], [15, 'مولدة', 'generator'], [16, 'بطارية', 'battery'], [17, 'طاقة', null], [18, 'بنزين', null], [19, 'فواتير ماء', null], [20, 'مصروف منظفات', null], [21, 'دخان', null], [22, 'حيوان أليف', null], [23, 'كهرباء', 'electricity'], [24, 'مقدم رعاية', null]]],
        'income_types' => ['income', [[2, 'راتب تقاعدي', 'Pension'], [3, 'مساعدة أولاد', 'Children support'], [4, 'ملك مؤجر', 'Rented property'], [5, 'مهنة', 'Sustainable job'], [6, 'عمل حر', 'Side-Business'], [7, 'مساعدة مالية من الكنيسة', 'Cash Aid from the church'], [8, 'راتب شهيد', 'Martyr\'s pension'], [9, 'راتب تقاعدي لشخص متوفي', 'Deceased wage'], [10, 'أخرى', 'Other'], [11, 'مدخرات', 'Savings'], [12, 'مساعدة أصدقاء / أقارب', 'Friends or relatives support']]],
        'asset_types' => ['asset', [[1, 'منزل', 'House'], [2, 'محل', 'Shop'], [3, 'مركبة', 'Vehicle'], [4, 'أرض', 'Land'], [5, 'أخرى', 'Other'], [6, 'معمل', 'Factory']]],
        'home_types' => ['hometype', [[1, 'ملك', 'Owned'], [2, 'آجار', 'Rented'], [3, 'إعارة', 'Borrowed/Host'], [4, 'رهن عقاري', 'mortagage'], [5, 'قرض', 'Loan'], [6, 'آجار قديم', 'Old Rent'], [7, 'وقف كنسي فروغ', 'Church Property'], [8, 'ورثة', 'Family-Shared property'], [9, 'أخرى', 'Other'], [10, 'دار عجزة', null], [11, 'وقف كنسي آجار', null]]],
        'bed_statuses' => ['beds', [[1, 'عدد أسرة كافي', null], [2, 'لا يوجد عدد أسرة كافي', null], [3, 'لا يوجد أسرة على الإطلاق', null]]],
        'living_room_statuses' => ['livingroom', [[1, 'يوجد غرفة معيشة', null], [2, 'لا يوجد غرفة معيشة - يجلسون على الأرض', null], [3, 'لا يوجد غرفة معيشة - يجلسون على كراسي بلاستيك', null]]],
    ];

    public function run(): void
    {
        $center = DB::table('centers')->where('code', 'ALP')->value('id') ?? DB::table('centers')->value('id');
        $now = now();
        foreach (self::LISTS as $table => [$source, $rows]) {
            if (DB::table($table)->exists()) {
                continue;
            }
            foreach ($rows as [$legacy, $ar, $en]) {
                $id = DB::table($table)->insertGetId(['name_ar' => $ar, 'name_en' => $en, 'sort_order' => $legacy ?? 999, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
                if ($legacy !== null) {
                    DB::table('lookup_legacy_map')->insertOrIgnore(['center_id' => $center, 'lookup_table' => $source, 'legacy_id' => $legacy,
                        'target_table' => $table, 'target_value' => (string) $id, 'created_at' => $now, 'updated_at' => $now]);
                }
            }
        }
    }
}
