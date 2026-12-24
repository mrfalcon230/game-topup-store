<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One refused webhook: the gateway said it collected a sum that is not the
 * order's total. Written before the refusal so the attempt survives even
 * though the settlement is rolled back.
 */
class PaymentAmountMismatch extends Model
{
    protected $fillable = [
        'order_id', 'order_reference', 'gateway', 'event_id',
        'expected_minor', 'received_minor', 'currency', 'ip', 'payload',
    ];

    protected function casts(): array
    {
        return ['payload' => 'array'];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
