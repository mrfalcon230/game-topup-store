@extends('layouts.store')

@section('title', $product->meta_title ?: $product->displayTitle())
@section('og_title', $product->meta_title ?: $product->displayTitle())
@section('meta_description', $product->meta_description ?: \Illuminate\Support\Str::limit(strip_tags((string) $product->description), 155))
@section('og_image', $product->og_image_path
    ? asset('storage/'.$product->og_image_path)
    : ($product->image_path
        ? asset('storage/'.$product->image_path)
        : asset(ltrim(\App\Support\StoreArt::brandUrl($product->platform) ?? \App\Support\StoreArt::hero() ?? 'img/topup/og-image.png', '/'))))
@section('og_type', 'product')

@section('content')
    @php
        $structuredData = array_filter([
            \App\Support\StructuredData::CONTEXT => 'https://schema.org',
            \App\Support\StructuredData::TYPE => 'Product',
            'name' => $product->meta_title ?: $product->name,
            'sku' => $product->sku,
            'description' => $product->meta_description ?: \Illuminate\Support\Str::limit(strip_tags((string) $product->description), 300),
            'image' => $product->og_image_path
                ? asset('storage/'.$product->og_image_path)
                : ($product->image_path ? asset('storage/'.$product->image_path) : null),
            'brand' => [\App\Support\StructuredData::TYPE => 'Brand', 'name' => $product->platform],
            'offers' => [
                \App\Support\StructuredData::TYPE => 'Offer',
                'price' => number_format($product->price_minor / (10 ** $product->currency->exponent()), $product->currency->exponent(), '.', ''),
                'priceCurrency' => $product->currency->value,
                'availability' => $product->inStock()
                    ? 'https://schema.org/InStock'
                    : 'https://schema.org/OutOfStock',
                'url' => route('store.show', $product),
            ],
        ]);

        if ($ratingCount > 0) {
            $structuredData['aggregateRating'] = [
                \App\Support\StructuredData::TYPE => 'AggregateRating',
                'ratingValue' => number_format($ratingAverage, 1, '.', ''),
                'reviewCount' => $ratingCount,
                'bestRating' => 5,
                'worstRating' => 1,
            ];
        }
    @endphp

    {{-- Structured data for Google: the product, its price, its stock and its
         rating. The nonce is what lets it past the CSP. --}}
    <script type="application/ld+json" nonce="{{ request()->attributes->get('csp_nonce') }}">{!! json_encode($structuredData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
    <script type="application/ld+json" nonce="{{ request()->attributes->get('csp_nonce') }}">{!! \App\Support\StructuredData::breadcrumbs($product) !!}</script>

    <a href="{{ route('store.index') }}" class="text-sm s-mid s-brand-fg-hover">→ رجوع للمنتجات</a>

    {{-- على الموبايل الكلام والسعر والإجراء بيجوا قبل الصورة: العميل لازم يعرف
         إيه ده وبكام ويعمل إيه وهو لسه في أول شاشة، والصورة بعديهم. --}}
    <div class="mt-4 grid items-start gap-6 lg:grid-cols-2">
        {{-- عمود ١: الصورة لوحدها، والحاوية بعرض الصورة مش بعرض الشاشة --}}
        <div class="tu-pmedia max-lg:order-2">
            @php $__brand = $product->image_path ? '/storage/'.$product->image_path : \App\Support\StoreArt::brandUrl($product->platform); @endphp
            @if (! $__brand)
                {{-- This game has no brand render. A 3:4 empty slab filled 40% of
                     the page with nothing, so the identity is drawn small: mark,
                     game, category. --}}
                <div class="tu-pmedia__card">
                    <span class="tu-pmedia__mark">@include('partials.platform-mark', ['platform' => $product->platform, 'fallback' => mb_substr($product->platform, 0, 1)])</span>
                    <p class="tu-pmedia__name">{{ $product->platform }}</p>
                    <p class="tu-pmedia__cat">{{ $product->category?->name }}</p>
                    <span class="tu-pmedia__badge">{{ __('shop.product.id_fulfilment') }}</span>
                </div>
            @endif
            <div class="tu-art__frame" @if (! $__brand) hidden @endif>
                @if ($__brand)
                    <img class="tu-art__img tu-art__img--cover"
                         src="{{ $__brand }}"
                         alt="{{ $product->displayTitle() }}" width="1200" height="1600" decoding="async">
                @endif
            </div>
        </div>

        <section class="card p-7 tu-pdp__info">
            <div class="flex flex-wrap items-center gap-3">
                <span class="badge s-panel s-fg">{{ $product->platform }}</span>
                <span class="badge s-panel s-fg">منطقة {{ $product->region }}</span>
                @if ($product->isPlayerId())
                    <span class="badge s-brand-soft s-brand-fg">{{ __('shop.product.id_fulfilment') }}</span>
                @elseif ($product->available_codes_count > 0)
                    <span class="badge s-ok-soft s-ok">{{ __('shop.product.in_stock') }} {{ $product->available_codes_count }}</span>
                @else
                    <span class="badge s-sunken s-mid">{{ __('shop.product.sold_out') }}</span>
                @endif
            </div>

            {{-- The stored name is the tier ("PlayStation 25"); the heading says what the
             visitor is buying, so a first-time reader does not have to guess. --}}
            <h1 class="mt-4 text-2xl font-bold">{{ $product->displayTitle() }}</h1>

            <div class="mt-4">

            <p class="text-xs s-mid">{{ __('shop.product.price') }}</p>
            <p class="mt-1 flex flex-wrap items-baseline gap-3">
                <span class="text-3xl font-bold"><x-price :minor="$product->price_minor" :currency="$product->currency" /></span>
                {{-- The compare-at price was stored and never drawn here either. --}}
                @php $__off = \App\Support\PriceList::discountPercent($product->compare_at_price_minor, $product->price_minor); @endphp
                @if ($__off !== null)
                    <s class="text-base font-medium s-low"><x-price :minor="$product->compare_at_price_minor" :currency="$product->currency" /></s>
                    <span class="badge s-brand text-white">خصم {{ \App\Support\Ui::num($__off) }}٪</span>
                @endif
            </p>
            <p class="mt-2 text-xs s-mid">{{ __('shop.product.includes_fees') }}</p>

            @if ($product->isPlayerId())
                <div class="mt-6">
                    <label class="label" for="player-id">{{ $product->player_id_label }}</label>
                    <input
                        class="input"
                        id="player-id"
                        name="player_id"
                        dir="ltr"
                        inputmode="numeric"
                        autocomplete="off"
                        placeholder="{{ __('shop.product.player_id_placeholder') }}"
                        aria-describedby="player-id-hint"
                        data-product-player-id
                        data-product-id="{{ $product->id }}"
                        data-min="{{ $product->player_id_min ?? 6 }}"
                    >
                    <p id="player-id-hint" class="mt-1.5 text-xs s-mid">
                        {{ __('shop.product.player_id_hint') }} <span data-player-id-state data-ready="{{ __('shop.product.player_id_check') }}" data-waiting="{{ __('shop.product.player_id_waiting') }}">{{ __('shop.product.player_id_check') }}</span>
                    </p>
                </div>
            @endif

            <div class="mt-6 flex flex-col gap-2">
                <button
                    type="button"
                    class="btn-primary w-full"
                    @disabled(! $product->inStock())
                    data-add-to-cart
                    data-id="{{ $product->id }}"
                    data-name="{{ $product->name }}"
                    data-platform="{{ $product->platform }}"
                    data-price-minor="{{ $product->price_minor }}"
                    @if ($product->isPlayerId())
                        data-fulfillment="player_id"
                        data-id-label="{{ $product->player_id_label }}"
                        data-id-min="{{ $product->player_id_min }}"
                        data-id-max="{{ $product->player_id_max }}"
                    @endif
                >{{ __('shop.product.add_to_cart') }}</button>
                <a href="{{ route('cart.index') }}" class="btn-ghost w-full">{{ __('shop.product.go_to_cart') }}</a>
            </div>

            <ul class="mt-6 space-y-2 text-xs s-mid">
                <li>• دفع آمن عبر بوابة الدفع.</li>
                <li>• {{ $product->isTopup() ? __('shop.topup.note') : 'استرجاع خلال ٢٤ ساعة لو الكود مش شغال.' }}</li>
                <li>• دعم على مدار اليوم.</li>
            </ul>
        
            </div>

            <p class="mt-5 leading-8 s-mid">{{ $product->isTopup() ? $product->deliveryNote() : $product->description }}</p>

            <div class="mt-6 grid gap-3 sm:grid-cols-3">
                <div class="rounded-xl s-panel p-4"><p class="text-xs s-mid">{{ __('shop.product.delivery') }}</p><p class="mt-1 font-bold">{{ $product->deliveryLabel() }}</p></div>
                <div class="rounded-xl s-panel p-4"><p class="text-xs s-mid">{{ __('shop.product.type') }}</p><p class="mt-1 font-bold">{{ $product->formatLabel() }}</p></div>
                <div class="rounded-xl s-panel p-4"><p class="text-xs s-mid">{{ __('shop.product.usage') }}</p><p class="mt-1 font-bold">{{ $product->isTopup() ? __('shop.topup.usage') : __('shop.code.usage') }}</p></div>
            </div>

            <div class="mt-6 rounded-xl border border-dashed s-line p-4 text-sm s-mid">
                الكود بيوصلك في صفحة تتبع الطلب بمجرد تأكيد الدفع، وممكن تستخدمه على حسابك في {{ $product->platform }}.
            </div>

            <section class="mt-8">
                <div class="flex flex-wrap items-center gap-3">
                    <h2 class="text-lg font-bold">{{ __('pages.product_page.reviews') }}</h2>
                    @if ($ratingCount > 0)
                        <span class="text-sm s-mid">
                            <bdi dir="ltr">{{ str_repeat('★', (int) round($ratingAverage)) }}{{ str_repeat('☆', 5 - (int) round($ratingAverage)) }}</bdi>
                            {{ number_format($ratingAverage, 1) }} من ٥ · {{ $ratingCount }} مراجعة
                        </span>
                    @else
                        <span class="text-sm s-mid">لسه مفيش تقييمات.</span>
                    @endif
                </div>

                @if (session('status'))
                    <p class="mt-3 rounded-xl border s-ok-line s-ok-soft px-4 py-3 text-sm s-ok">{{ session('status') }}</p>
                @endif

                @error('rating')
                    <p class="mt-3 rounded-xl border s-off-line s-off-soft px-4 py-3 text-sm s-off">{{ $message }}</p>
                @enderror

                @auth
                    @if ($canReview)
                        <form method="POST" action="{{ route('reviews.store', $product) }}" class="card mt-4 space-y-3 p-5">
                            @csrf
                            <p class="text-sm font-bold">{{ __('pages.product_page.rate_product') }}</p>
                            <label class="text-xs s-mid">التقييم
                                <select name="rating" class="input mt-1 w-40">
                                    @for ($star = 5; $star >= 1; $star--)
                                        <option value="{{ $star }}" @selected(old('rating') == $star)>{{ $star }} نجوم</option>
                                    @endfor
                                </select>
                            </label>
                            <label class="block text-xs s-mid">{{ __('pages.product_page.opinion_label') }}
                                <textarea name="body" rows="3" class="input mt-1 w-full" maxlength="1000">{{ old('body') }}</textarea>
                            </label>
                            <button class="btn-primary">ابعت التقييم</button>
                        </form>
                    @elseif ($myReview)
                        <p class="mt-3 rounded-xl s-panel px-4 py-3 text-sm s-mid">
                            انت قيّمت المنتج ده بالفعل — تقييمك {{ $myReview->status === 'approved' ? 'منشور' : 'في انتظار المراجعة' }}.
                        </p>
                    @endif
                @endauth

                @if ($reviews->isNotEmpty())
                    <ul class="mt-5 space-y-3">
                        @foreach ($reviews as $review)
                            <li class="card p-5">
                                <div class="flex items-center justify-between gap-3">
                                    <p class="text-sm font-medium">{{ $review->user?->name ?? 'عميل' }}</p>
                                    <bdi dir="ltr" class="text-sm s-warn">{{ str_repeat('★', $review->rating) }}{{ str_repeat('☆', 5 - $review->rating) }}</bdi>
                                </div>
                                @if ($review->body)
                                    <p class="mt-2 text-sm s-mid">{{ $review->body }}</p>
                                @endif
                                <p class="mt-2 text-xs s-mid">{{ $review->created_at->format('Y-m-d') }}</p>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </section>


    </div>
@endsection
