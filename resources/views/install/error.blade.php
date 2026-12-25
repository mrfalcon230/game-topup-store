<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>التثبيت وقف</title>
    <style>
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; background: #f5f6f8;
               font: 16px/1.7 -apple-system, "Segoe UI", Tahoma, sans-serif; color: #12161c; padding: 24px; }
        .box { max-width: 620px; background: #fff; border: 1px solid #e2e6ec; border-radius: 14px; padding: 26px; }
        h1 { font-size: 21px; margin: 0 0 10px; }
        p { color: #5c6673; margin: 0 0 12px; }
        .msg { background: #fef3f2; border: 1px solid #fecdca; color: #912018; border-radius: 10px; padding: 12px 14px; font-size: 14px; }
        code { background: #eef1f5; padding: 1px 6px; border-radius: 5px; font-size: 13px; direction: ltr; display: inline-block; }
        a { color: #0f766e; }
    </style>
</head>
<body>
    <div class="box">
        <h1>التثبيت وقف</h1>
        <div class="msg">{{ $message ?? 'حصلت مشكلة مش متوقعة.' }}</div>
        <p style="margin-top:14px">التفاصيل الكاملة في <code>storage/logs/laravel.log</code>. صلّح السبب وبعدين ارجع للخطوة اللي وقفت.</p>
        <p><a href="{{ route('install.requirements') }}">ارجع لفحص المتطلبات</a></p>
    </div>
</body>
</html>
