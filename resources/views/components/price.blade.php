@props(['minor' => 0, 'currency' => 'ج.م'])

{{--
    Money renders as two isolated LTR runs: the amount, then the currency.
    Inside an RTL page that puts the number on the right and the currency to its
    left, which is how Arabic price lists read, and it stops the bidi algorithm
    from turning "100.00 ج.م" into "م.ج 100.00".
--}}
<span {{ $attributes->merge(['class' => 'whitespace-nowrap']) }}>
    <bdi dir="ltr" class="font-semibold tabular-nums">{{ number_format($minor / 100, 2) }}</bdi>
    <bdi dir="ltr" class="text-xs font-medium text-ink-500">{{ $currency }}</bdi>
</span>
