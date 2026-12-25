<?php

namespace App\Models;

use App\Enums\Currency;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

/**
 * A way to pay that a person checks by hand: a wallet number or a bank account
 * the shopper transfers to, then uploads the receipt for.
 */
class PaymentMethod extends Model
{
    public const FEE_NONE = 'none';

    public const FEE_PERCENT = 'percent';

    public const FEE_FIXED = 'fixed';

    protected $fillable = [
        'name',
        'logo_path',
        'qr_path',
        'account_number',
        'account_name',
        'instructions',
        'currency',
        'min_amount_minor',
        'max_amount_minor',
        'fee_type',
        'fee_value',
        'sort',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'currency' => Currency::class,
            'min_amount_minor' => 'integer',
            'max_amount_minor' => 'integer',
            'fee_value' => 'decimal:2',
            'sort' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /** @param  Builder<self>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true)->orderBy('sort')->orderBy('id');
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(PaymentReceipt::class);
    }

    public function logoUrl(): ?string
    {
        return $this->logo_path === null ? null : Storage::disk('public')->url($this->logo_path);
    }

    public function qrUrl(): ?string
    {
        return $this->qr_path === null ? null : Storage::disk('public')->url($this->qr_path);
    }

    /** The extra the shopper pays for using this method, on top of the order. */
    public function feeFor(Money $amount): Money
    {
        $fee = match ($this->fee_type) {
            self::FEE_PERCENT => (int) round($amount->minor * ((float) $this->fee_value) / 100),
            self::FEE_FIXED => Money::of((float) $this->fee_value, $this->currency)->minor,
            default => 0,
        };

        return Money::of($fee, $this->currency);
    }

    /** Whether an amount is inside the limits this method accepts. */
    public function accepts(int $minor): bool
    {
        if ($this->min_amount_minor !== null && $minor < $this->min_amount_minor) {
            return false;
        }

        return $this->max_amount_minor === null || $minor <= $this->max_amount_minor;
    }
}
