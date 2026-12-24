<?php

namespace App\Exceptions;

class InsufficientStockException extends DomainException
{
    public static function forProduct(string $productName, int $requested, int $available): self
    {
        // The customer reads this one, so it is written in the store's
        // language, not the developer's.
        return new self(sprintf(
            'الكمية خلصت: طلبت %d من «%s» والمتاح %d.',
            $requested,
            $productName,
            $available,
        ));
    }

    public function statusCode(): int
    {
        return 422;
    }

    public function errorCode(): string
    {
        return 'insufficient_stock';
    }
}
