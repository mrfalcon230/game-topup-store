<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WebhookDelivery extends Model
{
    protected $fillable = [
        'reseller_webhook_id',
        'event',
        'payload',
        'status_code',
        'attempts',
        'delivered_at',
        'last_error',
    ];

    protected function casts(): array
    {
        return ['payload' => 'array', 'delivered_at' => 'datetime', 'attempts' => 'integer'];
    }

    public function webhook(): BelongsTo
    {
        return $this->belongsTo(ResellerWebhook::class, 'reseller_webhook_id');
    }
}
