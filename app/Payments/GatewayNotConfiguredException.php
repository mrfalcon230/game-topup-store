<?php

namespace App\Payments;

use App\Exceptions\DomainException;

class GatewayNotConfiguredException extends DomainException
{
    public static function for(string $gateway): self
    {
        return new self("The {$gateway} gateway is not configured on this installation.");
    }

    public function statusCode(): int
    {
        return 503;
    }

    public function errorCode(): string
    {
        return 'gateway_not_configured';
    }
}
