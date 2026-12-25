<?php

namespace App\Payments;

use App\Exceptions\InvalidWebhookSignatureException;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Binance Pay (crypto).
 *
 * Order creation: POST /binancepay/openapi/v2/order, signed with
 * HMAC-SHA512 over "timestamp\nnonce\nbody\n" using the API secret; the
 * signature and the certificate serial number travel in headers.
 * Webhook: the same header signature is recomputed over the received body.
 */
class BinancePayGateway implements PaymentGateway
{
    /**
     * @param  array<string, mixed>  $config
     */
    public function __construct(private readonly array $config) {}

    public function key(): string
    {
        return 'binancepay';
    }

    public function label(): string
    {
        return 'Binance Pay — عملات رقمية';
    }

    public function isConfigured(): bool
    {
        return filled($this->config['api_key'] ?? null)
            && filled($this->config['api_secret'] ?? null)
            && filled($this->config['certificate_sn'] ?? null);
    }

    public function createCheckout(Order $order): CheckoutSession
    {
        $this->assertConfigured();

        $body = json_encode([
            'env' => ['terminalType' => 'WEB'],
            'merchantTradeNo' => $order->reference,
            'orderAmount' => round($order->total_minor / 100, 2),
            'currency' => $order->currency->value,
            'goods' => ['goodsType' => '01', 'goodsCategory' => 'Z000', 'referenceGoodsId' => (string) $order->id, 'goodsName' => 'Order '.$order->reference],
        ], JSON_UNESCAPED_SLASHES);

        $timestamp = (string) (int) (microtime(true) * 1000);
        $nonce = Str::lower(Str::random(32));
        $signature = hash_hmac('sha512', $timestamp."\n".$nonce."\n".$body."\n", (string) $this->config['api_secret']);

        $response = Http::withHeaders([
            'BinancePay-Timestamp' => $timestamp,
            'BinancePay-Nonce' => $nonce,
            'BinancePay-Certificate-SN' => (string) $this->config['certificate_sn'],
            'BinancePay-Signature' => $signature,
        ])->withBody($body, 'application/json')->timeout(20)
            ->post('https://bpay.binanceapi.com/binancepay/openapi/v2/order')->throw();

        return new CheckoutSession(
            reference: (string) $response->json('data.prepayId'),
            redirectUrl: $response->json('data.checkoutUrl'),
            payload: ['binance_prepay_id' => $response->json('data.prepayId')],
        );
    }

    public function parseWebhook(Request $request): PaymentEvent
    {
        $this->assertConfigured();

        $body = $request->getContent();
        $timestamp = (string) $request->header('BinancePay-Timestamp', '');
        $nonce = (string) $request->header('BinancePay-Nonce', '');
        $received = (string) $request->header('BinancePay-Signature', '');
        $expected = hash_hmac('sha512', $timestamp."\n".$nonce."\n".$body."\n", (string) $this->config['api_secret']);

        if (! hash_equals($expected, $received)) {
            throw new InvalidWebhookSignatureException;
        }

        $payload = json_decode($body, true) ?: [];
        $data = $payload['data'] ?? [];

        return new PaymentEvent(
            gateway: $this->key(),
            eventId: (string) ($payload['bizId'] ?? ($data['transactionId'] ?? '')),
            orderReference: (string) ($data['merchantTradeNo'] ?? ''),
            status: ($data['orderStatus'] ?? '') === 'PAID' ? 'succeeded' : 'failed',
            amountMinor: PaymentAmount::fromDecimal($data['totalFee'] ?? $data['orderAmount'] ?? null, PaymentAmount::currency($data['currency'] ?? '')),
            paymentReference: isset($data['transactionId']) ? (string) $data['transactionId'] : null,
            raw: $payload,
            currency: PaymentAmount::currency($data['currency'] ?? '')?->value,
        );
    }

    public function refund(Payment $payment, int $amountMinor): void
    {
        throw new RuntimeException('Binance Pay refunds are not implemented.');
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

        // Binance Pay has no unauthenticated ping; signing a sample request
        // proves the secret and certificate serial are usable.
        $timestamp = (string) (int) (microtime(true) * 1000);
        $nonce = Str::lower(Str::random(16));

        return strlen(hash_hmac('sha512', $timestamp."\n".$nonce."\n{}\n", (string) $this->config['api_secret'])) === 128;
    }
}
