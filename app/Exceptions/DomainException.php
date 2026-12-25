<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Base class for the business rules the API refuses to break. Each subclass
 * owns its HTTP status and a stable machine-readable code, so controllers stay
 * free of try/catch blocks and the response shape never drifts.
 */
abstract class DomainException extends RuntimeException
{
    abstract public function statusCode(): int;

    abstract public function errorCode(): string;
}
