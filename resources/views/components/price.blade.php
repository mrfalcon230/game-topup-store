@props(['minor' => 0, 'currency' => null, 'convert' => true])

{{--
    Money renders as two isolated LTR runs: the amount, then the currency.
    Inside an RTL page that puts the number on the right and the currency to its
    left, which is how Arabic price lists read, and it stops the bidi algorithm
    from turning "100.00 ج.م" into "م.ج 100.00".

    With `convert` the amount is shown in the currency the visitor picked; the
    admin and order screens pass `false` so they keep the currency they stored.
--}}
@php
    $service = app(\App\Services\CurrencyService::class);
    $source = $currency instanceof \App\Enums\Currency
        ? $currency
        : ($currency ? \App\Enums\Currency::from($currency) : $service->base());

    $money = \App\Support\Money::of((int) $minor, $source);
    $shown = $convert ? $service->convert($money) : $money;
    $places = $shown->currency->exponent();
@endphp

<span {{ $attributes->merge(['class' => 'whitespace-nowrap']) }}>
    <bdi dir="ltr" class="font-semibold tabular-nums">{{ number_format($shown->minor / (10 ** $places), $places, '.', '') }}</bdi>
    <bdi dir="ltr" class="text-xs font-medium text-ink-500">{{ $shown->currency->symbol() }}</bdi>
</span>
