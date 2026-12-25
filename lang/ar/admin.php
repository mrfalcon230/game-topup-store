<?php

/**
 * نصوص لوحة التحكم. كل مفتاح هنا موجود أيضاً في lang/en/admin.php.
 */
return [
    'notifications' => [
        'title' => 'إعدادات الإشعارات',
        'subtitle' => 'بوت تيليجرام الذي يرسل تنبيهات المتجر.',
        'bot_section' => 'بيانات البوت',
        'bot_token' => 'رمز البوت',
        'bot_token_hint' => 'يُحفظ مشفّراً. اتركه فارغاً للإبقاء على الرمز الحالي.',
        'chat_id' => 'معرّف المحادثة',
        'chat_id_hint' => 'المعرّف الذي تصل إليه الرسائل. اتركه فارغاً للإبقاء على الحالي.',
        'stored' => 'محفوظ',
        'not_stored' => 'غير محفوظ',
        'master_switch' => 'تشغيل الإشعارات',
        'master_switch_hint' => 'عند إيقافه لا تُرسل أي رسالة مهما كان نوعها.',
        'types' => 'أنواع الرسائل',
        'types_hint' => 'اختر ما تريد إرساله.',
        'select_all' => 'الكل',
        'save' => 'حفظ الإعدادات',
        'send_test' => 'إرسال رسالة تجريبية',
        'webhook' => 'الـwebhook',
        'webhook_hint' => 'يسجّل عنوان الاستقبال لدى تيليجرام.',
        'register_webhook' => 'تسجيل الـwebhook',
        'delete_webhook' => 'حذف الـwebhook',
        'log' => 'آخر ٢٠ محاولة',
        'log_empty' => 'لا توجد محاولات بعد.',
        'col_time' => 'الوقت',
        'col_type' => 'النوع',
        'col_result' => 'النتيجة',
        'col_error' => 'الخطأ',
        'sent' => 'أُرسلت',
        'failed' => 'فشلت',
        'status_ok' => 'متصل',
        'status_failed' => 'فشل الاتصال',
        'status_untested' => 'لم يُختبر',
    ],
];
