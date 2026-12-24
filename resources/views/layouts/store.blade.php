<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'توب أب') — متجر الشحن الرقمي</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
{{-- The currency the visitor picked travels as data, not as an inline script:
     the CSP forbids inline scripts, and a blocked script here would leave the
     cart converting in the wrong currency. --}}
<body
    class="min-h-screen"
    x-data
    data-topup="{{ json_encode(['currency' => app(\App\Services\CurrencyService::class)->jsConfig()]) }}"
>
    <header class="sticky top-0 z-30 border-b border-ink-100 bg-white/90 backdrop-blur">
        <div class="mx-auto flex h-16 max-w-6xl items-center gap-6 px-5">
            <a href="{{ route('store.index') }}" class="flex items-center gap-2.5">
                <span class="grid h-9 w-9 place-items-center rounded-xl bg-brand-600 text-white">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 7h16M4 12h16M4 17h10" stroke-linecap="round"/></svg>
                </span>
                <span class="text-lg font-bold tracking-tight">توب أب</span>
            </a>

            <nav class="hidden items-center gap-1 text-sm text-ink-700 md:flex">
                <a href="{{ route('store.index') }}" class="rounded-lg px-3 py-2 hover:bg-ink-50">المنتجات</a>
                <a href="{{ route('store.index') }}#platforms" class="rounded-lg px-3 py-2 hover:bg-ink-50">المنصات</a>
                <a href="{{ route('cart.index') }}" class="rounded-lg px-3 py-2 hover:bg-ink-50">السلة</a>
            </nav>

            <div class="ms-auto flex items-center gap-2">
                @php($currencyRows = app(\App\Services\CurrencyService::class)->enabledRates())
                @if (count($currencyRows) > 1)
                    <form method="POST" action="{{ route('currency.update') }}" class="hidden sm:block">
                        @csrf
                        <label class="sr-only" for="currency-switch">العملة</label>
                        <select
                            id="currency-switch"
                            name="code"
                            class="rounded-xl border border-ink-100 bg-white px-2.5 py-2 text-xs font-medium text-ink-700 outline-none focus:border-brand-500"
                        >
                            @foreach ($currencyRows as $currencyRow)
                                <option value="{{ $currencyRow->code->value }}" @selected($currencyRow->code === app(\App\Services\CurrencyService::class)->current())>
                                    {{ $currencyRow->code->value }} · {{ $currencyRow->code->symbol() }}
                                </option>
                            @endforeach
                        </select>
                    </form>
                @endif

                <a href="{{ route('cart.index') }}" class="btn-ghost relative">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M3 4h2l2.4 11.2A2 2 0 0 0 9.35 17h8.3a2 2 0 0 0 1.95-1.57L21 8H6" stroke-linecap="round" stroke-linejoin="round"/><circle cx="10" cy="20" r="1"/><circle cx="18" cy="20" r="1"/></svg>
                    السلة
                    <span x-show="$store.cart.count > 0" x-text="$store.cart.count" class="grid h-5 min-w-5 place-items-center rounded-full bg-brand-600 px-1 text-[11px] font-bold text-white"></span>
                </a>

                @auth
                    <a href="{{ route('account.show') }}" class="btn-ghost">حسابي</a>
                    @if (auth()->user()->isAdmin())
                        <a href="{{ route('admin.dashboard') }}" class="btn-primary">لوحة التحكم</a>
                    @endif
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button class="btn-ghost">خروج</button>
                    </form>
                @else
                    <a href="{{ route('login') }}" class="btn-primary">دخول</a>
                @endauth
            </div>
        </div>
    </header>

    <main class="mx-auto max-w-6xl px-5 py-8">
        @yield('content')
    </main>

    <footer class="mt-12 border-t border-ink-100 bg-white">
        <div class="mx-auto flex max-w-6xl flex-col gap-2 px-5 py-8 text-sm text-ink-500 md:flex-row md:items-center">
            <p>© {{ date('Y') }} توب أب — شحن ألعاب وبطاقات رقمية.</p>
            <p class="md:ms-auto">الدفع مؤمّن، والتسليم فوري بعد تأكيد الدفع.</p>
        </div>
    </footer>
</body>
</html>
