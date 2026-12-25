<!DOCTYPE html>
{{-- The home page carries the dark storefront design; the inner pages (a
     product, the cart, checkout, an account) keep the light surfaces their
     Tailwind cards are written for. One layout, one stylesheet, and the text
     colour follows the page instead of fighting it. --}}
@php
    // The theme is one attribute on <html>; every colour comes from its token
    // file. ?theme= exists for the admin preview only.
    $__all = config('themes.available', []);
    $__themes = array_keys($__all);
    $__theme = $theme ?? request()->query('theme') ?? \App\Models\Setting::get('theme', config('themes.default', 'classic'));
    $__theme = in_array($__theme, $__themes, true) ? $__theme : config('themes.default', 'classic');

    // The visitor may switch light and dark; the family the shop was set to is
    // the one they stay in, so a bright shop turns neon, not premium.
    $__family = $__all[$__theme]['family'] ?? 'classic';
    $__pair = ['light' => null, 'dark' => null];
    foreach ($__all as $__key => $__meta) {
        if (($__meta['family'] ?? 'classic') === $__family) {
            $__pair[$__meta['mode'] ?? 'light'] = $__key;
        }
    }
    $__pair['light'] ??= $__theme;
    $__pair['dark'] ??= $__theme;
@endphp
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ config('app.dir', \App\Support\Locales::isRtl(app()->getLocale()) ? 'rtl' : 'ltr') }}"
      data-theme="{{ $__theme }}" data-theme-light="{{ $__pair['light'] }}" data-theme-dark="{{ $__pair['dark'] }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0A0C12">
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <link rel="icon" href="/favicon.ico" sizes="32x32">
    <link rel="apple-touch-icon" href="/apple-touch-icon.png">
    <link rel="manifest" href="/site.webmanifest">

    {{-- The two files the first screen needs: the Arabic text face and the
         banner image. Everything else can arrive a beat later. --}}
    <link rel="preload" href="/fonts/IBMPlexSansArabic-400-arabic.woff2" as="font" type="font/woff2" crossorigin>
    {{-- 600 and 700 carry the headings and every price; on a slow connection
         they were still loading at first paint. --}}
    <link rel="preload" href="/fonts/IBMPlexSansArabic-600-arabic.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="/fonts/IBMPlexSansArabic-700-arabic.woff2" as="font" type="font/woff2" crossorigin>
    @hasSection('preload_image')
        <link rel="preload" href="@yield('preload_image')" as="image" fetchpriority="high">
    @endif
    <title>@yield('title', __('shop.tagline')) — {{ __('shop.brand') }}</title>

    <meta name="description" content="@yield('meta_description', __('shop.hero.sub'))">
    <link rel="canonical" href="@yield('canonical', url()->current())">

    <meta property="og:type" content="@yield('og_type', 'website')">
    <meta property="og:site_name" content="{{ __('shop.brand') }}">
    <meta property="og:title" content="@yield('og_title', trim($__env->yieldContent('title', __('pages.layout.og_title_default'))).' — '.__('shop.brand'))">
    <meta property="og:url" content="@yield('canonical', url()->current())">
    @hasSection('meta_description')
        <meta property="og:description" content="@yield('meta_description')">
    @endif
    <meta property="og:image" content="@yield('og_image', asset('images/hero-games.webp'))">
    <meta property="og:locale" content="{{ str_replace('-', '_', app()->getLocale() === 'ar' ? 'ar_EG' : 'en_US') }}">
    <meta name="twitter:title" content="@yield('og_title', trim($__env->yieldContent('title', __('pages.layout.og_title_default'))).' — '.__('shop.brand'))">
    <meta name="twitter:description" content="@yield('meta_description', __('pages.layout.meta_description_default'))">
    <meta name="twitter:image" content="@yield('og_image', asset('images/hero-games.webp'))">
    <meta name="twitter:card" content="summary_large_image">
    {{-- The hero is the LCP element on the home page. Preloading it means the
         browser starts the download while it is still reading the CSS, instead
         of after the stylesheet resolves. --}}
    @if (request()->routeIs('store.index'))
        <link rel="preload" as="image" href="/images/hero-games.webp" type="image/webp" media="(min-width: 641px)">
        <link rel="preload" as="image" href="/images/hero-games-mobile.webp" type="image/webp" media="(max-width: 640px)">
    @endif

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    {{-- Before the first paint: a saved choice, else the device's own. Without
         this the page paints the admin's theme and then swaps, which is a
         flash and a layout shift. --}}
    <script nonce="{{ request()->attributes->get('csp_nonce') }}">try{var r=document.documentElement,s=localStorage.getItem('tu.mode'),m=s||(window.matchMedia&&window.matchMedia('(prefers-color-scheme: dark)').matches?'dark':'light');r.dataset.theme=m==='dark'?r.dataset.themeDark:r.dataset.themeLight;}catch(e){}</script>
    @include('partials.theme-tokens')
    {{-- The saved theme is applied before the first paint by a file the CSP
         allows (script-src 'self'), not by an inline script it would block. --}}
    {{-- Inline, with the page's own nonce: a 619-byte file still costs a
         round trip before the first paint, and this has to run before it. --}}
    <script nonce="{{ request()->attributes->get('csp_nonce') }}">try{var t=localStorage.getItem('tu.theme');if(t==='light'||t==='dark'){document.documentElement.dataset.theme=t;}}catch(e){}</script>
    {{-- Who the shop is and how to search it, once per page: the same two blocks
         on every URL, so a crawler never has to guess the site name. --}}
    <script type="application/ld+json" nonce="{{ request()->attributes->get('csp_nonce') }}">{{-- Unescaped on purpose: json_encode with JSON_HEX_TAG|JSON_HEX_AMP escapes < > & --}} {!! json_encode([
        '@context' => 'https://schema.org',
        '@graph' => [
            [
                '@type' => 'Organization',
                '@id' => url('/').'#organization',
                'name' => __('shop.brand'),
                'url' => url('/'),
                'logo' => asset('img/brands/playstation.webp'),
            ],
            [
                '@type' => 'WebSite',
                '@id' => url('/').'#website',
                'url' => url('/'),
                'name' => __('shop.brand'),
                'inLanguage' => str_replace('_', '-', app()->getLocale() === 'ar' ? 'ar-EG' : 'en-US'),
                'publisher' => ['@id' => url('/').'#organization'],
                'potentialAction' => [
                    '@type' => 'SearchAction',
                    'target' => url('/').'?q={search_term_string}',
                    'query-input' => 'required name=search_term_string',
                ],
            ],
        ],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
</head>
{{-- The currency the visitor picked travels as data, not as an inline script:
     the CSP forbids inline scripts, and a blocked script here would leave the
     cart converting in the wrong currency. --}}
<body
    class="tu-app"
    data-topup="{{ json_encode(['currency' => app(\App\Services\CurrencyService::class)->jsConfig()]) }}"
>

    <header class="tu-hd">
        <div class="tu-wrap tu-hd__row">
            {{-- On a phone the category row is a drawer behind this button: the
                 sideways strip it used to be was never found. --}}
            <button type="button" class="tu-ic tu-ic--only-mobile" data-cats-toggle
                    aria-expanded="false" aria-controls="store-menu" aria-label="{{ __('shop.nav.menu') }}">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
            </button>

            <a href="{{ route('store.index') }}" class="tu-brand">
                <span class="tu-brand__mark">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v11M7.5 9.5L12 14l4.5-4.5M5 20h14"/></svg>
                </span>
                <span>{{ __('shop.brand') }}</span>
            </a>

            <div class="tu-hd__search">
                <form action="{{ route('store.index') }}" method="GET" class="tu-search">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.6-3.6"/></svg>
                    <input type="search" name="q" value="{{ request('q') }}" placeholder="{{ __('shop.nav.search') }}" aria-label="{{ __('pages.layout.search') }}">
                </form>
            </div>

            <div class="tu-hd__side">
                <button type="button" class="tu-ic tu-ic--only-mobile" aria-label="{{ __('pages.layout.search') }}" data-search-toggle aria-expanded="false">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.6-3.6"/></svg>
                </button>

                @php
                    $__rates = app(\App\Services\CurrencyService::class)->enabledRates();
                @endphp
                @if (count($__rates) > 1)
                    <form method="POST" action="{{ route('currency.update') }}">
                        @csrf
                        <label class="sr-only" for="currency-switch">{{ __('shop.nav.currency') }}</label>
                        <select id="currency-switch" name="code" data-autosubmit class="tu-lang">
                            @foreach ($__rates as $__rate)
                                <option value="{{ $__rate->code->value }}" @selected($__rate->code === app(\App\Services\CurrencyService::class)->current())>{{ $__rate->code->value }}</option>
                            @endforeach
                        </select>
                    </form>
                @else
                    <span class="tu-lang"><b>EGP</b></span>
                @endif

                {{-- Arabic / English. A real link, so it works before any script
                     and can be opened in a new tab. --}}
                <details class="tu-locale">
                    <summary class="tu-locale__now" aria-label="{{ __('shop.nav.language') }}">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c2.5 2.6 3.8 5.7 3.8 9S14.5 18.4 12 21c-2.5-2.6-3.8-5.7-3.8-9S9.5 5.6 12 3z"/></svg>
                        <b>{{ strtoupper(str_replace('_', '-', app()->getLocale())) }}</b>
                    </summary>
                    <div class="tu-locale__list" role="group" aria-label="{{ __('shop.nav.language') }}">
                        @foreach (\App\Support\Locales::codes() as $__code)
                            <a href="{{ route('locale.update', $__code) }}"
                               class="tu-locale__opt {{ app()->getLocale() === $__code ? 'is-on' : '' }}"
                               hreflang="{{ $__code }}"
                               @if (app()->getLocale() === $__code) aria-current="true" @endif>{{ \App\Support\Locales::name($__code) }}</a>
                        @endforeach
                    </div>
                </details>

                <button type="button" class="tu-ic tu-theme" aria-label="{{ __('shop.nav.theme') }}" data-theme-toggle>
                    <svg class="tu-theme__moon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M20 14.5A8.5 8.5 0 1 1 9.5 4a6.8 6.8 0 0 0 10.5 10.5z"/></svg>
                    <svg class="tu-theme__sun" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><circle cx="12" cy="12" r="4.2"/><path d="M12 2.5v2M12 19.5v2M2.5 12h2M19.5 12h2M5.2 5.2l1.4 1.4M17.4 17.4l1.4 1.4M18.8 5.2l-1.4 1.4M6.6 17.4l-1.4 1.4"/></svg>
                </button>

                <a href="{{ route('cart.index') }}" class="tu-ic tu-cart" aria-label="{{ __('shop.nav.cart') }}">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M3 4h2l2.4 11.2A2 2 0 0 0 9.4 17h8.3a2 2 0 0 0 1.9-1.6L21 8H6"/><circle cx="10" cy="20" r="1.2"/><circle cx="18" cy="20" r="1.2"/></svg>
                    <span class="tu-cart__n" data-cart-count hidden>0</span>
                </a>

                @auth
                    @if (auth()->user()->isAdmin())
                        {{-- The text button hides on a phone, so the admin keeps an
                             icon to the panel instead of losing the link. --}}
                        <a href="{{ route('admin.dashboard') }}" class="tu-ic tu-ic--only-mobile" aria-label="{{ __('pages.layout.dashboard') }}">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/></svg>
                        </a>
                        <a href="{{ route('admin.dashboard') }}" class="tu-btn tu-btn--ghost tu-hd__text" data-compact>{{ __('pages.layout.dashboard') }}</a>
                    @endif
                    <a href="{{ route('account.show') }}" class="tu-ic tu-ic--only-mobile" aria-label="{{ __('shop.nav.account') }}">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="4"/><path d="M4 21v-1a6 6 0 0 1 6-6h4a6 6 0 0 1 6 6v1"/></svg>
                    </a>
                    <a href="{{ route('account.show') }}" class="tu-btn tu-btn--ghost tu-hd__text" data-compact>{{ __('shop.nav.account') }}</a>
                @else
                    <a href="{{ route('login') }}" class="tu-ic tu-ic--only-mobile" aria-label="{{ __('shop.nav.login') }}">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="4"/><path d="M4 21v-1a6 6 0 0 1 6-6h4a6 6 0 0 1 6 6v1"/></svg>
                    </a>
                    <a href="{{ route('login') }}" class="tu-btn tu-btn--ghost tu-hd__text" data-compact>{{ __('shop.nav.login') }}</a>
                @endauth
            </div>
        </div>

        <div class="tu-wrap">
            {{-- The menu is the category tree from the admin panel: a root and
                 its children, in the order the panel sets. Nothing here is a
                 hand-written list. --}}
            <nav class="tu-cats" id="store-menu" aria-label="{{ __('shop.nav.menu') }}">
                <a href="{{ route('store.index') }}" class="is-on">{{ __('shop.nav.all_cards') }}</a>
                @foreach ($menu as $root)
                    <a href="{{ route('store.index') }}?category={{ urlencode($root->slug) }}">{{ $root->name }}</a>
                    @foreach ($root->children as $child)
                        <a href="{{ route('store.index') }}?category={{ urlencode($child->slug) }}" class="tu-cat-sub">{{ $child->name }}</a>
                    @endforeach
                @endforeach
                <a href="{{ route('store.index') }}#how">{{ __('shop.nav.how_it_works') }}</a>
            </nav>
        </div>
    </header>

    {{-- The home page starts with its banner, which sits right under the header;
         every other page needs room for its own title. --}}
    @php
        // Pages that bring their own wrapper (the home page and the account
        // dashboard) keep it; every other page gets the store's own container,
        // so a form never runs edge to edge on a wide screen.
        $__ownsWrap = request()->routeIs('store.index') || request()->routeIs('account.show');
    @endphp
    <main class="{{ request()->routeIs('store.index') ? '' : 'pt-8' }}">
        @if ($__ownsWrap)
            @yield('content')
        @else
            <div class="tu-wrap pb-12">
                @yield('content')
            </div>
        @endif
    </main>

    {{-- Small and orderly, like a shop that has been open for years: one brand
         column, four short link columns, and a thin bar under them with the
         legal links and the payment methods. It used to be a tall block with a
         proof list and a call to action, which pushed the page to 4000px. --}}
    <footer class="tu-ft">
        <div class="tu-wrap">
            <div class="tu-ft__grid">
                <div class="tu-ft__brand-block">
                    <p class="tu-ft__brand">
                        <span class="tu-brand__mark">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v11M7.5 9.5L12 14l4.5-4.5M5 20h14"/></svg>
                        </span>
                        {{ __('shop.brand') }}
                    </p>
                    <p class="tu-ft__lede">{{ __('shop.footer.blurb') }}</p>
                </div>

                <nav class="tu-ft__links" aria-label="{{ __('pages.layout.footer_shop_aria') }}">
                    <p class="tu-ft__h">{{ __('shop.footer.shop') }}</p>
                    @foreach ($menu->take(5) as $root)
                        <a href="{{ route('store.index') }}?category={{ urlencode($root->slug) }}">{{ $root->name }}</a>
                    @endforeach
                    <a href="{{ route('store.index') }}">{{ __('shop.nav.all_cards') }}</a>
                </nav>

                <nav class="tu-ft__links" aria-label="{{ __('pages.layout.footer_account_aria') }}">
                    <p class="tu-ft__h">{{ __('shop.footer.account') }}</p>
                    <a href="{{ route('account.show') }}">{{ __('shop.footer.account') }}</a>
                    <a href="{{ route('account.orders') }}">{{ __('shop.footer.orders') }}</a>
                    <a href="{{ route('cart.index') }}">{{ __('shop.footer.cart') }}</a>
                    <a href="{{ route('track.show') }}">{{ __('shop.footer.track') }}</a>
                </nav>

                <nav class="tu-ft__links" aria-label="{{ __('pages.layout.footer_help_aria') }}">
                    <p class="tu-ft__h">{{ __('shop.footer.help') }}</p>
                    <a href="{{ route('pages.faq') }}">{{ __('shop.footer.faq') }}</a>
                    <a href="{{ route('pages.refunds') }}">{{ __('pages.static.links.refunds') }}</a>
                    <a href="{{ route('pages.contact') }}">{{ __('shop.footer.contact') }}</a>
                </nav>

                <nav class="tu-ft__links" aria-label="{{ __('pages.layout.footer_about_aria') }}">
                    <p class="tu-ft__h">{{ __('pages.layout.footer_about_heading') }}</p>
                    <a href="{{ route('pages.about') }}">{{ __('shop.footer.about_us') }}</a>
                    <a href="{{ route('pages.terms') }}">{{ __('shop.footer.terms') }}</a>
                    <a href="{{ route('pages.privacy') }}">{{ __('shop.footer.privacy') }}</a>
                    <a href="{{ route('pages.security') }}">{{ __('shop.footer.security') }}</a>
                </nav>
            </div>

            @php
                // Only the gateways that can actually take money right now. The
                // footer used to print InstaPay, Vodafone Cash and Fawry as
                // fixed badges whether or not any of them was live.
                $__liveGateways = app(\App\Payments\PaymentGatewayManager::class)->available();
            @endphp

            <div class="tu-ft__bar">
                <p>
                    {{ __('pages.layout.rights_line', ['year' => date('Y'), 'brand' => __('shop.brand')]) }}
                    {{-- The name stays in Latin letters in every language: a name is a name. --}}
                    <span class="tu-credit">
                        <a href="https://wa.me/201060685176" target="_blank" rel="noopener noreferrer"
                           aria-label="{{ __('shop.footer.developer_aria') }}">Developed by Mahmoud Gamal</a>
                    </span>
                </p>

                @if ($__liveGateways !== [])
                    <div class="tu-ft__pay">
                        @foreach ($__liveGateways as $__key => $__label)
                            <span class="tu-pay">{{ $__label }}</span>
                        @endforeach
                    </div>
                @endif

                <p class="tu-ft__bar-links">
                    <a href="{{ route('pages.privacy') }}">{{ __('shop.footer.privacy') }}</a>
                    <a href="{{ route('pages.terms') }}">{{ __('shop.footer.terms') }}</a>
                    <a href="{{ route('pages.refunds') }}">{{ __('pages.layout.refunds_short') }}</a>
                </p>
            </div>
        </div>
    </footer>

    {{-- Toasts land here: cart.js writes into it after an add-to-cart. --}}
    <div class="tu-toasts" data-toast-host aria-live="polite"></div>

    {{-- 44px, above the bottom bar, and hidden until there is something to
         scroll back from. The home page is 4000px on a phone. --}}
    <button type="button" class="tu-totop" data-to-top hidden aria-hidden="true" aria-label="{{ __('pages.layout.back_to_top') }}">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 19V5"/><path d="M5 12l7-7 7 7"/></svg>
    </button>

    @include('partials.confirm-dialog')
</body>
</html>
