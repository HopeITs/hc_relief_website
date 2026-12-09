<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Schema v5: the starting attachment categories the owner approved. Staff edit them later from "Lists and programs". */
return new class extends Migration
{
    private const CATEGORIES = [
        ['signed_list', 'قائمة توقيع موقّعة ورقياً', 'Signed paper list', ['distribution']],
        ['delivery_proof', 'إثبات تسليم', 'Proof of delivery', ['distribution', 'family']],
        ['item_list', 'قائمة الأصناف', 'Item list', ['distribution']],
        ['approval', 'موافقة / اعتماد', 'Approval', ['distribution', 'program', 'partner']],
        ['donor_document', 'وثيقة الممول', 'Donor document', ['program', 'distribution']],
        ['agreement', 'اتفاقية / عقد', 'Agreement / contract', ['partner', 'program']],
        ['financial', 'وثيقة مالية', 'Financial document', ['partner', 'program', 'distribution']],
        ['identity', 'وثيقة شخصية', 'Identity document', ['family', 'person']],
        ['medical', 'تقرير طبي', 'Medical report', ['person', 'family']],
        ['education', 'وثيقة تعليمية', 'Education document', ['person']],
        ['visit_document', 'ورقة الزيارة', 'Visit paper', ['visit']],
        ['complaint_document', 'وثيقة الشكوى', 'Complaint document', ['complaint']],
        ['other', 'أخرى', 'Other', null],
    ];

    public function up(): void
    {
        foreach (self::CATEGORIES as $order => [$code, $ar, $en, $applies]) {
            DB::table('attachment_categories')->insertOrIgnore([
                'code' => $code, 'name_ar' => $ar, 'name_en' => $en, 'applies_to' => $applies === null ? null : json_encode($applies),
                'sort_order' => ($order + 1) * 10, 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    /** Leaves categories that files already use. */
    public function down(): void
    {
        DB::table('attachment_categories')->whereIn('code', array_column(self::CATEGORIES, 0))
            ->whereNotIn('id', DB::table('attachments')->whereNotNull('category_id')->select('category_id'))->delete();
    }
};
