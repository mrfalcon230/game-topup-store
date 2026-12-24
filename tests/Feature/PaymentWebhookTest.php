<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Jobs\FulfillOrder;
use App\Models\Order;
use App\Services\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PaymentWebhookTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, mixed> */
    private function payload(Order $order, string $status = 'succeeded', string $eventId = 'evt_001'): array
    {
        return [
            'event_id' => $eventId,
            'order_reference' => $order->reference,
            'payment_reference' => 'pay_001',
            'amount_minor' => $order->total_minor,
            'currency' => $order->currency->value,
            'status' => $status,
        ];
    }

    #[Test]
    public function a_signed_webhook_marks_the_order_paid_and_queues_fulfillment(): void
    {
        Queue::fake();
        $order = Order::factory()->create(['total_minor' => 25000]);

        $this->sendWebhook($this->payload($order))
            ->assertStatus(202)
            ->assertJsonPath('received', true);

        $order->refresh();
        $this->assertSame(OrderStatus::Paid, $order->status);
        $this->assertNotNull($order->paid_at);
        $this->assertSame(PaymentStatus::Succeeded, $order->payment->status);

        Queue::assertPushed(FulfillOrder::class);
    }

    #[Test]
    public function a_webhook_with_a_bad_signature_is_rejected(): void
    {
        Queue::fake();
        $order = Order::factory()->create();

        $this->sendWebhook($this->payload($order), signature: str_repeat('a', 64))
            ->assertStatus(401)
            ->assertJsonPath('code', 'invalid_signature');

        $this->assertSame(OrderStatus::Pending, $order->refresh()->status);
        Queue::assertNothingPushed();
    }

    #[Test]
    public function a_webhook_without_a_signature_is_rejected(): void
    {
        $order = Order::factory()->create();

        $this->postJson('/api/v1/webhooks/payments/fakegateway', $this->payload($order))
            ->assertStatus(401);
    }

    #[Test]
    public function a_redelivered_event_does_not_settle_the_order_twice(): void
    {
        Queue::fake();
        $order = Order::factory()->create(['total_minor' => 25000]);
        $payload = $this->payload($order);

        $this->sendWebhook($payload)->assertStatus(202);
        $this->sendWebhook($payload)->assertStatus(202);

        $this->assertDatabaseCount('payments', 1);
        Queue::assertPushed(FulfillOrder::class, 1);
    }

    #[Test]
    public function the_webhook_settles_the_payment_opened_at_checkout(): void
    {
        Queue::fake();
        $order = Order::factory()->create(['total_minor' => 20000]);
        $checkout = app(PaymentService::class)->startCheckout($order);

        $this->sendWebhook($this->payload($order))->assertStatus(202);

        $this->assertDatabaseCount('payments', 1);
        $this->assertSame($checkout->id, $order->refresh()->payment->id);
        $this->assertSame(PaymentStatus::Succeeded, $order->payment->status);
        $this->assertSame('evt_001', $order->payment->provider_event_id);
    }

    #[Test]
    public function a_failed_payment_leaves_the_order_pending(): void
    {
        Queue::fake();
        $order = Order::factory()->create();

        $this->sendWebhook($this->payload($order, status: 'failed', eventId: 'evt_fail'))
            ->assertStatus(202);

        $this->assertSame(OrderStatus::Pending, $order->refresh()->status);
        $this->assertSame(PaymentStatus::Failed, $order->payment->status);
        Queue::assertNothingPushed();
    }

    #[Test]
    public function an_unknown_order_reference_returns_404(): void
    {
        $order = Order::factory()->create();

        $this->sendWebhook([
            'event_id' => 'evt_unknown',
            'order_reference' => 'ORD-DOESNOTEXIST',
            'status' => 'succeeded',
        ])->assertNotFound();
    }
}
