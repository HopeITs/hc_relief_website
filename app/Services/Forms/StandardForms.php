<?php

namespace App\Services\Forms;

use App\Models\Account;
use Illuminate\Support\Facades\DB;

/**
 * The three forms the field teams already use (Hama and Damascus relief 2025, Latakia coupons), ready to fill and to edit.
 * Adding them twice changes nothing: a form that exists stays as the team left it.
 */
final class StandardForms
{
    public const CHRONIC = ['السكري', 'ارتفاع ضغط الدم', 'أمراض القلب', 'أمراض الكلى المزمنة', 'أمراض الكبد', 'الربو', 'مرض الانسداد الرئوي المزمن', 'السرطان',
        'أمراض الروماتيزم المزمنة', 'أمراض الغدة الدرقية', 'فقر الدم المزمن', 'الجلطات الدماغية أو آثارها', 'مرض الزهايمر أو الخرف', 'الأمراض النفسية المزمنة', 'أمراض هضمية /القولون', 'أمراض عصبية /صرع'];

    public function __construct(private Forms $forms) {}

    /** @return array<string, array{name: string, kind: string, description: string, questions: array<string, array<int, mixed>>}> question: label, type, options, [leading question, its answer] */
    private static function definitions(): array
    {
        $housing = ['ملك/ ورثة', 'آجار/قرض', 'إعارة', 'وقف كنسي'];
        $spouse = ['متزوج/ة', 'أرمل/ة', 'منفصل/ة', 'مسافر/ة', 'متوفي/ة'];

        return [
            'relief' => ['name' => 'استمارة إغاثية', 'kind' => 'relief', 'description' => 'وضع العائلة: السكن والعمل والأملاك.', 'questions' => [
                'conflict_affected' => ['هل العائلة متأثرة بالنزاع؟', 'yes_no'],
                'housing' => ['حالة السكن', 'single', $housing],
                'property' => ['أملاك العائلة', 'multiple', ['محل تجاري/ ورشة عمل', 'منزل', 'سيارة (خاص، عام، زراعي)', 'أرض', 'معمل', 'لا يوجد']],
                'head_job' => ['ما هو عمل رب الأسرة؟', 'text'],
                'work_type' => ['نوع العمل', 'single', ['منتظم', 'عمل حر', 'غير منتظم', 'رب الأسرة لا يعمل / احد افراد العائلة يعمل', 'لا يوجد عمل']],
                'team_notes' => ['ملاحظات الفريق', 'long_text'],
            ]],
            'medical' => ['name' => 'استمارة طبية', 'kind' => 'medical', 'description' => 'الأمراض المزمنة والاحتياجات الخاصة والحمل.', 'questions' => [
                'pregnant' => ['هل يوجد حامل في المنزل؟', 'yes_no'],
                'has_disability' => ['هل يوجد أفراد ذوو احتياج في العائلة؟', 'yes_no'],
                'disabled_count' => ['عدد الأفراد ذوي الاحتياج', 'number', [], ['has_disability', 'yes']],
                'disability_types' => ['ما هي الحالة المرضية لذوي الاحتياج؟', 'multiple', ['ذو الإعاقة الحركية', 'ذو الإعاقة البصرية / كفيف', 'ذو الإعاقة السمعية / أصم', 'ذو الإعاقة التعليمية والفكرية'], ['has_disability', 'yes']],
                'has_chronic' => ['هل توجد أمراض مزمنة؟', 'yes_no'],
                'chronic_count' => ['عدد الأفراد الذين لديهم أمراض مزمنة', 'number', [], ['has_chronic', 'yes']],
                'chronic_types' => ['ما هي الأمراض المزمنة؟', 'multiple', self::CHRONIC, ['has_chronic', 'yes']],
            ]],
            'coupon' => ['name' => 'استمارة كوبون', 'kind' => 'coupon', 'description' => 'وضع العائلة قبل إعطائها كوبوناً.', 'questions' => [
                'informant' => ['اسم الشخص مقدّم البيانات', 'text'],
                'husband_status' => ['حالة الزوج', 'single', $spouse],
                'wife_status' => ['حالة الزوجة', 'single', $spouse],
                'housing' => ['سكن العائلة', 'single', ['ملك', 'أجار', 'هبة', 'رهن', 'ورثة', 'أخرى']],
                'property' => ['أملاك أخرى', 'multiple', ['بيت آخر', 'سيارة خصوصي', 'سيارة عمومي', 'أرض لا يستفيد منها', 'أرض يستفيد منها', 'دكان (محل)', 'أخرى', 'لا يوجد']],
                'property_other' => ['ما هي الأملاك الأخرى؟', 'text', [], ['property', 'أخرى']],
                'workers' => ['عدد الأفراد العاملين (أكبر من 18 سنة)', 'number'],
                'jobs' => ['مهن الأفراد العاملين', 'text'],
                'has_chronic' => ['هل توجد أمراض مزمنة؟', 'yes_no'],
                'chronic_count' => ['عدد الأفراد مع أمراض مزمنة', 'number', [], ['has_chronic', 'yes']],
                'chronic_types' => ['ما هي الأمراض؟', 'multiple', ['أمراض القلب والأوعية الدموية', 'السكري', 'أمراض الجهاز التنفسي', 'أمراض الكلى', 'الأمراض العصبية', 'الأمراض النفسية', 'الأمراض المناعية والالتهابية',
                    'السرطان', 'أمراض الدم', 'الأمراض الوراثية', 'أمراض الغدد'], ['has_chronic', 'yes']],
                'chronic_cost' => ['كم تدفع العائلة على هذه الأمراض شهرياً؟', 'number', [], ['has_chronic', 'yes']],
                'has_disability' => ['هل يوجد أفراد مع احتياجات خاصة؟', 'yes_no'],
                'disabled_count' => ['عدد الأفراد مع احتياجات خاصة', 'number', [], ['has_disability', 'yes']],
                'disability_types' => ['ما هي هذه الحالات؟', 'multiple', ['حركية', 'بصرية', 'عصبية', 'متلازمة داون', 'طيف توحد'], ['has_disability', 'yes']],
                'disability_cost' => ['كم تدفع العائلة على مستلزمات هؤلاء الأفراد شهرياً؟', 'number', [], ['has_disability', 'yes']],
                'notes' => ['ملاحظات إضافية', 'long_text'],
            ]],
        ];
    }

