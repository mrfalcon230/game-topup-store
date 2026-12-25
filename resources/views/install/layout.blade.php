<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>{{ $title ?? 'تثبيت المتجر' }}</title>
    <style>
        :root {
            --ink: #12161c;
            --muted: #5c6673;
            --line: #e2e6ec;
            --bg: #f5f6f8;
            --card: #fff;
            --brand: #0f766e;
            --brand-dark: #0b5d56;
            --bad: #b42318;
            --bad-bg: #fef3f2;
            --good: #067647;
            --good-bg: #ecfdf3;
            --warn: #b54708;
            --warn-bg: #fffaeb;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            padding: 32px 16px 64px;
            background: var(--bg);
            color: var(--ink);
            font: 16px/1.7 -apple-system, "Segoe UI", "Noto Kufi Arabic", Tahoma, sans-serif;
        }
        .wrap { max-width: 780px; margin: 0 auto; }
        .brand { display: flex; align-items: center; gap: 10px; margin-bottom: 18px; }
        .brand-mark {
            width: 38px; height: 38px; border-radius: 10px; background: var(--brand);
            color: #fff; display: grid; place-items: center; font-weight: 700; font-size: 18px;
        }
        .brand-name { font-weight: 700; font-size: 18px; }
        .brand-sub { color: var(--muted); font-size: 13px; margin-top: -4px; }
        .card {
            background: var(--card); border: 1px solid var(--line); border-radius: 14px;
            padding: 22px 22px 24px; box-shadow: 0 1px 2px rgba(16,24,40,.04);
        }
        h1 { font-size: 22px; margin: 0 0 6px; }
        h2 { font-size: 17px; margin: 22px 0 8px; }
        p.lead { color: var(--muted); margin: 0 0 18px; }
        .steps { display: flex; flex-wrap: wrap; gap: 6px; margin: 0 0 18px; padding: 0; list-style: none; }
        .steps li {
            font-size: 12px; color: var(--muted); background: #fff; border: 1px solid var(--line);
            border-radius: 999px; padding: 4px 10px;
        }
        .steps li.done { color: var(--good); border-color: #abefc6; background: var(--good-bg); }
        .steps li.now { color: #fff; background: var(--brand); border-color: var(--brand); font-weight: 700; }
        table.lines { width: 100%; border-collapse: collapse; font-size: 14px; }
        table.lines th, table.lines td { text-align: right; padding: 9px 8px; border-bottom: 1px solid var(--line); vertical-align: top; }
        table.lines th { color: var(--muted); font-weight: 600; font-size: 13px; }
        table.lines tr:last-child td { border-bottom: 0; }
        .badge { display: inline-block; min-width: 26px; text-align: center; border-radius: 6px; font-size: 12px; padding: 1px 7px; font-weight: 700; }
        .badge.ok { background: var(--good-bg); color: var(--good); }
        .badge.no { background: var(--bad-bg); color: var(--bad); }
        .badge.warn { background: var(--warn-bg); color: var(--warn); }
        .fix { color: var(--bad); font-size: 13px; margin-top: 3px; }
        .fix.warn { color: var(--warn); }
        .alert { border-radius: 10px; padding: 12px 14px; font-size: 14px; margin: 0 0 16px; border: 1px solid; }
        .alert.bad { background: var(--bad-bg); border-color: #fecdca; color: #912018; }
        .alert.good { background: var(--good-bg); border-color: #abefc6; color: #05603a; }
        .alert.warn { background: var(--warn-bg); border-color: #fedf89; color: #93370d; }
        label { display: block; font-size: 14px; font-weight: 600; margin: 14px 0 5px; }
        input[type=text], input[type=email], input[type=password], input[type=number], select {
            width: 100%; padding: 10px 12px; border: 1px solid #cfd6df; border-radius: 9px;
            font: inherit; background: #fff; color: var(--ink);
        }
        input:focus, select:focus { outline: 2px solid #99e3dc; border-color: var(--brand); }
        .hint { color: var(--muted); font-size: 13px; margin-top: 5px; }
        .grid { display: grid; grid-template-columns: 1fr 1fr; gap: 0 14px; }
        @media (max-width: 560px) { .grid { grid-template-columns: 1fr; } }
        .actions { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; margin-top: 22px; }
        .btn {
            display: inline-block; padding: 11px 18px; border-radius: 9px; border: 1px solid #cfd6df;
            background: #fff; color: var(--ink); font: inherit; font-weight: 600; cursor: pointer;
            text-decoration: none; font-size: 15px;
        }
        .btn-primary { background: var(--brand); border-color: var(--brand); color: #fff; }
        .btn-primary:hover { background: var(--brand-dark); }
        .btn[disabled] { opacity: .55; cursor: not-allowed; }
        .link { color: var(--brand); text-decoration: none; font-size: 14px; }
        pre {
            background: #0f1720; color: #d7e3ee; padding: 14px; border-radius: 10px;
            font-size: 12.5px; line-height: 1.6; overflow: auto; max-height: 320px; direction: ltr; text-align: left;
        }
        code { background: #eef1f5; padding: 1px 6px; border-radius: 5px; font-size: 13px; direction: ltr; display: inline-block; }
        .foot { color: var(--muted); font-size: 12.5px; text-align: center; margin-top: 18px; }
        ul.plain { margin: 8px 0; padding-inline-start: 20px; font-size: 14px; }
        ul.plain li { margin: 4px 0; }
    </style>
</head>
<body>
<div class="wrap">
    <div class="brand">
        <div class="brand-mark">ت</div>
        <div>
            <div class="brand-name">تثبيت المتجر</div>
            <div class="brand-sub">سبع خطوات، وبعدها الموقع شغال</div>
        </div>
    </div>

    @isset($step)
        <ul class="steps">
            @php
                $order = array_keys(\App\Installer\Installer::STEPS);
                $current = array_search($step, $order, true);
            @endphp
            @foreach (\App\Installer\Installer::STEPS as $key => $label)
                @php $index = array_search($key, $order, true); @endphp
                <li class="{{ $index < $current ? 'done' : ($index === $current ? 'now' : '') }}">
                    {{ $index + 1 }}. {{ $label }}
                </li>
            @endforeach
        </ul>
    @endisset

    @if (session('install_error'))
        <div class="alert bad">{{ session('install_error') }}</div>
    @endif

    @yield('content')

    <p class="foot">الانستولر ده جزء من المشروع. بعد التثبيت بيقفل نفسه، وكل محاولة تفتحه بعد كده بترجع 404.</p>
</div>
</body>
</html>
