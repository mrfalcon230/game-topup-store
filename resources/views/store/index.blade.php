@extends('layouts.store')

@php
    $__category = \App\Models\Category::query()->where('slug', request('category'))->first();
@endphp
{{-- A category page is its own page: its own title, its own description, and a
     canonical that keeps the query string. Without this the canonical was the
     bare home URL, so six sitemap entries all declared themselves duplicates of
     the front page. --}}
@section('meta_description', $__category
    ? __('pages.home.meta_category', ['name' => $__category->name])
    : __('pages.home.meta_default'))
@section('title', $__category ? __('pages.home.title_category', ['name' => $__category->name]) : __('pages.home.title_default'))
@section('canonical', $__category ? route('store.index', ['category' => $__category->slug]) : url()->current())

@section('content')
    @php
        // السعر المعروض للزائر = صف عملته من prices[] زي ما الباك اند بيبعته.
        // مفيش حساب خصم هنا: البادج من discount_percent والشطب من
        // compare_at_price_formatted، والاتنين بيختفوا لو null.
        $__cur = app(\App\Services\CurrencyService::class)->current()->value;
        $__items = collect($products->items());
        // عروض النهاردة بتيجي من الكتالوج كله (استعلام في الكنترولر)، مش من
        // الصفحة الحالية. لازم تتعرف قبل صفوف السعر عشان يبقى ليها سعر.
        $__dealItems = collect($deals ?? []);

        // صف سعر واحد لكل منتج. PriceList::for بيستعلم عن المنتج، فبننده مرة
        // واحدة لكل منتج ونستخدم نفس الصف في الكروت والعروض.
        // الرفوف بتيجي من الكتالوج كله مش من الصفحة الحالية، فبنبني صف السعر
        // لكل منتج في الصفحة وفي الرفوف قبل ما نرسم أي حاجة.
        $__shelves = collect($shelves ?? []);
        $__priceRows = [];
        foreach ($__items->concat($__shelves->flatten(1))->concat($__dealItems) as $__it) {
            $__priceRows[$__it->id] = collect(\App\Support\PriceList::for($__it))->firstWhere('currency', $__cur);
        }

        // سطر الإثبات من /api/v1/stats/deliveries: وقت آخر تسليم + المتاح دلوقتي.
        // مفيش متوسط زمن (الدفع والتسليم في نفس الترانساكشن)، ولو recent فاضي
        // السطر بيختفي بالكامل بدل ما نكتب رقم من دماغنا.
        $__stats = $stats ?? [];
        $__recent = $__stats['recent'] ?? [];
        $__lastAt = $__recent[0]['fulfilled_at'] ?? null;
        $__available = $__stats['available_now'] ?? null;
        $__ago = $__lastAt === null ? null : (int) \Carbon\Carbon::parse($__lastAt)->diffInSeconds(now(), true);
        $__agoText = null;
        if ($__ago !== null) {
            $__agoText = $__ago < 60
                ? \App\Support\Ui::num($__ago).' '.__('pages.home.seconds')
                : \App\Support\Ui::num((int) round($__ago / 60)).' '.__('pages.home.minutes');
        }

        // One card per platform, so the first row shows ten brands instead of
        // eight prices of the same one.
        $__popular = collect($popular ?? [])->take(10);

        // شرائح البانر: أول ٣ منتجات في الكتالوج، كل واحدة بسعرها من نفس صف
        // العملة. مفيش رقم مكتوب بإيدنا.
        //
        // أرت الشريحة: بنفضّل النسخة العريضة hero-{id}.jpg لأنها من غير أي كتابة
        // مطبوعة جوه الصورة. صورة الـheader العادية فيها لوجو اللعبة، وبينافس
        // عنوان الشريحة — الأرت هنا خلفية، مش إعلان تاني.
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

    {{-- ١. بانر الهيرو: سلايدر عرض واحد — أرت لعبة، عنوان، سعر، زرار واحد.
         مفيش عنوان عن المتجر. الارتفاع ثابت فالـCLS صفر، والحركة كلها
         transform/opacity على الـtrack والشرائح بس. --}}
    @if ($__hero)
        {{-- The hero is one rendered scene: the objects sit in its left half and
             the right 40% is empty, which is where the Arabic headline goes.
             The words are HTML over the picture, never baked into it. --}}
        {{-- The hero is the largest thing on the page and the LCP element, so
             it is one <picture> with a real width and height (no layout shift),
             a separate phone composition rather than a crop of the desktop one,
             and fetchpriority="high" so it is not queued behind the CSS. --}}
        <section class="tu-hero">
            {{-- No stock artwork: a brand panel and the shop's own mark. The
                 box keeps the ratio the picture used to occupy, so nothing
                 below it moves while the page settles. --}}
            <div class="tu-hero__art" aria-hidden="true">
                <x-brand-mark :size="132" class="tu-hero__mark" />
            </div>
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

    {{-- ٢. شريط الثقة + سطر الإثبات الحيّ (داتا من الـAPI، مش ادعاء) --}}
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
            <h2 class="tu-sec__t" id="how-to-shop">{{ __('pages.home.shop_by_platform') }}</h2>
        </div>
        <div class="tu-tiles">
            @foreach ([
                ['01-cards', __('pages.home.group_cards'), ['PlayStation', 'Xbox', 'Google Play', 'Apple']],
                ['02-games', __('pages.home.group_games'), ['Steam', 'Nintendo', 'Roblox', 'Valorant']],
                ['03-streaming', __('pages.home.group_subs'), ['Spotify', 'Netflix']],
                ['04-mobile', __('pages.home.group_mobile'), ['Google Play', 'Apple']],
                ['05-wallet', __('pages.home.group_wallets'), ['PlayStation', 'Xbox']],
                ['06-social', __('pages.home.group_social'), ['Roblox', 'Spotify']],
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

    {{-- ٣. شريط التصنيفات — أيقونات دائرية بسكرول أفقي --}}
    <section class="tu-catbar" aria-label="{{ __('pages.home.categories_aria') }}">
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

            <label class="sr-only" for="f-platform">{{ __('pages.home.filter_platform') }}</label>
            <select id="f-platform" name="platform" class="tu-filter" data-autosubmit>
                <option value="">{{ __('pages.home.filter_all_platforms') }}</option>
                @foreach ($platforms as $__p)
                    <option value="{{ $__p }}" @selected(request('platform') === $__p)>{{ $__p }}</option>
                @endforeach
            </select>

            <label class="sr-only" for="f-max">{{ __('pages.home.filter_max') }}</label>
            <select id="f-max" name="max" class="tu-filter" data-autosubmit>
                <option value="">{{ __('pages.home.filter_any_price') }}</option>
                @foreach ([50, 100, 250, 500, 1000] as $__cap)
                    <option value="{{ $__cap }}" @selected((int) request('max') === $__cap)>{{ __('pages.home.upto', ['cap' => $__cap]) }}</option>
                @endforeach
            </select>

            <label class="sr-only" for="f-sort">{{ __('pages.home.filter_sort') }}</label>
            <select id="f-sort" name="sort" class="tu-filter" data-autosubmit>
                <option value="">{{ __('pages.home.sort_default') }}</option>
                <option value="price_asc" @selected(request('sort') === 'price_asc')>{{ __('pages.home.sort_cheapest') }}</option>
                <option value="price_desc" @selected(request('sort') === 'price_desc')>{{ __('pages.home.sort_priciest') }}</option>
                <option value="newest" @selected(request('sort') === 'newest')>{{ __('pages.home.sort_newest') }}</option>
            </select>

            <button class="btn-ghost" type="submit">{{ __('pages.home.apply_filters') }}</button>

            @if (request()->hasAny(['platform', 'max', 'sort', 'q', 'category']))
                <a href="{{ route('store.index') }}" class="btn-ghost">{{ __('pages.home.clear_filters') }}</a>
            @endif

            <span class="tu-filters__count">{{ __('pages.home.card_count', ['count' => $products->total()]) }}</span>
        </form>
    </section>

    @if ($products->isEmpty())
        <section class="tu-wrap tu-sec">
            <div class="card p-8 text-center">
                <h2 class="text-lg font-bold s-fg">{{ __('pages.home.empty_title') }}</h2>
                <p class="mt-2 text-sm s-mid">
                    @if (request('q'))
                        {{ __('pages.home.empty_query', ['query' => request('q')]) }}
                    @else
                        {{ __('pages.home.empty_section') }}
                    @endif
                </p>
                <a href="{{ route('store.index') }}" class="btn-primary mt-4 inline-flex">{{ __('pages.home.see_all_cards') }}</a>
            </div>
        </section>
    @endif

    {{-- ٤. شبكة المنتجات — بتبدأ من أول شاشة. بتختفي لما الزائر يفلتر، لأن
         «الأكثر مبيعاً» سطر لكل منصة ومش معناه حاجة وهو مفلتر على منصة واحدة. --}}
    @unless (request()->hasAny(['platform', 'max', 'sort', 'q', 'category']))
    <section class="tu-wrap tu-sec">
        <div class="tu-sec__hd">
            {{-- One card per platform, the cheapest of each: the honest name for
                 what this row actually is. --}}
            <h2 class="tu-sec__t">{{ __('pages.home.cheapest_per_platform') }}</h2>
            <a href="{{ route('store.index') }}" class="tu-sec__more">
                {{ __('pages.home.see_all') }}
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

    {{-- ٤ب. {{ __('shop.nav.all_cards') }}: نفس الكارت، مفلتر ومرقّم --}}
    <section class="tu-wrap tu-sec" id="all-cards">
        <div class="tu-sec__hd">
            <h2 class="tu-sec__t">{{ __('pages.home.all_cards') }}</h2>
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

    {{-- ٥. عروض النهاردة --}}
    @if (! $__dealItems->isEmpty())
        <section class="tu-wrap tu-sec">
            <div class="tu-sec__hd">
                <h2 class="tu-sec__t">{{ __('pages.home.today_offers') }}</h2>
                <a href="{{ route('store.index') }}" class="tu-sec__more">
                    {{ __('pages.home.all_offers') }}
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
                                {{-- A struck-through price that equals the price
                                     reads as the same number printed twice. --}}
                                @if (! empty($__row['compare_at_price_formatted']) && $__row['compare_at_price_formatted'] !== ($__row['formatted'] ?? null))
                                    <s class="tu-was">{{ $__row['compare_at_price_formatted'] }}</s>
                                @endif
                                <span class="tu-badge">{{ __('pages.home.percent_off', ['percent' => \App\Support\Ui::num($__row['discount_percent'] ?? 0)]) }}</span>
                            </div>
                            <p class="tu-stock"><i class="tu-dot"></i>{{ __('pages.home.delivery_instant_short') }}</p>
                        </div>
                    </article>
                @endforeach
            </div>
        </section>
    @endif

    {{-- ٧. شريط الثقة --}}
    <section class="tu-wrap tu-sec">
        <div class="tu-trust">
            <div class="tu-trust__i">
                <span class="tu-trust__ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M13 2L4 14h6l-1 8 9-12h-6z"/></svg></span>
                <div>
                    <p class="tu-trust__t">{{ __('pages.home.trust_delivery') }}</p>
                    <p class="tu-trust__d">{{ __('pages.home.trust_delivery_body') }}</p>
                </div>
            </div>
            <div class="tu-trust__i">
                <span class="tu-trust__ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3l7 4v6c0 4.5-3 7.5-7 8-4-.5-7-3.5-7-8V7z"/><path d="M9 12l2 2 4-4"/></svg></span>
                <div>
                    <p class="tu-trust__t">{{ __('pages.home.trust_pay') }}</p>
                    @php
                        $__trustPay = array_values(app(\App\Payments\PaymentGatewayManager::class)->available());
                    @endphp
                    <p class="tu-trust__d">{{ $__trustPay === [] ? __('pages.home.trust_pay_body') : implode(' · ', $__trustPay) }}</p>
                </div>
            </div>
            <div class="tu-trust__i">
                <span class="tu-trust__ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12a9 9 0 0 1-13.2 8L4 21l1.1-3.7A9 9 0 1 1 21 12z"/></svg></span>
                <div>
                    <p class="tu-trust__t">{{ __('pages.home.trust_support') }}</p>
                    <p class="tu-trust__d">{{ __('pages.home.trust_support_body') }}</p>
                </div>
            </div>
        </div>
    </section>

    {{-- ٨. فئات الفكة --}}
    

    {{-- ٩. شريط التنقّل السفلي — موبايل بس --}}
    <nav class="tu-nav" aria-label="{{ __('shop.nav.aria') }}">
        <a href="{{ route('store.index') }}" class="is-on" aria-current="page">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M3 10.5L12 3l9 7.5"/><path d="M5.5 9.5V21h13V9.5"/></svg>
            {{ __('shop.nav.home') }}
        </a>
        <a href="{{ route('store.index') }}#all-cards">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><rect x="3.5" y="3.5" width="7" height="7" rx="1.6"/><rect x="13.5" y="3.5" width="7" height="7" rx="1.6"/><rect x="3.5" y="13.5" width="7" height="7" rx="1.6"/><rect x="13.5" y="13.5" width="7" height="7" rx="1.6"/></svg>
            {{ __('shop.nav.store') }}
        </a>
        {{-- «{{ __('shop.footer.orders') }}» pointed at the home page, same as «المتجر». It now opens
             the order list on the account page. --}}
        <a href="{{ route('account.orders') }}">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M4 7h16l-1.4 13H5.4z"/><path d="M8.5 7V5.5a3.5 3.5 0 0 1 7 0V7"/></svg>
            {{ __('shop.nav.orders') }}
        </a>
        <a href="{{ route('cart.index') }}">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M6 6h15l-1.5 9h-12z"/><path d="M6 6L5 3H2"/><circle cx="9" cy="20" r="1.4"/><circle cx="18" cy="20" r="1.4"/></svg>
            {{ __('shop.nav.cart') }}
        </a>
        <a href="{{ route('account.show') }}">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8.5" r="3.6"/><path d="M4.5 20.5c1.4-3.6 4.2-5.4 7.5-5.4s6.1 1.8 7.5 5.4"/></svg>
            {{ __('shop.nav.account') }}
        </a>
    </nav>
@endsection
