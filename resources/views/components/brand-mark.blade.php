@props(['size' => 40])

{{-- The shop's mark and nothing else: a card in the theme's accent with a bolt
     cut out of it. Inline rather than an <img> so `--brand-500` and the glyph
     colour resolve against the theme that is running. --}}
<svg {{ $attributes->merge(['class' => 'tu-mark']) }}
     viewBox="0 0 96 96" width="{{ $size }}" height="{{ $size }}"
     role="img" aria-label="{{ __('shop.brand') }}">
    <path d="M23.00,24.00 H73.00 A15.00,15.00 0 0 1 88.00,39.00 V57.00 A15.00,15.00 0 0 1 73.00,72.00 H23.00 A15.00,15.00 0 0 1 8.00,57.00 V39.00 A15.00,15.00 0 0 1 23.00,24.00 Z"
          fill="var(--brand-500, #14532D)"/>
    <path d="M51.60,32.00 L34.80,49.60 L41.70,49.60 Q44.70,49.60 44.21,52.56 L42.30,64.00 L61.20,46.40 L54.30,46.40 Q51.30,46.40 51.36,43.40 L51.60,32.00 Z"
          fill="currentColor" fill-rule="nonzero"/>
</svg>
