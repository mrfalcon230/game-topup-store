<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Jobs\FulfillOrder;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductCode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AdminPanelTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function a_guest_is_redirected_and_a_customer_is_forbidden(): void
    {
        $this->get('/admin')->assertRedirect('/login');

        $this->actingAs(User::factory()->create())->get('/admin')->assertForbidden();
    }

    #[Test]
    public function an_admin_can_open_every_panel_screen(): void
    {
        $admin = User::factory()->admin()->create();
        $product = Product::factory()->create();
        $order = Order::factory()->create();

        foreach ([
            '/admin',
            '/admin/products',
            '/admin/products/create',
            "/admin/products/{$product->id}/edit",
            '/admin/codes',
            '/admin/orders',
            "/admin/orders/{$order->id}",
            '/admin/users',
            '/admin/settings',
        ] as $uri) {
            $this->actingAs($admin)->get($uri)->assertOk();
        }
    }

    #[Test]
    public function an_admin_can_create_and_update_a_product(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post('/admin/products', [
            'name' => 'Steam Wallet 100 EGP',
            'sku' => 'STEAM-100',
            'platform' => 'Steam',
            'region' => 'EG',
            'price' => '100.00',
            'is_active' => '1',
        ])->assertRedirect('/admin/products');

        $product = Product::query()->where('sku', 'STEAM-100')->sole();
        $this->assertSame(10000, $product->price_minor);

        $this->actingAs($admin)->put("/admin/products/{$product->id}", [
            'name' => 'Steam Wallet 100 EGP',
            'sku' => 'STEAM-100',
            'platform' => 'Steam',
            'price' => '90.50',
        ])->assertRedirect('/admin/products');

        $this->assertSame(9050, $product->refresh()->price_minor);
        $this->assertFalse($product->is_active);
    }

    #[Test]
    public function an_admin_can_confirm_a_payment_which_queues_fulfillment(): void
    {
        Queue::fake();
        $admin = User::factory()->admin()->create();
        $order = Order::factory()->create(['status' => OrderStatus::Pending]);

        $this->actingAs($admin)
            ->post("/admin/orders/{$order->id}/confirm")
            ->assertRedirect("/admin/orders/{$order->id}");

        $this->assertSame(OrderStatus::Paid, $order->refresh()->status);
        Queue::assertPushed(FulfillOrder::class);
    }

    #[Test]
    public function an_admin_cannot_remove_their_own_admin_role(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->patch("/admin/users/{$admin->id}/role", ['role' => 'customer'])
            ->assertSessionHasErrors('role');

        $this->assertTrue($admin->refresh()->isAdmin());
    }

    #[Test]
    public function an_admin_can_promote_another_user(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create();

        $this->actingAs($admin)
            ->patch("/admin/users/{$user->id}/role", ['role' => 'admin'])
            ->assertRedirect();

        $this->assertTrue($user->refresh()->isAdmin());
    }

    #[Test]
    public function the_inventory_exports_as_csv(): void
    {
        $admin = User::factory()->admin()->create();
        $product = Product::factory()->create(['sku' => 'PSN-EG-100']);
        ProductCode::factory()->create(['product_id' => $product->id, 'code' => 'AAAA-BBBB-CCCC']);

        $response = $this->actingAs($admin)->get('/admin/codes/export');

        $response->assertOk();
        $this->assertStringContainsString('sku,code,status', $response->streamedContent());
        $this->assertStringContainsString('AAAA-BBBB-CCCC', $response->streamedContent());
    }

    #[Test]
    public function settings_can_be_saved(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->put('/admin/settings', [
            'store_name' => 'توب أب',
            'support_email' => 'help@topup.test',
            'low_stock_threshold' => 4,
            'delivery_note' => 'تسليم فوري',
        ])->assertRedirect();

        $this->assertDatabaseHas('settings', ['key' => 'support_email', 'value' => 'help@topup.test']);
    }
}
