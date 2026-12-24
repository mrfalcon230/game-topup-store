<?php

namespace App\Models;

use App\Enums\Currency;
use App\Support\LogsActivity;
use Illuminate\Database\Eloquent\Model;

/**
 * One row per currency the store can show: its rate against the base currency,
 * whether customers may pick it, and when the rate was last refreshed.
 */
class CurrencyRate extends Model
{
    use LogsActivity;

    protected $fillable = [
        'code',
        'rate',
        'enabled',
        'is_base',
        'rates_updated_at',
    ];

    protected function casts(): array
    {
        return [
            'code' => Currency::class,
            'rate' => 'decimal:8',
            'enabled' => 'boolean',
            'is_base' => 'boolean',
            'rates_updated_at' => 'datetime',
        ];
    }

    public function currency(): Currency
    {
        return $this->code;
    }
}
