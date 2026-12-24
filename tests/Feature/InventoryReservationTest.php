<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\ProductCodeStatus;
use App\Exceptions\InsufficientStockException;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductCode;
use App\Models\User;
use App\Services\FulfillmentService;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class InventoryReservationTest extends TestCase
{
    use RefreshDatabase;

    private function productWithCodes(int $codes = 1): Product
    {
        $product = Product::factory()->pricedAt(10000)->create();
        ProductCode::factory()->count($codes)->create(['product_id' => $product->id]);

        return $product;
    }

    #[Test]
    public function creating_an_order_reserves_the_codes_immediately(): void
    {
        $product = $this->productWithCodes(3);
        $order = app(OrderService::class)->create(User::factory()->create(), [
            ['product_id' => $product->id, 'quantity' => 2],
        ]);

        $this->assertSame(2, ProductCode::query()->where('status', ProductCodeStatus::Reserved)->count());
        $this->assertSame(1, ProductCode::query()->where('status', ProductCodeStatus::Available)->count());
        $this->assertSame(
            $order->items()->sole()->id,
            ProductCode::query()->where('status', ProductCodeStatus::Reserved)->first()->order_item_id,
        );
    }

    #[Test]
    public function a_second_shopper_cannot_buy_the_last_code(): void
    {
        $product = $this->productWithCodes(1);
        $orders = app(OrderService::class);
        $first = User::factory()->create();
        $second = User::factory()->create();

        $orders->create($first, [['product_id' => $product->id, 'quantity' => 1]]);

        $this->expectException(InsufficientStockException::class);

        try {
            $orders->create($second, [['product_id' => $product->id, 'quantity' => 1]]);
        } finally {
            $this->assertSame(1, Order::query()->count());
        }
    }

    #[Test]
    public function cancelling_an_order_returns_its_codes_to_stock(): void
    {
        $product = $this->productWithCodes(2);
        $service = app(OrderService::class);
        $order = $service->create(User::factory()->create(), [['product_id' => $product->id, 'quantity' => 2]]);

        $service->cancel($order);

        $this->assertSame(2, ProductCode::query()->where('status', ProductCodeStatus::Available)->count());
        $this->assertSame(0, ProductCode::query()->where('status', ProductCodeStatus::Reserved)->count());
        $this->assertSame(OrderStatus::Cancelled, $order->refresh()->status);
    }

    #[Test]
    public function fulfillment_turns_reserved_codes_into_delivered_ones(): void
    {
        $product = $this->productWithCodes(2);
        $order = app(OrderService::class)->create(User::factory()->create(), [
            ['product_id' => $product->id, 'quantity' => 2],
        ]);
        $order->update(['status' => OrderStatus::Paid, 'paid_at' => now()]);

        app(FulfillmentService::class)->fulfill($order->refresh());

        $this->assertSame(2, ProductCode::query()->where('status', ProductCodeStatus::Sold)->count());
        $this->assertSame(OrderStatus::Fulfilled, $order->refresh()->status);
    }

    #[Test]
    public function the_expiry_command_releases_stock_held_by_unpaid_orders(): void
    {
        $product = $this->productWithCodes(1);
        $order = app(OrderService::class)->create(User::factory()->create(), [
            ['product_id' => $product->id, 'quantity' => 1],
        ]);

        $order->forceFill(['created_at' => now()->subHour()])->save();

        $this->artisan('orders:release-expired')->assertSuccessful();

        $this->assertSame(OrderStatus::Cancelled, $order->refresh()->status);
        $this->assertSame(1, ProductCode::query()->where('status', ProductCodeStatus::Available)->count());
    }
}
