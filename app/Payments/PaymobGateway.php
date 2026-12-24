<?php

namespace App\Payments;

use App\Exceptions\InvalidWebhookSignatureException;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Paymob Accept (Egypt: cards, wallets, InstaPay through the same acceptance
 * flow).
 *
 * Flow implemented here, per Paymob's published docs:
 *   1. POST /api/auth/tokens               -> auth token
 *   2. POST /api/ecommerce/orders          -> order id
 *   3. POST /api/acceptance/payment_keys   -> payment key
 *   4. shopper pays at /api/acceptance/iframes/{iframe_id}?payment_token=...
 *
 * Webhook verification follows "HMAC Transaction Callback": SHA-512 over the
 * values of a fixed, ordered key list, compared with the `hmac` query param.
 *
 * @see https://developers.paymob.com/paymob-docs/developers/webhook-callbacks-and-hmac/hmac/hmac-transaction-callback
 */
class PaymobGateway implements PaymentGateway
{
    /** The exact order Paymob requires for the HMAC string. */
    private const HMAC_KEYS = [
        'amount_cents', 'created_at', 'currency', 'error_occured', 'has_parent_transaction',
        'obj.id', 'integration_id', 'is_3d_secure', 'is_auth', 'is_capture', 'is_refunded',
        'is_standalone_payment', 'is_voided', 'order.id', 'owner', 'pending',
        'source_data.pan', 'source_data.sub_type', 'source_data.type', 'success',
    ];

    /**
     * @param  array<string, mixed>  $config
     */
    public function __construct(private readonly array $config) {}

    public function key(): string
    {
        return 'paymob';
    }

    public function label(): string
    {
        return 'Paymob — بطاقة أو محفظة';
    }

    public function isConfigured(): bool
    {
        return filled($this->config['api_key'] ?? null)
            && filled($this->config['integration_id'] ?? null)
            && filled($this->config['iframe_id'] ?? null)
            && filled($this->config['hmac_secret'] ?? null);
    }

    public function createCheckout(Order $order): CheckoutSession
    {
        $this->assertConfigured();

        $authToken = $this->http()->post($this->base().'/api/auth/tokens', [
            'api_key' => $this->config['api_key'],
        ])->throw()->json('token');

        $orderId = $this->http()->post($this->base().'/api/ecommerce/orders', [
            'auth_token' => $authToken,
            'delivery_needed' => false,
            'amount_cents' => $order->total_minor,
            'currency' => $order->currency->value,
            'merchant_order_id' => $order->reference,
            'items' => [],
        ])->throw()->json('id');

        $paymentKey = $this->http()->post($this->base().'/api/acceptance/payment_keys', [
            'auth_token' => $authToken,
            'amount_cents' => $order->total_minor,
            'expiration' => 3600,
            'order_id' => $orderId,
            'currency' => $order->currency->value,
            'integration_id' => (int) $this->config['integration_id'],
            'billing_data' => [
                'first_name' => Str::before($order->user->name, ' ') ?: 'Customer',
                'last_name' => Str::after($order->user->name, ' ') ?: 'Customer',
                'email' => $order->user->email,
                'phone_number' => '+201000000000',
                'country' => 'EG',
                'city' => 'Cairo',
                'street' => 'NA',
                'building' => 'NA',
                'floor' => 'NA',
                'apartment' => 'NA',
                'state' => 'NA',
                'postal_code' => 'NA',
                'shipping_method' => 'NA',
            ],
        ])->throw()->json('token');

        return new CheckoutSession(
            reference: (string) $orderId,
            redirectUrl: $this->base().'/api/acceptance/iframes/'.$this->config['iframe_id'].'?payment_token='.$paymentKey,
            payload: ['paymob_order_id' => $orderId],
        );
    }

    public function parseWebhook(Request $request): PaymentEvent
    {
        $this->assertConfigured();

        $payload = json_decode($request->getContent(), true) ?: [];
        $received = (string) $request->query('hmac', '');

        if (! hash_equals($this->hmac($payload), $received)) {
            throw new InvalidWebhookSignatureException;
        }

        $obj = $payload['obj'] ?? [];
        $success = filter_var($obj['success'] ?? false, FILTER_VALIDATE_BOOL);

        return new PaymentEvent(
            gateway: $this->key(),
            eventId: (string) ($obj['id'] ?? ''),
            orderReference: (string) ($obj['order']['merchant_order_id'] ?? ''),
            status: $success ? 'succeeded' : 'failed',
            amountMinor: (int) ($obj['amount_cents'] ?? 0),
            paymentReference: isset($obj['id']) ? (string) $obj['id'] : null,
            raw: $payload,
        );
    }

    public function refund(Payment $payment, int $amountMinor): void
    {
        $this->assertConfigured();

        $authToken = $this->http()->post($this->base().'/api/auth/tokens', [
            'api_key' => $this->config['api_key'],
        ])->throw()->json('token');

        $this->http()->post($this->base().'/api/acceptance/void_refund/refund', [
            'auth_token' => $authToken,
            'transaction_id' => $payment->provider_reference,
            'amount_cents' => $amountMinor,
        ])->throw();
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function hmac(array $payload): string
    {
        $obj = $payload['obj'] ?? [];
        $parts = '';

        foreach (self::HMAC_KEYS as $key) {
            $parts .= match ($key) {
                'obj.id' => (string) ($obj['id'] ?? ''),
                'order.id' => (string) ($obj['order']['id'] ?? ''),
                'source_data.pan' => (string) ($obj['source_data']['pan'] ?? ''),
                'source_data.sub_type' => (string) ($obj['source_data']['sub_type'] ?? ''),
                'source_data.type' => (string) ($obj['source_data']['type'] ?? ''),
                default => $this->stringify($obj[$key] ?? ''),
            };
        }

        return hash_hmac('sha512', $parts, (string) $this->config['hmac_secret']);
    }

    private function stringify(mixed $value): string
    {
        return match (true) {
            is_bool($value) => $value ? 'true' : 'false',
            is_array($value) => (string) ($value['id'] ?? ''),
            default => (string) $value,
        };
    }

    private function http(): PendingRequest
    {
        return Http::acceptJson()->asJson()->timeout(20);
    }

    private function base(): string
    {
        return rtrim((string) ($this->config['base_url'] ?? 'https://accept.paymob.com'), '/');
    }

    private function assertConfigured(): void
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Paymob is missing api_key, integration_id, iframe_id or hmac_secret.');
        }
    }

    public function testConnection(): bool
    {
        if (! $this->isConfigured()) {
            return false;
        }

        return $this->http()->post($this->base().'/api/auth/tokens', [
            'api_key' => $this->config['api_key'],
        ])->successful();
    }
}
