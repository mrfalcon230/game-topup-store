{{--
    One empty state for every admin screen.
    The screen says what is missing and what to do about it, because a blank
    table looks identical to a broken one.
--}}
@php
    // Included, not mounted as a component, so the caller passes plain
    // variables and every value has a default here.
    $icon = $icon ?? 'inbox';
    $title = $title ?? 'مفيش حاجة هنا لسه';
    $body = $body ?? null;
    $action = $action ?? null;
    $href = $href ?? null;
@endphp

@php
    // Emoji render as empty boxes on machines without a colour emoji font, so
    // the state carries a drawn glyph from the same set the sidebar uses.
    $glyphs = [
        'inbox' => 'M4 5h16v14H4zM4 13h5l1 2h4l1-2h5',
        'check' => 'M20 6L9 17l-5-5',
        'search' => 'M11 19a8 8 0 1 0 0-16 8 8 0 0 0 0 16zM21 21l-4.3-4.3',
        'receipt' => 'M6 3h12v18l-6-4-6 4z',
    ];
    $glyph = $glyphs[$icon] ?? $glyphs['inbox'];
@endphp
<div class="ad-state">
    <span class="ad-state__icon" aria-hidden="true">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
            <path d="{{ $glyph }}" />
        </svg>
    </span>
    <p class="ad-state__title">{{ $title }}</p>
    @if ($body)
        <p class="ad-state__body">{{ $body }}</p>
    @endif
    @if ($action && $href)
        <a href="{{ $href }}" class="btn-primary mt-2 text-xs">{{ $action }}</a>
    @endif
</div>
