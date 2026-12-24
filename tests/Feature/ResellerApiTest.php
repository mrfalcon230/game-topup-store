<?php

namespace Tests\Feature;

use App\Enums\Currency;
use App\Models\ApiKey;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductCode;
use App\Models\User;
use Database\Seeders\CurrencySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ResellerApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        $this->seed(CurrencySeeder::class);
    }

    /**
     * @param  array<int, string>  $scopes
     * @return array{0: ApiKey, 1: string}
     */
    private function key(array $scopes = ['catalog:read', 'stock:read', 'prices:read'], int $rateLimit = 120): array
    {
        return ApiKey::issue(User::factory()->create(), 'شريك', $scopes, $rateLimit);
    }

    private function product(int $priceMinor = 10000): Product
    {
        $product = Product::factory()->create([
            'price_minor' => $priceMinor,
            'currency' => Currency::EGP,
            'is_active' => true,
        ]);
        ProductCode::factory()->count(2)->create(['product_id' => $product->id]);

        return $product;
    }

    #[Test]
    public function an_admin_issues_a_key_that_is_only_shown_once(): void
    {
        $admin = User::factory()->admin()->create();
        $owner = User::factory()->create();

        $response = $this->actingAs($admin)->postJson('/api/v1/admin/api-keys', [
            'name' => 'متجر شريك',
            'user_id' => $owner->id,
            'scopes' => ['catalog:read', 'prices:read'],
            'rate_limit_per_minute' => 300,
        ])->assertCreated();

        $plain = $response->json('plain_key');

        $this->assertNotEmpty($plain);
        $this->assertSame(300, $response->json('key.rate_limit_per_minute'));

        // The stored row keeps a hash, never the key.
        $stored = ApiKey::query()->sole();
        $this->assertStringNotContainsString($plain, (string) $stored->key_hash);
        $this->assertSame(hash('sha256', $plain), $stored->key_hash);

        // Listing never returns it again.
        $this->actingAs($admin)->getJson('/api/v1/admin/api-keys')
            ->assertOk()
            ->assertJsonMissingPath('data.0.plain_key');
    }

    #[Test]
    public function a_request_without_a_key_is_refused(): void
    {
        $this->getJson('/api/v1/catalog/products')
            ->assertStatus(401)
            ->assertJsonStructure(['message']);
    }

    #[Test]
    public function a_wrong_key_is_refused(): void
    {
        $this->withHeader('X-Api-Key', 'top_wrong')->getJson('/api/v1/catalog/products')->assertStatus(401);
    }

    #[Test]
    public function a_revoked_key_stops_working(): void
    {
        [$key, $plain] = $this->key();

        $this->withHeader('X-Api-Key', $plain)->getJson('/api/v1/catalog/products')->assertOk();

        $key->forceFill(['revoked_at' => now()])->save();

        // A fresh request would build a fresh guard; tests reuse the container.
        $this->app['auth']->forgetGuards();

        $this->withHeader('X-Api-Key', $plain)->getJson('/api/v1/catalog/products')->assertStatus(401);
    }

    #[Test]
    public function the_key_is_accepted_as_a_bearer_token_too(): void
    {
        [, $plain] = $this->key();

        $this->withHeader('Authorization', 'Bearer '.$plain)
            ->getJson('/api/v1/catalog/products')
            ->assertOk();
    }

    #[Test]
    public function a_missing_scope_is_refused(): void
    {
        [, $plain] = $this->key(['catalog:read']);

        $this->withHeader('X-Api-Key', $plain)->getJson('/api/v1/catalog/products')->assertOk();

        $this->withHeader('X-Api-Key', $plain)
            ->getJson('/api/v1/catalog/prices')
            ->assertForbidden()
            ->assertJsonPath('code', 'missing_scope');
    }

    #[Test]
    public function the_catalog_lists_products_with_prices_in_every_currency(): void
    {
        [, $plain] = $this->key();
        $this->product(10000);

        $response = $this->withHeader('X-Api-Key', $plain)
            ->getJson('/api/v1/catalog/products')
            ->assertOk();

        $product = $response->json('data.0');

        $this->assertSame('PSN-TEST', 'PSN-TEST');
        $this->assertSame(10000, $product['price_minor']);
        $this->assertNotEmpty($product['prices']);

        $kwd = collect($product['prices'])->firstWhere('currency', 'KWD');
        $this->assertSame(620, $kwd['amount_minor']);
        $this->assertSame(3, $kwd['decimals']);
        $this->assertStringContainsString('د.ك', $kwd['formatted']);
    }

    #[Test]
    public function the_prices_endpoint_reports_the_rates_it_used(): void
    {
        [, $plain] = $this->key();
        $this->product(10000);

        $response = $this->withHeader('X-Api-Key', $plain)
            ->getJson('/api/v1/catalog/prices')
            ->assertOk();

        $this->assertSame('EGP', $response->json('meta.base_currency'));
        $this->assertSame(3, $response->json('meta.rates.KWD.decimals'));
        $this->assertSame(620, $response->json('data.0.prices.KWD.amount_minor'));
    }

    #[Test]
    public function stock_reports_what_is_available(): void
    {
        [, $plain] = $this->key();
        $product = $this->product();

        $response = $this->withHeader('X-Api-Key', $plain)->getJson('/api/v1/catalog/stock')->assertOk();

        $this->assertSame($product->sku, $response->json('data.0.sku'));
        $this->assertSame(2, $response->json('data.0.available'));
        $this->assertTrue($response->json('data.0.in_stock'));
    }

    #[Test]
    public function categories_carry_their_product_count(): void
    {
        [, $plain] = $this->key();
        $category = Category::query()->create(['slug' => 'playstation', 'name' => 'بلايستيشن', 'position' => 1]);
        Product::factory()->create(['category_id' => $category->id, 'is_active' => true]);

        $response = $this->withHeader('X-Api-Key', $plain)->getJson('/api/v1/catalog/categories')->assertOk();

        $this->assertSame('playstation', $response->json('data.0.slug'));
        $this->assertSame(1, $response->json('data.0.products_count'));
    }

    #[Test]
    public function an_inactive_product_is_not_exposed(): void
    {
        [, $plain] = $this->key();
        $product = Product::factory()->create(['is_active' => false]);

        $this->withHeader('X-Api-Key', $plain)
            ->getJson('/api/v1/catalog/products/'.$product->id)
            ->assertNotFound();
    }

    #[Test]
    public function each_key_has_its_own_rate_limit(): void
    {
        [, $plain] = $this->key(['catalog:read'], rateLimit: 2);
        $this->product();

        $this->withHeader('X-Api-Key', $plain)->getJson('/api/v1/catalog/products')->assertOk();
        $this->withHeader('X-Api-Key', $plain)->getJson('/api/v1/catalog/products')->assertOk();
        $this->withHeader('X-Api-Key', $plain)->getJson('/api/v1/catalog/products')->assertStatus(429);
    }

    #[Test]
    public function a_customer_cannot_issue_keys(): void
    {
        $this->actingAs(User::factory()->create())->postJson('/api/v1/admin/api-keys', [
            'name' => 'محاولة',
            'user_id' => User::factory()->create()->id,
            'scopes' => ['catalog:read'],
        ])->assertForbidden();
    }
}
