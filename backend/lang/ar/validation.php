<?php

// Arabic messages for the validation rules used by the API.
return [
    'before_or_equal' => 'يجب أن يكون :attribute تاريخاً قبل أو يساوي :date.',
    'after' => 'يجب أن يكون :attribute تاريخاً بعد :date.',
    'confirmed' => 'تأكيد :attribute غير مطابق.',
    'date' => ':attribute ليس تاريخاً صحيحاً.',
    'digits' => 'يجب أن يتكون :attribute من :digits أرقام.',
    'exists' => ':attribute المختار غير موجود.',
    'in' => ':attribute المختار غير صالح.',
    'integer' => 'يجب أن يكون :attribute عدداً صحيحاً.',
    'max' => [
        'string' => 'يجب ألا يزيد :attribute عن :max حرفاً.',
        'numeric' => 'يجب ألا يزيد :attribute عن :max.',
    ],
    'min' => [
        'string' => 'يجب ألا يقل :attribute عن :min أحرف.',
        'numeric' => 'يجب ألا يقل :attribute عن :min.',
    ],
    'password' => [
        'letters' => 'يجب أن تحتوي :attribute على حرف واحد على الأقل.',
        'numbers' => 'يجب أن تحتوي :attribute على رقم واحد على الأقل.',
    ],
    'required' => 'حقل :attribute مطلوب.',
    'string' => 'يجب أن يكون :attribute نصاً.',
    'unique' => ':attribute مستخدم مسبقاً.',

    'attributes' => [
        'username' => 'اسم المستخدم',
        'password' => 'كلمة المرور',
        'current_password' => 'كلمة المرور الحالية',
        'code' => 'الرمز',
        'full_name' => 'الاسم الكامل',
        'national_id' => 'الرقم الوطني',
        'gender' => 'الجنس',
        'dob' => 'تاريخ الميلاد',
        'blood_type' => 'الزمرة الدموية',
        'location_id' => 'المدينة',
        'join_code' => 'رمز المؤسسة',
        'id_token' => 'رمز التحقق',
        'token' => 'رمز الجهاز',
        'platform' => 'المنصة',
    ],
];
