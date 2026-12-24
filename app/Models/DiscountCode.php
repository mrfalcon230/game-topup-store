<?php

namespace App\Models;

use App\Enums\Currency;
use App\Support\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A coupon the seller hands out. Percent codes take a slice off the eligible
 * subtotal; fixed codes take a flat amount off, never more than the cart.
 */
class DiscountCode extends Model
{
    use LogsActivity;

    public const TYPE_PERCENT = 'percent';

    public const TYPE_FIXED = 'fixed';

    public const SCOPE_ALL = 'all';

    public const SCOPE_CATEGORY = 'category';

    public const SCOPE_PRODUCT = 'product';

    protected $fillable = [
        'code',
        'type',
        'scope',
        'scope_id',
        'value',
        'currency',
        'starts_at',
        'ends_at',
        'min_subtotal_minor',
        'usage_limit',
        'per_customer_limit',
        'used_count',
        'is_active',
        'excluded_product_ids',
    ];

    protected function casts(): array
    {
        return [
            'value' => 'integer',
            'scope_id' => 'integer',
            'currency' => Currency::class,
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'min_subtotal_minor' => 'integer',
            'usage_limit' => 'integer',
            'per_customer_limit' => 'integer',
            'used_count' => 'integer',
            'is_active' => 'boolean',
            'excluded_product_ids' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $code): void {
            $code->code = mb_strtoupper(trim($code->code));
        });
    }

    public function redemptions(): HasMany
    {
        return $this->hasMany(DiscountRedemption::class);
    }

    public function isPercent(): bool
    {
        return $this->type === self::TYPE_PERCENT;
    }

    /**
     * @return array<int, int>
     */
    public function excludedProductIds(): array
    {
        return array_map('intval', $this->excluded_product_ids ?? []);
    }
}
