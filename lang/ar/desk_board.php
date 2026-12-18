<?php

/** صفحة «مكتبي»: عناوين الأدوات وأوصافها ونصوص الصفحة. تُدمج في desk.* من desk.php. */
return [
    'hello_morning' => 'صباح الخير يا :name', 'hello_evening' => 'مساء الخير يا :name',
    'sentence_overdue' => 'عندك مهام متأخرة (:n)', 'sentence_today' => 'ومهام اليوم (:n).', 'sentence_today_only' => 'عندك مهام اليوم (:n).', 'sentence_week' => 'مهامك هذا الأسبوع (:n).',
    'sentence_clear' => 'لا شيء ينتظرك الآن. يوم هادئ.', 'sentence_partner' => 'عندك :n قائمة صرف لجهتك.',
    'new_family' => 'عائلة', 'search' => 'بحث',
    'edit_hint' => 'اختر ما يهمّك من كل البرنامج، ورتّبه كما تحب. لا يتغيّر شيء في البيانات.', 'add_widget' => 'إضافة إلى مكتبي', 'add' => 'إضافة', 'remove' => 'إزالة', 'reset' => 'استرجاع الترتيب الافتراضي',
    'reset_confirm' => 'ستعود الصفحة إلى الترتيب الافتراضي لدورك. متابعة؟', 'empty_title' => 'مكتبك فارغ', 'find' => 'ابحث في الأدوات', 'all_added' => 'أضفت كل الأدوات المتاحة لك.',
    'shortcut_note' => 'اختصار إلى الصفحة',
    'group_work' => 'العمل', 'group_families' => 'العائلات', 'group_visits' => 'الزيارات', 'group_complaints' => 'الشكاوى', 'group_distributions' => 'التوزيعات والجهات', 'group_admin' => 'الإدارة والمراقبة', 'group_shortcuts' => 'اختصارات إلى صفحات البرنامج',
    'filter' => 'تصفية المهام', 'bucket_all' => 'الكل', 'bucket_overdue' => 'متأخر', 'bucket_today' => 'اليوم', 'bucket_week' => 'هذا الأسبوع',
    'type_all' => 'كل الأنواع', 'type_visit' => 'زيارات', 'type_complaint' => 'شكاوى', 'type_approval' => 'اعتمادات', 'type_slot' => 'مواعيد',
    'show_all' => 'عرض كل المهام (:n)', 'show_less' => 'عرض أقل', 'open' => 'افتح', 'of' => 'من', 'received_progress' => 'نسبة الاستلام',
    'tasks_clear' => 'كل شيء منجز', 'tasks_clear_note' => 'لا زيارات ولا شكاوى ولا اعتمادات بانتظارك.', 'attention_clear' => 'لا شيء يحتاج انتباهك', 'stage_none' => 'لا توجد توزيعات بعد.',
    'activity_none' => 'لا نشاط مسجَّل.', 'partner_none' => 'لا قوائم لجهتك حاليًا.', 'next_slot' => 'الموعد القادم', 'receive_now' => 'افتح وضع الاستلام',
    'vs_prev' => 'الشهر الماضي :n', 'all_closed' => 'كلها مغلقة',
    'kind_approve_list' => 'اعتماد قائمة', 'kind_close_receipt' => 'إغلاق الاستلام', 'kind_visit_due' => 'زيارة مستحقة', 'kind_visit_soon' => 'زيارة قريبة',
    'kind_complaint_mine' => 'شكوى مسندة إليك', 'kind_complaint_unassigned' => 'شكوى بلا مسؤول', 'kind_slot_overdue' => 'اعتماد استلام متأخر', 'kind_slot_unapproved' => 'موعد بقائمة غير معتمدة', 'kind_slot_soon' => 'موعد توزيع',
    'action_review' => 'راجع', 'action_close' => 'أغلق', 'action_visit' => 'سجّل الزيارة', 'action_assign' => 'أسند', 'action_open' => 'افتح',
    'attn_orphan_payouts' => 'صرفيات بلا عائلة', 'attn_slots_overdue' => 'اعتماد استلام متأخر', 'attn_slots_unapproved' => 'مواعيد قريبة بقوائم غير معتمدة', 'attn_unassigned_complaints' => 'شكاوى بلا مسؤول', 'attn_denied_today' => 'محاولات مرفوضة اليوم',
    'w' => [
        'tasks' => 'مهامي', 'stage' => 'التوزيعة الجارية', 'attention' => 'يحتاج انتباه', 'week' => 'الأسبوع القادم', 'activity' => 'آخر النشاطات', 'partner_lists' => 'قوائم جهتي',
        'suitable_unvisited' => 'عائلات مناسبة للزيارة لم تُزر', 'visits_due' => 'زيارات مستحقة', 'visits_week' => 'زيارات هذا الأسبوع', 'visits_month' => 'زيارات الشهر', 'my_complaints' => 'شكاواي المفتوحة', 'unassigned_complaints' => 'شكاوى بلا مسؤول', 'open_complaints' => 'الشكاوى المفتوحة',
        'active_families' => 'عائلات فعّالة', 'new_families' => 'عائلات جديدة هذا الشهر', 'families_total' => 'كل العائلات', 'people_total' => 'الأفراد',
        'lists_pending' => 'قوائم بانتظار الاعتماد', 'receipts_month' => 'استلامات الشهر', 'slots_upcoming' => 'مواعيد توزيع قادمة', 'slots_unapproved' => 'مواعيد بقوائم غير معتمدة', 'slots_overdue' => 'اعتماد استلام متأخر',
        'orphan_payouts' => 'صرفيات بلا عائلة', 'distributions_year' => 'توزيعات هذه السنة', 'denied_today' => 'محاولات مرفوضة اليوم',
    ],
    'wd' => [
        'tasks' => 'زيارات وشكاوى واعتمادات ومواعيد، الأكثر إلحاحًا أولًا.', 'stage' => 'أين وصلت التوزيعة وكم استلمت.', 'attention' => 'أشياء تبدو ناقصة أو متأخرة ولها صفحة لإصلاحها.', 'week' => 'مواعيد التوزيع في الأيام السبعة القادمة.',
        'activity' => 'آخر ما سُجّل في سجل الأحداث.', 'partner_lists' => 'قوائم الصرف لجهتك ونسبة الاستلام.',
        'suitable_unvisited' => 'بلا زيارة منجزة خلال سنة', 'visits_due' => 'مجدولة لليوم أو قبله', 'visits_week' => 'مجدولة خلال 7 أيام', 'visits_month' => 'المنجزة منذ بداية الشهر', 'my_complaints' => 'المسندة إليك', 'unassigned_complaints' => 'جديدة أو قيد الدراسة', 'open_complaints' => 'جديدة أو قيد الدراسة',
        'active_families' => 'مرتبطة ببرنامج', 'new_families' => 'منذ بداية الشهر', 'families_total' => 'كل المسجَّلة', 'people_total' => 'كل المسجَّلين',
        'lists_pending' => 'قوائم صرف لم تُعتمد', 'receipts_month' => 'مسجَّلة منذ بداية الشهر', 'slots_upcoming' => 'خلال 7 أيام', 'slots_unapproved' => 'خلال 3 أيام', 'slots_overdue' => 'مضى موعدها خلال 60 يومًا',
        'orphan_payouts' => 'صفوف صرف تنتظر رمز عائلة', 'distributions_year' => 'منذ بداية السنة', 'denied_today' => 'مسجَّلة في سجل الأحداث',
    ],
];
