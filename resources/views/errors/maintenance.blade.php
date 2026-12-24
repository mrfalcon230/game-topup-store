<!doctype html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>صيانة · توب أب</title>
    @vite(['resources/css/app.css'])
</head>
<body class="tu-app grid min-h-screen place-items-center bg-[#FAFAFA] p-6">
    <div class="w-full max-w-md rounded-2xl border border-ink-100 bg-white p-8 text-center">
        <p class="text-4xl" aria-hidden="true">🛠️</p>
        <h1 class="mt-4 text-xl font-bold text-ink-900">المتجر مغلق مؤقتاً</h1>
        <p class="mt-2 text-sm leading-relaxed text-ink-600">{{ $message }}</p>
        <p class="mt-6 text-xs text-ink-500">لو محتاج حاجة مستعجلة كلّمنا على {{ \App\Models\Setting::get('support_email', 'الدعم') }}</p>
    </div>
</body>
</html>
