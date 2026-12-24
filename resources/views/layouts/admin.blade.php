<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'لوحة التحكم') — توب أب</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="ad min-h-screen overflow-x-hidden bg-ink-50">
    <div class="flex min-h-screen">
        <aside class="hidden w-[280px] shrink-0 flex-col border-e border-ink-100 bg-white p-5 lg:flex">
            <a href="{{ route('admin.dashboard') }}" class="flex items-center gap-2.5">
                <span class="grid h-9 w-9 place-items-center rounded-xl bg-ink-900 text-white">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 7h16M4 12h16M4 17h10" stroke-linecap="round"/></svg>
                </span>
                <span class="text-base font-bold">توب أب <span class="text-xs font-medium text-ink-500">إدارة</span></span>
            </a>

            <nav class="mt-7 space-y-1 text-sm">
                @php
                    $links = [
                        ['admin.dashboard', 'لوحة التحكم', 'M3 12l9-8 9 8M5 10v10h14V10'],
                        ['admin.products.index', 'المنتجات', 'M4 7h16v13H4zM4 7l2-3h12l2 3'],
                        ['admin.categories.index', 'الفئات', 'M4 5h7v6H4zM13 5h7v6h-7zM4 13h16v6H4z'],
                        ['admin.codes.index', 'مخزون الأكواد', 'M4 6h16v4H4zM4 14h16v4H4z'],
                        ['admin.orders.index', 'الأوردرات', 'M6 3h12v18l-6-4-6 4z'],
                        ['admin.messages.index', 'رسايل العملاء', 'M4 5h16v14H4zM4 7l8 6 8-6'],
                        ['admin.payments.index', 'بوابات الدفع', 'M2 7h20v10H2zM2 11h20M6 15h2'],
                        ['admin.activity.index', 'سجل العمليات', 'M12 8v4l3 2M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18z'],
                        ['admin.reviews.index', 'التقييمات', 'M12 3l2.9 6 6.6.9-4.8 4.6 1.2 6.5L12 17.8 6.1 21l1.2-6.5L2.5 9.9 9.1 9z'],
                        ['admin.coupons.index', 'الكوبونات', 'M4 8a2 2 0 0 1 2-2h12a2 2 0 0 1 2 2v2a2 2 0 0 0 0 4v2a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2v-2a2 2 0 0 0 0-4zM9 6v12'],
                        ['admin.wallets.index', 'المحافظ', 'M3 7h16a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2zM3 7l2-3h10l2 3M16 13h2'],
                        ['admin.currencies.index', 'العملات', 'M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20zM2 12h20M12 2a15 15 0 0 1 0 20M12 2a15 15 0 0 0 0 20'],
                        ['admin.social.index', 'الدخول الاجتماعي', 'M15 7a4 4 0 1 1-8 0 4 4 0 0 1 8 0zM3 21v-1a6 6 0 0 1 6-6h6a6 6 0 0 1 6 6v1'],
                        ['admin.users.index', 'المستخدمين', 'M16 21v-2a4 4 0 0 0-8 0v2M12 3a4 4 0 1 0 0 8 4 4 0 0 0 0-8z'],
                        ['admin.settings.edit', 'الإعدادات', 'M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM19.4 15a7.9 7.9 0 0 0 0-6l2-1-2-3.4-2 1a8 8 0 0 0-5.2-3l-.2-2h-4l-.2 2a8 8 0 0 0-5.2 3l-2-1L0 8l2 1a7.9 7.9 0 0 0 0 6l-2 1 2 3.4 2-1a8 8 0 0 0 5.2 3l.2 2h4l.2-2a8 8 0 0 0 5.2-3l2 1 2-3.4z'],
                    ];
                @endphp
                @foreach ($links as [$route, $label, $path])
                    <a href="{{ route($route) }}"
                       class="flex items-center gap-3 rounded-xl px-3 py-2.5 {{ request()->routeIs($route) ? 'bg-brand-50 font-medium text-brand-700' : 'text-ink-700 hover:bg-ink-50' }}">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="{{ $path }}" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        {{ $label }}
                    </a>
                @endforeach
            </nav>

            <div class="mt-auto space-y-2 border-t border-ink-100 pt-4 text-sm">
                <a href="{{ route('store.index') }}" class="block rounded-xl px-3 py-2 text-ink-700 hover:bg-ink-50">المتجر</a>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button class="w-full rounded-xl px-3 py-2 text-start text-ink-700 hover:bg-ink-50">خروج</button>
                </form>
            </div>
        </aside>

        <div class="flex min-w-0 flex-1 flex-col">
            <header class="flex h-[60px] items-center gap-4 border-b border-ink-100 bg-white px-5">
                <div>
                    <p class="text-sm font-bold">@yield('heading', 'لوحة التحكم')</p>
                    <p class="text-xs text-ink-500">@yield('subheading', '')</p>
                </div>
                <div class="ms-auto flex items-center gap-3">
                    <span class="badge bg-ink-50 text-ink-700">{{ auth()->user()->name }}</span>
                </div>
            </header>

            {{-- min-w-0 lets the content column shrink: without it a wide table
                 pushes the whole flex row past the viewport and shoves the
                 sidebar off the screen. --}}
            <main class="min-w-0 flex-1 p-5 lg:p-7">
                @if (session('error'))
                    <div class="mb-5 rounded-xl border border-rose-100 bg-rose-50 px-4 py-3 text-sm text-rose-800">{{ session('error') }}</div>
                @endif

                @if (session('status'))
                    <div class="mb-5 rounded-xl border border-emerald-100 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('status') }}</div>
                @endif

                @yield('content')
            </main>
        </div>
    </div>
</body>
</html>
