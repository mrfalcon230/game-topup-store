{{-- The language switch: one button that opens the full list. It appears in the
     header on a wide screen and inside the menu drawer on a phone, where the
     header has no room for it. --}}
<details class="tu-locale">
    <summary class="tu-locale__now" aria-label="{{ __('shop.nav.language') }}: {{ strtoupper(str_replace('_', '-', app()->getLocale())) }}">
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
