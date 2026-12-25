<?php

declare(strict_types=1);

namespace PlayerVerify\Providers;

use PlayerVerify\Contracts\GameProvider;
use PlayerVerify\Support\Http;
use PlayerVerify\Support\ProviderResult;

/**
 * Codashop account confirmation (initPayment). No key needed.
 *
 * Measured 2025-12-25 with a real Egyptian Free Fire UID (608823917):
 *   POST https://order-sg.codashop.com/initPayment.action
 *   -> {"success":false,"errorCode":24,"errorMsg":"Topup region blocked for player"}
 *
 * So the endpoint answers, but a storefront only resolves accounts from its own
 * region. Codashop has no Egypt/MENA Free Fire storefront, which is why this
 * provider is a fallback and not the primary route for a MENA shop.
 *
 * A successful call returns the nickname in confirmationFields.roles[0].role
 * (Free Fire) or confirmationFields.username.
 */
final class CodashopProvider implements GameProvider
{
    private const ENDPOINT = 'https://order-sg.codashop.com/initPayment.action';

    /**
     * @param array<int, array{locale:string, page:string, shop_lang:string, vpp_id:string, price:string, voucher:string}> $storefronts
     */
    public function __construct(
        private readonly Http $http,
        private readonly array $storefronts = [],
    ) {
    }

    public function name(): string
    {
        return 'codashop';
    }

    public function games(): array
    {
        return ['freefire'];
    }

    public function trustsNegative(): bool
    {
        // "Topup region blocked" and RESULT_CODE 10001 both mean "this
        // storefront cannot answer", not "this account does not exist".
        return false;
    }

    public function lookup(string $game, string $playerId): array
    {
        if ($this->storefronts === []) {
            return ProviderResult::fail('NOT_CONFIGURED', 'No Codashop storefront is configured.');
        }

        $attempts = [];
        $lastMessage = 'Codashop could not answer for this account.';

        foreach ($this->storefronts as $storefront) {
            $this->http->clearCookies();

            $page = $this->http->get($storefront['page'], [
                'Accept' => 'text/html,application/xhtml+xml',
                'Accept-Language' => 'en-US,en;q=0.9',
            ]);

            $form = [
                'voucherPricePoint.id' => $storefront['vpp_id'],
                'voucherPricePoint.price' => $storefront['price'],
                'voucherPricePoint.variablePrice' => '0',
                'user.userId' => $playerId,
                'voucherTypeName' => $storefront['voucher'],
                'shopLang' => $storefront['shop_lang'],
            ];

            $response = $this->http->postForm(self::ENDPOINT, $form, [
                'Accept' => 'application/json, text/plain, */*',
                'Origin' => 'https://www.codashop.com',
                'Referer' => $storefront['page'],
                'X-Requested-With' => 'XMLHttpRequest',
            ]);

            $attempts[] = [
                'locale' => $storefront['locale'],
                'page_http' => $page['status'],
                'http' => $response['status'],
                'ms' => $response['ms'],
                'error' => $response['error'],
            ];

            if ($response['error'] !== null) {
                $lastMessage = 'Codashop: ' . $response['error'];
                continue;
            }

            if ($response['status'] === 429) {
                return ProviderResult::fail('RATE_LIMITED', 'Codashop rate limit reached.', ['attempts' => $attempts]);
            }

            if (!is_array($response['json'])) {
                $lastMessage = 'Codashop returned a non-JSON answer.';
                continue;
            }

            $data = $response['json'];
            $nickname = $this->pick($data, [
                'confirmationFields.roles.0.role',
                'confirmationFields.username',
                'confirmationFields.nickname',
                'data.username',
            ]);

            if ($nickname !== null && strtolower($nickname) !== 'na') {
                return ProviderResult::success($nickname, $this->pick($data, ['confirmationFields.roles.0.region']), [
                    'locale' => $storefront['locale'],
                    'attempts' => $attempts,
                ]);
            }

            $errorCode = $data['errorCode'] ?? null;
            $errorMsg = $this->pick($data, ['errorMsg', 'message']);
            $resultCode = $data['RESULT_CODE'] ?? null;

            if ($errorCode === 24) {
                $lastMessage = 'Codashop storefront ' . $storefront['locale'] . ': region blocked for this player.';
                continue;
            }

            if ($resultCode === 10001) {
                $lastMessage = 'Codashop storefront ' . $storefront['locale'] . ' rejected the request (10001).';
                continue;
            }

            if ($errorMsg !== null) {
                $lastMessage = $errorMsg;
                continue;
            }

            $lastMessage = 'Codashop returned no nickname for storefront ' . $storefront['locale'] . '.';
        }

        return ProviderResult::fail('PROVIDER_ERROR', $lastMessage, ['attempts' => $attempts]);
    }

    private function pick(array $data, array $paths): ?string
    {
        foreach ($paths as $path) {
            $value = $data;
            foreach (explode('.', $path) as $segment) {
                if (is_array($value) && ctype_digit($segment) && array_key_exists((int) $segment, $value)) {
                    $value = $value[(int) $segment];
                    continue;
                }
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
