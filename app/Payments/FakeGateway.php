<?php

namespace App\Payments;

use App\Exceptions\InvalidWebhookSignatureException;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * The gateway used in development, in the test suite and in this demo: it
 * implements the same contract as a real provider, with the same HMAC
 * signature rule, so the checkout and webhook code paths are the real ones.
 */
class FakeGateway implements PaymentGateway
{
    /**
     * @param  array<string, mixed>  $config
     */
    public function __construct(private readonly array $config) {}

    private function secret(): ?string
    {
        $secret = $this->config['secret'] ?? null;

        return is_string($secret) ? $secret : null;
    }

    public function key(): string
    {
        return 'fakegateway';
    }

    public function label(): string
    {
        return 'بطاقة تجريبية (بيئة اختبار)';
    }

    public function isConfigured(): bool
    {
        return is_string($this->secret()) && $this->secret() !== '';
    }

    public function createCheckout(Order $order): CheckoutSession
    {
        return new CheckoutSession(
            reference: 'pay_'.Str::lower(Str::random(20)),
            redirectUrl: route('orders.show', $order),
            payload: ['amount_minor' => $order->total_minor, 'currency' => $order->currency->value],
        );
    }

    public function parseWebhook(Request $request): PaymentEvent
    {
        $body = $request->getContent();
        $signature = (string) $request->header('X-Signature', '');

        if ($this->secret() === null || ! hash_equals(hash_hmac('sha256', $body, (string) $this->secret()), $signature)) {
            throw new InvalidWebhookSignatureException;
        }

        $payload = json_decode($body, true) ?: [];

        return new PaymentEvent(
            gateway: $this->key(),
            eventId: (string) ($payload['event_id'] ?? ''),
            orderReference: (string) ($payload['order_reference'] ?? ''),
            status: ($payload['status'] ?? '') === 'succeeded' ? 'succeeded' : 'failed',
            amountMinor: PaymentAmount::minor($payload['amount_minor'] ?? null),
            paymentReference: $payload['payment_reference'] ?? null,
            raw: $payload,
        );
    }

    public function refund(Payment $payment, int $amountMinor): void
    {
        // Nothing to call in the fake gateway; the state change is local.
    }

    public function testConnection(): bool
    {
        return $this->isConfigured();
    }
}
