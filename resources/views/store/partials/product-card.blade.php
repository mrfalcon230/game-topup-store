@php
    $__row = $__priceRows[$product->id] ?? null;
    $__n = trim((string) $product->name);
    $__cut = strrpos($__n, ' ');
    $__tail = $__cut === false ? '' : substr($__n, $__cut + 1);
    $__face = is_numeric($__tail) ? $__tail : '';
    $__art = \App\Support\BrandArt::url($product->platform) ?? $product->image_url;
@endphp
<article class="tu-pcard">
    <a href="{{ route('store.show', $product) }}" class="tu-pcard__art">
        @if ($__art)
            <img class="tu-art__img tu-art__img--{{ \App\Support\BrandArt::fit($product->platform) }}"
                 src="{{ $__art }}" alt="{{ $product->platform }} gift card"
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
        @if (! empty($__row['formatted'] ?? null))
            <span class="tu-pcard__amt"><bdi dir="ltr">{{ $__row['formatted'] }}</bdi></span>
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
