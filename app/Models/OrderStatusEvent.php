<?php

namespace App\Models;

use App\Enums\OrderStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderStatusEvent extends Model
{
    protected $fillable = ['order_id', 'status', 'note', 'happened_at'];

    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'happened_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function labelAr(): string
    {
        return match ($this->status) {
            OrderStatus::Pending => 'اتستلم',
            OrderStatus::Paid => 'اتأكد الدفع وبيتجهز',
            OrderStatus::Fulfilled => 'اتسلم',
            OrderStatus::Cancelled => 'اتلغى',
            OrderStatus::Refunded => 'اترجعت فلوسه',
        };
    }
}
