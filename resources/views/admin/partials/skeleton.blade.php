{{--
    A loading placeholder with the shape of the table it replaces, so the page
    does not jump when the rows arrive.
--}}
@php
    $rows = $rows ?? 5;
    $cols = $cols ?? 4;
@endphp

<div class="ad-state" role="status" aria-live="polite">
    <div class="w-full max-w-2xl space-y-3">
        @for ($r = 0; $r < $rows; $r++)
            <div class="flex gap-3">
                @for ($c = 0; $c < $cols; $c++)
                    <div class="ad-skel flex-1" style="opacity: {{ 1 - ($r * 0.12) }}"></div>
                @endfor
            </div>
        @endfor
    </div>
    <p class="ad-state__body mt-2">بنجهّز البيانات…</p>
</div>
