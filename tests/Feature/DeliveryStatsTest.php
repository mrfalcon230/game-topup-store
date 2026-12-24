<?php

namespace Tests\Feature;

use App\Enums\Currency;
use App\Enums\OrderStatus;
use App\Models\Category;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductCode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DeliveryStatsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // The endpoint answers from a 30 second cache, so a previous test's
        // payload must not leak into this one.
        Cache::flush();
    }

    #[Test]
    public function it_is_empty_before_anything_is_delivered(): void
    {
        $this->getJson('/api/v1/stats/deliveries')
            ->assertOk()
            ->assertJsonPath('recent', [])
            ->assertJsonPath('available_now', 0)
            ->assertJsonPath('total_delivered', 0);
    }

    #[Test]
    public function it_lists_the_latest_deliveries_newest_first(): void
    {
        $category = Category::create(['name' => 'بطاقات بلايستيشن']);

        $inCategory = Product::factory()->create([
            'name' => 'PlayStation Store 50 USD',
            'category_id' => $category->id,
            'price_minor' => 10000,
            'currency' => Currency::EGP,
        ]);

        $other = Product::factory()->create([
            'name' => 'Steam Wallet 20 USD',
            'category_id' => null,
            'price_minor' => 5000,
            'currency' => Currency::EGP,
        ]);

        ProductCode::factory()->sold()->create([
            'product_id' => $inCategory->id,
            'sold_at' => Carbon::parse('2026-12-24 09:00:00'),
        ]);

        ProductCode::factory()->sold()->create([
            'product_id' => $other->id,
            'sold_at' => Carbon::parse('2026-12-24 11:30:00'),
        ]);

        // Stock that is still on the shelf is counted, never listed.
        ProductCode::factory()->count(2)->create(['product_id' => $other->id]);

        $response = $this->getJson('/api/v1/stats/deliveries')
            ->assertOk()
            ->assertJsonPath('available_now', 2)
            ->assertJsonPath('total_delivered', 2);

        $recent = $response->json('recent');

        $this->assertCount(2, $recent);
        $this->assertSame('Steam Wallet 20 USD', $recent[0]['product']);
        $this->assertNull($recent[0]['category']);
        $this->assertSame(Carbon::parse('2026-12-24 11:30:00')->toIso8601String(), $recent[0]['fulfilled_at']);
        $this->assertSame('PlayStation Store 50 USD', $recent[1]['product']);
        $this->assertSame('بطاقات بلايستيشن', $recent[1]['category']);
        $this->assertSame(Carbon::parse('2026-12-24 09:00:00')->toIso8601String(), $recent[1]['fulfilled_at']);
    }

    #[Test]
    public function it_returns_at_most_ten_deliveries(): void
    {
        $product = Product::factory()->create();

        foreach (range(1, 12) as $minutes) {
            ProductCode::factory()->sold()->create([
                'product_id' => $product->id,
                'sold_at' => Carbon::parse('2026-12-24 10:00:00')->addMinutes($minutes),
            ]);
        }

        $response = $this->getJson('/api/v1/stats/deliveries')->assertOk();

        $this->assertCount(10, $response->json('recent'));
        $this->assertSame(12, $response->json('total_delivered'));
    }

    #[Test]
    public function a_delivery_of_a_product_that_was_taken_down_still_shows_its_name(): void
    {
        $product = Product::factory()->create(['name' => 'Xbox Live 25 USD']);

        ProductCode::factory()->sold()->create([
            'product_id' => $product->id,
            'sold_at' => Carbon::parse('2026-12-24 08:00:00'),
        ]);

        $product->delete();

        $this->getJson('/api/v1/stats/deliveries')
            ->assertOk()
            ->assertJsonPath('recent.0.product', 'Xbox Live 25 USD')
            ->assertJsonPath('recent.0.category', null);
    }

    #[Test]
    public function it_never_reveals_who_bought_or_which_order_it_was(): void
    {
        $buyer = User::factory()->create(['name' => 'محمود جمال', 'email' => 'buyer@example.test']);
        $product = Product::factory()->create(['name' => 'Google Play 10 USD']);

        $order = Order::factory()->create([
            'user_id' => $buyer->id,
            'status' => OrderStatus::Fulfilled,
            'currency' => Currency::EGP,
            'paid_at' => Carbon::parse('2026-12-24 10:00:00'),
            'fulfilled_at' => Carbon::parse('2026-12-24 10:00:01'),
        ]);

        $item = OrderItem::factory()->create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'product_name' => $product->name,
        ]);

        $code = ProductCode::factory()->sold()->create([
            'product_id' => $product->id,
            'order_item_id' => $item->id,
            'sold_at' => Carbon::parse('2026-12-24 10:00:01'),
        ]);

        $response = $this->getJson('/api/v1/stats/deliveries')->assertOk();

        $body = $response->getContent();

        foreach ([$buyer->name, $buyer->email, $order->reference, $code->code] as $secret) {
            $this->assertStringNotContainsString($secret, $body);
        }

        $this->assertSame(
            ['product', 'category', 'fulfilled_at'],
            array_keys($response->json('recent.0'))
        );

        $this->assertArrayNotHasKey('order_id', $response->json());
        $this->assertArrayNotHasKey('avg_delivery_seconds', $response->json());
    }

    #[Test]
    public function the_answer_is_cached_for_thirty_seconds(): void
    {
        $this->getJson('/api/v1/stats/deliveries')->assertJsonPath('total_delivered', 0);

        ProductCode::factory()->sold()->create([
            'product_id' => Product::factory()->create()->id,
            'sold_at' => now(),
        ]);

        // Still the cached answer: the data changed, the 30 seconds did not.
        $this->getJson('/api/v1/stats/deliveries')->assertJsonPath('total_delivered', 0);

        $this->travel(31)->seconds();

        $this->getJson('/api/v1/stats/deliveries')->assertJsonPath('total_delivered', 1);
    }
}
