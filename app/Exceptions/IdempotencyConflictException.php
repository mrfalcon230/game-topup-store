<?php

namespace App\Exceptions;

class IdempotencyConflictException extends DomainException
{
    public function __construct()
    {
        parent::__construct('This Idempotency-Key was already used with a different request body.');
    }

    public function statusCode(): int
    {
        return 409;
    }

    public function errorCode(): string
    {
        return 'idempotency_conflict';
    }
}
