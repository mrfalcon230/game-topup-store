{{--
    A failed load says so in the page instead of leaving an empty table behind.
--}}
@php
    $title = $title ?? 'الصفحة مش راضية تحمّل';
    $body = $body ?? 'حصلت مشكلة وإحنا بنجيب البيانات. جرّب تحدّث الصفحة، ولو المشكلة كملت كلّم الدعم.';
@endphp

<div class="ad-state ad-state--error" role="alert">
    <span class="ad-state__icon" aria-hidden="true">!</span>
    <p class="ad-state__title">{{ $title }}</p>
    <p class="ad-state__body">{{ $body }}</p>
    <button type="button" data-reload class="btn-ghost mt-2 text-xs">{{ __('admin.partials.reload') }}</button>
</div>
