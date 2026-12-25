<?php

declare(strict_types=1);

namespace PlayerVerify\Providers;

use PlayerVerify\Contracts\GameProvider;
use PlayerVerify\Support\Http;
use PlayerVerify\Support\ProviderResult;

/**
 * Midasbuy getCharac (Tencent's own PUBG Mobile UC shop).
 *
 * The request body is the official xMidas payload: compact JSON, AES-256-CBC,
 * base64. Measured 2025-12-25 against PUBG UID 5920831844:
 *
 *   POST https://www.midasbuy.com/interface/getCharac
 *   -> {"ret":1101,"err_code":1101,"msg":"risk verify required",
 *       "risk_check_data":{"action":"validate_graphic", ...}}
 *
 * The ciphertext is accepted (a wrong key gives a different error), but every
 * call now lands in Tencent's risk control: the page runs the Aegis device SDK
 * and sends fingerprint data we do not have. The same UID resolves fine in the
 * real browser (nickname "Khalid1100"), so the encryption is right and the
 * blocker is the risk check, not the crypto.
 *
 * Practical consequence: this provider only works when Midasbuy does not ask
 * for verification, or when the request is made from a warmed browser session.
 * It is kept as a fallback because the day the risk gate relaxes it starts
 * working with zero code changes.
 */
final class MidasbuyProvider implements GameProvider
{
    private const ENDPOINT = 'https://www.midasbuy.com/interface/getCharac';
    private const DEFAULT_REFERER = 'https://www.midasbuy.com/common-sdk?id=playerid_enter&appid=1450015065&country=bd&removeIframeBeforeLoad=true&from=self.midasbuy_saas&lang=en&shopcode=midasbuy';

    public function __construct(
        private readonly Http $http,
        private readonly string $keyHex = '',
        private readonly string $iv = '',
        private readonly string $ctoken = '',
        private readonly string $ctokenVersion = '1.0.1',
        private readonly string $appId = '1450015065',
        private readonly string $zoneId = '1',
        private readonly string $referer = self::DEFAULT_REFERER,
    ) {
    }

    public function name(): string
    {
        return 'midasbuy';
    }

    public function games(): array
    {
        return ['pubgmobile'];
    }

    public function trustsNegative(): bool
    {
        return false;
    }

    public function lookup(string $game, string $playerId): array
    {
        if (!function_exists('openssl_encrypt')) {
            return ProviderResult::fail('NOT_CONFIGURED', 'PHP OpenSSL extension is missing.');
        }

        if (!ctype_xdigit($this->keyHex) || strlen($this->keyHex) !== 64 || strlen($this->iv) !== 16 || $this->ctoken === '') {
            return ProviderResult::fail(
                'NOT_CONFIGURED',
                'Midasbuy needs a 64-hex key, a 16-byte IV and a ctoken. Set them in .env or disable this driver.'
            );
        }

        if (!ctype_digit($playerId) || strlen($playerId) < 6 || strlen($playerId) > 14) {
            return ProviderResult::fail('INVALID_INPUT', 'PUBG Mobile player ID must be numeric.');
        }

        $plaintext = json_encode([
            'browserParams' => '',
            'appid' => $this->appId,
            'zoneid' => $this->zoneId,
            'openid' => $playerId,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        if (!is_string($plaintext)) {
            return ProviderResult::fail('PROVIDER_ERROR', 'Could not build the Midasbuy payload.');
        }

        $encrypted = openssl_encrypt($plaintext, 'aes-256-cbc', hex2bin($this->keyHex), OPENSSL_RAW_DATA, $this->iv);

        if (!is_string($encrypted)) {
            return ProviderResult::fail('PROVIDER_ERROR', 'Could not encrypt the Midasbuy payload.');
        }

        // Normal domain cookies first, exactly like the browser flow.
        $this->http->get($this->referer, [
            'Accept' => 'text/html,application/xhtml+xml',
        ]);

        $response = $this->http->postJson(self::ENDPOINT, [
            'encrypt_msg' => base64_encode($encrypted),
            'ctoken_ver' => $this->ctokenVersion,
            'ctoken' => $this->ctoken,
            'hostname' => 'www.midasbuy.com',
        ], [
            'Origin' => 'https://www.midasbuy.com',
            'Referer' => $this->referer,
            'Accept' => 'application/json, text/plain, */*',
        ]);

        $meta = ['http' => $response['status'], 'ms' => $response['ms'], 'error' => $response['error']];

        if ($response['error'] !== null) {
            return ProviderResult::fail('PROVIDER_ERROR', 'Midasbuy: ' . $response['error'], $meta);
        }

        if ($response['status'] === 429) {
            return ProviderResult::fail('RATE_LIMITED', 'Midasbuy rate limit reached.', $meta);
        }

        if (!is_array($response['json'])) {
            return ProviderResult::fail('PROVIDER_ERROR', 'Midasbuy returned a non-JSON answer.', $meta);
        }

        $data = $response['json'];
        $ret = isset($data['ret']) ? (int) $data['ret'] : -1;
        $meta['ret'] = $ret;

        if ($ret === 1101) {
            return ProviderResult::fail(
                'BLOCKED',
                'Midasbuy asked for risk verification (ret 1101). The account cannot be checked from a server without a browser session.',
                $meta
            );
        }

        if ($ret === 6) {
            return ProviderResult::fail('BLOCKED', 'Midasbuy ctoken expired (ret 6). Refresh the session values in .env.', $meta);
        }

        if ($ret === 0) {
            $raw = isset($data['info']['charac_name']) ? (string) $data['info']['charac_name'] : '';
            $nickname = trim(rawurldecode($raw));

            if ($nickname !== '' && strtolower($nickname) !== 'na') {
                $region = null;
                foreach (['active_country', 'register_country'] as $field) {
                    if (isset($data['info'][$field]) && is_string($data['info'][$field])) {
                        $region = $data['info'][$field];
                        break;
                    }
                }

                return ProviderResult::success($nickname, $region, $meta);
            }

            return ProviderResult::empty($raw, $meta);
        }

        $message = isset($data['msg']) && is_string($data['msg']) ? $data['msg'] : 'PUBG Mobile account was not found by Midasbuy.';

        return ProviderResult::fail('NOT_FOUND', $message, $meta);
    }
}
