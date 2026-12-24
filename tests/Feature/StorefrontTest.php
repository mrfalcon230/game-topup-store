<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductCode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class StorefrontTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function a_guest_can_browse_the_catalog_and_cart(): void
    {
        $product = Product::factory()->create();
        ProductCode::factory()->count(2)->create(['product_id' => $product->id]);

        $this->get('/')->assertOk()->assertSee($product->name);
        $this->get("/products/{$product->id}")->assertOk();
        $this->get('/cart')->assertOk();
    }

    #[Test]
    public function an_inactive_product_is_hidden_from_the_store(): void
    {
        $product = Product::factory()->inactive()->create();

        $this->get("/products/{$product->id}")->assertNotFound();
    }

    #[Test]
    public function a_guest_is_sent_to_login_before_checkout(): void
    {
        $this->get('/checkout')->assertRedirect('/login');
        $this->get('/account')->assertRedirect('/login');
    }

    #[Test]
    public function a_customer_can_sign_in_and_see_their_account(): void
    {
        $user = User::factory()->create(['password' => 'secret-password']);

        $this->post('/login', ['email' => $user->email, 'password' => 'secret-password'])
            ->assertRedirect('/');

        $this->assertAuthenticatedAs($user);
        $this->get('/account')->assertOk();
    }

    #[Test]
    public function a_wrong_password_does_not_sign_anyone_in(): void
    {
        $user = User::factory()->create(['password' => 'secret-password']);

        $this->from('/login')
            ->post('/login', ['email' => $user->email, 'password' => 'nope'])
            ->assertRedirect('/login')
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    #[Test]
    public function checkout_creates_an_order_and_sends_the_customer_to_tracking(): void
    {
        $user = User::factory()->create();
        $product = Product::factory()->pricedAt(10000)->create();
        ProductCode::factory()->count(3)->create(['product_id' => $product->id]);

        $response = $this->actingAs($user)->post('/checkout', [
            'name' => $user->name,
            'email' => $user->email,
            'items' => json_encode([['product_id' => $product->id, 'quantity' => 2]]),
        ]);

        $order = Order::query()->sole();

        $response->assertRedirect(route('orders.show', $order));
        $this->assertSame(20000, $order->total_minor);
        $this->assertSame(OrderStatus::Pending, $order->status);
        $this->assertNotNull($order->payment);

        $this->actingAs($user)->get(route('orders.show', $order))->assertOk();
    }

    #[Test]
    public function an_empty_cart_is_rejected_at_checkout(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->from('/checkout')
            ->post('/checkout', ['name' => $user->name, 'email' => $user->email, 'items' => '[]'])
            ->assertRedirect('/checkout')
            ->assertSessionHasErrors('items');

        $this->assertDatabaseCount('orders', 0);
    }

    #[Test]
    public function a_customer_cannot_open_someone_elses_order(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $order = Order::factory()->for($owner)->create();

        $this->actingAs($other)->get(route('orders.show', $order))->assertForbidden();
    }
}
