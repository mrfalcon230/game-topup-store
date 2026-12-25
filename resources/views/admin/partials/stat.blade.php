@php
    $spark = $stat['spark'] ?? null;
    $points = [];

    // A line needs at least two days that actually sold something. A shop two
    // days old was drawing a seven-day line flat along the floor, which reads
    // as "trade collapsed" when the truth is "there is no history yet".
    $daysWithSales = is_array($spark) ? count(array_filter($spark, fn ($value): bool => (int) $value !== 0)) : 0;

    if (! empty($spark) && $daysWithSales >= 2) {
        $peak = max(1, max($spark));
        foreach ($spark as $i => $value) {
            $points[] = round($i * (72 / max(1, count($spark) - 1)), 1).','.round(30 - ($value / $peak) * 26, 1);
        }
    }
@endphp

<p class="stat__label">{{ $stat['label'] }}</p>
<div class="stat__row">
    <p class="stat__value {{ $stat['tone'] ?? 'text-ink-900' }}">{{ $stat['value'] }}</p>

    @if (! empty($points))
        <svg class="stat__spark" viewBox="0 0 72 32" fill="none" aria-hidden="true">
            <polyline points="{{ implode(' ', $points) }}" stroke="currentColor" stroke-width="2"
                      stroke-linecap="round" stroke-linejoin="round" class="text-brand-500" />
        </svg>
    @elseif (is_array($spark))
        <span class="stat__note" title="الرسم بيظهر بعد يومين فيهم مبيعات">مش كفاية تاريخ</span>
    @endif
</div>

<div class="flex items-center justify-between gap-2">
    <p class="text-caption text-ink-500">{{ $stat['hint'] }}</p>
    @if (isset($stat['delta']))
        <span @class([
            'stat__delta',
            'stat__delta--up' => $stat['delta'] > 0,
            'stat__delta--down' => $stat['delta'] < 0,
            'stat__delta--flat' => $stat['delta'] === 0,
        ])>
            {{-- A sign, not an arrow: in RTL an arrow glyph sits on the wrong
                 side of the number and reads as the opposite direction. --}}
            <bdi dir="ltr">{{ $stat['delta'] > 0 ? '+' : ($stat['delta'] < 0 ? '−' : '') }}{{ abs($stat['delta']) }}%</bdi>
        </span>
    @endif
</div>
