<?php

declare(strict_types=1);

namespace PlayerVerify;

use PlayerVerify\Contracts\CacheStore;
use PlayerVerify\Contracts\GameProvider;
use PlayerVerify\Providers\CodashopProvider;
use PlayerVerify\Providers\EvogamestoreProvider;
use PlayerVerify\Providers\GameIdCheckerProvider;
use PlayerVerify\Providers\MidasbuyProvider;
use PlayerVerify\Providers\Shop2GameProvider;
use PlayerVerify\Support\ArrayCache;
use PlayerVerify\Support\Http;

/**
 * Builds the manager from a plain array (Laravel config or a standalone script),
 * so the same code runs inside the app and inside tests/run.php.
 */
final class Factory
{
    /** @param array<string, mixed> $config */
    public static function make(array $config, ?CacheStore $cache = null): PlayerVerifyManager
    {
        $timeout = (int) ($config['timeout'] ?? 6);
        $drivers = self::drivers($config);
        $providers = [];

        foreach ($drivers as $driver) {
            $provider = self::provider($driver, $config, $timeout);
            if ($provider !== null) {
                $providers[] = $provider;
            }
        }

        return new PlayerVerifyManager(
            $providers,
            $cache ?? new ArrayCache(),
            (int) ($config['cache_ttl'] ?? 600),
            (int) ($config['negative_ttl'] ?? 300),
            (string) ($config['cache_prefix'] ?? 'player_verify'),
        );
    }

    /** @param array<string, mixed> $config @return string[] */
    public static function drivers(array $config): array
    {
        $raw = $config['drivers'] ?? $config['driver'] ?? 'shop2game';

        if (is_array($raw)) {
            $list = $raw;
        } else {
            $list = explode(',', (string) $raw);
        }

        $out = [];
        foreach ($list as $item) {
            $name = strtolower(trim((string) $item));
            if ($name !== '') {
                $out[] = $name;
            }
        }

        return $out;
    }

    /** @param array<string, mixed> $config */
    private static function provider(string $driver, array $config, int $timeout): ?GameProvider
    {
        $section = isset($config[$driver]) && is_array($config[$driver]) ? $config[$driver] : [];
        $genericKey = (string) ($config['key'] ?? '');
        $genericUrl = (string) ($config['url'] ?? '');

        switch ($driver) {
            case 'shop2game':
                return new Shop2GameProvider(
                    new Http($timeout),
                    (string) ($section['cookie'] ?? ''),
                    (string) ($section['client_id'] ?? ''),
                    (int) ($section['app_id'] ?? 100067),
                );

            case 'codashop':
                return new CodashopProvider(new Http($timeout), (array) ($section['storefronts'] ?? []));

            case 'midasbuy':
                return new MidasbuyProvider(
                    new Http($timeout),
                    (string) ($section['key'] ?? ''),
                    (string) ($section['iv'] ?? ''),
                    (string) ($section['ctoken'] ?? ''),
                    (string) ($section['ctoken_ver'] ?? '1.0.1'),
                    (string) ($section['app_id'] ?? '1450015065'),
                    (string) ($section['zone_id'] ?? '1'),
                );

            case 'evogamestore':
                return new EvogamestoreProvider(
                    new Http($timeout),
                    (string) ($section['key'] ?? $genericKey),
                    (string) ($section['url'] ?? ($genericUrl !== '' ? $genericUrl : 'https://gamecheck.evogamestore.com')),
                );

            case 'gameidchecker':
                return new GameIdCheckerProvider(
                    new Http($timeout),
                    (string) ($section['key'] ?? $genericKey),
                    (string) ($section['url'] ?? ($genericUrl !== '' ? $genericUrl : 'https://gameidchecker.com')),
                    (string) ($section['rapidapi_host'] ?? ''),
                );
        }

        return null;
    }
}
