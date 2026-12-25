<?php

declare(strict_types=1);

namespace PlayerVerify\Contracts;

interface CacheStore
{
    public function get(string $key): mixed;

    public function put(string $key, mixed $value, int $ttlSeconds): void;
}
