<?php

declare(strict_types=1);

namespace PlayerVerify\Providers;

use PlayerVerify\Contracts\GameProvider;
use PlayerVerify\Support\Http;
use PlayerVerify\Support\ProviderResult;

/**
 * GameIDChecker. Two ways in, both need a key:
 *   - RapidAPI gateway (X-RapidAPI-Key + X-RapidAPI-Host), free tier 300 calls
 *     per month, Pro $4.99/mo for 300,000 calls.
 *   - Direct bearer key (Authorization: Bearer ...).
 *
 *   POST /check  {"game":"freefire","player_id":"608823917"}
 *   -> {"success":true,"data":{"valid":true,"nickname":"...","region_code":"EG"}}
 *
 * Measured 2025-12-25 through the keyless web endpoint: it answered
 * {"valid":false} for two Free Fire UIDs that Garena's own shop resolved, and
 * HTTP 502 for PUBG. Because of that, a negative answer here is NOT treated as
 * proof that the account is missing (trustsNegative() = false).
 */
final class GameIdCheckerProvider implements GameProvider
{
    public function __construct(
        private readonly Http $http,
        private readonly string $apiKey = '',
        private readonly string $baseUrl = 'https://gameidchecker.com',
        private readonly string $rapidApiHost = '',
    ) {
    }

    public function name(): string
    {
        return 'gameidchecker';
    }

    public function games(): array
    {
        return ['freefire', 'pubgmobile'];
    }

    public function trustsNegative(): bool
    {
        return false;
    }

    public function lookup(string $game, string $playerId): array
    {
        if ($this->apiKey === '') {
            return ProviderResult::fail('NOT_CONFIGURED', 'No API key set for the gameidchecker driver.');
        }

        $headers = ['Accept' => 'application/json'];

        if ($this->rapidApiHost !== '') {
            $headers['X-RapidAPI-Key'] = $this->apiKey;
            $headers['X-RapidAPI-Host'] = $this->rapidApiHost;
        } else {
            $headers['Authorization'] = 'Bearer ' . $this->apiKey;
        }

        $response = $this->http->postJson(rtrim($this->baseUrl, '/') . '/check', [
            'game' => $game === 'pubgmobile' ? 'pubgm' : 'freefire',
            'player_id' => $playerId,
        ], $headers);

        $meta = ['http' => $response['status'], 'ms' => $response['ms'], 'error' => $response['error']];

        if ($response['error'] !== null) {
            return ProviderResult::fail('PROVIDER_ERROR', 'GameIDChecker: ' . $response['error'], $meta);
        }

        if ($response['status'] === 429) {
            return ProviderResult::fail('RATE_LIMITED', 'GameIDChecker rate limit reached.', $meta);
        }

        if (!is_array($response['json'])) {
            return ProviderResult::fail('PROVIDER_ERROR', 'GameIDChecker returned a non-JSON answer (HTTP ' . $response['status'] . ').', $meta);
        }

        $data = $response['json'];

        if (($data['success'] ?? false) === true && isset($data['data']) && is_array($data['data'])) {
            $nickname = isset($data['data']['nickname']) && is_string($data['data']['nickname'])
                ? trim($data['data']['nickname'])
                : '';

            if (($data['data']['valid'] ?? false) === true && $nickname !== '' && strtolower($nickname) !== 'na') {
                $region = isset($data['data']['region_code']) && is_string($data['data']['region_code'])
                    ? $data['data']['region_code']
                    : null;

                return ProviderResult::success($nickname, $region, $meta);
            }

            return ProviderResult::fail('NOT_FOUND', 'GameIDChecker reports no nickname for this ID (not authoritative).', $meta);
        }

        $error = $data['error']['code'] ?? 'UNKNOWN';

        if ($error === 'UNAUTHORIZED') {
            return ProviderResult::fail('NOT_CONFIGURED', 'GameIDChecker rejected the API key.', $meta);
        }

        return ProviderResult::fail('PROVIDER_ERROR', 'GameIDChecker error: ' . $error, $meta);
    }
}
