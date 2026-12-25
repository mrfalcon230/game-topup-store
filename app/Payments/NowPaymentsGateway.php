<?php

namespace App\Payments;

use App\Exceptions\InvalidWebhookSignatureException;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * NOWPayments (crypto, non-custodial).
 *
 * Invoice creation: POST /v1/invoice with the x-api-key header.
 * IPN verification: HMAC-SHA512 over the payload's values, keys sorted
 * alphabetically, compared with the `x-nowpayments-sig` header.
 *
 * @see https://documenter.getpostman.com/view/7907941/S1a32n38
 */
class NowPaymentsGateway implements PaymentGateway
{
    /**
     * @param  array<string, mixed>  $config
     */
    public function __construct(private readonly array $config) {}

    public function key(): string
    {
        return 'nowpayments';
    }

    public function label(): string
    {
        return 'NOWPayments — عملات رقمية';
    }

    public function isConfigured(): bool
    {
        return filled($this->config['api_key'] ?? null) && filled($this->config['ipn_secret'] ?? null);
    }

    public function createCheckout(Order $order): CheckoutSession
    {
        $this->assertConfigured();

        $response = Http::withHeaders(['x-api-key' => (string) $this->config['api_key']])
            ->acceptJson()
            ->timeout(20)
            ->post('https://api.nowpayments.io/v1/invoice', [
                'price_amount' => $order->total_minor / 100,
                'price_currency' => strtolower($order->currency->value),
                'order_id' => $order->reference,
                'order_description' => 'Order '.$order->reference,
                'ipn_callback_url' => route('webhooks.payments', ['provider' => 'nowpayments']),
                'success_url' => route('orders.show', $order),
                'cancel_url' => route('orders.show', $order),
            ])->throw();

        return new CheckoutSession(
            reference: (string) $response->json('id'),
            redirectUrl: $response->json('invoice_url'),
            payload: ['nowpayments_invoice_id' => $response->json('id')],
        );
    }

    public function parseWebhook(Request $request): PaymentEvent
    {
        $this->assertConfigured();

        $payload = json_decode($request->getContent(), true) ?: [];
        $received = (string) $request->header('x-nowpayments-sig', '');

        if (! hash_equals($this->signature($payload), $received)) {
            throw new InvalidWebhookSignatureException;
        }

        $status = (string) ($payload['payment_status'] ?? '');

        return new PaymentEvent(
            gateway: $this->key(),
            eventId: (string) ($payload['payment_id'] ?? ''),
            orderReference: (string) ($payload['order_id'] ?? ''),
            status: in_array($status, ['finished', 'confirmed'], true) ? 'succeeded' : 'failed',
            amountMinor: PaymentAmount::fromDecimal($payload['price_amount'] ?? null, PaymentAmount::currency($payload['price_currency'] ?? '')),
            paymentReference: isset($payload['payment_id']) ? (string) $payload['payment_id'] : null,
            raw: $payload,
            currency: PaymentAmount::currency($payload['price_currency'] ?? '')?->value,
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function signature(array $payload): string
    {
        $sorted = $payload;
        ksort($sorted);

        return hash_hmac('sha512', json_encode($sorted, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), (string) $this->config['ipn_secret']);
    }

    public function refund(Payment $payment, int $amountMinor): void
    {
        throw new RuntimeException('NOWPayments refunds are handled through their dashboard.');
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

        return Http::withHeaders(['x-api-key' => (string) $this->config['api_key']])
            ->timeout(15)
            ->get('https://api.nowpayments.io/v1/status')
            ->successful();
    }
}
