<?php

namespace App\Models;

use App\Enums\ProductCodeStatus;
use Database\Factories\ProductCodeFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A single redeemable code in inventory. Codes are handed out by the
 * fulfillment job and are never exposed through the public API.
 */
class ProductCode extends Model
{
    /** @use HasFactory<ProductCodeFactory> */
    use HasFactory;

    protected $fillable = [
        'product_id',
        'code',
        'status',
        'order_item_id',
        'sold_at',
        'reserved_at',
    ];

    protected $hidden = [
        'code',
    ];

    protected function casts(): array
    {
        return [
            'status' => ProductCodeStatus::class,
            'sold_at' => 'datetime',
            'reserved_at' => 'datetime',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }
}
