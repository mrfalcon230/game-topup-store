<?php

namespace App\Support;

use App\Models\ApiKey;

/**
 * Holds the key that authenticated the current request, so the scope middleware
 * and the rate limiter do not have to look it up twice.
 */
class ApiKeyContext
{
    private ?ApiKey $key = null;

    public function set(ApiKey $key): void
    {
        $this->key = $key;
    }

    public function key(): ?ApiKey
    {
        return $this->key;
    }

    public function rateLimit(): int
    {
        return $this->key?->rate_limit_per_minute ?? 60;
    }
}
