<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Jobs\FulfillOrder;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentAmountMismatch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The webhook amount matrix. A signed event proves who sent it and nothing
 * else, so every row here is money: an order must only be paid, and its codes
 * only released, when the gateway says it collected exactly the total.
 */
class PaymentAmountGuardTest extends TestCase
{
    use RefreshDatabase;

    private const TOTAL = 50000;

    /** @return array<string, mixed> */
    private function payload(Order $order, mixed $amount, string $eventId = 'evt_amount_001'): array
    {
        $payload = [
            'event_id' => $eventId,
            'order_reference' => $order->reference,
            'payment_reference' => 'pay_amount_001',
            'currency' => $order->currency->value,
            'status' => 'succeeded',
        ];

        if ($amount !== '__missing__') {
            $payload['amount_minor'] = $amount;
        }

        return $payload;
    }

    #[Test]
    public function the_exact_total_settles_the_order_and_releases_the_codes(): void
    {
        Queue::fake();
        $order = Order::factory()->create(['total_minor' => self::TOTAL]);

        $this->sendWebhook($this->payload($order, self::TOTAL))
            ->assertStatus(202)
            ->assertJsonPath('received', true);

        $order->refresh();
        $this->assertSame(OrderStatus::Paid, $order->status);
        $this->assertSame(PaymentStatus::Succeeded, $order->payment->status);
        $this->assertSame(self::TOTAL, (int) $order->payment->amount_minor);
        Queue::assertPushed(FulfillOrder::class, 1);
        $this->assertDatabaseCount('payment_amount_mismatches', 0);
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function refusedAmounts(): array
    {
        return [
            'one piaster' => [1],
            'one piaster short' => [self::TOTAL - 1],
            'negative' => [-1],
            'one piaster over' => [self::TOTAL + 1],
            'null' => [null],
            'missing entirely' => ['__missing__'],
            'zero' => [0],
            'a decimal that is not a whole piaster' => ['50000.90'],
            'words' => ['خمسين ألف'],
            'an array' => [[self::TOTAL]],
        ];
    }

    #[Test]
    #[DataProvider('refusedAmounts')]
    public function any_other_amount_is_refused_and_nothing_is_delivered(mixed $amount): void
    {
        Queue::fake();
        $order = Order::factory()->create(['total_minor' => self::TOTAL]);

        $this->sendWebhook($this->payload($order, $amount))
            ->assertStatus(422)
            ->assertJsonPath('code', 'amount_mismatch');

        $order->refresh();
        $this->assertSame(OrderStatus::Pending, $order->status);
        $this->assertNull($order->paid_at);
        $this->assertSame(0, Payment::query()->where('status', PaymentStatus::Succeeded->value)->count());
        Queue::assertNothingPushed();

        // The attempt is on the record, with both numbers, so the seller can
        // see it rather than only a log line.
        $this->assertDatabaseCount('payment_amount_mismatches', 1);
        $mismatch = PaymentAmountMismatch::query()->firstOrFail();
        $this->assertSame($order->id, $mismatch->order_id);
        $this->assertSame(self::TOTAL, $mismatch->expected_minor);
        $this->assertSame('fakegateway', $mismatch->gateway);
        $this->assertNotSame('', (string) $mismatch->event_id);
    }

    #[Test]
    public function the_same_total_sent_as_a_string_settles_at_the_right_amount(): void
    {
        Queue::fake();
        $order = Order::factory()->create(['total_minor' => self::TOTAL]);

        $this->sendWebhook($this->payload($order, (string) self::TOTAL))->assertStatus(202);

        $order->refresh();
        $this->assertSame(OrderStatus::Paid, $order->status);
        $this->assertSame(self::TOTAL, (int) $order->payment->amount_minor);
    }

    #[Test]
    public function the_same_total_sent_as_a_float_settles_at_the_right_amount(): void
    {
        Queue::fake();
        $order = Order::factory()->create(['total_minor' => self::TOTAL]);

        $this->sendWebhook($this->payload($order, (float) self::TOTAL))->assertStatus(202);

        $order->refresh();
        $this->assertSame(OrderStatus::Paid, $order->status);
        $this->assertSame(self::TOTAL, (int) $order->payment->amount_minor);
    }

    #[Test]
    public function a_redelivered_event_leaves_one_payment_row(): void
    {
        Queue::fake();
        $order = Order::factory()->create(['total_minor' => self::TOTAL]);
        $payload = $this->payload($order, self::TOTAL);

        $this->sendWebhook($payload)->assertStatus(202);
        $this->sendWebhook($payload)->assertStatus(202);

        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('payment_amount_mismatches', 0);
        Queue::assertPushed(FulfillOrder::class, 1);
    }

    #[Test]
    public function an_unknown_order_reference_gets_a_clean_404(): void
    {
        $order = Order::factory()->create(['total_minor' => self::TOTAL]);
        $payload = $this->payload($order, self::TOTAL);
        $payload['order_reference'] = 'ORD-DOESNOTEXIST';

        $response = $this->sendWebhook($payload)->assertStatus(404);

        $this->assertStringNotContainsString('App\\\\Models', (string) $response->getContent());
        $this->assertStringNotContainsString('No query results', (string) $response->getContent());
    }
}
