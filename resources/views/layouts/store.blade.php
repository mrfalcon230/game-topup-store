<!DOCTYPE html>
{{-- The home page carries the dark storefront design; the inner pages (a
     product, the cart, checkout, an account) keep the light surfaces their
     Tailwind cards are written for. One layout, one stylesheet, and the text
     colour follows the page instead of fighting it. --}}
<html lang="ar" dir="rtl" data-theme="{{ $theme ?? 'light' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0A0C12">
    <title>@yield('title', 'بطاقات ألعاب واشتراكات') — توب أب</title>

    @hasSection('meta_description')
        <meta name="description" content="@yield('meta_description')">
    @endif
    <link rel="canonical" href="@yield('canonical', url()->current())">

    <meta property="og:type" content="@yield('og_type', 'website')">
    <meta property="og:site_name" content="توب أب">
    <meta property="og:title" content="@yield('og_title', trim($__env->yieldContent('title', 'بطاقات ألعاب واشتراكات')).' — توب أب')">
    <meta property="og:url" content="@yield('canonical', url()->current())">
    @hasSection('meta_description')
        <meta property="og:description" content="@yield('meta_description')">
    @endif
    @if (trim($__env->yieldContent('og_image')) !== '')
        <meta property="og:image" content="@yield('og_image')">
    @endif
    <meta name="twitter:card" content="summary_large_image">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    {{-- The saved theme is applied before the first paint by a file the CSP
         allows (script-src 'self'), not by an inline script it would block. --}}
    <script src="/theme-init.js"></script>
</head>
{{-- The currency the visitor picked travels as data, not as an inline script:
     the CSP forbids inline scripts, and a blocked script here would leave the
     cart converting in the wrong currency. --}}
<body
    {{-- Alpine needs a scope: without x-data on the body, every @click in the
         storefront is inert and «أضف للسلة» does nothing. --}}
    x-data
    class="tu-app"
    data-topup="{{ json_encode(['currency' => app(\App\Services\CurrencyService::class)->jsConfig()]) }}"
