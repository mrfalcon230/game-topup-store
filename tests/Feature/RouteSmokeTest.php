<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductCode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Every page on the site opens, for every kind of visitor.
 *
 * The rest of the suite proves the rules; this one proves the pages render. A
 * Blade that compiles but throws, a missing view variable, a Vite manifest that
 * is not built: none of that shows up in a rules test, and all of it shows up
 * here as a failed status instead of a 500 in someone's browser.
 */
class RouteSmokeTest extends TestCase
{
    use RefreshDatabase;

    private function seedStore(): array
    {
        $admin = User::factory()->admin()->create();
        $customer = User::factory()->create();

        $category = Category::create([
            'name' => 'بطاقات بلايستيشن',
            'slug' => 'playstation',
            'position' => 1,
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $product = Product::factory()->create([
            'category_id' => $category->id,
            'platform' => 'PlayStation',
            'is_active' => true,
            'price_minor' => 25000,
        ]);

        ProductCode::create([
            'product_id' => $product->id,
            'code' => 'PSN-SMOKE-0001',
            'status' => 'available',
        ]);

        $order = Order::factory()->create([
            'user_id' => $customer->id,
            'status' => OrderStatus::Pending,
            'total_minor' => 25000,
        ]);

        return [$admin, $customer, $product, $order];
    }

    /**
     * Every GET page that needs no id in its address.
     *
     * @return array<int, string>
     */
    private function pageUris(): array
    {
        $uris = [];

        foreach (Route::getRoutes() as $route) {
            if (! in_array('GET', $route->methods(), true)) {
                continue;
            }

            $uri = $route->uri();

            if (str_contains($uri, '{') || str_starts_with($uri, 'api/') || $uri === 'up') {
                continue;
            }

            // Storage and the health check are served by the web server.
            // The web server serves storage, and the debug-only routes never
            // exist in a delivered build.
            if (str_starts_with($uri, 'storage/') || str_starts_with($uri, '_ignition')) {
                continue;
            }

            $uris[] = $uri;
        }

        return array_values(array_unique($uris));
    }

    /**
     * Pages that answer something other than a rendered page on purpose, and
     * why. They are listed instead of widening the accepted statuses, so a new
     * page that breaks still fails here.
     *
     * @var array<string, string> uri => reason
     */
    private const INTENTIONALLY_NOT_OK = [
        'two-factor/challenge' => '404 until a sign-in is halfway through and waiting for the code',
        'sanctum/csrf-cookie' => '204 by design: it only sets the cookie',
    ];

    private function assertPageRenders(string $uri, ?User $user, string $who): void
    {
        if (isset(self::INTENTIONALLY_NOT_OK[$uri])) {
            $this->assertNotSame('', self::INTENTIONALLY_NOT_OK[$uri]);

            return;
        }

        $response = $user === null
            ? $this->get('/'.ltrim($uri, '/'))
            : $this->actingAs($user)->get('/'.ltrim($uri, '/'));

        $status = $response->getStatusCode();

        $this->assertContains(
            $status,
            // 204 is the CSRF cookie endpoint, which answers with no body.
            [200, 204, 302, 403],
            "GET /{$uri} as {$who} answered {$status}",
        );

        if ($status === 200) {
            $body = (string) $response->getContent();

            foreach (['syntax error', 'Undefined variable', 'Vite manifest', 'Undefined array key', 'htmlspecialchars'] as $broken) {
                $this->assertStringNotContainsString($broken, $body, "GET /{$uri} as {$who} rendered a broken page");
            }
        }
    }

    #[Test]
    public function every_page_opens_for_a_visitor_a_customer_and_the_owner(): void
    {
        [$admin, $customer] = $this->seedStore();

        foreach ($this->pageUris() as $uri) {
            $this->assertPageRenders($uri, null, 'a visitor');
            $this->assertPageRenders($uri, $customer, 'a customer');
            $this->assertPageRenders($uri, $admin, 'the owner');
        }
    }

    #[Test]
    public function every_page_that_needs_an_id_opens_with_real_data(): void
    {
        [$admin, $customer, $product, $order] = $this->seedStore();

        $pages = [
            ['/products/'.$product->id, null],
            ['/products/'.$product->id, $customer],
            ['/orders/'.$order->reference, $customer],
            ['/admin/products/'.$product->id.'/edit', $admin],
            ['/admin/orders/'.$order->id, $admin],
            ['/admin/categories?edit='.$product->category_id, $admin],
            ['/?platform=PlayStation&max=800&sort=price_asc', null],
            ['/?q=playstation', null],
            ['/?q=zzzzzzzz', null],
        ];

        foreach ($pages as [$uri, $user]) {
            $response = $user === null ? $this->get($uri) : $this->actingAs($user)->get($uri);
            $this->assertSame(200, $response->getStatusCode(), "GET {$uri} did not open");
        }
    }
}
