<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductCode;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SecurityTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function sql_injection_in_the_search_box_is_not_executed(): void
    {
        Product::factory()->create(['name' => 'PlayStation 100']);
        Product::factory()->create(['name' => 'Steam 50']);

        $this->get('/?q='.urlencode("' OR 1=1--"))
            ->assertOk()
            ->assertDontSee('PlayStation 100')
            ->assertDontSee('Steam 50');

        $this->getJson('/api/v1/products?q='.urlencode("' OR 1=1--"))
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    #[Test]
    public function a_product_name_cannot_inject_script_into_the_page(): void
    {
        Product::factory()->create([
            'name' => '<script>alert(1)</script>',
            'is_active' => true,
        ]);

        $response = $this->get('/');

        $response->assertOk();
        $this->assertStringNotContainsString('<script>alert(1)</script>', $response->getContent());
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $response->getContent());
    }

    #[Test]
    public function responses_carry_the_security_headers(): void
    {
        $response = $this->get('/');

        $response->assertHeader('X-Frame-Options', 'DENY');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $this->assertStringContainsString("default-src 'self'", $response->headers->get('Content-Security-Policy'));
    }

    #[Test]
    public function the_web_group_still_verifies_csrf_tokens(): void
    {
        $groups = app('router')->getMiddlewareGroups();

        $this->assertContains(ValidateCsrfToken::class, $groups['web']);
    }

    #[Test]
    public function a_customer_cannot_read_or_cancel_another_customers_order(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();
        $order = Order::factory()->for($owner)->create();

        $this->actingAs($intruder)->get("/orders/{$order->reference}")->assertForbidden();

        Sanctum::actingAs($intruder);
        $this->getJson("/api/v1/orders/{$order->id}")->assertForbidden();
        $this->postJson("/api/v1/orders/{$order->id}/cancel")->assertForbidden();
    }

    #[Test]
    public function a_client_cannot_set_the_order_status_or_total(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $product = Product::factory()->pricedAt(10000)->create();
        ProductCode::factory()->count(3)->create(['product_id' => $product->id]);

        $this->postJson('/api/v1/orders', [
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'status' => 'fulfilled',
            'total_minor' => 1,
        ], ['Idempotency-Key' => 'mass-assignment'])->assertCreated();

        $order = Order::query()->sole();
        $this->assertSame(OrderStatus::Pending, $order->status);
        $this->assertSame(10000, $order->total_minor);
    }

    #[Test]
    public function passwords_are_never_serialised(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('api')->plainTextToken;

        $response = $this->withHeader('Authorization', 'Bearer '.$token)->getJson('/api/v1/auth/me');

        $response->assertOk();
        $this->assertArrayNotHasKey('password', $response->json('data'));
        $this->assertArrayNotHasKey('remember_token', $response->json('data'));
    }

    #[Test]
    public function redeemable_codes_are_not_exposed_by_the_public_api(): void
    {
        $product = Product::factory()->create();
        ProductCode::factory()->create(['product_id' => $product->id, 'code' => 'SECRET-CODE-1234']);

        $response = $this->getJson("/api/v1/products/{$product->id}");

        $response->assertOk();
        $this->assertStringNotContainsString('SECRET-CODE-1234', $response->getContent());
    }

    #[Test]
    public function only_the_buyer_sees_their_codes(): void
    {
        $buyer = User::factory()->create();
        $other = User::factory()->create();
        $order = Order::factory()->for($buyer)->fulfilled()->create();
        $product = Product::factory()->create();
        $item = $order->items()->create([
            'product_id' => $product->id,
            'product_name' => $product->name,
            'unit_price_minor' => 100,
            'quantity' => 1,
            'line_total_minor' => 100,
        ]);
        ProductCode::factory()->create([
            'product_id' => $product->id,
            'order_item_id' => $item->id,
            'code' => 'BUYER-ONLY-CODE',
            'status' => 'sold',
        ]);

        $this->actingAs($buyer)->get("/orders/{$order->reference}")->assertSee('BUYER-ONLY-CODE');
        $this->actingAs($other)->get("/orders/{$order->reference}")->assertForbidden();
    }

    #[Test]
    public function the_csv_import_refuses_a_php_payload_and_oversized_files(): void
    {
        $admin = User::factory()->admin()->create();
        Product::factory()->create(['sku' => 'PSN-1']);

        $this->actingAs($admin)->post('/admin/codes/import', [
            'file' => UploadedFile::fake()->createWithContent('evil.csv', "sku,code\nPSN-1,<?php system('id'); ?>"),
        ])->assertSessionHasErrors('file');

        $this->assertDatabaseCount('product_codes', 0);

        $this->actingAs($admin)->post('/admin/codes/import', [
            'file' => UploadedFile::fake()->create('big.csv', 5000),
        ])->assertSessionHasErrors('file');

        $this->actingAs($admin)->post('/admin/codes/import', [
            'file' => UploadedFile::fake()->createWithContent('ok.csv', "sku,code\nPSN-1,AAAA-BBBB-CCCC\n"),
        ])->assertRedirect('/admin/codes');

        $this->assertDatabaseHas('product_codes', ['code' => 'AAAA-BBBB-CCCC']);
    }

    #[Test]
    public function the_session_id_changes_on_login(): void
    {
        $user = User::factory()->create(['password' => 'secret-password']);

        $this->get('/login');
        $before = session()->getId();

        $this->post('/login', ['email' => $user->email, 'password' => 'secret-password']);

        $this->assertNotSame($before, session()->getId());
    }
}
