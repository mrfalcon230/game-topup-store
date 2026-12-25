<?php

namespace App\Exceptions;

class InvalidWebhookSignatureException extends DomainException
{
    public function __construct()
    {
        parent::__construct('The webhook signature is missing or does not match the request body.');
    }

    public function statusCode(): int
    {
        return 401;
    }

    public function errorCode(): string
    {
        return 'invalid_signature';
    }
}
