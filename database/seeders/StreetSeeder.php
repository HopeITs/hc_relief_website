<?php

namespace Database\Seeders;

use App\Models\Street;
use Illuminate\Database\Seeder;

/**
 * Seeds the streets/regions (المناطق) from the legacy street table.
 * Idempotent: upserts by id so it overwrites any placeholder rows and is safe to re-run.
 *
 * Run: php artisan db:seed --class=StreetSeeder
 */
class StreetSeeder extends Seeder
{
    public function run(): void
    {
        $streets = [
            ['id' => 1, 'name' => 'سليمانية', 'name_en' => null],
            ['id' => 2, 'name' => 'عزيزية', 'name_en' => null],
            ['id' => 3, 'name' => 'شيخ نجار', 'name_en' => null],
            ['id' => 4, 'name' => 'ميدان', 'name_en' => null],
            ['id' => 5, 'name' => 'شيخ طه', 'name_en' => null],
            ['id' => 6, 'name' => 'فيلات', 'name_en' => null],
            ['id' => 7, 'name' => 'تلفون هوائي', 'name_en' => null],
            ['id' => 8, 'name' => 'سريان قديمة', 'name_en' => null],
            ['id' => 9, 'name' => 'سريان جديدة', 'name_en' => null],
            ['id' => 10, 'name' => 'جلاء', 'name_en' => null],
            ['id' => 11, 'name' => 'عرقوب', 'name_en' => null],
            ['id' => 12, 'name' => 'بستان باشا', 'name_en' => null],
            ['id' => 13, 'name' => 'جابرية', 'name_en' => null],
            ['id' => 14, 'name' => 'محطة بغداد', 'name_en' => null],
            ['id' => 15, 'name' => 'دير حافر', 'name_en' => null],
            ['id' => 16, 'name' => 'محافظة', 'name_en' => null],
            ['id' => 17, 'name' => 'نيّال', 'name_en' => null],
            ['id' => 18, 'name' => 'تلل', 'name_en' => null],
            ['id' => 19, 'name' => 'جديدة', 'name_en' => null],
            ['id' => 20, 'name' => 'جميلية', 'name_en' => null],
            ['id' => 21, 'name' => 'حيدرية', 'name_en' => null],
            ['id' => 22, 'name' => 'سليمان الحلبي', 'name_en' => null],
            ['id' => 23, 'name' => 'صلاح الدين', 'name_en' => null],
            ['id' => 24, 'name' => 'مشارقة', 'name_en' => null],
            ['id' => 25, 'name' => 'موكامبو', 'name_en' => null],
            ['id' => 26, 'name' => 'متنقل', 'name_en' => null],
            ['id' => 27, 'name' => 'شعّار', 'name_en' => null],
            ['id' => 28, 'name' => 'شيخ خضر', 'name_en' => null],
            ['id' => 29, 'name' => 'شيخ مقصود', 'name_en' => null],
            ['id' => 30, 'name' => 'بني زيد', 'name_en' => null],
            ['id' => 31, 'name' => 'راموسة', 'name_en' => null],
            ['id' => 32, 'name' => 'ميسلون', 'name_en' => null],
            ['id' => 33, 'name' => 'عوجة الجب', 'name_en' => null],
            ['id' => 34, 'name' => 'قاطرجي', 'name_en' => null],
            ['id' => 35, 'name' => 'الانصاري', 'name_en' => null],
            ['id' => 36, 'name' => 'المشهد', 'name_en' => null],
            ['id' => 37, 'name' => 'نبل', 'name_en' => null],
            ['id' => 38, 'name' => 'بستان القصر', 'name_en' => null],
            ['id' => 39, 'name' => 'الحمدانية', 'name_en' => null],
            ['id' => 40, 'name' => 'حلب الجديدة', 'name_en' => null],
            ['id' => 41, 'name' => 'الهلك', 'name_en' => null],
            ['id' => 42, 'name' => 'شيخ فارس', 'name_en' => null],
            ['id' => 43, 'name' => 'بلليرمون', 'name_en' => null],
            ['id' => 44, 'name' => 'شارع النيل', 'name_en' => null],
            ['id' => 45, 'name' => 'سيد علي', 'name_en' => null],
            ['id' => 46, 'name' => 'طريق الباب', 'name_en' => null],
            ['id' => 47, 'name' => 'السبيل', 'name_en' => null],
            ['id' => 48, 'name' => 'الزبدية', 'name_en' => null],
            ['id' => 49, 'name' => 'الاشرفية', 'name_en' => null],
            ['id' => 50, 'name' => 'سيف الدولة', 'name_en' => null],
            ['id' => 51, 'name' => 'مارتيني', 'name_en' => null],
            ['id' => 52, 'name' => 'شارع فيصل', 'name_en' => null],
            ['id' => 53, 'name' => 'بستان كل اب', 'name_en' => null],
            ['id' => 54, 'name' => 'الجديدة', 'name_en' => null],
            ['id' => 55, 'name' => 'اليعقوبية', 'name_en' => null],
            ['id' => 56, 'name' => 'القنية', 'name_en' => null],
            ['id' => 57, 'name' => 'مشتى حلو', 'name_en' => null],
            ['id' => 58, 'name' => 'الصاخور', 'name_en' => null],
            ['id' => 59, 'name' => 'الشقيف', 'name_en' => null],
            ['id' => 60, 'name' => 'كلاسة', 'name_en' => null],
        ];

        Street::upsert($streets, uniqueBy: ['id'], update: ['name', 'name_en']);
    }
}
