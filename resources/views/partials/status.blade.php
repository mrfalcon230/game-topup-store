<span class="badge
    @class([
        'bg-amber-50 text-amber-700' => $status === 'pending',
        'bg-emerald-50 text-emerald-700' => $status === 'paid',
        'bg-emerald-100 text-emerald-800' => $status === 'fulfilled',
        'bg-ink-100 text-ink-500' => in_array($status, ['cancelled', 'refunded']),
    ])">{{ ['pending' => 'بانتظار الدفع', 'paid' => 'مدفوع', 'fulfilled' => 'اتسلّم', 'cancelled' => 'ملغي', 'refunded' => 'مرتجع'][$status] ?? $status }}</span>
