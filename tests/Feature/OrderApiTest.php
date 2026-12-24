<?php

namespace Tests\Feature;

use App\Enums\Currency;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductCode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class OrderApiTest extends TestCase
{
    use RefreshDatabase;

    private function productInStock(int $priceMinor = 10000, int $stock = 5, Currency $currency = Currency::EGP): Product
    {
        $product = Product::factory()->pricedAt($priceMinor, $currency)->create();
        ProductCode::factory()->count($stock)->create(['product_id' => $product->id]);

        return $product;
    }

    #[Test]
    public function it_creates_an_order_using_server_side_prices(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $product = $this->productInStock(priceMinor: 12500, stock: 3);

        $response = $this->postJson('/api/v1/orders', [
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
            // A client-sent price must be ignored.
            'total_minor' => 1,
        ], ['Idempotency-Key' => 'order-create-1']);

        $response->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.total_minor', 25000)
            ->assertJsonPath('data.items.0.quantity', 2);

        $this->assertDatabaseHas('orders', [
            'user_id' => $user->id,
            'total_minor' => 25000,
            'status' => 'pending',
        ]);
    }

    #[Test]
    public function it_requires_an_idempotency_key(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $product = $this->productInStock();

        $this->postJson('/api/v1/orders', [
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ])->assertStatus(400)->assertJsonPath('code', 'idempotency_key_required');
    }

    #[Test]
    public function it_refuses_an_order_without_enough_stock(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $product = $this->productInStock(stock: 1);

        $this->postJson('/api/v1/orders', [
            'items' => [['product_id' => $product->id, 'quantity' => 3]],
        ], ['Idempotency-Key' => 'stock-1'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'insufficient_stock');

        $this->assertDatabaseCount('orders', 0);
    }

    #[Test]
    public function it_refuses_an_inactive_product(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $product = Product::factory()->inactive()->create();
        ProductCode::factory()->count(5)->create(['product_id' => $product->id]);

        $this->postJson('/api/v1/orders', [
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ], ['Idempotency-Key' => 'inactive-1'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('items.0.product_id');
    }

    #[Test]
    public function it_refuses_mixed_currencies_in_one_order(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $egp = $this->productInStock(currency: Currency::EGP);
        $usd = $this->productInStock(currency: Currency::USD);

        $this->postJson('/api/v1/orders', [
            'items' => [
                ['product_id' => $egp->id, 'quantity' => 1],
                ['product_id' => $usd->id, 'quantity' => 1],
            ],
        ], ['Idempotency-Key' => 'mixed-1'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('items.1.product_id');
    }

    #[Test]
    public function it_validates_the_order_payload(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/v1/orders', [
            'items' => [['product_id' => 999, 'quantity' => 0]],
        ], ['Idempotency-Key' => 'invalid-1'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['items.0.product_id', 'items.0.quantity']);
    }

    #[Test]
    public function a_user_can_see_their_own_order_but_not_someone_elses(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $order = Order::factory()->for($owner)->create();

        Sanctum::actingAs($owner);
        $this->getJson("/api/v1/orders/{$order->id}")->assertOk()->assertJsonPath('data.id', $order->id);

        Sanctum::actingAs($other);
        $this->getJson("/api/v1/orders/{$order->id}")->assertForbidden();
    }

    #[Test]
    public function an_admin_can_see_any_order(): void
    {
        $order = Order::factory()->create();

        Sanctum::actingAs(User::factory()->admin()->create());

        $this->getJson("/api/v1/orders/{$order->id}")->assertOk();
    }

    #[Test]
    public function it_lists_only_the_callers_orders(): void
    {
        $user = User::factory()->create();
        Order::factory()->count(2)->for($user)->create();
        Order::factory()->count(3)->create();

        Sanctum::actingAs($user);

        $this->getJson('/api/v1/orders')->assertOk()->assertJsonCount(2, 'data');
    }

    #[Test]
    public function it_cancels_a_pending_order(): void
    {
        $user = User::factory()->create();
        $order = Order::factory()->for($user)->create();
        Sanctum::actingAs($user);

        $this->postJson("/api/v1/orders/{$order->id}/cancel")
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');

        $this->assertNotNull($order->refresh()->cancelled_at);
    }

    #[Test]
    public function it_refuses_to_cancel_a_paid_order(): void
    {
        $user = User::factory()->create();
        $order = Order::factory()->paid()->for($user)->create();
        Sanctum::actingAs($user);

        $this->postJson("/api/v1/orders/{$order->id}/cancel")
            ->assertStatus(409)
            ->assertJsonPath('code', 'invalid_order_transition');

        $this->assertSame(OrderStatus::Paid, $order->refresh()->status);
    }

    #[Test]
    public function it_opens_a_checkout_for_a_pending_order(): void
    {
        $user = User::factory()->create();
        $order = Order::factory()->for($user)->create(['total_minor' => 5000]);
        Sanctum::actingAs($user);

        $this->postJson("/api/v1/orders/{$order->id}/checkout")
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.amount_minor', 5000);

        $this->assertDatabaseHas('payments', ['order_id' => $order->id, 'status' => 'pending']);
    }
}
