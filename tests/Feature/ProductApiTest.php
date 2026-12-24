<?php

namespace Tests\Feature;

use App\Enums\Currency;
use App\Models\Product;
use App\Models\ProductCode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ProductApiTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_lists_only_active_products(): void
    {
        Product::factory()->pricedAt(15000)->create(['name' => 'Visible pack']);
        Product::factory()->inactive()->create(['name' => 'Hidden pack']);

        $this->getJson('/api/v1/products')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Visible pack')
            ->assertJsonPath('data.0.price', '150.00');
    }

    #[Test]
    public function it_filters_products_by_platform_and_search_term(): void
    {
        Product::factory()->create(['name' => 'Steam Wallet 50', 'platform' => 'Steam']);
        Product::factory()->create(['name' => 'PlayStation 100', 'platform' => 'PlayStation']);

        $this->getJson('/api/v1/products?platform=Steam')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.platform', 'Steam');

        $this->getJson('/api/v1/products?q=PlayStation')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'PlayStation 100');
    }

    #[Test]
    public function it_shows_a_product_with_its_available_stock(): void
    {
        $product = Product::factory()->create();
        ProductCode::factory()->count(3)->create(['product_id' => $product->id]);

        $this->getJson("/api/v1/products/{$product->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $product->id)
            ->assertJsonPath('data.available_codes', 3);
    }

    #[Test]
    public function it_hides_inactive_products_from_public_view(): void
    {
        $product = Product::factory()->inactive()->create();

        $this->getJson("/api/v1/products/{$product->id}")->assertNotFound();
    }

    #[Test]
    public function an_admin_can_create_a_product(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());

        $response = $this->postJson('/api/v1/products', [
            'sku' => 'PSN-EG-500',
            'name' => 'PlayStation Store EG 500 EGP',
            'platform' => 'PlayStation',
            'region' => 'EG',
            'price_minor' => 50000,
            'currency' => 'EGP',
        ]);

        $response->assertCreated()->assertJsonPath('data.sku', 'PSN-EG-500');
        $this->assertDatabaseHas('products', ['sku' => 'PSN-EG-500', 'price_minor' => 50000]);
    }

    #[Test]
    public function a_customer_cannot_create_a_product(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/v1/products', [
            'sku' => 'NOPE-1',
            'name' => 'Not allowed',
            'platform' => 'Steam',
            'price_minor' => 1000,
            'currency' => 'EGP',
        ])->assertForbidden();
    }

    #[Test]
    public function it_validates_product_input(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->postJson('/api/v1/products', [
            'sku' => '',
            'price_minor' => -5,
            'currency' => 'XYZ',
        ])->assertStatus(422)->assertJsonValidationErrors(['sku', 'name', 'platform', 'price_minor', 'currency']);
    }

    #[Test]
    public function an_admin_can_update_and_delete_a_product(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());
        $product = Product::factory()->pricedAt(10000)->create();

        $this->patchJson("/api/v1/products/{$product->id}", [
            'price_minor' => 12000,
            'currency' => Currency::EGP->value,
        ])->assertOk()->assertJsonPath('data.price', '120.00');

        $this->deleteJson("/api/v1/products/{$product->id}")->assertNoContent();

        $this->assertSoftDeleted('products', ['id' => $product->id]);
    }
}
