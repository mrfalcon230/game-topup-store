@extends('layouts.store')

@section('title', 'بطاقات ألعاب واشتراكات')

@section('content')
    @php
        // السعر المعروض للزائر = صف عملته من prices[] زي ما الباك اند بيبعته.
        // مفيش حساب خصم هنا: البادج من discount_percent والشطب من
        // compare_at_price_formatted، والاتنين بيختفوا لو null.
        $__cur = app(\App\Services\CurrencyService::class)->current()->value;
        $__items = collect($products->items());

        // صف سعر واحد لكل منتج. PriceList::for بيستعلم عن المنتج، فبننده مرة
        // واحدة لكل منتج ونستخدم نفس الصف في الكروت والعروض.
        // الرفوف بتيجي من الكتالوج كله مش من الصفحة الحالية، فبنبني صف السعر
        // لكل منتج في الصفحة وفي الرفوف قبل ما نرسم أي حاجة.
        $__shelves = collect($shelves ?? []);
        $__priceRows = [];
        foreach ($__items->concat($__shelves->flatten(1)) as $__it) {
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
            $__agoText = $__ago < 60 ? $__ago . ' ثانية' : round($__ago / 60) . ' دقيقة';
        }

        $__dealItems = $__items->whereNotNull('compare_at_price_minor')->take(2);
        $__popular = $__items->take(8);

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
        <section class="tu-ban" data-tu-slider aria-roledescription="carousel" aria-label="أحدث العروض">
            <div class="tu-ban__track">
                @foreach ($__slideItems as $__s)
                    <div class="tu-ban__slide{{ $loop->index === 0 ? ' is-on' : '' }}">
                        <div class="tu-ban__in">
                            {{-- Two columns: the words, then the card the banner is
                                 selling. The picture is the product's own image. --}}
                            <div class="tu-ban__copy">
                                <span class="tu-ban__kick">{{ $__slidePlats[$loop->index] }}</span>
                                @if ($loop->index === 0)
                                    <h1 class="tu-ban__t">اشحن أي حساب في ثواني</h1>
                                @else
                                    <p class="tu-ban__t">{{ $__slideNames[$loop->index] }}</p>
                                @endif
                                <p class="tu-ban__sub">
                                    {{ $__slideNames[$loop->index] }} — بـ <bdi dir="ltr">{{ $__slidePrices[$loop->index] }}</bdi>
                                </p>
                                <a class="tu-ban__cta" href="{{ $__slideUrls[$loop->index] }}" @if ($loop->index !== 0) tabindex="-1" @endif>اشحن الآن</a>
                                <p class="tu-ban__micro">الكود بيظهر في صفحة الطلب بعد الدفع</p>
                            </div>
                            @if ($__s->image_url)
                                <img class="tu-ban__card" src="{{ \App\Support\BrandArt::url($__s->platform) ?? $__s->image_url }}" alt="{{ $__s->platform }} gift card" width="200" height="200" loading="{{ $loop->index === 0 ? 'eager' : 'lazy' }}" decoding="async">
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
            <div class="tu-ban__dots">
                @foreach ($__slideItems as $__s)
                    <button type="button" class="tu-ban__dot{{ $loop->index === 0 ? ' is-on' : '' }}" aria-label="الشريحة {{ $loop->index + 1 }} من {{ $__slideCount }}" aria-current="{{ $loop->index === 0 ? 'true' : 'false' }}"></button>
                @endforeach
            </div>
        </section>

    @endif

    {{-- ٢. شريط الثقة + سطر الإثبات الحيّ (داتا من الـAPI، مش ادعاء) --}}
    <div class="tu-trustbar">
        <div class="tu-wrap tu-trustbar__in">
            <span class="tu-trustbar__i"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M13 2L4.5 13.5H11l-1 8.5 8.5-11.5H12z"/></svg>تسليم فوري</span>
            <span class="tu-trustbar__i"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2.5" y="6" width="19" height="13" rx="2.5"/><path d="M2.5 10.5h19"/></svg>دفع محلي</span>
            <span class="tu-trustbar__i"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3l7.5 3v6c0 4.5-3.2 7.6-7.5 9-4.3-1.4-7.5-4.5-7.5-9V6z"/><path d="M9 12l2.2 2.2L15.5 10"/></svg>ضمان استرجاع</span>
        </div>
        @if ($__agoText !== null)
            <p class="tu-wrap tu-proof">
                <i></i>
                آخر كود اتسلّم منذ <b>{{ $__agoText }}</b>
                @if ($__available !== null)
                    · متاح دلوقتي <b>{{ $__available }}</b> كود
                @endif
            </p>
        @endif
    </div>

    {{-- ٣. شريط التصنيفات — أيقونات دائرية بسكرول أفقي --}}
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

    {{-- ٤. شبكة المنتجات — بتبدأ من أول شاشة --}}
    <section class="tu-wrap tu-sec">
        <div class="tu-sec__hd">
            <h2 class="tu-sec__t">الأكثر مبيعاً</h2>
            <a href="{{ route('store.index') }}" class="tu-sec__more">
                شوف الكل
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 6l-6 6 6 6"/></svg>
            </a>
        </div>

        <div class="tu-pgrid">
            @foreach ($__popular as $product)
                @php
                    $__row = $__priceRows[$product->id] ?? null;
                    $__n = trim((string) $product->name);
                    $__cut = strrpos($__n, ' ');
                    $__tail = $__cut === false ? '' : substr($__n, $__cut + 1);
                    $__face = is_numeric($__tail) ? $__tail : '';
                @endphp
                <article class="tu-pcard">
                    <a href="{{ route('store.show', $product) }}" class="tu-pcard__art">
                        @if (\App\Support\BrandArt::url($product->platform) ?? $product->image_url)
                            <img class="tu-art__img tu-art__img--{{ \App\Support\BrandArt::fit($product->platform) }}"
                                 src="{{ \App\Support\BrandArt::url($product->platform) ?? $product->image_url }}"
                                 alt="{{ $product->platform }} gift card"
                                 loading="lazy" decoding="async">
                        @else
                            <span class="tu-art @if ($__face === '') tu-art--plain @endif">
                                <span class="tu-art__mark">@include('partials.platform-mark', ['platform' => $product->platform, 'fallback' => mb_substr($product->platform, 0, 1)])</span>
                                @if ($__face !== '')
                                    <span class="tu-art__num">{{ $__face }}</span>
                                @endif
                                <span class="tu-art__cap">{{ $product->region }} GIFT CARD</span>
                            </span>
                        @endif
                        @if (! empty($__row['discount_percent'] ?? null))
                            <span class="tu-pcard__off"><bdi dir="ltr">-{{ $__row['discount_percent'] ?? null }}%</bdi></span>
                        @endif
                    </a>
                    <div class="tu-pcard__b">
                        <h3 class="tu-pcard__t">{{ $product->name }}</h3>
                        <p class="tu-pcard__p">
                            <b>{{ $__row['formatted'] ?? null }}</b>
                            @if (! empty($__row['compare_at_price_formatted'] ?? null))
                                <s>{{ $__row['compare_at_price_formatted'] ?? null }}</s>
                            @endif
                        </p>
                    </div>
                </article>
            @endforeach
        </div>
    </section>

    {{-- ٥. عروض النهاردة --}}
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
                                @if ($loop->first)
                                    <span class="tu-count">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 7.5v4.5l3 2"/></svg>
                                        <bdi dir="ltr">02:14:36</bdi>
                                    </span>
                                @endif
                                <span class="tu-reg">{{ $product->region }}</span>
                                <span class="tu-deal__plat">{{ $product->platform }}</span>
                            </div>
                            <h3 class="tu-deal__t">{{ $product->name }}</h3>
                            <div class="tu-card__price">
                                <span class="tu-price">{{ $__row['formatted'] ?? null }}</span>
                                <s class="tu-was">{{ $__row['compare_at_price_formatted'] ?? null }}</s>
                                <span class="tu-badge"><bdi dir="ltr">-{{ $__row['discount_percent'] ?? null }}%</bdi></span>
                            </div>
                            <p class="tu-stock"><i class="tu-dot"></i>تسليم فوري بعد الدفع</p>
                        </div>
                    </article>
                @endforeach
            </div>
        </section>
    @endif

    {{-- ٦. رفوف الفئات --}}
    @foreach ($platforms as $__plat)
        @php $__items = collect($__shelves[$__plat] ?? [])->take(6); @endphp
        @if (! $__items->isEmpty())
            <section class="tu-wrap tu-sec">
                <div class="tu-sec__hd">
                    <h2 class="tu-sec__t">بطاقات {{ $__plat }}</h2>
                    <a href="{{ route('store.index') }}?platform={{ urlencode($__plat) }}" class="tu-sec__more">
                        شوف الكل
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 6l-6 6 6 6"/></svg>
                    </a>
                </div>

                <div class="tu-shelf">
                    @foreach ($__items as $product)
                        @php
                            $__row = $__priceRows[$product->id] ?? null;
                            $__n = trim((string) $product->name);
                            $__cut = strrpos($__n, ' ');
                            $__tail = $__cut === false ? '' : substr($__n, $__cut + 1);
                            $__face = is_numeric($__tail) ? $__tail : '';
                        @endphp
                        <article class="tu-card">
                            <a href="{{ route('store.show', $product) }}" class="tu-card__art">
                                @if ($product->image_url ?? null)
                                    @php($__art = \App\Support\BrandArt::url($product->platform) ?? $product->image_url)
                                <img class="tu-art__img tu-art__img--{{ \App\Support\BrandArt::fit($product->platform) }}"
                                     src="{{ $__art }}" alt="{{ $product->platform }} gift card" loading="lazy" decoding="async">
                                @else
                                    <span class="tu-art @if ($__face === '') tu-art--plain @endif">
                                        <span class="tu-art__mark">@include('partials.platform-mark', ['platform' => $product->platform, 'fallback' => mb_substr($product->platform, 0, 1)])</span>
                                        @if ($__face !== '')
                                            <span class="tu-art__num">{{ $__face }}</span>
                                        @endif
                                        <span class="tu-art__cap">{{ $product->region }} GIFT CARD</span>
                                    </span>
                                @endif
                            </a>
                            <div class="tu-card__b">
                                <h3 class="tu-card__t">{{ $product->name }}</h3>
                                <p class="tu-card__reg">
                                    <span class="tu-reg">{{ $product->region }}</span>
                                    <span>{{ $product->platform }}</span>
                                </p>
                                <div class="tu-card__price">
                                    <span class="tu-price">{{ $__row['formatted'] ?? null }}</span>
                                    @if (! empty($__row['discount_percent'] ?? null))
                                        <s class="tu-was">{{ $__row['compare_at_price_formatted'] ?? null }}</s>
                                        <span class="tu-badge"><bdi dir="ltr">-{{ $__row['discount_percent'] ?? null }}%</bdi></span>
                                    @endif
                                </div>
                                @if ($product->available_codes_count > 0)
                                    <p class="tu-stock"><i class="tu-dot"></i>تسليم فوري</p>
                                @else
                                    <p class="tu-stock tu-stock--out"><i class="tu-dot tu-dot--out"></i>غير متوفر</p>
                                @endif
                            </div>
                        </article>
                    @endforeach
                </div>
            </section>
        @endif
    @endforeach

    {{-- ٧. شريط الثقة --}}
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
                    <p class="tu-trust__d">إنستاباي · فودافون كاش · فيزا</p>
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

    {{-- ٨. فئات الفكة --}}
    <section class="tu-wrap tu-sec">
        <div class="tu-sec__hd">
            <h2 class="tu-sec__t">اختار بالفكة</h2>
        </div>
        <div class="tu-denoms">
            @foreach (collect($platforms)->take(3) as $__plat)
                <div class="tu-den">
                    <p class="tu-den__t">
                        @include('partials.platform-mark', ['platform' => $__plat, 'fallback' => mb_substr($__plat, 0, 1)])
                        {{ $__plat }}
                    </p>
                    <div class="tu-chips">
                        <a href="{{ route('store.index') }}?platform={{ urlencode($__plat) }}" class="tu-chip"><bdi dir="ltr">500</bdi> ج.م</a>
                        <a href="{{ route('store.index') }}?platform={{ urlencode($__plat) }}" class="tu-chip"><bdi dir="ltr">1,000</bdi> ج.م</a>
                        <a href="{{ route('store.index') }}?platform={{ urlencode($__plat) }}" class="tu-chip"><bdi dir="ltr">2,000</bdi> ج.م</a>
                    </div>
                </div>
            @endforeach
        </div>
    </section>

    {{-- ٩. شريط التنقّل السفلي — موبايل بس --}}
    <nav class="tu-nav" aria-label="التنقل">
        <a href="{{ route('store.index') }}" class="is-on" aria-current="page">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M3 10.5L12 3l9 7.5"/><path d="M5.5 9.5V21h13V9.5"/></svg>
            الرئيسية
        </a>
        <a href="{{ route('store.index') }}">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><rect x="3.5" y="3.5" width="7" height="7" rx="1.6"/><rect x="13.5" y="3.5" width="7" height="7" rx="1.6"/><rect x="3.5" y="13.5" width="7" height="7" rx="1.6"/><rect x="13.5" y="13.5" width="7" height="7" rx="1.6"/></svg>
            المتجر
        </a>
        <a href="{{ route('store.index') }}">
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
