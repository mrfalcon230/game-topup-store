<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Something the seller needs to know about: stock running out, a payment that
 * failed, an order that could not be delivered. Kept in the database so the
 * panel can list it, and mailed to the admins.
 */
class AdminAlert extends Model
{
    public const TYPE_LOW_STOCK = 'low_stock';

    public const TYPE_PAYMENT_FAILED = 'payment_failed';

    public const TYPE_FULFILLMENT_FAILED = 'fulfillment_failed';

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
