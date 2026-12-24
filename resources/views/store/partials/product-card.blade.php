@php
    $__row = $__priceRows[$product->id] ?? null;
    $__n = trim((string) $product->name);
    $__cut = strrpos($__n, ' ');
    $__tail = $__cut === false ? '' : substr($__n, $__cut + 1);
    $__face = is_numeric($__tail) ? $__tail : '';
    $__art = \App\Support\StoreArt::brandUrl($product->platform);
    // The name carries the amount ("PlayStation 5500") and nothing else: the
    // price is drawn once, under the title, from the currency row. A price on
    // the picture and again under the name read as two different numbers.
    $__group = $product->category?->parent?->name ?? $product->category?->name;
    // The catalogue stores ISO codes; the card is read by people.
    $__region = ['EG' => 'مصر', 'SA' => 'السعودية', 'AE' => 'الإمارات', 'US' => 'أمريكا', 'TR' => 'تركيا'][$product->region] ?? $product->region;
@endphp
<article class="tu-pcard">
    <a href="{{ route('store.show', $product) }}" class="tu-pcard__art"
       aria-label="{{ $product->name }}">
        @if ($__art)
            <img class="tu-art__img tu-art__img--cover"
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
    </a>
    <div class="tu-pcard__b">
        <h3 class="tu-pcard__t">{{ $product->name }}</h3>
        <p class="tu-pcard__p">
            @if (! empty($__row['formatted'] ?? null))
                <b><x-price :minor="$__row['amount_minor']" :currency="$__row['currency']" :convert="false" /></b>
            @endif
        </p>
        <span class="tu-pcard__cat">{{ $__group === $product->platform ? 'كارت شحن · '.$__region : $__group }}</span>
    </div>
</article>
