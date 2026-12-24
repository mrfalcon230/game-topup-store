<?php

namespace App\Exceptions;

class InsufficientStockException extends DomainException
{
    public static function forProduct(string $productName, int $requested, int $available): self
    {
        return new self(sprintf(
            'Not enough stock for "%s": requested %d, available %d.',
            $productName,
            $requested,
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
