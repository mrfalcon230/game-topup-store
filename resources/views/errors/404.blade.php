@php
    $code = $exception instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface
        ? $exception->getStatusCode()
        : 500;
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $code }} — توب أب</title>
    <style>
        :root { color-scheme: light; }
        * { box-sizing: border-box; }
        body {
            margin: 0; min-height: 100vh; display: grid; place-items: center;
            background: #FAFAFA; color: #141A22;
            font-family: "Plex Arabic", "Noto Kufi Arabic", Tahoma, sans-serif;
            line-height: 1.75; padding: 24px;
        }
        main { max-width: 520px; text-align: center; }
        p.code { margin: 0; font-size: 64px; font-weight: 700; color: #14532D; letter-spacing: -2px; }
        h1 { margin: 8px 0 0; font-size: 22px; }
        p.lead { margin: 12px 0 0; color: #4B5563; }
        .row { margin-top: 28px; display: flex; gap: 12px; justify-content: center; flex-wrap: wrap; }
        a { text-decoration: none; border-radius: 12px; padding: 10px 18px; font-weight: 600; font-size: 14px; }
        a.primary { background: #14532D; color: #fff; }
        a.ghost { border: 1px solid #DEE2E6; color: #141A22; background: #fff; }
        p.foot { margin-top: 24px; font-size: 12px; color: #6B7280; }
    </style>
</head>
<body>
    <main>
        <p class="code">{{ $code }}</p>

        @if ($code === 404)
            <h1>الصفحة مش موجودة</h1>
            <p class="lead">اللينك اللي فتحته مش موجود، أو اتغيّر. جرّب من الرئيسية أو دوّر على البطاقة اللي عايزها.</p>
        @elseif ($code === 403)
            <h1>مش مسموح لك تدخل هنا</h1>
            <p class="lead">الصفحة دي لحساب تاني. سجّل دخول بحسابك، ولو المفروض إن عندك صلاحية كلّمنا.</p>
        @else
            <h1>حصلت مشكلة عندنا</h1>
            <p class="lead">الخطأ ده من عندنا مش منك. جرّب تحدّث الصفحة، ولو فضل زي ما هو ابعتلنا من صفحة «تواصل معنا».</p>
        @endif

        <div class="row">
            <a class="primary" href="{{ url('/') }}">الرئيسية</a>
            <a class="ghost" href="{{ url('/cart') }}">السلة</a>
            <a class="ghost" href="/contact">تواصل معنا</a>
        </div>

        <p class="foot">توب أب — بطاقات ألعاب واشتراكات رقمية</p>
    </main>
</body>
</html>
