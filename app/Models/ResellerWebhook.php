<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class ResellerWebhook extends Model
{
    /** @var array<int, string> */
    public const EVENTS = ['product.updated', 'price.updated', 'stock.updated', 'image.updated'];

    protected $fillable = ['api_key_id', 'user_id', 'url', 'events', 'secret', 'active', 'last_called_at', 'last_status'];

    protected $hidden = ['secret'];

    protected function casts(): array
    {
        return ['events' => 'array', 'active' => 'boolean', 'last_called_at' => 'datetime'];
    }

    public static function makeSecret(): string
    {
        return Str::random(48);
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(WebhookDelivery::class);
    }

    public function listensTo(string $event): bool
    {
        return $this->active && in_array($event, $this->events ?? [], true);
    }
}
