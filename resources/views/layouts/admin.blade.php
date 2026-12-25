<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', __('admin.nav.dashboard')) — توب أب</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="ad min-h-screen overflow-x-hidden bg-ink-50">
    <div class="ad-shell flex min-h-screen">
        <aside class="ad-side hidden w-[280px] shrink-0 flex-col border-e border-ink-100 p-4 lg:flex">
            <a href="{{ route('admin.dashboard') }}" class="flex items-center gap-2.5">
                <span class="grid h-9 w-9 place-items-center rounded-xl bg-ink-900 text-white">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 7h16M4 12h16M4 17h10" stroke-linecap="round"/></svg>
                </span>
                <span class="text-base font-bold">توب أب <span class="text-xs font-medium text-ink-500">إدارة</span></span>
            </a>

            {{-- Cards, not lines of text: a menu you scan by shape. Four short
                 groups, each one a card with its own heading, and the current
                 screen carries a bar on its edge as well as a tint — a tint
                 alone is invisible to anyone who cannot separate those two
                 greens. --}}
            <nav class="ad-nav mt-6" aria-label="أقسام الإدارة">
                @php
                    $groups = [
                        __('admin.nav.group_store') => [
                            ['admin.dashboard', __('admin.nav.dashboard'), 'M3 12l9-8 9 8M5 10v10h14V10'],
                            ['admin.products.index', __('admin.nav.products'), 'M4 7h16v13H4zM4 7l2-3h12l2 3'],
                            ['admin.categories.index', __('admin.nav.categories'), 'M4 5h7v6H4zM13 5h7v6h-7zM4 13h16v6H4z'],
                            ['admin.codes.index', __('admin.nav.codes'), 'M4 6h16v4H4zM4 14h16v4H4z'],
                        ],
                        __('admin.nav.group_ops') => [
                            ['admin.orders.index', __('admin.nav.orders'), 'M6 3h12v18l-6-4-6 4z'],
                            ['admin.messages.index', __('admin.nav.messages'), 'M4 5h16v14H4zM4 7l8 6 8-6'],
                            ['admin.payments.index', __('admin.nav.payments'), 'M2 7h20v10H2zM2 11h20M6 15h2'],
                            ['admin.manual-payments.index', __('admin.nav.manual_payments'), 'M4 6h16v12H4zM4 10h16M8 15h3'],
                            ['admin.receipts.index', __('admin.nav.receipts'), 'M6 3h12v18l-6-4-6 4zM9 8h6M9 12h6'],
                            ['admin.wallets.index', __('admin.nav.wallets'), 'M3 7h16a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2zM3 7l2-3h10l2 3M16 13h2'],
                            ['admin.coupons.index', __('admin.nav.coupons'), 'M4 8a2 2 0 0 1 2-2h12a2 2 0 0 1 2 2v2a2 2 0 0 0 0 4v2a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2v-2a2 2 0 0 0 0-4zM9 6v12'],
                            ['admin.reviews.index', __('admin.nav.reviews'), 'M12 3l2.9 6 6.6.9-4.8 4.6 1.2 6.5L12 17.8 6.1 21l1.2-6.5L2.5 9.9 9.1 9z'],
                        ],
                        __('admin.nav.group_system') => [
                            ['admin.users.index', __('admin.nav.users'), 'M16 21v-2a4 4 0 0 0-8 0v2M12 3a4 4 0 1 0 0 8 4 4 0 0 0 0-8z'],
                            ['admin.currencies.index', __('admin.nav.currencies'), 'M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20zM2 12h20M12 2a15 15 0 0 1 0 20M12 2a15 15 0 0 0 0 20'],
                            ['admin.social.index', __('admin.nav.social'), 'M15 7a4 4 0 1 1-8 0 4 4 0 0 1 8 0zM3 21v-1a6 6 0 0 1 6-6h6a6 6 0 0 1 6 6v1'],
                            ['admin.activity.index', __('admin.nav.activity'), 'M12 8v4l3 2M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18z'],
                            ['admin.notifications.edit', __('admin.nav.notifications'), 'M18 8a6 6 0 1 0-12 0c0 7-3 9-3 9h18s-3-2-3-9M13.7 21a2 2 0 0 1-3.4 0'],
                            ['admin.settings.edit', __('admin.nav.settings'), 'M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM19.4 15a7.9 7.9 0 0 0 0-6l2-1-2-3.4-2 1a8 8 0 0 0-5.2-3l-.2-2h-4l-.2 2a8 8 0 0 0-5.2 3l-2-1L0 8l2 1a7.9 7.9 0 0 0 0 6l-2 1 2 3.4 2-1a8 8 0 0 0 5.2 3l.2 2h4l.2-2a8 8 0 0 0 5.2-3l2 1 2-3.4z'],
                        ],
                    ];
                    // An addon adds its own link here; the screen itself is
                    // registered by the addons provider, not typed into the
                    // layout, so a shop with no addons still gets it.
                    $groups = app(\App\Addons\AddonManager::class)->apply('admin.menu', $groups, ['user' => auth()->user()]);
                @endphp

                @foreach ($groups as $title => $links)
                    <div class="ad-nav__group">
                        <p class="ad-nav__h">{{ $title }}</p>

                        @foreach ($links as [$route, $label, $path])
                            @php($__on = request()->routeIs($route))
                            <a href="{{ route($route) }}" class="ad-nav__item {{ $__on ? 'is-on' : '' }}"
                               @if ($__on) aria-current="page" @endif>
                                <span class="ad-nav__ico">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="{{ $path }}" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                </span>
                                <span class="ad-nav__label">{{ $label }}</span>
                            </a>
                        @endforeach
                    </div>
                @endforeach
            </nav>

            <div class="mt-auto space-y-2 border-t border-ink-100 pt-4 text-sm">
                <a href="{{ route('store.index') }}" class="block rounded-xl px-3 py-2 text-ink-700 hover:bg-ink-50">المتجر</a>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button class="w-full rounded-xl px-3 py-2 text-start text-ink-700 hover:bg-ink-50">{{ __('shop.nav.logout') }}</button>
                </form>
            </div>
        </aside>

        <div class="flex min-w-0 flex-1 flex-col">
            <header class="flex h-[60px] items-center gap-3 border-b border-ink-100 bg-white px-5">
                {{-- Below lg the sidebar is hidden, so the panel needs its own
                     way in: 15 links were unreachable on a phone. --}}
                <button type="button" class="ad-menu-btn lg:hidden" aria-label="قائمة الإدارة" aria-expanded="false" data-admin-menu-toggle>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
                </button>
                <div>
                    {{-- The screen's one h1: every admin page names itself here,
                         so a reader (and a screen reader) always lands on it. --}}
                    <h1 class="text-xl font-bold">@yield('heading', __('admin.nav.dashboard'))</h1>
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

            <footer class="border-t border-ink-100 px-5 py-3 text-xs text-ink-500">
                <a href="https://wa.me/201060685176" target="_blank" rel="noopener noreferrer"
                   class="tu-credit__dev" aria-label="{{ __('shop.footer.developer_aria') }}">Developed by Mahmoud Gamal</a>
            </footer>
        </div>
    </div>
    <button type="button" class="tu-totop" data-to-top hidden aria-hidden="true" aria-label="ارجع لفوق">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 19V5"/><path d="M5 12l7-7 7 7"/></svg>
    </button>

    @include('partials.confirm-dialog')
</body>
</html>
