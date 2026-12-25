@extends('layouts.store')

@php
    $__category = \App\Models\Category::query()->where('slug', request('category'))->first();
@endphp
{{-- A category page is its own page: its own title, its own description, and a
     canonical that keeps the query string. Without this the canonical was the
     bare home URL, so six sitemap entries all declared themselves duplicates of
     the front page. --}}
@section('meta_description', $__category
    ? 'بطاقات '.$__category->name.' بأكواد رسمية، بتسليم فوري ودفع محلي في مصر. اختار الفئة اللي تناسبك من توب أب.'
    : 'اشتري بطاقات PlayStation وXbox وSteam وGoogle Play وNetflix وSpotify بأكواد رسمية، بتسليم فوري ودفع محلي في مصر.')
@section('title', $__category ? 'بطاقات '.$__category->name : 'بطاقات ألعاب واشتراكات')
@section('canonical', $__category ? route('store.index', ['category' => $__category->slug]) : url()->current())

@section('content')
    @php
        // The price a visitor sees is their currency row from prices[], exactly as the backend sends it.
        // No discount maths here: the badge comes from discount_percent and the strike-through from
        // compare_at_price_formatted, and both disappear when null.
        $__cur = app(\App\Services\CurrencyService::class)->current()->value;
        $__items = collect($products->items());
        // Today's deals come from the whole catalogue (one query in the controller), not from
        // the current page. They must be known before the price rows so they get a price.
        $__dealItems = collect($deals ?? []);

        // One price row per product. PriceList::for queries per product, so we call it once
        // per product and reuse the same row for the cards and the deals.
        // The shelves come from the whole catalogue, not the current page, so the price row
        // is built for every product on the page and in the shelves before anything renders.
        $__shelves = collect($shelves ?? []);
        $__priceRows = [];
        foreach ($__items->concat($__shelves->flatten(1))->concat($__dealItems) as $__it) {
            $__priceRows[$__it->id] = collect(\App\Support\PriceList::for($__it))->firstWhere('currency', $__cur);
        }

        // The proof line comes from /api/v1/stats/deliveries: last delivery time + what is in stock now.
        // There is no average time (payment and delivery share one transaction), and when recent is empty
        // the line disappears entirely instead of us inventing a number.
        $__stats = $stats ?? [];
        $__recent = $__stats['recent'] ?? [];
        $__lastAt = $__recent[0]['fulfilled_at'] ?? null;
        $__available = $__stats['available_now'] ?? null;
        $__ago = $__lastAt === null ? null : (int) \Carbon\Carbon::parse($__lastAt)->diffInSeconds(now(), true);
        $__agoText = null;
        if ($__ago !== null) {
            $__agoText = $__ago < 60
                ? \App\Support\Ui::num($__ago).' ثانية'
                : \App\Support\Ui::num((int) round($__ago / 60)).' دقيقة';
        }

        // One card per platform, so the first row shows ten brands instead of
        // eight prices of the same one.
        $__popular = collect($popular ?? [])->take(10);

        // Banner slides: the first three products in the catalogue, each priced from the same
        // currency row. No number is written by hand.
        //
        // Slide art: we prefer the wide hero-{id}.jpg because it carries no printed text
        // inside the image. The normal header image has the game logo on it and competes
        // with the slide title — the art here is a background, not a second advert.
        $__slideItems = $__items->take(3);
        $__slideNames = [];
        $__slidePlats = [];
        $__slidePrices = [];
        $__slideUrls = [];
        $__k = 0;
        foreach ($__slideItems as $__s) {
            $__sRow = $__priceRows[$__s->id] ?? null;
            $__slideNames[$__k] = $__s->name;
            $__slidePlats[$__k] = $__s->platform;
            $__slidePrices[$__k] = $__sRow['formatted'] ?? '';
            $__slideUrls[$__k] = route('store.show', $__s->id);
            $__k = $__k + 1;
        }
        $__slideCount = count($__slideNames);
        $__hero = $__slideCount > 0;

    @endphp

    {{-- 1. Hero banner: one wide slide with the game art, a title, a price, one button.
         مفيش عنوان عن المتجر. الارتفاع ثابت فالـCLS صفر، والحركة كلها
         transform/opacity على الـtrack والشرائح بس. --}}
    @if ($__hero)
        {{-- The hero is one rendered scene: the objects sit in its left half and
             the right 40% is empty, which is where the Arabic headline goes.
             The words are HTML over the picture, never baked into it. --}}
        @php $__heroArt = \App\Support\StoreArt::heroImage(); @endphp
        {{-- The hero is the largest thing on the page and the LCP element, so
             it is one <picture> with a real width and height (no layout shift),
             a separate phone composition rather than a crop of the desktop one,
             and fetchpriority="high" so it is not queued behind the CSS. --}}
        <section class="tu-hero">
            <picture>
                {{-- Each source carries the size of its own file: the phone
                     composition is 390x520, and a 1440x600 declaration made the
                     browser reserve the wrong box and score the image as
                     undersized. --}}
                <source media="(max-width: 640px)" type="image/webp"
                        srcset="/images/hero-games-mobile.webp 1x, /images/hero-games-mobile@2x.webp 2x"
                        width="390" height="520" sizes="100vw">
                <source media="(max-width: 640px)"
                        srcset="/images/hero-games-mobile.png 1x, /images/hero-games-mobile@2x.png 2x"
                        width="390" height="520" sizes="100vw">
                <source type="image/webp" srcset="/images/hero-games.webp 1x, /images/hero-games@2x.webp 2x"
                        width="1440" height="600" sizes="100vw">
                <img class="tu-hero__img" src="/images/hero-games.png"
                     srcset="/images/hero-games.png 1x, /images/hero-games@2x.png 2x"
                     alt="ثلاث بطاقات شحن من PlayStation وXbox وSteam على سطح دافي بإضاءة ستوديو"
                     width="1440" height="600" fetchpriority="high" decoding="async">
            </picture>
            {{-- The banner shows three brands at once, so it carries no single
                 product: a badge naming one brand next to three others read as
                 a mistake. The copy is the promise and one way in. --}}
            <div class="tu-hero__copy">
                <span class="tu-ban__kick">{{ __('shop.hero.kicker') }}</span>
                <h1 class="tu-ban__t">{{ __('shop.hero.title') }}</h1>
                <p class="tu-ban__sub">{{ __('shop.hero.sub') }}</p>
                <a class="tu-ban__cta" href="{{ route('store.index') }}">{{ __('shop.hero.cta') }}</a>
                <p class="tu-ban__micro">{{ __('shop.hero.micro') }}</p>
            </div>
        </section>
    @endif

    {{-- 2. Trust strip plus the live proof line (data from the API, not a claim) --}}
    <div class="tu-trustbar">
        <div class="tu-wrap tu-trustbar__in">
            <span class="tu-trustbar__i"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M13 2L4.5 13.5H11l-1 8.5 8.5-11.5H12z"/></svg>{{ __('shop.trust.instant') }}</span>
            <span class="tu-trustbar__i"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2.5" y="6" width="19" height="13" rx="2.5"/><path d="M2.5 10.5h19"/></svg>{{ __('shop.trust.local_payment') }}</span>
            <span class="tu-trustbar__i"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3l7.5 3v6c0 4.5-3.2 7.6-7.5 9-4.3-1.4-7.5-4.5-7.5-9V6z"/><path d="M9 12l2.2 2.2L15.5 10"/></svg>{{ __('shop.trust.refund') }}</span>
        </div>
        @if ($__agoText !== null)
            <p class="tu-wrap tu-proof">
                <i></i>
                {!! __('pages.home.last_delivery', ['ago' => e($__agoText)]) !!}
                @if ($__available !== null)
                    · {!! __('pages.home.available_now', ['count' => e(\App\Support\Ui::num($__available))]) !!}
                @endif
            </p>
        @endif
    </div>


    {{-- Six ways into the catalogue, one tile each. The tiles are the shop's
         own renders; the label is HTML on top of them. --}}
    <section class="tu-wrap tu-sec" aria-labelledby="how-to-shop">
        <div class="tu-sec__hd">
            <h2 class="tu-sec__t" id="how-to-shop">تسوّق حسب المنصة</h2>
        </div>
        <div class="tu-tiles">
            @foreach ([
                ['01-cards', 'بطاقات شحن', ['PlayStation', 'Xbox', 'Google Play', 'Apple']],
                ['02-games', 'ألعاب', ['Steam', 'Nintendo', 'Roblox', 'Valorant']],
                ['03-streaming', 'اشتراكات', ['Spotify', 'Netflix']],
                ['04-mobile', 'موبايل', ['Google Play', 'Apple']],
                ['05-wallet', 'محافظ رقمية', ['PlayStation', 'Xbox']],
                ['06-social', 'سوشيال', ['Roblox', 'Spotify']],
            ] as [$__tile, $__label, $__plats])
                <a class="tu-tile" href="{{ route('store.index') }}?platform={{ urlencode($__plats[0]) }}">
                    <img class="tu-tile__img" src="/img/categories/{{ $__tile }}.webp" alt="{{ $__label }}"
                         srcset="/img/categories/{{ $__tile }}-300.webp 300w, /img/categories/{{ $__tile }}-600.webp 600w, /img/categories/{{ $__tile }}.webp 1200w"
                         sizes="(max-width: 640px) 45vw, 200px"
                         width="1200" height="1200" loading="lazy" decoding="async">
                    <span class="tu-tile__t">{{ $__label }}</span>
                </a>
            @endforeach
        </div>
    </section>

    {{-- 3. Category strip: round icons in a horizontal scroller --}}
    <section class="tu-catbar" aria-label="التصنيفات">
        @foreach ($platforms as $__p)
            <a href="{{ route('store.index') }}?platform={{ urlencode($__p) }}" class="tu-cat">
                <span class="tu-cat__i">@include('partials.platform-mark', ['platform' => $__p, 'fallback' => mb_substr($__p, 0, 1)])</span>
                <span class="tu-cat__t">{{ $__p }}</span>
            </a>
        @endforeach
    </section>




    {{-- Filters: platform, a price ceiling and the order of the grid. --}}
    <section class="tu-wrap tu-sec">
        <form method="GET" action="{{ route('store.index') }}" class="tu-filters">
            @if (request('q'))
                <input type="hidden" name="q" value="{{ request('q') }}">
            @endif
            @if (request('category'))
                <input type="hidden" name="category" value="{{ request('category') }}">
            @endif

            <label class="sr-only" for="f-platform">المنصة</label>
            <select id="f-platform" name="platform" class="tu-filter" data-autosubmit>
                <option value="">كل المنصات</option>
                @foreach ($platforms as $__p)
                    <option value="{{ $__p }}" @selected(request('platform') === $__p)>{{ $__p }}</option>
                @endforeach
            </select>

            <label class="sr-only" for="f-max">أقصى سعر</label>
            <select id="f-max" name="max" class="tu-filter" data-autosubmit>
                <option value="">أي سعر</option>
                @foreach ([50, 100, 250, 500, 1000] as $__cap)
                    <option value="{{ $__cap }}" @selected((int) request('max') === $__cap)>لحد {{ $__cap }} ج.م</option>
                @endforeach
            </select>

            <label class="sr-only" for="f-sort">الترتيب</label>
            <select id="f-sort" name="sort" class="tu-filter" data-autosubmit>
                <option value="">الترتيب الافتراضي</option>
                <option value="price_asc" @selected(request('sort') === 'price_asc')>الأرخص الأول</option>
                <option value="price_desc" @selected(request('sort') === 'price_desc')>الأغلى الأول</option>
                <option value="newest" @selected(request('sort') === 'newest')>الأحدث</option>
            </select>

            <button class="btn-ghost" type="submit">تطبيق</button>

            @if (request()->hasAny(['platform', 'max', 'sort', 'q', 'category']))
                <a href="{{ route('store.index') }}" class="btn-ghost">امسح الفلاتر</a>
            @endif

            <span class="tu-filters__count">{{ $products->total() }} بطاقة</span>
        </form>
    </section>

    @if ($products->isEmpty())
        <section class="tu-wrap tu-sec">
            <div class="card p-8 text-center">
                <h2 class="text-lg font-bold text-ink-900">مفيش نتايج</h2>
                <p class="mt-2 text-sm text-ink-600">
                    @if (request('q'))
                        مفيش بطاقة بالاسم «{{ request('q') }}». جرّب كلمة تانية أو شوف كل البطاقات.
                    @else
                        مفيش بطاقات متاحة دلوقتي في القسم ده.
                    @endif
                </p>
                <a href="{{ route('store.index') }}" class="btn-primary mt-4 inline-flex">شوف كل البطاقات</a>
            </div>
        </section>
    @endif

    {{-- 4. Product grid, starting at the first screen. It hides once the visitor filters, because
         «الأكثر مبيعاً» سطر لكل منصة ومش معناه حاجة وهو مفلتر على منصة واحدة. --}}
    @unless (request()->hasAny(['platform', 'max', 'sort', 'q', 'category']))
    <section class="tu-wrap tu-sec">
        <div class="tu-sec__hd">
            {{-- One card per platform, the cheapest of each: the honest name for
                 what this row actually is. --}}
            <h2 class="tu-sec__t">أرخص بطاقة في كل منصة</h2>
            <a href="{{ route('store.index') }}" class="tu-sec__more">
                شوف الكل
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 6l-6 6 6 6"/></svg>
            </a>
        </div>

        <div class="tu-pgrid">
            @foreach ($__popular as $product)
                @include('store.partials.product-card', ['product' => $product, '__position' => $loop->index])
            @endforeach
        </div>
    </section>
    @endunless

    {{-- 4b. Every card: the same card, filtered and numbered --}}
    <section class="tu-wrap tu-sec" id="all-cards">
        <div class="tu-sec__hd">
            <h2 class="tu-sec__t">كل البطاقات</h2>
            <span class="tu-filters__count">{{ $products->total() }} بطاقة</span>
        </div>

        @if (! $products->isEmpty())
            <div class="tu-pgrid">
                @foreach ($products as $product)
                    @include('store.partials.product-card', ['product' => $product, '__position' => $loop->index])
                @endforeach
            </div>

            <div class="mt-6">{{ $products->links() }}</div>
        @endif
    </section>

    {{-- 5. Today's deals --}}
    @if (! $__dealItems->isEmpty())
        <section class="tu-wrap tu-sec">
            <div class="tu-sec__hd">
                <h2 class="tu-sec__t">عروض النهاردة</h2>
                <a href="{{ route('store.index') }}" class="tu-sec__more">
                    كل العروض
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 6l-6 6 6 6"/></svg>
                </a>
            </div>

            <div class="tu-deals">
                @foreach ($__dealItems as $product)
                    @php $__row = $__priceRows[$product->id] ?? null; @endphp
                    <article class="tu-deal">
                        <div class="tu-deal__art">
                            @include('partials.platform-mark', ['platform' => $product->platform, 'fallback' => mb_substr($product->platform, 0, 1)])
                        </div>
                        <div class="tu-deal__b">
                            <div class="tu-deal__tags">
                                <span class="tu-reg">{{ $product->region }}</span>
                                <span class="tu-deal__plat">{{ $product->platform }}</span>
                            </div>
                            <h3 class="tu-deal__t">{{ $product->name }}</h3>
                            <div class="tu-card__price">
                                <span class="tu-price">{{ $__row['formatted'] ?? null }}</span>
                                <s class="tu-was">{{ $__row['compare_at_price_formatted'] ?? null }}</s>
                                <span class="tu-badge">{{ \App\Support\Ui::num($__row['discount_percent'] ?? 0) }}٪</span>
                            </div>
                            <p class="tu-stock"><i class="tu-dot"></i>تسليم فوري بعد الدفع</p>
                        </div>
                    </article>
                @endforeach
            </div>
        </section>
    @endif

    {{-- 7. Trust strip --}}
    <section class="tu-wrap tu-sec">
        <div class="tu-trust">
            <div class="tu-trust__i">
                <span class="tu-trust__ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M13 2L4 14h6l-1 8 9-12h-6z"/></svg></span>
                <div>
                    <p class="tu-trust__t">تسليم فوري</p>
                    <p class="tu-trust__d">الكود بيظهر في صفحة الطلب بعد تأكيد الدفع</p>
                </div>
            </div>
            <div class="tu-trust__i">
                <span class="tu-trust__ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3l7 4v6c0 4.5-3 7.5-7 8-4-.5-7-3.5-7-8V7z"/><path d="M9 12l2 2 4-4"/></svg></span>
                <div>
                    <p class="tu-trust__t">دفع آمن</p>
                    @php
                        $__trustPay = array_values(app(\App\Payments\PaymentGatewayManager::class)->available());
                    @endphp
                    <p class="tu-trust__d">{{ $__trustPay === [] ? 'بياناتك محمية' : implode(' · ', $__trustPay) }}</p>
                </div>
            </div>
            <div class="tu-trust__i">
                <span class="tu-trust__ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12a9 9 0 0 1-13.2 8L4 21l1.1-3.7A9 9 0 1 1 21 12z"/></svg></span>
                <div>
                    <p class="tu-trust__t">دعم واتساب</p>
                    <p class="tu-trust__d">بنرد على مدار اليوم على نفس الرقم</p>
                </div>
            </div>
        </div>
    </section>

    {{-- 8. Change categories --}}
    

    {{-- 9. Bottom navigation, mobile only --}}
    <nav class="tu-nav" aria-label="التنقل">
        <a href="{{ route('store.index') }}" class="is-on" aria-current="page">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M3 10.5L12 3l9 7.5"/><path d="M5.5 9.5V21h13V9.5"/></svg>
            الرئيسية
        </a>
        <a href="{{ route('store.index') }}#all-cards">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><rect x="3.5" y="3.5" width="7" height="7" rx="1.6"/><rect x="13.5" y="3.5" width="7" height="7" rx="1.6"/><rect x="3.5" y="13.5" width="7" height="7" rx="1.6"/><rect x="13.5" y="13.5" width="7" height="7" rx="1.6"/></svg>
            المتجر
        </a>
        {{-- My orders used to point at the home page, same as the store link. It now opens
             the order list on the account page. --}}
        <a href="{{ route('account.orders') }}">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M4 7h16l-1.4 13H5.4z"/><path d="M8.5 7V5.5a3.5 3.5 0 0 1 7 0V7"/></svg>
            طلباتي
        </a>
        <a href="{{ route('cart.index') }}">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M6 6h15l-1.5 9h-12z"/><path d="M6 6L5 3H2"/><circle cx="9" cy="20" r="1.4"/><circle cx="18" cy="20" r="1.4"/></svg>
            السلة
        </a>
        <a href="{{ route('account.show') }}">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8.5" r="3.6"/><path d="M4.5 20.5c1.4-3.6 4.2-5.4 7.5-5.4s6.1 1.8 7.5 5.4"/></svg>
            حسابي
        </a>
    </nav>
@endsection
