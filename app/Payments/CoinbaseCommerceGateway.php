<?php

namespace App\Payments;

use App\Exceptions\InvalidWebhookSignatureException;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Coinbase Commerce (crypto, hosted checkout).
 *
 * Charges are created at /charges; webhooks are signed with
 * HMAC-SHA256 of the raw body using the endpoint's shared secret, sent in the
 * `X-CC-Webhook-Signature` header.
 */
class CoinbaseCommerceGateway implements PaymentGateway
{
    /**
     * @param  array<string, mixed>  $config
     */
    public function __construct(private readonly array $config) {}

    public function key(): string
    {
        return 'coinbase';
    }

    public function label(): string
    {
        return 'Coinbase Commerce — عملات رقمية';
    }

    public function isConfigured(): bool
    {
        return filled($this->config['api_key'] ?? null) && filled($this->config['webhook_secret'] ?? null);
    }

    public function createCheckout(Order $order): CheckoutSession
    {
        $this->assertConfigured();

        $response = Http::withHeaders(['X-CC-Api-Key' => (string) $this->config['api_key']])
            ->acceptJson()
            ->timeout(20)
            ->post('https://api.commerce.coinbase.com/charges', [
                'name' => 'Order '.$order->reference,
                'description' => 'Digital goods order',
                'pricing_type' => 'fixed_price',
                'local_price' => [
                    'amount' => number_format($order->total_minor / 100, 2, '.', ''),
                    'currency' => $order->currency->value,
                ],
                'metadata' => ['order_reference' => $order->reference],
                'redirect_url' => route('orders.show', $order),
                'cancel_url' => route('orders.show', $order),
            ])->throw();

        return new CheckoutSession(
            reference: (string) $response->json('data.id'),
            redirectUrl: $response->json('data.hosted_url'),
            payload: ['coinbase_charge_id' => $response->json('data.id')],
        );
    }

    public function parseWebhook(Request $request): PaymentEvent
    {
        $this->assertConfigured();

        $body = $request->getContent();
        $received = (string) $request->header('X-CC-Webhook-Signature', '');

        if (! hash_equals(hash_hmac('sha256', $body, (string) $this->config['webhook_secret']), $received)) {
            throw new InvalidWebhookSignatureException;
        }

        $payload = json_decode($body, true) ?: [];
        $event = $payload['event'] ?? [];
        $charge = $event['data'] ?? [];
        $timeline = $charge['timeline'] ?? [];
        $latest = is_array($timeline) && $timeline !== [] ? end($timeline) : [];

        return new PaymentEvent(
            gateway: $this->key(),
            eventId: (string) ($event['id'] ?? ''),
            orderReference: (string) ($charge['metadata']['order_reference'] ?? ''),
            status: str_contains(strtolower((string) ($latest['status'] ?? '')), 'completed') ? 'succeeded' : 'failed',
            amountMinor: PaymentAmount::fromDecimal($charge['pricing']['local']['amount'] ?? null, PaymentAmount::currency($charge['pricing']['local']['currency'] ?? '')),
            paymentReference: isset($charge['code']) ? (string) $charge['code'] : null,
            raw: $payload,
            currency: PaymentAmount::currency($charge['pricing']['local']['currency'] ?? '')?->value,
        );
    }

    public function refund(Payment $payment, int $amountMinor): void
    {
        throw new RuntimeException('Coinbase Commerce refunds are issued from the dashboard.');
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

        return Http::withHeaders(['X-CC-Api-Key' => (string) $this->config['api_key']])
            ->timeout(15)
            ->get('https://api.commerce.coinbase.com/charges?limit=1')
            ->successful();
    }
}
