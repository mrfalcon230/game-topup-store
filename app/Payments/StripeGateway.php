<?php

namespace App\Payments;

use App\Exceptions\InvalidWebhookSignatureException;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Stripe Checkout (cards, Apple/Google Pay) for merchants in a country Stripe
 * onboards — Egypt is not one of them, a UAE/Gulf entity is.
 *
 * Webhook verification follows Stripe's documented scheme: the
 * `Stripe-Signature` header carries `t=<timestamp>` and one or more `v1=<sig>`
 * entries; the signed payload is "{t}.{raw body}" with HMAC-SHA256 and the
 * endpoint's signing secret.
 *
 * @see https://docs.stripe.com/webhooks/signature
 */
class StripeGateway implements PaymentGateway
{
    private const TOLERANCE_SECONDS = 300;

    /**
     * @param  array<string, mixed>  $config
     */
    public function __construct(private readonly array $config) {}

    public function key(): string
    {
        return 'stripe';
    }

    public function label(): string
    {
        return 'Stripe — بطاقة (كيان خليجي)';
    }

    public function isConfigured(): bool
    {
        return filled($this->config['secret_key'] ?? null) && filled($this->config['webhook_secret'] ?? null);
    }

    public function createCheckout(Order $order): CheckoutSession
    {
        $this->assertConfigured();

        $response = Http::withToken((string) $this->config['secret_key'])
            ->asForm()
            ->timeout(20)
            ->post('https://api.stripe.com/v1/checkout/sessions', [
                'mode' => 'payment',
                'success_url' => route('orders.show', $order),
                'cancel_url' => route('orders.show', $order),
                'client_reference_id' => $order->reference,
                'line_items[0][quantity]' => 1,
                'line_items[0][price_data][currency]' => strtolower($order->currency->value),
                'line_items[0][price_data][unit_amount]' => $order->total_minor,
                'line_items[0][price_data][product_data][name]' => 'Order '.$order->reference,
            ])->throw();

        return new CheckoutSession(
            reference: (string) $response->json('id'),
            redirectUrl: $response->json('url'),
            payload: ['stripe_session_id' => $response->json('id')],
        );
    }

    public function parseWebhook(Request $request): PaymentEvent
    {
        $this->assertConfigured();

        $payload = json_decode($request->getContent(), true) ?: [];
        $this->verifySignature($request->getContent(), (string) $request->header('Stripe-Signature', ''));

        $object = $payload['data']['object'] ?? [];
        $type = (string) ($payload['type'] ?? '');

        return new PaymentEvent(
            gateway: $this->key(),
            eventId: (string) ($payload['id'] ?? ''),
            orderReference: (string) ($object['client_reference_id'] ?? ''),
            status: $type === 'checkout.session.completed' ? 'succeeded' : 'failed',
            amountMinor: (int) ($object['amount_total'] ?? 0),
            paymentReference: isset($object['id']) ? (string) $object['id'] : null,
            raw: $payload,
        );
    }

    public function verifySignature(string $body, string $header): void
    {
        $timestamp = null;
        $signatures = [];

        foreach (explode(',', $header) as $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, null);

            if ($key === 't') {
                $timestamp = (int) $value;
            } elseif ($key === 'v1' && $value !== null) {
                $signatures[] = $value;
            }
        }

        if ($timestamp === null || $signatures === [] || abs(now()->getTimestamp() - $timestamp) > self::TOLERANCE_SECONDS) {
            throw new InvalidWebhookSignatureException;
        }

        $expected = hash_hmac('sha256', $timestamp.'.'.$body, (string) $this->config['webhook_secret']);

        foreach ($signatures as $signature) {
            if (hash_equals($expected, $signature)) {
                return;
            }
        }

        throw new InvalidWebhookSignatureException;
    }

    public function refund(Payment $payment, int $amountMinor): void
    {
        $this->assertConfigured();

        Http::withToken((string) $this->config['secret_key'])
            ->asForm()
            ->post('https://api.stripe.com/v1/refunds', [
                'payment_intent' => $payment->provider_reference,
                'amount' => $amountMinor,
            ])->throw();
    }

    private function assertConfigured(): void
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Stripe is missing secret_key or webhook_secret.');
        }
    }

    public function testConnection(): bool
    {
        if (! $this->isConfigured()) {
            return false;
        }

        return Http::withToken((string) $this->config['secret_key'])
            ->timeout(15)
            ->get('https://api.stripe.com/v1/balance')
            ->successful();
    }
}
