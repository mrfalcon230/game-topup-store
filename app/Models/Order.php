<?php

namespace App\Models;

use App\Enums\Currency;
use App\Enums\OrderStatus;
use App\Support\LogsActivity;
use App\Support\Money;
use Database\Factories\OrderFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class Order extends Model
{
    /** @use HasFactory<OrderFactory> */
    use HasFactory;

    use LogsActivity;

    protected $fillable = [
        'reference',
        'user_id',
        'contact_phone',
        'status',
        'currency',
        'exchange_rate',
        'discount_code_id',
        'discount_minor',
        'wallet_paid_minor',
        'subtotal_minor',
        'total_minor',
        'paid_at',
        'fulfilled_by',
        'fulfilled_at',
        'fulfilment_note',
        'fulfilled_at',
        'cancelled_at',
        'refunded_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'currency' => Currency::class,
            'exchange_rate' => 'decimal:8',
            'subtotal_minor' => 'integer',
            'discount_minor' => 'integer',
            'wallet_paid_minor' => 'integer',
            'total_minor' => 'integer',
            'paid_at' => 'datetime',
            'fulfilled_at' => 'datetime',
            'fulfilled_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $order): void {
            $order->reference ??= 'ORD-'.Str::upper(Str::random(10));
        });

        // The tracking timeline writes itself: whenever the status moves, the
        // move is stamped with its time, wherever it was made from.
        static::created(function (self $order): void {
            $order->statusEvents()->create([
                'status' => $order->status,
                'happened_at' => $order->created_at ?? now(),
            ]);
        });

        static::updated(function (self $order): void {
            if (! $order->wasChanged('status')) {
                return;
            }

            $order->statusEvents()->create([
                'status' => $order->status,
                'happened_at' => now(),
            ]);
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function statusEvents(): HasMany
    {
        return $this->hasMany(OrderStatusEvent::class)->orderBy('happened_at');
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function payment(): HasOne
    {
        return $this->hasOne(Payment::class);
    }

    /** @return HasMany<PaymentReceipt, $this> */
    public function receipts(): HasMany
    {
        return $this->hasMany(PaymentReceipt::class)->latest('id');
    }

    public function latestReceipt(): ?PaymentReceipt
    {
        return $this->relationLoaded('receipts')
            ? $this->receipts->first()
            : $this->receipts()->first();
    }

    public function discountCode(): BelongsTo
    {
        return $this->belongsTo(DiscountCode::class);
    }

    public function total(): Money
    {
        return Money::of($this->total_minor, $this->currency);
    }

    public function isPending(): bool
    {
        return $this->status === OrderStatus::Pending;
    }

    public function isAwaitingReview(): bool
    {
        return $this->status === OrderStatus::AwaitingReview;
    }

    public function isPaid(): bool
    {
        return $this->status === OrderStatus::Paid;
    }

    /** The admin who marked a manual top-up as shipped. */
    public function fulfilledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'fulfilled_by');
    }
}