>

    <header class="tu-hd">
        <div class="tu-wrap tu-hd__row">
            <a href="{{ route('store.index') }}" class="tu-brand">
                <span class="tu-brand__mark">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v11M7.5 9.5L12 14l4.5-4.5M5 20h14"/></svg>
                </span>
                <span>توب أب</span>
            </a>

            <div class="tu-hd__search">
                <form action="{{ route('store.index') }}" method="GET" class="tu-search">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.6-3.6"/></svg>
                    <input type="search" name="q" value="{{ request('q') }}" placeholder="ابحث عن بطاقة، لعبة، أو منصة" aria-label="بحث">
                </form>
            </div>

            <div class="tu-hd__side">
                <button type="button" class="tu-ic tu-ic--only-mobile" aria-label="بحث">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.6-3.6"/></svg>
                </button>

                @php($__rates = app(\App\Services\CurrencyService::class)->enabledRates())
                @if (count($__rates) > 1)
                    <form method="POST" action="{{ route('currency.update') }}">
                        @csrf
                        <label class="sr-only" for="currency-switch">العملة</label>
                        <select id="currency-switch" name="code" data-autosubmit class="tu-lang">
                            @foreach ($__rates as $__rate)
                                <option value="{{ $__rate->code->value }}" @selected($__rate->code === app(\App\Services\CurrencyService::class)->current())>{{ $__rate->code->value }}</option>
                            @endforeach
                        </select>
                    </form>
                @else
                    <span class="tu-lang"><b>EGP</b></span>
                @endif

                <button type="button" class="tu-ic tu-theme" aria-label="تبديل الوضع" data-theme-toggle>
                    <svg class="tu-theme__moon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M20 14.5A8.5 8.5 0 1 1 9.5 4a6.8 6.8 0 0 0 10.5 10.5z"/></svg>
                    <svg class="tu-theme__sun" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><circle cx="12" cy="12" r="4.2"/><path d="M12 2.5v2M12 19.5v2M2.5 12h2M19.5 12h2M5.2 5.2l1.4 1.4M17.4 17.4l1.4 1.4M18.8 5.2l-1.4 1.4M6.6 17.4l-1.4 1.4"/></svg>
                </button>

                <a href="{{ route('cart.index') }}" class="tu-ic tu-cart" aria-label="السلة">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M3 4h2l2.4 11.2A2 2 0 0 0 9.4 17h8.3a2 2 0 0 0 1.9-1.6L21 8H6"/><circle cx="10" cy="20" r="1.2"/><circle cx="18" cy="20" r="1.2"/></svg>
                    <span class="tu-cart__n" x-show="$store.cart.count > 0" x-text="$store.cart.count">2</span>
                </a>

                @auth
                    @if (auth()->user()->isAdmin())
                        <a href="{{ route('admin.dashboard') }}" class="tu-btn tu-btn--ghost" style="height:36px;font-size:14px">لوحة التحكم</a>
                    @endif
                    <a href="{{ route('account.show') }}" class="tu-ic tu-ic--only-mobile" aria-label="حسابي">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="4"/><path d="M4 21v-1a6 6 0 0 1 6-6h4a6 6 0 0 1 6 6v1"/></svg>
                    </a>
                    <a href="{{ route('account.show') }}" class="tu-btn tu-btn--ghost" style="height:36px;font-size:14px">حسابي</a>
                @else
                    <a href="{{ route('login') }}" class="tu-ic tu-ic--only-mobile" aria-label="دخول">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="4"/><path d="M4 21v-1a6 6 0 0 1 6-6h4a6 6 0 0 1 6 6v1"/></svg>
                    </a>
                    <a href="{{ route('login') }}" class="tu-btn tu-btn--ghost" style="height:36px;font-size:14px">دخول</a>
                @endauth
            </div>
        </div>

        <div class="tu-wrap">
            {{-- The menu is the category tree from the admin panel: a root and
                 its children, in the order the panel sets. Nothing here is a
                 hand-written list. --}}
            <nav class="tu-cats">
                <a href="{{ route('store.index') }}" class="is-on">كل البطاقات</a>
                @foreach ($menu as $root)
                    <a href="{{ route('store.index') }}?category={{ urlencode($root->slug) }}">{{ $root->name }}</a>
                    @foreach ($root->children as $child)
                        <a href="{{ route('store.index') }}?category={{ urlencode($child->slug) }}" class="tu-cat-sub">{{ $child->name }}</a>
                    @endforeach
                @endforeach
                <a href="{{ route('store.index') }}#how">إزاي بتشتغل</a>
            </nav>
        </div>
    </header>

    {{-- The home page starts with its banner, which sits right under the header;
         every other page needs room for its own title. --}}
    <main class="{{ request()->routeIs('store.index') ? '' : 'pt-8' }}">
        @yield('content')
    </main>

    <footer class="tu-ft">
        <div class="tu-wrap">
            <div class="tu-ft__cols">
                <div class="tu-ft__col">
                    <p class="tu-ft__brand">
                        <span class="tu-brand__mark">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v11M7.5 9.5L12 14l4.5-4.5M5 20h14"/></svg>
                        </span>
                        توب أب
                    </p>
                    <p class="tu-ft__note" style="margin-top:8px">بطاقات ألعاب واشتراكات رقمية بكود فوري، بأي عملة تختارها.</p>
                </div>

                <div class="tu-ft__col">
                    <p class="tu-ft__h">المتجر
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M6 9l6 6 6-6"/></svg>
                    </p>
                    <div class="tu-ft__links">
                        @foreach ($menu as $root)
                            <a href="{{ route('store.index') }}?category={{ urlencode($root->slug) }}">{{ $root->name }}</a>
                            @foreach ($root->children as $child)
                                <a href="{{ route('store.index') }}?category={{ urlencode($child->slug) }}">{{ $child->name }}</a>
                            @endforeach
                        @endforeach
                    </div>
                </div>

                <div class="tu-ft__col">
                    <p class="tu-ft__h">المساعدة
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M6 9l6 6 6-6"/></svg>
                    </p>
                    <div class="tu-ft__links">
                        <a href="{{ route('pages.about') }}">من نحن</a>
                        <a href="{{ route('pages.refunds') }}">سياسة الاسترجاع</a>
                        <a href="{{ route('pages.terms') }}">شروط الاستخدام</a>
                        <a href="{{ route('pages.privacy') }}">سياسة الخصوصية</a>
                        <a href="{{ route('pages.faq') }}">الأسئلة الشائعة</a>
                        <a href="{{ route('pages.contact') }}">تواصل معنا</a>
                    </div>
                </div>

                <div class="tu-ft__col">
                    <p class="tu-ft__h">الدفع
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M6 9l6 6 6-6"/></svg>
                    </p>
                    <div class="tu-ft__links">
                        <a href="{{ route('pages.faq') }}">إنستاباي</a>
                        <a href="{{ route('pages.faq') }}">فودافون كاش</a>
                        <a href="{{ route('pages.faq') }}">فيزا / ماستركارد</a>
                    </div>
                </div>
            </div>

            <div class="tu-ft__pay">
                <span class="tu-pay">InstaPay</span>
                <span class="tu-pay">فودافون كاش</span>
                <span class="tu-pay">
                    <svg viewBox="0 0 24 24" fill="currentColor" aria-label="Visa"><path d="{{ 'M9.112 8.262L5.97 15.758H3.92L2.374 9.775c-.094-.368-.175-.503-.461-.658C1.447 8.864.677 8.627 0 8.479l.046-.217h3.3a.904.904 0 01.894.764l.817 4.338 2.018-5.102zm8.033 5.049c.008-1.979-2.736-2.088-2.717-2.972.006-.269.262-.555.822-.628a3.66 3.66 0 011.913.336l.34-1.59a5.207 5.207 0 00-1.814-.333c-1.917 0-3.266 1.02-3.278 2.479-.012 1.079.963 1.68 1.698 2.04.756.367 1.01.603 1.006.931-.005.504-.602.725-1.16.734-.975.015-1.54-.263-1.992-.473l-.351 1.642c.453.208 1.289.39 2.156.398 2.037 0 3.37-1.006 3.377-2.564m5.061 2.447H24l-1.565-7.496h-1.656a.883.883 0 00-.826.55l-2.909 6.946h2.036l.405-1.12h2.488zm-2.163-2.656l1.02-2.815.588 2.815zm-8.16-4.84l-1.603 7.496H8.34l1.605-7.496z' }}"/></svg>
                </span>
                <span class="tu-pay">
                    <svg viewBox="0 0 24 24" fill="currentColor" aria-label="Mastercard"><path d="{{ 'M11.343 18.031c.058.049.12.098.181.146-1.177.783-2.59 1.238-4.107 1.238C3.32 19.416 0 16.096 0 12c0-4.095 3.32-7.416 7.416-7.416 1.518 0 2.931.456 4.105 1.238-.06.051-.12.098-.165.15C9.6 7.489 8.595 9.688 8.595 12c0 2.311 1.001 4.51 2.748 6.031zm5.241-13.447c-1.52 0-2.931.456-4.105 1.238.06.051.12.098.165.15C14.4 7.489 15.405 9.688 15.405 12c0 2.31-1.001 4.507-2.748 6.031-.058.049-.12.098-.181.146 1.177.783 2.588 1.238 4.107 1.238C20.68 19.416 24 16.096 24 12c0-4.094-3.32-7.416-7.416-7.416zM12 6.174c-.096.075-.189.15-.28.231C10.156 7.764 9.169 9.765 9.169 12c0 2.236.987 4.236 2.551 5.595.09.08.185.158.28.232.096-.074.189-.152.28-.232 1.563-1.359 2.551-3.359 2.551-5.595 0-2.235-.987-4.236-2.551-5.595-.09-.08-.184-.156-.28-.231z' }}"/></svg>
                </span>
                <span class="tu-pay">فوري</span>
            </div>

            <p class="tu-ft__note">© {{ date('Y') }} توب أب. الأسعار بتتحوّل لعملتك وقت العرض، والدفع بالعملة اللي بتظهرلك في صفحة الدفع.</p>
        </div>
    </footer>

</body>
</html>
