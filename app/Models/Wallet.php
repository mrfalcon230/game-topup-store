<?php

namespace App\Models;

use App\Enums\Currency;
use App\Support\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Store credit for one customer, always kept in the store's base currency so a
 * deposit never changes value when the shopper switches currency.
 */
class Wallet extends Model
{
    use LogsActivity;

    protected $fillable = ['user_id', 'balance_minor', 'currency'];

    protected function casts(): array
    {
        return [
            'balance_minor' => 'integer',
            'currency' => Currency::class,
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(WalletTransaction::class);
    }
}
