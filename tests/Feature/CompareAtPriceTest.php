<?php

namespace Tests\Feature;

use App\Enums\Currency;
use App\Models\ApiKey;
use App\Models\CatalogChange;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\CurrencySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CompareAtPriceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        $this->seed(CurrencySeeder::class);
    }

    private function key(): string
    {
        return ApiKey::issue(User::factory()->create(), 'شريك', ['catalog:read', 'prices:read'])[1];
    }

    #[Test]
    public function a_product_without_a_compare_at_price_reports_no_discount(): void
    {
        $product = Product::factory()->create([
            'price_minor' => 10000,
            'currency' => Currency::EGP,
            'compare_at_price_minor' => null,
        ]);

        $this->assertNull($product->discountPercent());

        $response = $this->withHeader('X-Api-Key', $this->key())
            ->getJson('/api/v1/catalog/products/'.$product->id)
            ->assertOk();

        $this->assertNull($response->json('data.discount_percent'));
        $this->assertNull($response->json('data.compare_at_price_minor'));

        foreach ($response->json('data.prices') as $price) {
            $this->assertNull($price['discount_percent']);
            $this->assertNull($price['compare_at_price_minor']);
        }
    }

    #[Test]
    public function a_compare_at_price_produces_a_discount_in_every_currency(): void
    {
        $product = Product::factory()->create([
            'price_minor' => 10000,
            'compare_at_price_minor' => 12500,
            'currency' => Currency::EGP,
        ]);

        $this->assertSame(20, $product->discountPercent());

        $response = $this->withHeader('X-Api-Key', $this->key())
            ->getJson('/api/v1/catalog/products/'.$product->id)
            ->assertOk();

        $this->assertSame(20, $response->json('data.discount_percent'));

        $kwd = collect($response->json('data.prices'))->firstWhere('currency', 'KWD');
        $this->assertSame(620, $kwd['amount_minor']);
        $this->assertSame(775, $kwd['compare_at_price_minor']);
        $this->assertSame(20, $kwd['discount_percent']);
    }

    #[Test]
    public function a_compare_at_price_below_the_price_is_not_a_discount(): void
    {
        $product = Product::factory()->create([
            'price_minor' => 10000,
            'compare_at_price_minor' => 9000,
            'currency' => Currency::EGP,
        ]);

        $this->assertNull($product->discountPercent());
    }

    #[Test]
    public function the_prices_endpoint_carries_it_too(): void
    {
        $product = Product::factory()->create([
            'price_minor' => 10000,
            'compare_at_price_minor' => 15000,
            'currency' => Currency::EGP,
        ]);

        $response = $this->withHeader('X-Api-Key', $this->key())
            ->getJson('/api/v1/catalog/prices')
            ->assertOk();

        $row = collect($response->json('data'))->firstWhere('product_id', $product->id);

        $this->assertSame(15000, $row['compare_at_price_minor']);
        $this->assertSame(33, $row['discount_percent']);
        $this->assertSame(33, $row['prices']['EGP']['discount_percent']);
    }

    #[Test]
    public function a_price_change_with_a_discount_lands_in_the_change_feed(): void
    {
        $product = Product::factory()->create(['price_minor' => 10000, 'currency' => Currency::EGP]);

        $product->update(['compare_at_price_minor' => 20000]);

        $change = CatalogChange::query()->where('type', 'price')->latest('id')->firstOrFail();

        $this->assertSame(20000, $change->payload['compare_at_price_minor']);
        $this->assertSame(50, $change->payload['discount_percent']);
    }

    #[Test]
    public function the_seller_sets_it_from_the_panel(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post('/admin/products', [
            'name' => 'بطاقة',
            'sku' => 'CMP-1',
            'platform' => 'Steam',
            'region' => 'EG',
            'price' => '100',
            'compare_at_price' => '125',
            'is_active' => '1',
        ])->assertRedirect();

        $product = Product::query()->sole();

        $this->assertSame(12500, $product->compare_at_price_minor);
        $this->assertSame(20, $product->discountPercent());

        $this->actingAs($admin)->put('/admin/products/'.$product->id, [
            'name' => 'بطاقة',
            'sku' => 'CMP-1',
            'platform' => 'Steam',
            'region' => 'EG',
            'price' => '100',
            'compare_at_price' => '',
            'is_active' => '1',
        ])->assertRedirect();

        $this->assertNull($product->refresh()->compare_at_price_minor);
        $this->assertNull($product->discountPercent());
    }

    #[Test]
    public function the_public_storefront_endpoint_reports_the_same_discount(): void
    {
        $product = Product::factory()->create([
            'price_minor' => 10000,
            'compare_at_price_minor' => 12500,
            'currency' => Currency::EGP,
        ]);

        $response = $this->getJson('/api/v1/products/'.$product->id)->assertOk();

        $this->assertSame(20, $response->json('data.discount_percent'));
        $this->assertSame(12500, $response->json('data.compare_at_price_minor'));

        $kwd = collect($response->json('data.prices'))->firstWhere('currency', 'KWD');
        $this->assertSame(620, $kwd['amount_minor']);
        $this->assertSame(775, $kwd['compare_at_price_minor']);
        $this->assertSame(20, $kwd['discount_percent']);
        $this->assertSame('0.620 د.ك', $kwd['formatted']);
    }

    #[Test]
    public function a_public_product_without_a_compare_at_price_has_no_discount(): void
    {
        $product = Product::factory()->create([
            'price_minor' => 10000,
            'compare_at_price_minor' => null,
            'currency' => Currency::EGP,
        ]);

        $response = $this->getJson('/api/v1/products/'.$product->id)->assertOk();

        $this->assertNull($response->json('data.discount_percent'));
        $this->assertNull($response->json('data.compare_at_price_minor'));
        $this->assertNull($response->json('data.compare_at_price'));

        foreach ($response->json('data.prices') as $price) {
            $this->assertNull($price['discount_percent']);
            $this->assertNull($price['compare_at_price_formatted']);
        }
    }
}
