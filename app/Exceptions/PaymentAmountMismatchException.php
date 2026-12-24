<?php

namespace App\Exceptions;

/**
 * A gateway event that is genuine but says a different sum than the order
 * asks for. The signature proves who sent it; it says nothing about whether
 * the buyer paid the right amount, so this is the check that protects the
 * stock and the code inventory.
 */
class PaymentAmountMismatchException extends DomainException
{
    public function __construct(
        public readonly int $expectedMinor,
        public readonly int $receivedMinor,
    ) {
        parent::__construct('قيمة الدفع لا تطابق إجمالي الطلب.');
    }

    public function statusCode(): int
    {
        return 422;
    }

    public function errorCode(): string
    {
        return 'amount_mismatch';
    }
}
