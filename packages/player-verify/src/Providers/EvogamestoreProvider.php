<?php

declare(strict_types=1);

namespace PlayerVerify\Providers;

use PlayerVerify\Contracts\GameProvider;
use PlayerVerify\Support\Http;
use PlayerVerify\Support\ProviderResult;

/**
 * GameCheck (gamecheck.evogamestore.com) — free API key, hard limit 10 checks
 * per key per day, 5 per minute. Documented at the provider's own /#docs page.
 *
 *   POST https://gamecheck.evogamestore.com/api/v1/check
 *   X-API-Key: EVOGAMESTORE_xxx
 *   {"game":"free-fire","user_id":"608823917"}
 *   -> {"status":"success","data":{"username":"...","region":null}}
 *
 * Measured 2025-12-25: the host sits behind Cloudflare and answers a plain
 * server call with a "Just a moment..." challenge from a datacenter IP, and
 * their upstream returned 503 "temporary_failure" for both Free Fire and PUBG
 * during the test. Keep it as a last resort, not the backbone.
 */
final class EvogamestoreProvider implements GameProvider
{
    private const GAME_MAP = [
        'freefire' => 'free-fire',
        'pubgmobile' => 'pubg-mobile',
    ];

    public function __construct(
        private readonly Http $http,
        private readonly string $apiKey = '',
        private readonly string $baseUrl = 'https://gamecheck.evogamestore.com',
    ) {
    }

    public function name(): string
    {
        return 'evogamestore';
    }

    public function games(): array
    {
        return array_keys(self::GAME_MAP);
    }

    public function trustsNegative(): bool
    {
        return true;
    }

    public function lookup(string $game, string $playerId): array
    {
        if ($this->apiKey === '') {
            return ProviderResult::fail('NOT_CONFIGURED', 'No API key set for the evogamestore driver.');
        }

        if (!isset(self::GAME_MAP[$game])) {
            return ProviderResult::fail('NOT_CONFIGURED', 'This game is not mapped for evogamestore.');
        }

        $response = $this->http->postJson(rtrim($this->baseUrl, '/') . '/api/v1/check', [
            'game' => self::GAME_MAP[$game],
            'user_id' => $playerId,
        ], [
            'X-API-Key' => $this->apiKey,
            'Accept' => 'application/json',
        ]);

        $meta = [
            'http' => $response['status'],
            'ms' => $response['ms'],
            'error' => $response['error'],
            'remaining_today' => $response['headers']['x-dailylimit-remaining'] ?? null,
        ];

        if ($response['error'] !== null) {
            return ProviderResult::fail('PROVIDER_ERROR', 'GameCheck: ' . $response['error'], $meta);
        }

        if ($response['status'] === 429) {
            return ProviderResult::fail('RATE_LIMITED', 'GameCheck daily/minute quota reached.', $meta);
        }

        if ($response['status'] === 401 || $response['status'] === 403) {
            return ProviderResult::fail('NOT_CONFIGURED', 'GameCheck rejected the API key.', $meta);
        }

        if (!is_array($response['json'])) {
            return ProviderResult::fail('PROVIDER_ERROR', 'GameCheck returned a non-JSON answer (HTTP ' . $response['status'] . ').', $meta);
        }

        $data = $response['json'];
        $status = isset($data['status']) ? (string) $data['status'] : '';
        $meta['status'] = $status;

        if ($status === 'success' && isset($data['data']['username'])) {
            $nickname = trim((string) $data['data']['username']);
            if ($nickname !== '' && strtolower($nickname) !== 'na') {
                $region = isset($data['data']['region']) && is_string($data['data']['region']) ? $data['data']['region'] : null;

                return ProviderResult::success($nickname, $region, $meta);
            }

            return ProviderResult::empty($nickname, $meta);
        }

        if ($status === 'not_found') {
            return ProviderResult::fail('NOT_FOUND', 'GameCheck reports no such account.', $meta);
        }

        return ProviderResult::fail(
            'PROVIDER_ERROR',
            'GameCheck could not answer: ' . ($data['message'] ?? 'temporary failure'),
            $meta
        );
    }
}
