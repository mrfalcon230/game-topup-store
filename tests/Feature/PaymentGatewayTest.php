<?php

namespace Tests\Feature;

use App\Exceptions\InvalidWebhookSignatureException;
use App\Payments\KashierGateway;
use App\Payments\PaymentGatewayManager;
use App\Payments\PaymobGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PaymentGatewayTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function the_kashier_order_hash_matches_the_published_example(): void
    {
        // From Kashier's hashing docs: /?payment=mid-0-1.99.20.EGP with key 11111
        $gateway = new KashierGateway(['mid' => 'mid-0-1', 'api_key' => '11111']);

        $this->assertSame(
            '606a8a1307d64caf4e2e9bb724738f115a8972c27eccb2a8acd9194c357e4bec',
            $gateway->orderHash('mid-0-1', '99', '20', 'EGP'),
        );
    }

    #[Test]
    public function kashier_webhook_signatures_are_verified_over_the_sorted_keys(): void
    {
        $gateway = new KashierGateway(['mid' => 'mid-1', 'api_key' => 'secret-key']);

        $data = [
            'amount' => 1,
            'channel' => 'online | e-commerce',
            'currency' => 'EGP',
            'kashierOrderId' => 'k-1',
            'merchantOrderId' => 'ORD-TEST-1',
            'method' => 'card',
            'orderReference' => 'TEST-ORD-38855',
            'status' => 'SUCCESS',
            'transactionId' => 'TX-1',
            'transactionResponseCode' => '00',
            'signatureKeys' => ['amount', 'channel', 'currency', 'kashierOrderId', 'merchantOrderId', 'method', 'orderReference', 'status', 'transactionId', 'transactionResponseCode'],
        ];

        $signature = $gateway->webhookSignature($data);

        $event = $gateway->parseWebhook($this->signedRequest(['event' => 'pay', 'data' => $data], $signature));

        $this->assertSame('ORD-TEST-1', $event->orderReference);
        $this->assertSame('succeeded', $event->status);
        $this->assertSame(100, $event->amountMinor);

        $this->expectException(InvalidWebhookSignatureException::class);
        $gateway->parseWebhook($this->signedRequest(['event' => 'pay', 'data' => ['status' => 'SUCCESS'] + $data], 'deadbeef'));
    }

    #[Test]
    public function paymob_hmac_follows_the_documented_key_order(): void
    {
        $gateway = new PaymobGateway([
            'api_key' => 'k', 'integration_id' => '1', 'iframe_id' => '2', 'hmac_secret' => 'hmac-secret',
        ]);

        $payload = ['obj' => [
            'amount_cents' => 20000,
            'created_at' => '2026-12-24T10:00:00.000000',
            'currency' => 'EGP',
            'error_occured' => false,
            'has_parent_transaction' => false,
            'id' => 987654,
            'integration_id' => 42,
            'is_3d_secure' => true,
            'is_auth' => false,
            'is_capture' => false,
            'is_refunded' => false,
            'is_standalone_payment' => true,
            'is_voided' => false,
            'order' => ['id' => 123456, 'merchant_order_id' => 'ORD-1'],
            'owner' => 1,
            'pending' => false,
            'source_data' => ['pan' => '2346', 'sub_type' => 'MasterCard', 'type' => 'card'],
            'success' => true,
        ]];

        // The exact concatenation Paymob documents, built independently here.
        $expectedString = '20000'
            .'2026-12-24T10:00:00.000000'
            .'EGP'
            .'false'
            .'false'
            .'987654'
            .'42'
            .'true'
            .'false'
            .'false'
            .'false'
            .'true'
            .'false'
            .'123456'
            .'1'
            .'false'
            .'2346'
            .'MasterCard'
            .'card'
            .'true';

        $this->assertSame(hash_hmac('sha512', $expectedString, 'hmac-secret'), $gateway->hmac($payload));
    }

    #[Test]
    public function only_configured_gateways_are_offered_at_checkout(): void
    {
        $manager = app(PaymentGatewayManager::class);

        $available = $manager->available();

        $this->assertArrayHasKey('fakegateway', $available);
        $this->assertArrayNotHasKey('paymob', $available);
        $this->assertArrayNotHasKey('kashier', $available);
        $this->assertArrayNotHasKey('fawry', $available);
    }

    #[Test]
    public function an_unknown_gateway_is_rejected(): void
    {
        $this->postJson('/api/v1/webhooks/payments/nonexistent', ['event_id' => 'x'])
            ->assertNotFound();
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function signedRequest(array $payload, string $signature): Request
    {
        return Request::create(
            '/api/v1/webhooks/payments/kashier',
            'POST',
            server: ['CONTENT_TYPE' => 'application/json', 'HTTP_X_KASHIER_SIGNATURE' => $signature],
            content: json_encode($payload, JSON_THROW_ON_ERROR),
        );
    }
}
