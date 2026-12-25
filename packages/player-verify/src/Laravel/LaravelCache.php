<?php

declare(strict_types=1);

namespace PlayerVerify\Laravel;

use Illuminate\Contracts\Cache\Repository;
use PlayerVerify\Contracts\CacheStore;

/** Bridges the package cache contract to Laravel's cache repository. */
final class LaravelCache implements CacheStore
{
    public function __construct(private readonly Repository $cache) {}

    public function get(string $key): mixed
    {
        return $this->cache->get($key);
    }

    public function put(string $key, mixed $value, int $ttlSeconds): void
    {
        $this->cache->put($key, $value, $ttlSeconds);
    }
}
