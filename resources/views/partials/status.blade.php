<span @class([
        'badge',
        's-warn-soft s-warn' => $status === 'pending',
        's-ok-soft s-ok' => $status === 'paid',
        's-ok-soft s-ok' => $status === 'fulfilled',
        's-warn-soft s-warn' => $status === 'awaiting_review',
        's-off-soft s-off' => $status === 'rejected',
        's-ok-soft s-ok' => $status === 'processing',
        's-sunken s-mid' => in_array($status, ['cancelled', 'refunded']),
    ])>{{ ['pending' => __('admin.status.pending'), 'awaiting_review' => __('admin.status.awaiting_review'), 'rejected' => __('admin.status.rejected'), 'paid' => __('admin.status.paid'), 'processing' => __('admin.status.processing'), 'fulfilled' => __('admin.status.fulfilled'), 'cancelled' => __('admin.status.cancelled'), 'refunded' => __('admin.status.refunded')][$status] ?? $status }}</span>
