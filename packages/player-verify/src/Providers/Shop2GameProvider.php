<?php

declare(strict_types=1);

namespace PlayerVerify\Providers;

use PlayerVerify\Contracts\GameProvider;
use PlayerVerify\Support\Http;
use PlayerVerify\Support\ProviderResult;

/**
 * Garena's own Shop2Game ID login (the endpoint the official MENA top-up
 * centre shop2game.com uses when a buyer types a Free Fire UID).
 *
 * Measured 2025-12-25 from an Egyptian-facing page:
 *   POST https://shop2game.com/api/auth/player_id_login
 *   {"app_id":100067,"login_id":"608823917","app_server_id":0}
 *   -> {"nickname":"<shop name>","region":"EG"}   (verified in a real browser)
 *
 * IMPORTANT: the endpoint sits behind DataDome. From a plain server call you
 * usually get HTTP 403 with a captcha-delivery.com URL. The block is tied to
 * the caller's IP *and* to the datadome cookie, so a cookie captured on another
 * machine will not help. Options that do work:
 *   - run the lookup from a browser on the same server (headless Chrome), or
 *   - send a cookie + x-datadome-clientid captured on that same server IP.
 */
final class Shop2GameProvider implements GameProvider
{
    private const ENDPOINT = 'https://shop2game.com/api/auth/player_id_login';
    private const LOGIN_PAGE = 'https://shop2game.com/app/100067/idlogin';

    public function __construct(
        private readonly Http $http,
        private readonly string $cookie = '',
        private readonly string $clientId = '',
        private readonly int $appId = 100067,
    ) {
    }

    public function name(): string
    {
        return 'shop2game';
    }

    public function games(): array
    {
        return ['freefire'];
    }

    public function trustsNegative(): bool
    {
        return true;
    }

    public function lookup(string $game, string $playerId): array
    {
        if (!ctype_digit($playerId) || strlen($playerId) < 8 || strlen($playerId) > 12) {
            return ProviderResult::fail('INVALID_INPUT', 'Free Fire UID must be 8 to 12 digits.');
        }

        $headers = [
            'Accept' => 'application/json',
            'Accept-Language' => 'en-US,en;q=0.9',
            'Origin' => 'https://shop2game.com',
            'Referer' => self::LOGIN_PAGE,
        ];

        // Cold session: open the login page first so normal cookies are set.
        $this->http->get(self::LOGIN_PAGE, [
            'Accept' => 'text/html,application/xhtml+xml',
            'Accept-Language' => 'en-US,en;q=0.9',
        ]);

        if ($this->cookie !== '') {
            $headers['Cookie'] = $this->cookie;
        }
        if ($this->clientId !== '') {
            $headers['x-datadome-clientid'] = $this->clientId;
        }

        $payload = [
            'app_id' => $this->appId,
            'login_id' => $playerId,
            'app_server_id' => 0,
        ];

        $response = $this->http->postJson(self::ENDPOINT, $payload, $headers);

        if ($this->isChallenge($response)) {
            // A challenge can rotate the cookie; retry once without stale ones.
            $retryHeaders = $headers;
            unset($retryHeaders['Cookie'], $retryHeaders['x-datadome-clientid']);
            $response = $this->http->postJson(self::ENDPOINT, $payload, $retryHeaders);
        }

        $meta = [
            'http' => $response['status'],
            'ms' => $response['ms'],
            'error' => $response['error'],
        ];

        if ($response['error'] !== null) {
            return ProviderResult::fail('PROVIDER_ERROR', 'shop2game: ' . $response['error'], $meta);
        }

        if ($response['status'] === 429) {
            return ProviderResult::fail('RATE_LIMITED', 'shop2game rate limit reached.', $meta);
        }

        if ($this->isChallenge($response)) {
            return ProviderResult::fail(
                'BLOCKED',
                'shop2game answered with an anti-bot challenge (DataDome). Server-side calls are blocked; see README.',
                $meta
            );
        }

        if ($response['status'] !== 200 || !is_array($response['json'])) {
            return ProviderResult::fail(
                'PROVIDER_ERROR',
                'shop2game returned HTTP ' . $response['status'] . ' without usable JSON.',
                $meta
            );
        }

        $data = $response['json'];
        $nickname = $this->pick($data, ['nickname', 'data.nickname', 'player.nickname']);
        $region = $this->pick($data, ['region', 'country', 'data.region', 'data.country']);

        if ($nickname !== null && $nickname !== '' && strtolower($nickname) !== 'na') {
            return ProviderResult::success($nickname, $region, $meta);
        }

        $message = $this->pick($data, ['message', 'error', 'errorMsg', 'data.message']);

        return ProviderResult::fail('NOT_FOUND', $message !== null && $message !== '' ? $message : 'Free Fire account was not found.', $meta);
    }

    /** @param array{status:int,body:string,json:mixed} $response */
    private function isChallenge(array $response): bool
    {
        $url = is_array($response['json']) && isset($response['json']['url']) ? strtolower((string) $response['json']['url']) : '';
        $body = strtolower($response['body']);

        return str_contains($url, 'captcha-delivery.com')
            || str_contains($url, 'datadome')
            || (($response['status'] === 403 || $response['status'] === 429)
                && (str_contains($body, 'captcha-delivery.com') || str_contains($body, 'datadome')));
    }

    private function pick(array $data, array $paths): ?string
    {
        foreach ($paths as $path) {
            $value = $data;
            foreach (explode('.', $path) as $segment) {
                if (!is_array($value) || !array_key_exists($segment, $value)) {
                    continue 2;
                }
                $value = $value[$segment];
            }
            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        return null;
    }
}
