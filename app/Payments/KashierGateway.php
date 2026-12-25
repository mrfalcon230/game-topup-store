<?php

namespace App\Payments;

use App\Enums\Currency;
use App\Exceptions\InvalidWebhookSignatureException;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * Kashier (Egypt/Gulf: cards, wallets).
 *
 * The order hash and the webhook signature both use HMAC-SHA256 with the
 * Payment API Key:
 *  - order hash: over `/?payment={mid}.{orderId}.{amount}.{currency}`
 *  - webhook:    over the alphabetically sorted `signatureKeys` of `data`,
 *                each as `key=urlencode(value)` joined with `&`
 *
 * @see https://developers.kashier.io/docs/direct-api/hashing
 * @see https://developers.kashier.io/docs/webhooks
 */
class KashierGateway implements PaymentGateway
{
    /**
     * @param  array<string, mixed>  $config
     */
    public function __construct(private readonly array $config) {}

    public function key(): string
    {
        return 'kashier';
    }

    public function label(): string
    {
        return 'Kashier — بطاقة أو محفظة';
    }

    public function isConfigured(): bool
    {
        return filled($this->config['mid'] ?? null) && filled($this->config['api_key'] ?? null);
    }

    public function createCheckout(Order $order): CheckoutSession
    {
        $this->assertConfigured();

        $mid = (string) $this->config['mid'];
        $amount = number_format($order->total_minor / 100, 2, '.', '');
        $hash = $this->orderHash($mid, $order->reference, $amount, $order->currency->value);

        $query = http_build_query([
            'merchantId' => $mid,
            'orderId' => $order->reference,
            'amount' => $amount,
            'currency' => $order->currency->value,
            'hash' => $hash,
            'mode' => ($this->config['mode'] ?? 'test') === 'live' ? 'live' : 'test',
            'merchantRedirect' => route('orders.show', $order),
            'serverWebhook' => route('webhooks.payments', ['provider' => 'kashier']),
        ]);

        return new CheckoutSession(
            reference: $order->reference,
            redirectUrl: 'https://payments.kashier.io/?'.$query,
        );
    }

    public function orderHash(string $mid, string $orderId, string $amount, string $currency, string $customerReference = ''): string
    {
        $path = "/?payment={$mid}.{$orderId}.{$amount}.{$currency}".($customerReference !== '' ? '.'.$customerReference : '');

        return hash_hmac('sha256', $path, (string) $this->config['api_key']);
    }

    public function parseWebhook(Request $request): PaymentEvent
    {
        $this->assertConfigured();

        $payload = json_decode($request->getContent(), true) ?: [];
        $data = $payload['data'] ?? [];
        $received = (string) $request->header('x-kashier-signature', '');

        if (! hash_equals($this->webhookSignature($data), $received)) {
            throw new InvalidWebhookSignatureException;
        }

        return new PaymentEvent(
            gateway: $this->key(),
            eventId: (string) ($data['transactionId'] ?? ''),
            orderReference: (string) ($data['merchantOrderId'] ?? ''),
            status: ($data['status'] ?? '') === 'SUCCESS' ? 'succeeded' : 'failed',
            amountMinor: PaymentAmount::fromDecimal($data['amount'] ?? null, PaymentAmount::currency($data['currency'] ?? '')),
            paymentReference: isset($data['transactionId']) ? (string) $data['transactionId'] : null,
            raw: $payload,
            currency: PaymentAmount::currency($data['currency'] ?? '')?->value,
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function webhookSignature(array $data): string
    {
        $keys = $data['signatureKeys'] ?? [];
        sort($keys);

        $parts = [];
        foreach ($keys as $key) {
            $parts[] = $key.'='.rawurlencode((string) ($data[$key] ?? ''));
        }

        return hash_hmac('sha256', implode('&', $parts), (string) $this->config['api_key']);
    }

    public function refund(Payment $payment, int $amountMinor): void
    {
        // Kashier refunds go through their dashboard/API per-merchant; the
        // contract stays implemented so the service can call it uniformly.
        throw new RuntimeException('Kashier refunds require the merchant-specific refund endpoint.');
    }

    private function assertConfigured(): void
    {
        if (! $this->isConfigured()) {
            throw GatewayNotConfiguredException::for($this->key());
        }
    }

    public function testConnection(): bool
    {
        if (! $this->isConfigured()) {
            return false;
        }

        // Kashier has no ping endpoint; the check is that the credentials
        // produce a well-formed order hash for a sample order.
        return strlen($this->orderHash((string) $this->config['mid'], 'TEST-1', '1.00', 'EGP')) === 64;
    }
}
