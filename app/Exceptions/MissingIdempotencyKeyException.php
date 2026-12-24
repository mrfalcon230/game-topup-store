<?php

namespace App\Exceptions;

class MissingIdempotencyKeyException extends DomainException
{
    public function __construct()
    {
        parent::__construct('This endpoint requires an Idempotency-Key header.');
    }

    public function statusCode(): int
    {
        return 400;
    }

    public function errorCode(): string
    {
        return 'idempotency_key_required';
    }
}
