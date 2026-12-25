<?php

namespace App\Exceptions;

/**
 * A currency the store accepts has no stored rate. Pricing it at 1:1 would
 * charge a tenth of the price, so the sale stops here instead.
 */
class MissingExchangeRateException extends DomainException
{
    public static function for(string $currency): self
    {
        return new self('مفيش سعر صرف محفوظ للعملة '.$currency.'.');
    }

    public function statusCode(): int
    {
        return 503;
    }

    public function errorCode(): string
    {
        return 'missing_exchange_rate';
    }
}
