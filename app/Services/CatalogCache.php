<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;

/**
 * One version number for everything that changes what the catalog looks like.
 * Bumping it retires every cached page at once, which is cheaper and safer than
 * trying to forget each URL a product appears on.
 */
class CatalogCache
{
    public const ENABLED_KEY = 'catalog.cache.enabled';

    private const VERSION_KEY = 'catalog.version';

    public function version(): int
    {
        return (int) Cache::get(self::VERSION_KEY, 1);
    }

    public function flush(): void
    {
        Cache::forever(self::VERSION_KEY, $this->version() + 1);
    }

    public function enabled(): bool
    {
        return Cache::get(self::ENABLED_KEY, true) !== false;
    }

    public function setEnabled(bool $enabled): void
    {
        Cache::forever(self::ENABLED_KEY, $enabled);
    }
}
