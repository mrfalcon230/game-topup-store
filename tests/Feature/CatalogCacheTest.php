<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use App\Services\CatalogCache;
use Database\Seeders\CurrencySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CatalogCacheTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
    }

    #[Test]
    public function a_repeat_visit_is_served_from_cache(): void
    {
        Product::factory()->create();

        $this->get('/')->assertHeader('X-Catalog-Cache', 'miss');
        $this->get('/')->assertHeader('X-Catalog-Cache', 'hit');
    }

    #[Test]
    public function editing_a_product_retires_the_cached_pages(): void
    {
        $product = Product::factory()->create(['name' => 'بطاقة قديمة']);

        $this->get('/')->assertSee('بطاقة قديمة');

        $product->update(['name' => 'بطاقة جديدة']);

        $this->get('/')->assertSee('بطاقة جديدة')->assertDontSee('بطاقة قديمة');
    }

    #[Test]
    public function a_cached_page_still_carries_the_visitors_own_csrf_token(): void
    {
        $this->seed(CurrencySeeder::class);
        Product::factory()->create();

        $first = $this->get('/');
        $token = session()->token();

        $this->assertStringContainsString((string) $token, $first->getContent());

        // A second visitor with a fresh session must not receive the first
        // visitor's token from the cached copy.
        $this->flushSession();
        $this->app['session']->start();
        // A brand-new visitor: new session, new token.
        session()->regenerateToken();

        $second = $this->get('/');
        $secondToken = session()->token();

        $this->assertNotSame($token, $secondToken);
        $this->assertStringContainsString((string) $secondToken, $second->getContent());
        $this->assertStringNotContainsString((string) $token, $second->getContent());
    }

    #[Test]
    public function signed_in_visitors_are_never_served_a_cached_page(): void
    {
        Product::factory()->create();

        $this->actingAs(User::factory()->create())->get('/')->assertHeader('X-Catalog-Cache', 'bypass');
        $this->actingAs(User::factory()->create())->get('/')->assertHeader('X-Catalog-Cache', 'bypass');
    }

    #[Test]
    public function the_seller_can_turn_the_cache_off(): void
    {
        Product::factory()->create();

        app(CatalogCache::class)->setEnabled(false);

        $this->get('/')->assertHeader('X-Catalog-Cache', 'bypass');
        $this->get('/')->assertHeader('X-Catalog-Cache', 'bypass');
    }
}
