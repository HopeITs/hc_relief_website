<?php

return array_merge([
    'customize' => 'ترتيب البطاقات', 'done' => 'تم', 'earlier' => 'قبل', 'later' => 'بعد', 'hide' => 'إخفاء', 'show' => 'إظهار',
    'waiting' => 'بانتظارك', 'waiting_note' => 'الأقدم أولاً: زيارات مستحقة وشكاوى مفتوحة.', 'types' => ['visit' => 'زيارة', 'complaint' => 'شكوى'], 'today' => 'اليوم', 'days' => 'منذ :count يوم',
    'title' => 'مكتبي', 'search' => 'بحث',
    'cards' => ['my_complaints' => 'شكاواي المفتوحة', 'unassigned_complaints' => 'شكاوى بلا مسؤول', 'visits_due' => 'زيارات مستحقة', 'visits_upcoming' => 'زيارات خلال أسبوع', 'suitable_unvisited' => 'عائلات مناسبة للزيارة لم تُزر', 'lists_pending' => 'قوائم بانتظار الاعتماد', 'receipts_month' => 'مستلمات هذا الشهر',
        'active_families' => 'العائلات الفعّالة', 'new_families' => 'عائلات أضيفت هذا الشهر', 'denied_today' => 'محاولات مرفوضة اليوم',
        'slots_upcoming' => 'مواعيد توزيع قريبة', 'slots_unapproved' => 'مواعيد بقوائم غير معتمدة', 'slots_overdue' => 'استلام متأخر الاعتماد'],
    'notes' => ['my_complaints' => 'المسندة إليك', 'unassigned_complaints' => 'جديدة أو قيد الدراسة', 'visits_due' => 'مجدولة لليوم أو قبله', 'visits_upcoming' => 'مجدولة خلال 7 أيام', 'suitable_unvisited' => 'بلا زيارة منجزة خلال سنة', 'lists_pending' => 'قوائم توزيع لم تُعتمد بعد', 'receipts_month' => 'مسجلة منذ بداية الشهر',
        'active_families' => 'مرتبطة بممول', 'new_families' => 'منذ بداية الشهر', 'denied_today' => 'مسجلة في سجل الأحداث',
        'slots_upcoming' => 'خلال 7 أيام', 'slots_unapproved' => 'موعدها خلال 3 أيام', 'slots_overdue' => 'مضى موعدها خلال آخر 60 يوماً'],
    'active' => ['title' => 'العائلات الفعّالة', 'intro' => 'العائلات الممولة الآن، صف لكل ربط بممول، مع شهر التفعيل وأول مساعدة وآخر مساعدة استلمتها.'],
    'aid' => ['all' => 'كل الاستلامات', 'title' => 'سجل الاستلامات', 'intro' => 'كل استلام سجّله المركز، الأحدث أولاً. تظهر العائلة مرة لكل توزيع استلمت منه.'],
    'cols' => ['receiver' => 'المستلم', 'program' => 'الممول', 'partner' => 'الشريك', 'activated' => 'تاريخ التفعيل', 'month' => 'شهر التفعيل', 'first_aid' => 'أول مساعدة', 'last_aid' => 'آخر مساعدة', 'aid_count' => 'عدد المرات', 'aid_total' => 'مجموع المستلم',
        'aid_state' => 'المساعدة', 'received_on' => 'تاريخ الاستلام', 'distribution' => 'التوزيع', 'kind' => 'النوع', 'members' => 'الأفراد', 'amount' => 'المبلغ', 'year' => 'السنة'],
    'aid_received' => 'استلمت مساعدة', 'aid_none' => 'لم تستلم بعد',
], require __DIR__.'/desk_board.php');
