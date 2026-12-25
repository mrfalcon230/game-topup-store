<?php

namespace App\Payments;

use App\Exceptions\InvalidWebhookSignatureException;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * BTCPay Server (self-hosted, no KYC, no third party).
 *
 * Invoice: POST /api/v1/stores/{storeId}/invoices with a store API key.
 * Webhook: `BTCPay-Sig: sha256=<hmac>` — HMAC-SHA256 of the raw body with the
 * webhook secret you set on the store.
 */
class BtcPayGateway implements PaymentGateway
{
    /**
     * @param  array<string, mixed>  $config
     */
    public function __construct(private readonly array $config) {}

    public function key(): string
    {
        return 'btcpay';
    }

    public function label(): string
    {
        return 'BTCPay Server — عملات رقمية (self-hosted)';
    }

    public function isConfigured(): bool
    {
        return filled($this->config['host'] ?? null)
            && filled($this->config['store_id'] ?? null)
            && filled($this->config['api_key'] ?? null)
            && filled($this->config['webhook_secret'] ?? null);
    }

    public function createCheckout(Order $order): CheckoutSession
    {
        $this->assertConfigured();

        $host = rtrim((string) $this->config['host'], '/');

        $response = Http::withToken((string) $this->config['api_key'])
            ->acceptJson()
            ->timeout(20)
            ->post("{$host}/api/v1/stores/{$this->config['store_id']}/invoices", [
                'amount' => number_format($order->total_minor / 100, 2, '.', ''),
                'currency' => $order->currency->value,
                'metadata' => ['orderReference' => $order->reference],
                'checkout' => [
                    'redirectURL' => route('orders.show', $order),
                    'redirectAutomatically' => true,
                ],
            ])->throw();

        return new CheckoutSession(
            reference: (string) $response->json('id'),
            redirectUrl: $response->json('checkoutLink'),
            payload: ['btcpay_invoice_id' => $response->json('id')],
        );
    }

    public function parseWebhook(Request $request): PaymentEvent
    {
        $this->assertConfigured();

        $body = $request->getContent();
        $received = (string) $request->header('BTCPay-Sig', '');
        $expected = 'sha256='.hash_hmac('sha256', $body, (string) $this->config['webhook_secret']);

        if (! hash_equals($expected, $received)) {
            throw new InvalidWebhookSignatureException;
        }

        $payload = json_decode($body, true) ?: [];

        return new PaymentEvent(
            gateway: $this->key(),
            eventId: (string) ($payload['invoiceId'] ?? ''),
            orderReference: (string) ($payload['metadata']['orderReference'] ?? ''),
            status: in_array(($payload['type'] ?? ''), ['InvoiceSettled', 'InvoicePaymentSettled'], true) ? 'succeeded' : 'failed',
            amountMinor: PaymentAmount::fromDecimal($payload['amount'] ?? null, PaymentAmount::currency($payload['currency'] ?? '')),
            paymentReference: isset($payload['invoiceId']) ? (string) $payload['invoiceId'] : null,
            raw: $payload,
            currency: PaymentAmount::currency($payload['currency'] ?? '')?->value,
        );
    }

    public function refund(Payment $payment, int $amountMinor): void
    {
        throw new RuntimeException('BTCPay refunds are issued from the store dashboard.');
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

        $host = rtrim((string) $this->config['host'], '/');

        return Http::withToken((string) $this->config['api_key'])
            ->timeout(15)
            ->get("{$host}/api/v1/stores/{$this->config['store_id']}")
            ->successful();
    }
}
