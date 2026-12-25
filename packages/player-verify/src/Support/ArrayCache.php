<?php

declare(strict_types=1);

namespace PlayerVerify\Support;

use PlayerVerify\Contracts\CacheStore;

/** In-process cache. Used by the standalone test runner. */
final class ArrayCache implements CacheStore
{
    /** @var array<string, array{expires:int, value:mixed}> */
    private array $items = [];

    public function get(string $key): mixed
    {
        if (! isset($this->items[$key])) {
            return null;
        }

        if ($this->items[$key]['expires'] < time()) {
            unset($this->items[$key]);

            return null;
        }

        return $this->items[$key]['value'];
    }

    public function put(string $key, mixed $value, int $ttlSeconds): void
    {
        $this->items[$key] = ['expires' => time() + $ttlSeconds, 'value' => $value];
    }
}
