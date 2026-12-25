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

    /**
     * The signing key.
     *
     * A configured value is used when it is a real one. When it is missing or
     * is a value published in `.env.example`, a demo install mints its own and
     * keeps it on disk: the shop still works with no setup, and the key on
     * GitHub is not the key this install signs with.
     */
    private function secret(): ?string
    {
        $secret = $this->config['secret'] ?? null;
        $secret = is_string($secret) ? trim($secret) : '';

        // In production this gateway has no secret at all. Returning the
        // configured one here was the hole: a shop that copied .env.example
        // kept the published value and signed webhooks with it, so anyone
        // could mark their own order paid.
        if (app()->isProduction()) {
            return null;
        }

        if ($secret !== '' && ! $this->isPublished($secret) && strlen($secret) >= 32) {
            return $secret;
        }

        return $this->generatedSecret();
    }

    private function isPublished(string $secret): bool
    {
        return in_array(strtolower($secret), self::PLACEHOLDERS, true)
            || in_array($secret, self::publishedSecrets(), true);
    }

    /** A per-install key, written once and reused. */
    private function generatedSecret(): string
    {
        $path = storage_path('app/fakegateway.secret');
        $existing = is_file($path) ? trim((string) file_get_contents($path)) : '';

        if (strlen($existing) >= 32) {
            return $existing;
        }

        $secret = Str::random(48);

        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0755, true);
        }

        file_put_contents($path, $secret);

        return $secret;
    }

    public function key(): string
    {
        return 'fakegateway';
    }

    public function label(): string
    {
        return 'بطاقة تجريبية (بيئة اختبار)';
    }

    /**
     * Secrets that ship in the repository are not secrets. A shop that copied
     * `.env.example` and changed only APP_KEY would otherwise come up with a
     * live gateway whose signing key is published on GitHub, and anyone could
     * sign a webhook for their own order and take the code for free.
     */
    private const PLACEHOLDERS = [
        'change-me-in-production',
        'change-me',
        'change-me-fake-webhook-secret',
        'secret',
        'test',
        'password',
        'fakegateway',
    ];

    public function isConfigured(): bool
    {
        // A demo gateway has no business answering in production at all: the
        // app also refuses to boot with it, and this closes the case where a
        // replica was started with a different PAYMENT_PROVIDER.
        if (app()->isProduction()) {
            return false;
        }

        $secret = $this->secret();

        return is_string($secret) && strlen($secret) >= 32;
    }

    /**
     * Every secret-looking value in .env.example. Empty outside a checkout.
     *
     * @return list<string>
     */
    private static function publishedSecrets(): array
    {
        $path = base_path('.env.example');

        if (! is_file($path)) {
            return [];
        }

        $values = [];

        foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            if (! str_contains($line, '=') || str_starts_with(ltrim($line), '#')) {
                continue;
            }

            [, $value] = explode('=', $line, 2);

            if (strlen(trim($value)) >= 32) {
                $values[] = trim($value);
            }
        }

        return $values;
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
        // A demo gateway must not settle a real order, whatever the signature
        // says. This is checked before anything is parsed.
        if (app()->isProduction() || ! $this->isConfigured()) {
            throw new InvalidWebhookSignatureException;
        }

        $body = $request->getContent();
        $signature = (string) $request->header('X-Signature', '');
        $secret = $this->secret();

        if ($secret === null || ! hash_equals(hash_hmac('sha256', $body, $secret), $signature)) {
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
