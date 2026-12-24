<?php

namespace Tests\Feature;

use App\Enums\Currency;
use App\Enums\OrderStatus;
use App\Http\Middleware\TrackVisit;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ReportsTest extends TestCase
{
    use RefreshDatabase;

    private function paidOrder(int $totalMinor, string $paidAt, Product $product, int $quantity = 1): Order
    {
        $customer = User::factory()->create();

        $order = Order::query()->create([
            'user_id' => $customer->id,
            'status' => OrderStatus::Paid,
            'currency' => Currency::EGP,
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

    #[Test]
    public function sales_are_grouped_by_day_and_exclude_unpaid_orders(): void
    {
        $admin = User::factory()->admin()->create();
        $product = Product::factory()->create();

        $this->paidOrder(10000, now()->subDays(2)->toDateTimeString(), $product);
        $this->paidOrder(25000, now()->subDays(2)->toDateTimeString(), $product);
        $this->paidOrder(5000, now()->toDateTimeString(), $product);

        Order::query()->create([
            'user_id' => $admin->id,
            'status' => OrderStatus::Pending,
            'currency' => Currency::EGP,
            'subtotal_minor' => 99900,
            'total_minor' => 99900,
        ]);

        Sanctum::actingAs($admin);

        $response = $this->getJson('/api/v1/admin/reports/sales?group=day')->assertOk();

        $this->assertSame(3, $response->json('totals.orders'));
        $this->assertSame(40000, $response->json('totals.revenue_minor'));
        $this->assertCount(2, $response->json('series'));
    }

    #[Test]
    public function the_month_grouping_collapses_the_window(): void
    {
        $admin = User::factory()->admin()->create();
        $product = Product::factory()->create();

        $this->paidOrder(10000, now()->startOfMonth()->toDateTimeString(), $product);
        $this->paidOrder(20000, now()->toDateTimeString(), $product);

        Sanctum::actingAs($admin);

        $series = $this->getJson('/api/v1/admin/reports/sales?group=month')->assertOk()->json('series');

        $this->assertCount(1, $series);
        $this->assertSame(30000, $series[0]['revenue_minor']);
    }

    #[Test]
    public function top_products_are_ranked_by_revenue(): void
    {
        $admin = User::factory()->admin()->create();
        $cheap = Product::factory()->create(['name' => 'بطاقة صغيرة']);
        $pricey = Product::factory()->create(['name' => 'بطاقة كبيرة']);

        $this->paidOrder(5000, now()->toDateTimeString(), $cheap, 5);
        $this->paidOrder(40000, now()->toDateTimeString(), $pricey, 1);

        Sanctum::actingAs($admin);

        $products = $this->getJson('/api/v1/admin/reports/products')->assertOk()->json('products');

        $this->assertSame('بطاقة كبيرة', $products[0]['name']);
        $this->assertSame(40000, $products[0]['revenue_minor']);
        $this->assertSame(5, $products[1]['units']);
    }

    #[Test]
    public function the_conversion_rate_divides_orders_by_visits(): void
    {
        $admin = User::factory()->admin()->create();
        $product = Product::factory()->create();

        for ($i = 1; $i <= 10; $i++) {
            Visit::query()->create([
                'session_id' => 'session-'.$i,
                'source' => 'google',
                'created_at' => now()->startOfDay(),
            ]);
        }

        $this->paidOrder(10000, now()->toDateTimeString(), $product);

        Sanctum::actingAs($admin);

        $response = $this->getJson('/api/v1/admin/reports/conversion?group=day')->assertOk();

        $this->assertSame(10, $response->json('totals.visits'));
        $this->assertSame(1, $response->json('totals.orders'));
        $this->assertSame(10.0, (float) $response->json('totals.conversion_rate'));
    }

    #[Test]
    public function sources_are_reported_with_their_share(): void
    {
        $admin = User::factory()->admin()->create();

        foreach (['google', 'google', 'google', 'facebook'] as $index => $source) {
            Visit::query()->create([
                'session_id' => 'session-'.$index,
                'source' => $source,
                'created_at' => now()->startOfDay(),
            ]);
        }

        Sanctum::actingAs($admin);

        $sources = $this->getJson('/api/v1/admin/reports/sources')->assertOk()->json('sources');

        $this->assertSame('google', $sources[0]['source']);
        $this->assertSame(3, $sources[0]['visits']);
        $this->assertSame(75.0, (float) $sources[0]['share']);
    }

    #[Test]
    public function a_visit_is_recorded_once_per_session_per_day(): void
    {
        Product::factory()->create();

        $middleware = app(TrackVisit::class);
        $request = Request::create('/', 'GET');
        $request->setLaravelSession($this->app['session']->driver());

        $middleware->handle($request, fn () => response('ok'));
        $middleware->handle($request, fn () => response('ok'));

        $this->assertSame(1, Visit::query()->count());
    }

    #[Test]
    public function a_utm_source_is_remembered_as_the_traffic_source(): void
    {
        Product::factory()->create();

        $this->get('/?utm_source=Instagram');

        $this->assertSame('instagram', Visit::query()->sole()->source);
    }

    #[Test]
    public function a_customer_cannot_read_reports(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/admin/reports/sales')->assertForbidden();
    }
}
