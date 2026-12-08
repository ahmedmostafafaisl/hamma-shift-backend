<?php

declare(strict_types=1);

// ADR-005 shared error messages (Arabic). Keys are the stable error codes.
return [
    'BAD_REQUEST' => 'تعذّرت معالجة الطلب.',
    'VALIDATION_FAILED' => 'بعض البيانات المُدخلة غير صحيحة.',
    'UNAUTHENTICATED' => 'يرجى تسجيل الدخول للمتابعة.',
    'FORBIDDEN' => 'ليست لديك صلاحية للقيام بهذا الإجراء.',
    'NOT_FOUND' => 'العنصر المطلوب غير موجود.',
    'METHOD_NOT_ALLOWED' => 'هذا الإجراء غير مدعوم لهذا العنوان.',
    'CONFLICT' => 'يتعارض هذا الطلب مع الحالة الحالية للعنصر.',
    'PAYLOAD_TOO_LARGE' => 'حجم الطلب كبير جدًا.',
    'UNSUPPORTED_MEDIA_TYPE' => 'نوع المحتوى غير مدعوم.',
    'RATE_LIMITED' => 'طلبات كثيرة جدًا. يرجى الانتظار قليلًا ثم المحاولة مرة أخرى.',
    'IDEMPOTENCY_CONFLICT' => 'مفتاح الطلب هذا استُخدم من قبل مع بيانات مختلفة.',
    'IDEMPOTENCY_IN_PROGRESS' => 'الطلب نفسه ما زال قيد المعالجة. يرجى المحاولة بعد لحظات.',
    'SERVER_ERROR' => 'حدث خطأ من جهتنا. يرجى المحاولة مرة أخرى.',
    'SERVICE_UNAVAILABLE' => 'الخدمة غير متاحة مؤقتًا. يرجى المحاولة بعد قليل.',
    // رسائل الحقول المستخدمة في النواة المشتركة.
    'fields' => [
        'idempotency_key' => 'الترويسة :header مطلوبة: من 8 إلى 64 حرفًا أو رقمًا أو "-" أو "_".',
    ],
];
