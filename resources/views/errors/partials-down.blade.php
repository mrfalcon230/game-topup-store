@php
    // One page for both switches: the owner's own toggle (Setting) and
    // `php artisan down`. The owner can set MAINTENANCE_ETA to a real time, and
    // the page then says when the shop is back instead of "soon".
    $etaRaw = config('app.maintenance_eta');
    $eta = null;

    if (is_string($etaRaw) && trim($etaRaw) !== '') {
        try {
            $eta = \Illuminate\Support\Carbon::parse($etaRaw);
        } catch (\Throwable) {
            $eta = null;
        }
    }
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>صيانة — توب أب</title>
    <style>
        :root { color-scheme: dark; }
        * { box-sizing: border-box; }
        body {
            margin: 0; min-height: 100vh; display: grid; place-items: center;
            background: #0B0D10; color: #F2F4F1; padding: 24px;
            font-family: "Plex Arabic", "Noto Kufi Arabic", Tahoma, sans-serif;
        }
        main { width: 100%; max-width: 560px; }
        .brand { display: flex; align-items: center; gap: 10px; font-size: 15px; font-weight: 700; }
        .mark {
            width: 34px; height: 34px; display: grid; place-items: center;
            border-radius: 8px; background: #14532D; color: #fff;
        }
        .mark svg { width: 18px; height: 18px; }
        h1 { margin: 40px 0 0; font-size: 34px; line-height: 44px; font-weight: 700; letter-spacing: -0.01em; }
        p.lead { margin: 14px 0 0; font-size: 15px; line-height: 28px; color: #B9C0BA; }
        .eta {
            margin-top: 28px; padding-top: 18px; border-top: 1px solid rgba(255,255,255,.12);
            display: flex; align-items: baseline; gap: 10px; font-size: 14px; color: #B9C0BA;
        }
        .eta b { color: #F2F4F1; font-size: 17px; font-variant-numeric: tabular-nums; }
        .foot { margin-top: 34px; font-size: 12px; color: #6E7671; }
        a { color: #9FD8B0; text-decoration: none; border-bottom: 1px solid rgba(159,216,176,.35); }
    </style>
</head>
<body>
    <main>
        <p class="brand">
            <span class="mark">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v11M7.5 9.5L12 14l4.5-4.5M5 20h14"/></svg>
            </span>
            توب أب
        </p>

        <h1>الموقع تحت صيانة</h1>
        <p class="lead">{{ $message ?? 'نُحدّث شيئًا في المتجر. الطلبات التي دُفعت من قبل سارية كما هي، وأكوادك محفوظة.' }}</p>

        @if ($eta !== null)
            <p class="eta">
                {{ __('errors.maintenance_eta') }}
                <b>{{ $eta->translatedFormat('l، j F') }} — {{ $eta->format('g:i A') }}</b>
            </p>
        @endif

        <p class="foot">
            محتاج حاجة مستعجلة؟
            <a href="mailto:{{ config('app.support_email', config('app.security_contact')) }}">{{ __('errors.maintenance_contact') }}</a>
            وهنرد عليك أول ما نرجع.
        </p>
    </main>
</body>
</html>