    /** Adds the forms that are missing. @return array<string, bool> form key => whether it was added now */
    public function ensure(Account $actor, int $center): array
    {
        return DB::transaction(function () use ($actor, $center) {
            $added = [];
            foreach (self::definitions() as $key => $form) {
                $added[$key] = ! DB::table('forms')->where('center_id', $center)->where('form_key', $key)->exists();
                if (! $added[$key]) {
                    continue;
                }
                $questions = [];
                foreach ($form['questions'] as $uid => $q) {
                    $questions[] = ['uid' => $uid, 'id' => null, 'label' => $q[0], 'hint' => '', 'type' => $q[1], 'options' => implode("\n", $q[2] ?? []), 'is_required' => false,
                        'show_if' => $q[3][0] ?? '', 'show_if_value' => $q[3][1] ?? ''];
                }
                $id = $this->forms->save($actor, $center, null, ['target' => 'family', 'is_active' => true, 'questions' => $questions] + $form);
                DB::table('forms')->where('id', $id)->update(['form_key' => $key]);
                $keys = array_keys($form['questions']);
                foreach (Forms::questions([$id])->values() as $i => $q) {
                    DB::table('form_questions')->where('id', $q->id)->update(['question_key' => $keys[$i]]);
                }
            }

            return $added;
        });
    }

    /** The form a command fills, with its question ids by key. @return array{id: int, questions: array<string, int>} */
    public static function form(int $center, string $key): array
    {
        $id = (int) DB::table('forms')->where('center_id', $center)->where('form_key', $key)->value('id');

        return ['id' => $id, 'questions' => DB::table('form_questions')->where('form_id', $id)->whereNotNull('question_key')->pluck('id', 'question_key')->map(fn ($q) => (int) $q)->all()];
    }
}
