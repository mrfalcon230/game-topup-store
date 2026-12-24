<?php

namespace Tests\Feature;

use App\Enums\Currency;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\CurrencySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DashboardChartTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        $this->seed(CurrencySeeder::class);
    }

    private function order(int $totalMinor, ?string $paidAt, Product $product, int $quantity = 1, Currency $currency = Currency::EGP, float $rate = 1.0): Order
    {
        $order = Order::query()->create([
            'user_id' => User::factory()->create()->id,
            'status' => $paidAt === null ? OrderStatus::Pending : OrderStatus::Paid,
            'currency' => $currency,
            'exchange_rate' => $rate,
            'subtotal_minor' => $totalMinor,
            'total_minor' => $totalMinor,
            'paid_at' => $paidAt,
        ]);

        OrderItem::query()->create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'product_name' => $product->name,
            'unit_price_minor' => intdiv($totalMinor, $quantity),
            'quantity' => $quantity,
            'line_total_minor' => $totalMinor,
        ]);

        return $order;
    }

    private function dashboard(): array
    {
        $admin = User::factory()->admin()->create();

        return $this->actingAs($admin)->get('/admin')->assertOk()->viewData('salesSeries');
    }

    #[Test]
    public function the_series_has_fourteen_days_oldest_first_ending_today(): void
    {
        Product::factory()->create();

        $series = $this->dashboard();

        $this->assertCount(14, $series);
        $this->assertSame((string) now()->subDays(13)->day, $series[0]['label']);
        $this->assertSame((string) now()->day, $series[13]['label']);
    }

    #[Test]
    public function the_percentage_is_measured_against_the_best_day(): void
    {
        $product = Product::factory()->create();

        $this->order(10000, now()->toDateTimeString(), $product);
        $this->order(5000, now()->subDays(3)->toDateTimeString(), $product);

        $series = $this->dashboard();

        $today = $series[13];
        $threeDaysAgo = $series[10];

        $this->assertSame(100, $today['percent']);
        $this->assertSame(50, $threeDaysAgo['percent']);
        $this->assertSame('100', $today['total']);
        $this->assertSame('50', $threeDaysAgo['total']);
    }

    #[Test]
    public function unpaid_orders_do_not_draw_a_bar(): void
    {
        $product = Product::factory()->create();

        $this->order(99900, null, $product);

        $series = $this->dashboard();

        $this->assertSame(0, $series[13]['percent']);
        $this->assertSame('0', $series[13]['total']);
    }

    #[Test]
    public function orders_in_another_currency_are_counted_in_the_base_currency(): void
    {
        $product = Product::factory()->create();

        // 620 fils = 0.620 KWD, and at 0.0062 KWD per pound that is 100 EGP.
        $this->order(620, now()->toDateTimeString(), $product, currency: Currency::KWD, rate: 0.0062);

        $series = $this->dashboard();

        $this->assertSame('100', $series[13]['total']);
    }

    #[Test]
    public function top_products_are_ranked_and_scaled(): void
    {
        $big = Product::factory()->create(['name' => 'الأكثر مبيعًا']);
        $small = Product::factory()->create(['name' => 'الأقل مبيعًا']);

        $this->order(40000, now()->toDateTimeString(), $big, 4);
        $this->order(10000, now()->toDateTimeString(), $small, 1);

        $admin = User::factory()->admin()->create();
        $top = $this->actingAs($admin)->get('/admin')->assertOk()->viewData('topProducts');

        $this->assertCount(2, $top);
        $this->assertSame('الأكثر مبيعًا', $top[0]['name']);
        $this->assertSame(4, $top[0]['qty']);
        $this->assertSame(100, $top[0]['percent']);
        $this->assertSame(25, $top[1]['percent']);
    }

    #[Test]
    public function top_products_never_exceed_five_entries(): void
    {
        foreach (range(1, 7) as $index) {
            $product = Product::factory()->create(['name' => 'منتج '.$index]);
            $this->order(1000 * $index, now()->toDateTimeString(), $product, $index);
        }

        $admin = User::factory()->admin()->create();
        $top = $this->actingAs($admin)->get('/admin')->assertOk()->viewData('topProducts');

        $this->assertCount(5, $top);
    }
}
