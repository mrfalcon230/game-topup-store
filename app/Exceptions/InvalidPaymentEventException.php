<?php

namespace App\Exceptions;

/**
 * A gateway webhook that cannot be trusted to identify itself. An empty event
 * id makes every later payment look like a redelivery of the first one.
 */
class InvalidPaymentEventException extends DomainException
{
    public static function missingId(): self
    {
        return new self('حدث الدفع من غير معرّف. مش هنقبله.');
    }

    public static function unknownCurrency(string $code): self
    {
        return new self('البوابة بعتت عملة مش معروفة: '.$code.'.');
    }

    public function statusCode(): int
    {
        return 400;
    }

    public function errorCode(): string
    {
        return 'invalid_payment_event';
    }
}
