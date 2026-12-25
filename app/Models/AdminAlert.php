<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Something the seller needs to know about: stock running out, a payment that
 * failed, an order that could not be delivered, a price moving, a burst of
 * failed sign-ins, a run of server errors. Kept in the database so the panel can
 * list it, and mailed to the admins.
 */
class AdminAlert extends Model
{
    public const TYPE_LOW_STOCK = 'low_stock';

    public const TYPE_PAYMENT_FAILED = 'payment_failed';

    public const TYPE_FULFILLMENT_FAILED = 'fulfillment_failed';

    /** Money arrived for an order that can no longer be paid (cancelled first). */
    public const TYPE_PAID_AFTER_CANCEL = 'paid_after_cancel';

    /** Someone is guessing at one account: five failures in ten minutes. */
    public const TYPE_LOGIN_BURST = 'login_burst';

    /** A product price moved. The quietest way to take money out of a shop. */
    public const TYPE_PRICE_CHANGED = 'price_changed';

    /** Server errors repeating inside one window: the shop is broken right now. */
    public const TYPE_SERVER_ERROR_BURST = 'server_error_burst';

    protected $fillable = ['type', 'title', 'body', 'meta', 'read_at'];

    protected function casts(): array
    {
        return ['meta' => 'array', 'read_at' => 'datetime'];
    }

    /** @param Builder<self> $query */
    public function scopeUnread(Builder $query): void
    {
        $query->whereNull('read_at');
    }
}
