<?php

// Arabic validation messages (the Arabic pages showed Laravel's English texts before this file existed).
return [
    'required' => 'حقل :attribute مطلوب.',
    'string' => 'حقل :attribute يجب أن يكون نصاً.',
    'email' => 'اكتب في حقل :attribute بريداً إلكترونياً صحيحاً.',
    'integer' => 'حقل :attribute يجب أن يكون رقماً صحيحاً.',
    'numeric' => 'حقل :attribute يجب أن يكون رقماً.',
    'boolean' => 'قيمة حقل :attribute غير صحيحة.',
    'array' => 'قيمة حقل :attribute غير صحيحة.',
    'date' => 'حقل :attribute ليس تاريخاً صحيحاً.',
    'confirmed' => 'تأكيد :attribute غير مطابق.',
    'unique' => 'قيمة :attribute مستخدمة من قبل.',
    'exists' => 'القيمة المختارة في :attribute غير صحيحة.',
    'in' => 'القيمة المختارة في :attribute غير صحيحة.',
    'regex' => 'صيغة حقل :attribute غير صحيحة.',
    'file' => 'حقل :attribute يجب أن يكون ملفاً.',
    'image' => 'حقل :attribute يجب أن يكون صورة.',
    'mimes' => 'نوع الملف في :attribute غير مسموح.',
    'after_or_equal' => 'حقل :attribute يجب أن يكون تاريخاً بعد :date أو مساوياً له.',
    'before_or_equal' => 'حقل :attribute يجب أن يكون تاريخاً قبل :date أو مساوياً له.',
    'max' => [
        'string' => 'حقل :attribute يجب ألا يزيد عن :max حرفاً.',
        'numeric' => 'حقل :attribute يجب ألا يزيد عن :max.',
        'array' => 'حقل :attribute يجب ألا يحتوي أكثر من :max عنصراً.',
        'file' => 'حجم :attribute يجب ألا يزيد عن :max كيلوبايت.',
    ],
    'min' => [
        'string' => 'حقل :attribute يجب ألا يقل عن :min أحرف.',
        'numeric' => 'حقل :attribute يجب ألا يقل عن :min.',
        'array' => 'حقل :attribute يجب أن يحتوي :min عناصر على الأقل.',
        'file' => 'حجم :attribute يجب ألا يقل عن :min كيلوبايت.',
    ],
    'between' => [
        'numeric' => 'حقل :attribute يجب أن يكون بين :min و :max.',
        'string' => 'حقل :attribute يجب أن يكون بين :min و :max حرفاً.',
        'array' => 'حقل :attribute يجب أن يحتوي بين :min و :max عنصراً.',
        'file' => 'حجم :attribute يجب أن يكون بين :min و :max كيلوبايت.',
    ],
    'size' => [
        'string' => 'حقل :attribute يجب أن يكون :size حرفاً.',
        'numeric' => 'حقل :attribute يجب أن يساوي :size.',
        'array' => 'حقل :attribute يجب أن يحتوي :size عناصر.',
        'file' => 'حجم :attribute يجب أن يكون :size كيلوبايت.',
    ],
    'attributes' => [
        'login' => 'اسم المستخدم أو الايميل',
        'password' => 'كلمة المرور',
        'email' => 'البريد الإلكتروني',
        'name' => 'الاسم',
        'username' => 'اسم المستخدم',
    ],
];
