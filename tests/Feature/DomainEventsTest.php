<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Events\OrderFulfilled;
use App\Events\OrderPaid;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductCode;
use App\Payments\GatewayNotConfiguredException;
use App\Payments\PaymentEvent;
use App\Payments\PaymentGatewayManager;
use App\Services\FulfillmentService;
use App\Services\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The two domain events exist so a store owner can hang notifications off the
 * payment lifecycle. They are announced from the place the state actually
 * changes, which is what these tests pin down.
 */
class DomainEventsTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function marking_an_order_paid_announces_it(): void
    {
        Event::fake([OrderPaid::class]);

        $order = Order::factory()->create(['total_minor' => 25000]);

        app(PaymentService::class)->markPaid($order);

        Event::assertDispatched(OrderPaid::class, fn (OrderPaid $event): bool => $event->order->id === $order->id);
    }

    #[Test]
    public function a_settled_webhook_announces_the_payment_once(): void
    {
        Queue::fake();
        Event::fake([OrderPaid::class]);

        $order = Order::factory()->create(['total_minor' => 25000]);

        $event = new PaymentEvent(
            gateway: 'fakegateway',
            eventId: 'evt_review_1',
            orderReference: $order->reference,
            status: 'succeeded',
            amountMinor: 25000,
        );

        app(PaymentService::class)->settle($event);

        Event::assertDispatchedTimes(OrderPaid::class, 1);

        // The gateway retries its webhook; the order is not paid twice.
        app(PaymentService::class)->settle($event);

        Event::assertDispatchedTimes(OrderPaid::class, 1);
    }

    #[Test]
    public function a_failed_payment_is_not_announced_as_paid(): void
    {
        Queue::fake();
        Event::fake([OrderPaid::class]);

        $order = Order::factory()->create(['total_minor' => 25000]);

        app(PaymentService::class)->settle(new PaymentEvent(
            gateway: 'fakegateway',
            eventId: 'evt_review_2',
            orderReference: $order->reference,
            status: 'failed',
            amountMinor: 25000,
        ));

        Event::assertNotDispatched(OrderPaid::class);
        $this->assertSame(OrderStatus::Pending, $order->refresh()->status);
    }

    #[Test]
    public function delivering_an_order_announces_it(): void
    {
        Queue::fake();
        Event::fake([OrderFulfilled::class]);

        $product = Product::factory()->pricedAt(10000)->create();
        ProductCode::factory()->count(2)->create(['product_id' => $product->id]);

        $order = Order::factory()->paid()->create();
        $order->items()->create([
            'product_id' => $product->id,
            'product_name' => $product->name,
            'unit_price_minor' => $product->price_minor,
            'quantity' => 1,
            'line_total_minor' => $product->price_minor,
        ]);

        app(FulfillmentService::class)->fulfill($order->refresh());

        Event::assertDispatched(
            OrderFulfilled::class,
            fn (OrderFulfilled $event): bool => $event->order->id === $order->id
                && $event->order->status === OrderStatus::Fulfilled,
        );
    }

    #[Test]
    public function a_gateway_without_credentials_says_which_one_is_missing(): void
    {
        $order = Order::factory()->create(['total_minor' => 10000]);

        $this->expectException(GatewayNotConfiguredException::class);

        // Paymob has no keys in this environment, so opening a checkout on it
        // fails with the typed error a buyer can be shown, not a bare 500.
        app(PaymentGatewayManager::class)->driver('paymob')->createCheckout($order);
    }
}
