<?php

namespace App\Models;

use App\Enums\Currency;
use App\Support\Money;
use Database\Factories\OrderItemFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OrderItem extends Model
{
    /** @use HasFactory<OrderItemFactory> */
    use HasFactory;

    protected $fillable = [
        'order_id',
        'product_id',
        'product_name',
        'unit_price_minor',
        'quantity',
        'line_total_minor',
        'player_id',
        'player_nickname',
        'player_id_verified',
        'verified_at',
    ];

    protected function casts(): array
    {
        return [
            'unit_price_minor' => 'integer',
            'quantity' => 'integer',
            'line_total_minor' => 'integer',
            'player_id_verified' => 'boolean',
            'verified_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function codes(): HasMany
    {
        return $this->hasMany(ProductCode::class);
    }

    public function lineTotal(): Money
    {
        return Money::of($this->line_total_minor, $this->order->currency ?? Currency::EGP);
    }
}
