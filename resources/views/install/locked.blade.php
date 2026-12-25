<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>الصفحة مش موجودة</title>
    <style>
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; background: #f5f6f8;
               font: 16px/1.7 -apple-system, "Segoe UI", Tahoma, sans-serif; color: #12161c; padding: 24px; }
        .box { max-width: 560px; background: #fff; border: 1px solid #e2e6ec; border-radius: 14px; padding: 26px; }
        h1 { font-size: 21px; margin: 0 0 10px; }
        p { color: #5c6673; margin: 0 0 12px; }
        code { background: #eef1f5; padding: 1px 6px; border-radius: 5px; font-size: 13px; direction: ltr; display: inline-block; }
        a { color: #0f766e; }
        .big { font-size: 13px; color: #98a2b3; }
    </style>
</head>
<body>
    <div class="box">
        <div class="big">404</div>
        <h1>الصفحة مش موجودة</h1>
        <p>المتجر ده متثبت خلاص، والانستولر بيقفل نفسه بعد التثبيت. مفيش حاجة هنا هتشتغل تاني، ومفيش أي بيانات هتتمسح.</p>
        <p>لو انت مالك المتجر ومحتاج تفتحه (مثلًا عشان تغيّر بيانات الداتابيز)، امسح الملف <code>{{ $lockPath }}</code> من السيرفر يدوي، أو حط <code>INSTALLER_ENABLED=true</code> في <code>.env</code> وبعدها شيله.</p>
        <p><a href="/">{{ __('shop.footer.shop') }}</a> · <a href="/login">{{ __('shop.nav.login') }}</a></p>
    </div>
</body>
</html>
