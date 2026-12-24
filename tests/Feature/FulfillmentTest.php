<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\ProductCodeStatus;
use App\Exceptions\InsufficientStockException;
use App\Exceptions\InvalidOrderTransitionException;
use App\Jobs\FulfillOrder;
use App\Jobs\SendOrderWebhook;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductCode;
use App\Services\FulfillmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class FulfillmentTest extends TestCase
{
    use RefreshDatabase;

    private function paidOrderWithStock(int $quantity = 2, int $stock = 3): Order
    {
        $product = Product::factory()->pricedAt(10000)->create();
        ProductCode::factory()->count($stock)->create(['product_id' => $product->id]);

        $order = Order::factory()->paid()->create();
        $order->items()->create([
            'product_id' => $product->id,
            'product_name' => $product->name,
            'unit_price_minor' => $product->price_minor,
            'quantity' => $quantity,
            'line_total_minor' => $product->price_minor * $quantity,
        ]);

        return $order->refresh();
    }

    #[Test]
    public function it_delivers_codes_and_marks_the_order_fulfilled(): void
    {
        Queue::fake();
        $order = $this->paidOrderWithStock(quantity: 2, stock: 3);

        (new FulfillOrder($order))->handle(app(FulfillmentService::class));

        $order->refresh();
        $this->assertSame(OrderStatus::Fulfilled, $order->status);
        $this->assertNotNull($order->fulfilled_at);
        $this->assertSame(2, ProductCode::query()->where('status', ProductCodeStatus::Sold)->count());
        $this->assertSame(1, ProductCode::query()->where('status', ProductCodeStatus::Available)->count());

        Queue::assertPushed(SendOrderWebhook::class);
    }

    #[Test]
    public function it_leaves_the_order_paid_when_stock_ran_out(): void
    {
        Queue::fake();
        $order = $this->paidOrderWithStock(quantity: 5, stock: 2);

        try {
            (new FulfillOrder($order))->handle(app(FulfillmentService::class));
            $this->fail('Fulfillment should have failed without enough stock.');
        } catch (InsufficientStockException $exception) {
            // The customer reads this message, so it is in Arabic and it
            // carries the numbers that explain the refusal.
            $this->assertStringContainsString('الكمية خلصت', $exception->getMessage());
            $this->assertStringContainsString('5', $exception->getMessage());
            $this->assertStringContainsString('2', $exception->getMessage());
        }

        $this->assertSame(OrderStatus::Paid, $order->refresh()->status);
        $this->assertSame(0, ProductCode::query()->where('status', ProductCodeStatus::Sold)->count());
        Queue::assertNotPushed(SendOrderWebhook::class);
    }

    #[Test]
    public function it_never_gives_the_same_code_to_two_orders(): void
    {
        Queue::fake();
        $product = Product::factory()->create();
        ProductCode::factory()->create(['product_id' => $product->id]);

        $makeOrder = function () use ($product): Order {
            $order = Order::factory()->paid()->create();
            $order->items()->create([
                'product_id' => $product->id,
                'product_name' => $product->name,
                'unit_price_minor' => $product->price_minor,
                'quantity' => 1,
                'line_total_minor' => $product->price_minor,
            ]);

            return $order->refresh();
        };

        $first = $makeOrder();
        $second = $makeOrder();

        (new FulfillOrder($first))->handle(app(FulfillmentService::class));

        $this->expectException(InsufficientStockException::class);
        (new FulfillOrder($second))->handle(app(FulfillmentService::class));
    }

    #[Test]
    public function it_refuses_to_fulfil_an_unpaid_order(): void
    {
        $order = Order::factory()->create();

        $this->expectException(InvalidOrderTransitionException::class);

        (new FulfillOrder($order))->handle(app(FulfillmentService::class));
    }
}
