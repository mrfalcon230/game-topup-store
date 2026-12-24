<?php

namespace App\Enums;

enum Currency: string
{
    case EGP = 'EGP';
    case USD = 'USD';
    case EUR = 'EUR';
    case SAR = 'SAR';

    /**
     * Every amount in the API is stored as an integer in the currency's minor
     * unit (piastres, cents). Floats are never used for money.
     */
    public function exponent(): int
    {
        return 2;
    }

    public function symbol(): string
    {
        return match ($this) {
            self::EGP => 'EGP',
            self::USD => '$',
            self::EUR => '€',
            self::SAR => 'SAR',
        };
    }
}
