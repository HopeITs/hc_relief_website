<?php

return [
    'coordinates_pair' => 'أدخل خط العرض وخط الطول معاً أو امسحهما معاً.',
    'text_too_long' => 'النص أطول من السعة المسموحة. يرجى اختصاره.',
    'remove_links_first' => 'أزل روابط السكن المشترك أولاً قبل إلغاء هذا الخيار.',
    'self_cohabitation' => 'لا يمكن ربط العائلة بنفسها في السكن المشترك.',
    'flags' => ['evaluation' => 'قيد التقييم', 'approval' => 'معتمدة', 'pdm' => 'PDM', 'pvm' => 'PVM'],
    'fields' => [
        'code' => 'رمز العائلة', 'booklet_number' => 'رقم دفتر العائلة', 'denomination_id' => 'الطائفة',
        'city_id' => 'المدينة', 'visit_suitable' => 'مناسبة للزيارة', 'area_id' => 'المنطقة', 'address' => 'العنوان', 'building_no' => 'رقم البناء', 'floor' => 'الطابق',
        'latitude' => 'خط العرض', 'longitude' => 'خط الطول', 'landline' => 'الهاتف الأرضي', 'mobile' => 'الجوال', 'mobile_2' => 'الجوال الثاني',
        'lives_with_other_family' => 'تعيش مع عائلة أخرى', 'notes' => 'الملاحظات', 'partner_notes' => 'ملاحظات الشريك',
        'flag' => 'العلم', 'is_on' => 'التفعيل', 'note' => 'الملاحظة', 'other_family_id' => 'العائلة الأخرى',
    ],
    'validation' => [
        'required' => 'حقل :attribute مطلوب.', 'string' => 'يجب أن يكون :attribute نصاً.',
        'integer' => 'يجب أن يكون :attribute عدداً صحيحاً.', 'numeric' => 'يجب أن يكون :attribute رقماً.',
        'boolean' => 'اختر نعم أو لا لحقل :attribute.', 'exists' => 'اختر قيمة متاحة في هذا المركز لحقل :attribute.',
        'unique' => 'رمز العائلة مستخدم مسبقاً في هذا المركز، بما في ذلك السجلات المؤرشفة.',
        'max.string' => 'يجب ألا يتجاوز :attribute عدد :max حرفاً.',
        'between.numeric' => 'يجب أن تكون قيمة :attribute بين :min و:max.',
        'decimal' => 'يقبل :attribute حتى ست خانات عشرية.', 'in' => 'اختر قيمة صحيحة لحقل :attribute.',
    ],
];
