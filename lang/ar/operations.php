<?php

return [
    'title' => 'تقارير التشغيل', 'intro' => 'الأفراد حسب العمر والجنس، مقارنة التوزيعات، جدول العمل، مؤشرات التشغيل وإنتاجية المستخدمين. التقارير المالية في صفحتها وتقارير الشكاوى ضمن الشكاوى.',
    'reports_label' => 'التقارير', 'center' => 'المركز', 'program' => 'الممول', 'all_programs' => 'كل الممولين', 'partner' => 'الشريك', 'all_partners' => 'كل الشركاء', 'distribution' => 'التوزيع', 'choose' => 'اختر…', 'year' => 'السنة', 'from' => 'من', 'to' => 'إلى',
    'reports' => ['age_gender' => 'الأفراد حسب العمر والجنس', 'distribution_age_gender' => 'التوزيع حسب العمر والجنس', 'compare' => 'مقارنة التوزيعات', 'schedule' => 'جدول العمل', 'indicators' => 'مؤشرات التشغيل', 'productivity' => 'إنتاجية المستخدمين', 'received_families' => 'العائلات المستلمة حسب التاريخ', 'why' => 'لماذا تغيّر العدد؟', 'months' => 'الأشهر المثبّتة'],
    'scope' => 'العائلات', 'scope_all' => 'كل العائلات', 'scope_active' => 'العائلات الفعّالة فقط',
    'age_range' => 'الفئة العمرية', 'age_unknown' => 'بلا تاريخ ميلاد', 'male' => 'ذكور', 'female' => 'إناث', 'unspecified' => 'غير محدد', 'total' => 'المجموع',
    'age_note' => 'الأفراد الفعّالون في :families عائلة. العمر بفارق السنوات (الحد الأدنى سنة) كما في البرنامج المكتبي.',
    'pick_distribution' => 'اختر توزيعاً', 'pick_distribution_hint' => 'يعمل هذا التقرير على قوائم توزيع واحد.',
    'families_covered' => 'العائلات المشمولة', 'kept_families' => 'عائلات مستمرة', 'numbers' => 'الأرقام', 'records' => 'السجلات المنجزة حسب المستخدم',
    'previous' => 'التوزيع السابق', 'none' => 'لا يوجد', 'compare_counts' => 'جديدة: :new — توقفت: :dropped — مستمرة: :kept', 'new_families' => 'عائلات جديدة', 'dropped_families' => 'عائلات توقفت', 'kind' => 'النوع', 'family' => 'العائلة', 'times_received' => 'مرات الاستلام', 'received_dates' => 'تواريخ الاستلام', 'first_500' => 'تُعرض أول 500 عائلة؛ الملف يحوي الكل.', 'received_note' => 'عائلة استلمت ضمن الفترة. تاريخ الاستلام هو يوم تأكيده، أو تاريخ التوزيعة للصفوف القديمة.', 'receiver' => 'المستلم',
    'no_date' => 'لم يُحدد تاريخ بعد', 'empty' => 'لا توجد بيانات.', 'group' => 'المجموعة', 'indicator' => 'المؤشر', 'value' => 'القيمة', 'account' => 'الحساب',
    'indicators_note' => 'كل رقم استعلام واحد بتعريف ثابت؛ مؤشرات الزيارات والتوزيعات والشكاوى تحسب للسنة المختارة، والبقية حالية.',
    'count' => 'العدد', 'chart_summary' => 'مقارنة مؤشرات :group. القيم الدقيقة في الجدول أدناه.',
    'chart_cash_note' => 'الأعمدة تقارن الأعداد. النقد المسلَّم معروض منفصلاً في الجدول.',
    'groups' => ['families' => 'العائلات', 'people' => 'الأفراد', 'visits' => 'الزيارات', 'distributions' => 'التوزيعات', 'complaints' => 'الشكاوى'],
    'indicators' => [
        'families_total' => 'كل العائلات', 'families_active' => 'عائلات فعّالة (مرتبطة بممول)', 'families_inactive' => 'عائلات غير فعّالة', 'families_shared_housing' => 'عائلات تسكن مع عائلة أخرى', 'families_visited' => 'عائلات لها زيارة منجزة', 'families_never_visited' => 'عائلات بلا زيارة منجزة', 'families_inside_criteria' => 'عائلات داخل المعايير',
        'members_active' => 'الأفراد الفعّالون', 'members_beneficiaries' => 'الأفراد المستفيدون', 'members_male' => 'الذكور', 'members_female' => 'الإناث', 'members_children' => 'أطفال دون 18', 'members_elderly' => 'كبار 65 فأكثر',
        'visits_total' => 'كل الزيارات', 'visits_done' => 'زيارات منجزة', 'visits_scheduled' => 'زيارات مجدولة', 'visits_cancelled' => 'زيارات ملغاة',
        'distributions_total' => 'التوزيعات', 'lists_approved' => 'قوائم معتمدة', 'families_received' => 'عائلات استلمت', 'cash_delivered' => 'النقد المسلَّم',
        'complaints_total' => 'كل الشكاوى', 'complaints_open' => 'شكاوى مفتوحة', 'complaints_closed' => 'شكاوى مغلقة',
    ],
    'cols' => ['families' => 'عائلات أضافها', 'people' => 'أفراد أضافهم', 'visits' => 'زيارات سجّلها', 'complaints' => 'شكاوى سجّلها', 'closed' => 'شكاوى أغلقها', 'receipts' => 'استلامات أكّدها', 'events' => 'أحداث التدقيق'],
];
