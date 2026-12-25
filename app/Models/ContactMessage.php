<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One message from the contact form. New until the seller opens it, answered
 * once they have replied, so the panel can show what still needs a person.
 */
class ContactMessage extends Model
{
    public const STATUS_NEW = 'new';

    public const STATUS_ANSWERED = 'answered';

    protected $fillable = ['user_id', 'name', 'email', 'order_reference', 'message', 'status', 'ip', 'answered_at'];

    protected function casts(): array
    {
        return ['answered_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @param Builder<self> $query */
    public function scopeUnanswered(Builder $query): void
    {
        $query->where('status', self::STATUS_NEW);
    }
}
