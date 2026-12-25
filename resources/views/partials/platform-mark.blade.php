{{--
    A letter, not a logo. A shop may name the platform it sells for; the mark
    belongs to its owner, and drawing it — in a file or in a path — is the same
    claim either way. The letter keeps the shape of the slot without it.
--}}
@php
    $__plat = trim((string) ($platform ?? ''));
    $__letter = $__plat === '' ? ($fallback ?? '?') : mb_strtoupper(mb_substr($__plat, 0, 1));
@endphp
<span class="tu-pmark tu-pmark--t" aria-hidden="true">{{ $__letter }}</span>
