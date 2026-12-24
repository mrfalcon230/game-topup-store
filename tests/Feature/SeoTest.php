<?php

namespace Tests\Feature;

use App\Enums\Currency;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductCode;
use App\Models\User;
use App\Services\ReviewService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * What Google sees: a sitemap that lists the pages worth crawling, robots
 * rules that keep the private ones out, and structured data that names the
 * product, its price and its rating.
 */
class SeoTest extends TestCase
{
    use RefreshDatabase;

    private function product(array $attributes = []): Product
    {
        return Product::factory()->create(array_merge([
            'price_minor' => 25000,
            'currency' => Currency::EGP,
            'is_active' => true,
        ], $attributes));
    }

    #[Test]
    public function the_sitemap_lists_every_active_product(): void
    {
        $visible = $this->product(['name' => 'بطاقة بلايستيشن']);
        $hidden = $this->product(['name' => 'منتج موقوف', 'is_active' => false]);

        $response = $this->get('/sitemap.xml');

        $response->assertOk();
        $this->assertStringContainsString('application/xml', (string) $response->headers->get('Content-Type'));
        $response->assertSee('/products/'.$visible->id, false);
        $response->assertDontSee('/products/'.$hidden->id, false);
        $this->assertStringContainsString('<urlset', $response->getContent());
    }

    #[Test]
    public function robots_points_at_the_sitemap_and_keeps_private_pages_out(): void
    {
        $response = $this->get('/robots.txt');

        $response->assertOk();

        $body = $response->getContent();

        $this->assertStringContainsString('Disallow: /admin', $body);
        $this->assertStringContainsString('Disallow: /account', $body);
        $this->assertStringContainsString('Sitemap: '.route('sitemap'), $body);
    }

    #[Test]
    public function a_product_page_carries_its_own_title_description_and_canonical(): void
    {
        $product = $this->product([
            'name' => 'بطاقة ستيم ٥٠ دولار',
            'meta_title' => 'بطاقة ستيم ٥٠ دولار بكود فوري',
            'meta_description' => 'اشحن محفظة ستيم بكود يوصلك في ثواني.',
        ]);

        $this->get('/products/'.$product->id)
            ->assertOk()
            ->assertSee('<title>بطاقة ستيم ٥٠ دولار بكود فوري — توب أب</title>', false)
            ->assertSee('<meta name="description" content="اشحن محفظة ستيم بكود يوصلك في ثواني.">', false)
            ->assertSee('rel="canonical"', false)
            ->assertSee('property="og:title"', false)
            ->assertSee('property="og:type" content="product"', false);
    }

    #[Test]
    public function the_structured_data_is_valid_and_carries_the_price_and_the_rating(): void
    {
        $product = $this->product(['sku' => 'PSN-50']);
        ProductCode::factory()->count(2)->create(['product_id' => $product->id]);

        $buyer = User::factory()->create();
        $order = Order::factory()->create([
            'user_id' => $buyer->id,
            'status' => OrderStatus::Paid,
            'currency' => Currency::EGP,
            'subtotal_minor' => 25000,
            'total_minor' => 25000,
        ]);
        $order->items()->create([
            'product_id' => $product->id,
            'product_name' => $product->name,
            'unit_price_minor' => 25000,
            'quantity' => 1,
            'line_total_minor' => 25000,
        ]);

        $reviews = app(ReviewService::class);
        $reviews->approve($reviews->submit($buyer, $product, 4, 'تمام'));

        $html = $this->get('/products/'.$product->id)->assertOk()->getContent();

        $this->assertSame(1, preg_match('#<script type="application/ld\+json"[^>]*>(.*?)</script>#s', $html, $matches));

        $data = json_decode($matches[1], true);

        $this->assertIsArray($data, 'The structured data must be valid JSON.');
        $this->assertSame('Product', $data['@type']);
        $this->assertSame('PSN-50', $data['sku']);
        $this->assertSame('250.00', $data['offers']['price']);
        $this->assertSame('EGP', $data['offers']['priceCurrency']);
        $this->assertSame('https://schema.org/InStock', $data['offers']['availability']);
        $this->assertSame('4.0', $data['aggregateRating']['ratingValue']);
        $this->assertSame(1, $data['aggregateRating']['reviewCount']);
    }

    #[Test]
    public function the_csp_lets_the_structured_data_through_and_nothing_else_inline(): void
    {
        $product = $this->product();

        $response = $this->get('/products/'.$product->id);
        $csp = (string) $response->headers->get('Content-Security-Policy');

        // The storefront used to need 'unsafe-eval' for Alpine's expression
        // compiler. The cart is plain JavaScript now, so the policy refuses
        // eval outright and this test keeps it that way.
        $this->assertMatchesRegularExpression("/script-src 'self' 'nonce-[A-Za-z0-9+\\/=]+'/", $csp);
        $this->assertStringNotContainsString("'unsafe-eval'", $csp);
        // Styles may be inline; scripts may not.
        preg_match('/script-src ([^;]+);/', $csp, $scriptSrc);
        $this->assertStringNotContainsString("'unsafe-inline'", $scriptSrc[1]);

        preg_match("/'nonce-([^']+)'/", $csp, $nonce);
        $this->assertStringContainsString('nonce="'.$nonce[1].'"', $response->getContent());
    }

    #[Test]
    public function the_owner_can_write_the_search_title_and_description(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->post('/admin/products', [
            'name' => 'بطاقة جوجل بلاي',
            'sku' => 'GPLAY-25',
            'platform' => 'Google Play',
            'price' => '25',
            'is_active' => '1',
            'meta_title' => 'بطاقة جوجل بلاي ٢٥ جنيه',
            'meta_description' => 'كود جوجل بلاي بيوصلك على طول.',
        ])->assertRedirect();

        $product = Product::query()->where('sku', 'GPLAY-25')->sole();

        $this->assertSame('بطاقة جوجل بلاي ٢٥ جنيه', $product->meta_title);
        $this->assertSame('كود جوجل بلاي بيوصلك على طول.', $product->meta_description);
    }
}
