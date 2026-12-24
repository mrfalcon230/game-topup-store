<?php

namespace App\Exceptions;

use App\Enums\OrderStatus;

class InvalidOrderTransitionException extends DomainException
{
    public static function between(OrderStatus $from, OrderStatus $to): self
    {
        return new self(sprintf('An order cannot move from %s to %s.', $from->value, $to->value));
    }

    public function statusCode(): int
    {
        return 409;
    }

    public function errorCode(): string
    {
        return 'invalid_order_transition';
    }
}
