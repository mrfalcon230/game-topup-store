<?php

namespace Tests\Feature;

use App\Enums\Currency;
use App\Models\DiscountCode;
use App\Models\DiscountRedemption;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductCode;
use App\Models\User;
use App\Services\CurrencyService;
use App\Services\OrderService;
use Database\Seeders\CurrencySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DiscountCodeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        $this->seed(CurrencySeeder::class);
    }

    private function product(int $priceMinor = 10000): Product
    {
        $product = Product::factory()->create([
            'price_minor' => $priceMinor,
            'currency' => Currency::EGP,
            'is_active' => true,
        ]);
        ProductCode::factory()->count(5)->create(['product_id' => $product->id]);

        return $product;
    }

    private function code(array $attributes = []): DiscountCode
    {
        return DiscountCode::query()->create(array_merge([
            'code' => 'SAVE10',
            'type' => DiscountCode::TYPE_PERCENT,
            'value' => 10,
            'is_active' => true,
            'per_customer_limit' => 1,
        ], $attributes));
    }

    private function order(User $user, Product $product, ?string $code = null, int $quantity = 1): Order
    {
        return app(OrderService::class)->create(
            $user,
            [['product_id' => $product->id, 'quantity' => $quantity]],
            $code,
        );
    }

    #[Test]
    public function a_percent_code_takes_its_slice_off_the_cart(): void
    {
        $user = User::factory()->create();
        $product = $this->product(10000);
        $this->code();

        $order = $this->order($user, $product, 'save10');

        $this->assertSame(10000, $order->subtotal_minor);
        $this->assertSame(1000, $order->discount_minor);
        $this->assertSame(9000, $order->total_minor);
        $this->assertSame('SAVE10', $order->discountCode->code);
    }

    #[Test]
    public function a_fixed_code_never_takes_more_than_the_cart(): void
    {
        $user = User::factory()->create();
        $product = $this->product(5000);
        $this->code(['code' => 'BIG', 'type' => DiscountCode::TYPE_FIXED, 'value' => 20000, 'currency' => Currency::EGP]);

        $order = $this->order($user, $product, 'BIG');

        $this->assertSame(5000, $order->discount_minor);
        $this->assertSame(0, $order->total_minor);
    }

    #[Test]
    public function a_fixed_code_is_converted_into_the_shopping_currency(): void
    {
        $user = User::factory()->create();
        $product = $this->product(10000);
        $this->code(['code' => 'TENP', 'type' => DiscountCode::TYPE_FIXED, 'value' => 1000, 'currency' => Currency::EGP]);

        app(CurrencyService::class)->setCurrent(Currency::KWD);

        $order = $this->order($user, $product, 'TENP');

        $this->assertSame(Currency::KWD, $order->currency);
        $this->assertSame(620, $order->subtotal_minor);
        $this->assertSame(62, $order->discount_minor);
        $this->assertSame(558, $order->total_minor);
    }

    #[Test]
    public function an_expired_code_is_refused(): void
    {
        $user = User::factory()->create();
        $product = $this->product();
        $this->code(['ends_at' => now()->subDay()]);

        $this->expectException(ValidationException::class);

        $this->order($user, $product, 'SAVE10');
    }

    #[Test]
    public function a_code_that_has_not_started_is_refused(): void
    {
        $user = User::factory()->create();
        $product = $this->product();
        $this->code(['starts_at' => now()->addDay()]);

        $this->expectException(ValidationException::class);

        $this->order($user, $product, 'SAVE10');
    }

    #[Test]
    public function an_inactive_code_is_refused(): void
    {
        $user = User::factory()->create();
        $product = $this->product();
        $this->code(['is_active' => false]);

        $this->expectException(ValidationException::class);

        $this->order($user, $product, 'SAVE10');
    }

    #[Test]
    public function a_code_that_reached_its_usage_limit_is_refused(): void
    {
        $user = User::factory()->create();
        $product = $this->product();
        $this->code(['usage_limit' => 1, 'used_count' => 1]);

        $this->expectException(ValidationException::class);

        $this->order($user, $product, 'SAVE10');
    }

    #[Test]
    public function the_per_customer_limit_is_enforced(): void
    {
        $user = User::factory()->create();
        $product = $this->product();
        $this->code(['per_customer_limit' => 1]);

        $this->order($user, $product, 'SAVE10');

        $this->expectException(ValidationException::class);
        $this->order($user, $product, 'SAVE10');
    }

    #[Test]
    public function a_minimum_cart_value_is_enforced(): void
    {
        $user = User::factory()->create();
        $product = $this->product(5000);
        $this->code(['min_subtotal_minor' => 10000]);

        $this->expectException(ValidationException::class);

        $this->order($user, $product, 'SAVE10');
    }

    #[Test]
    public function an_excluded_product_does_not_count_towards_the_discount(): void
    {
        $user = User::factory()->create();
        $excluded = $this->product(10000);
        $normal = $this->product(20000);
        $this->code(['excluded_product_ids' => [$excluded->id]]);

        $order = app(OrderService::class)->create($user, [
            ['product_id' => $excluded->id, 'quantity' => 1],
            ['product_id' => $normal->id, 'quantity' => 1],
        ], 'SAVE10');

        $this->assertSame(30000, $order->subtotal_minor);
        $this->assertSame(2000, $order->discount_minor);
        $this->assertSame(28000, $order->total_minor);
    }

    #[Test]
    public function a_cart_of_only_excluded_products_is_refused(): void
    {
        $user = User::factory()->create();
        $excluded = $this->product();
        $this->code(['excluded_product_ids' => [$excluded->id]]);

        $this->expectException(ValidationException::class);

        $this->order($user, $excluded, 'SAVE10');
    }

    #[Test]
    public function an_unknown_code_is_refused(): void
    {
        $user = User::factory()->create();
        $product = $this->product();

        $this->expectException(ValidationException::class);

        $this->order($user, $product, 'NOPE');
    }

    #[Test]
    public function using_a_code_is_recorded_and_counted(): void
    {
        $user = User::factory()->create();
        $product = $this->product();
        $code = $this->code();

        $order = $this->order($user, $product, 'SAVE10');

        $this->assertSame(1, $code->refresh()->used_count);
        $this->assertDatabaseHas('discount_redemptions', [
            'discount_code_id' => $code->id,
            'user_id' => $user->id,
            'order_id' => $order->id,
            'amount_minor' => 1000,
        ]);
    }

    #[Test]
    public function a_failed_order_does_not_consume_a_use(): void
    {
        $user = User::factory()->create();
        $product = $this->product();
        $code = $this->code(['min_subtotal_minor' => 50000]);

        try {
            $this->order($user, $product, 'SAVE10');
        } catch (ValidationException) {
            // expected
        }

        $this->assertSame(0, $code->refresh()->used_count);
        $this->assertSame(0, DiscountRedemption::query()->count());
    }

    #[Test]
    public function the_checkout_accepts_a_code_from_the_form(): void
    {
        $customer = User::factory()->create();
        $product = $this->product(10000);
        $this->code();

        $this->actingAs($customer)->post('/checkout', [
            'name' => 'محمود',
            'email' => $customer->email,
            'gateway' => 'fakegateway',
            'discount_code' => 'SAVE10',
            'items' => json_encode([['product_id' => $product->id, 'quantity' => 1]]),
        ])->assertRedirect();

        $order = Order::query()->sole();

        $this->assertSame(1000, $order->discount_minor);
        $this->assertSame(9000, $order->total_minor);
    }
}
