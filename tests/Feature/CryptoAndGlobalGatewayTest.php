<?php

namespace Tests\Feature;

use App\Exceptions\InvalidWebhookSignatureException;
use App\Payments\BinancePayGateway;
use App\Payments\BtcPayGateway;
use App\Payments\CoinbaseCommerceGateway;
use App\Payments\NowPaymentsGateway;
use App\Payments\StripeGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CryptoAndGlobalGatewayTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function stripe_signatures_are_verified_with_a_timestamp_tolerance(): void
    {
        $gateway = new StripeGateway(['secret_key' => 'sk', 'webhook_secret' => 'whsec']);
        $body = json_encode([
            'id' => 'evt_1',
            'type' => 'checkout.session.completed',
            'data' => ['object' => ['id' => 'cs_1', 'client_reference_id' => 'ORD-1', 'amount_total' => 25000]],
        ], JSON_THROW_ON_ERROR);

        $timestamp = now()->getTimestamp();
        $signature = hash_hmac('sha256', $timestamp.'.'.$body, 'whsec');

        $event = $gateway->parseWebhook($this->request($body, ['Stripe-Signature' => "t={$timestamp},v1={$signature}"]));

        $this->assertSame('ORD-1', $event->orderReference);
        $this->assertSame('succeeded', $event->status);
        $this->assertSame(25000, $event->amountMinor);

        $this->expectException(InvalidWebhookSignatureException::class);
        $gateway->parseWebhook($this->request($body, ['Stripe-Signature' => "t={$timestamp},v1=deadbeef"]));
    }

    #[Test]
    public function a_stale_stripe_signature_is_rejected_even_when_correct(): void
    {
        $gateway = new StripeGateway(['secret_key' => 'sk', 'webhook_secret' => 'whsec']);
        $body = '{"id":"evt_1"}';
        $timestamp = now()->subHour()->getTimestamp();
        $signature = hash_hmac('sha256', $timestamp.'.'.$body, 'whsec');

        $this->expectException(InvalidWebhookSignatureException::class);
        $gateway->parseWebhook($this->request($body, ['Stripe-Signature' => "t={$timestamp},v1={$signature}"]));
    }

    #[Test]
    public function nowpayments_ipn_signatures_are_verified_over_sorted_keys(): void
    {
        $gateway = new NowPaymentsGateway(['api_key' => 'k', 'ipn_secret' => 'ipn']);

        $payload = [
            'payment_id' => 'pay-1',
            'payment_status' => 'finished',
            'order_id' => 'ORD-9',
            'price_amount' => 199.5,
        ];

        $event = $gateway->parseWebhook($this->request(
            json_encode($payload, JSON_THROW_ON_ERROR),
            ['x-nowpayments-sig' => $gateway->signature($payload)],
        ));

        $this->assertSame('ORD-9', $event->orderReference);
        $this->assertSame('succeeded', $event->status);
        $this->assertSame(19950, $event->amountMinor);

        $this->expectException(InvalidWebhookSignatureException::class);
        $gateway->parseWebhook($this->request(json_encode($payload, JSON_THROW_ON_ERROR), ['x-nowpayments-sig' => 'nope']));
    }

    #[Test]
    public function coinbase_webhook_signatures_use_the_raw_body(): void
    {
        $gateway = new CoinbaseCommerceGateway(['api_key' => 'k', 'webhook_secret' => 'shared']);
        $body = json_encode([
            'event' => [
                'id' => 'evt-9',
                'data' => [
                    'code' => 'CHARGE1',
                    'metadata' => ['order_reference' => 'ORD-7'],
                    'pricing' => ['local' => ['amount' => '150.00']],
                    'timeline' => [['status' => 'COMPLETED']],
                ],
            ],
        ], JSON_THROW_ON_ERROR);

        $event = $gateway->parseWebhook($this->request($body, [
            'X-CC-Webhook-Signature' => hash_hmac('sha256', $body, 'shared'),
        ]));

        $this->assertSame('ORD-7', $event->orderReference);
        $this->assertSame(15000, $event->amountMinor);
        $this->assertSame('succeeded', $event->status);

        $this->expectException(InvalidWebhookSignatureException::class);
        $gateway->parseWebhook($this->request($body, ['X-CC-Webhook-Signature' => 'bad']));
    }

    #[Test]
    public function btcpay_signatures_carry_the_sha256_prefix(): void
    {
        $gateway = new BtcPayGateway([
            'host' => 'https://btcpay.test', 'store_id' => 's', 'api_key' => 'k', 'webhook_secret' => 'hook',
        ]);

        $body = json_encode([
            'invoiceId' => 'inv-1',
            'type' => 'InvoiceSettled',
            'amount' => '75.00',
            'metadata' => ['orderReference' => 'ORD-3'],
        ], JSON_THROW_ON_ERROR);

        $event = $gateway->parseWebhook($this->request($body, [
            'BTCPay-Sig' => 'sha256='.hash_hmac('sha256', $body, 'hook'),
        ]));

        $this->assertSame('ORD-3', $event->orderReference);
        $this->assertSame(7500, $event->amountMinor);

        $this->expectException(InvalidWebhookSignatureException::class);
        $gateway->parseWebhook($this->request($body, ['BTCPay-Sig' => 'sha256=bad']));
    }

    #[Test]
    public function binance_pay_signatures_cover_timestamp_nonce_and_body(): void
    {
        $gateway = new BinancePayGateway(['api_key' => 'k', 'api_secret' => 'secret', 'certificate_sn' => 'sn']);

        $body = json_encode([
            'bizId' => 'biz-1',
            'data' => [
                'merchantTradeNo' => 'ORD-5',
                'orderStatus' => 'PAID',
                'transactionId' => 'tx-1',
                'totalFee' => '40.00',
            ],
        ], JSON_THROW_ON_ERROR);

        $timestamp = (string) (int) (microtime(true) * 1000);
        $nonce = 'nonce-123';
        $signature = hash_hmac('sha512', $timestamp."\n".$nonce."\n".$body."\n", 'secret');

        $event = $gateway->parseWebhook($this->request($body, [
            'BinancePay-Timestamp' => $timestamp,
            'BinancePay-Nonce' => $nonce,
            'BinancePay-Signature' => $signature,
        ]));

        $this->assertSame('ORD-5', $event->orderReference);
        $this->assertSame('succeeded', $event->status);
        $this->assertSame(4000, $event->amountMinor);

        $this->expectException(InvalidWebhookSignatureException::class);
        $gateway->parseWebhook($this->request($body, [
            'BinancePay-Timestamp' => $timestamp,
            'BinancePay-Nonce' => $nonce,
            'BinancePay-Signature' => 'bad',
        ]));
    }

    /**
     * @param  array<string, string>  $headers
     */
    private function request(string $body, array $headers): Request
    {
        $server = ['CONTENT_TYPE' => 'application/json'];

        foreach ($headers as $name => $value) {
            $server['HTTP_'.strtoupper(str_replace('-', '_', $name))] = $value;
        }

        return Request::create('/api/v1/webhooks/payments/test', 'POST', server: $server, content: $body);
    }
}
