@php
    $__row = $__priceRows[$product->id] ?? null;
    $__n = trim((string) $product->name);
    // «بطاقة Apple 25 دولار» or the older «Apple 25»: the amount is the number
    // that sits before the currency word, or the last word.
    $__face = preg_match('/\s(\d+(?:\.\d+)?)(?:\s+دولار)?$/u', $__n, $__m) ? $__m[1] : '';
    // The brand card from the manifest wins; the older per-platform file is the
    // fallback, so a product with no brand picture still shows something.
    $__art = ! empty($product->image_path) && is_file(public_path($product->image_path))
        ? '/'.$product->image_path
        : \App\Support\StoreArt::brandUrl($product->platform);
    // The name carries the amount ("PlayStation 5500") and nothing else: the
    // price is drawn once, under the title, from the currency row. A price on
    // the picture and again under the name read as two different numbers.
    $__group = $product->category?->parent?->name ?? $product->category?->name;
    // The catalogue stores ISO codes; the card is read by people.
    $__region = ['EG' => 'مصر', 'SA' => 'السعودية', 'AE' => 'الإمارات', 'US' => 'أمريكا', 'TR' => 'تركيا'][$product->region] ?? $product->region;
@endphp
<article class="tu-pcard">
    {{-- No aria-label: the link is named by what is inside it (the artwork's
         alt and the price), and a name that does not contain the visible text
         fails the label-content audit. --}}
    <a href="{{ route('store.show', $product) }}" class="tu-pcard__art">
        {{-- The discount was stored and never drawn, so a card on offer looked
             like one at full price. The pill sits on the artwork corner, where
             the design already put it, and the struck-through price stays in
             the price row. --}}
        @if (! empty($__row['discount_percent']))
            {{-- Decorative: the same discount is written out in the price row,
                 and the link's name is the product, so this must not become
                 visible text the name has to contain. --}}
            <span class="tu-pcard__off" aria-hidden="true">{{ __('pages.home.percent_off', ['percent' => \App\Support\Ui::num($__row['discount_percent'])]) }}</span>
        @endif
        @if ($__art)
            {{-- Square, and the box is reserved before the file arrives so the
                 grid never jumps. --}}
            {{-- The first cards are what the visitor is looking at, so they
                 are fetched first and not deferred; everything below the fold
                 stays lazy. --}}
            @php($__eager = ($__position ?? 99) < 5)
            <img class="tu-art__img tu-art__img--cover tu-pcard__brand"
                 src="{{ $__art }}" alt="{{ $product->displayTitle() }} — {{ $product->platform }}"
                 @if ($__srcset = \App\Support\StoreArt::srcset($__art))
                     srcset="{{ $__srcset }}"
                     sizes="(max-width: 640px) 231px, 309px"
                 @endif
                 width="1200" height="1600"
                 @if ($__eager) fetchpriority="high" @else loading="lazy" @endif
                 decoding="async">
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
                {{-- The discount was stored and never drawn, so a card on offer
                     looked the same as one at full price. --}}
                @if (! empty($__row['discount_percent']))
                    <s>{{ $__row['compare_at_price_formatted'] }}</s>
                @endif
            @endif
        </p>
        <span class="tu-pcard__cat">{{ $__group === $product->platform ? 'كارت شحن · '.$__region : $__group }}</span>
    </div>
</article>
