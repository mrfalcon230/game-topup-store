<?php

namespace Tests\Feature;

use App\Models\ApiKey;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ProductImageVariantsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    private function upload(int $width = 1200, int $height = 800): Product
    {
        $this->actingAs(User::factory()->admin()->create())->post('/admin/products', [
            'name' => 'بطاقة',
            'sku' => 'IMG-VAR-1',
            'platform' => 'Steam',
            'region' => 'EG',
            'price' => '100',
            'is_active' => '1',
            'image' => UploadedFile::fake()->image('cover.png', $width, $height),
        ])->assertRedirect();

        return Product::query()->sole();
    }

    #[Test]
    public function an_upload_produces_three_sizes_with_their_dimensions(): void
    {
        $product = $this->upload();

        $this->assertSame(3, $product->images()->count());

        $sizes = $product->imageSizes();

        $this->assertSame([200, 200], [$sizes['thumb']['width'], $sizes['thumb']['height']]);
        $this->assertSame([600, 600], [$sizes['medium']['width'], $sizes['medium']['height']]);
        $this->assertGreaterThan(0, $sizes['full']['size_bytes']);

        foreach ($sizes as $variant) {
            $this->assertStringStartsWith('http', $variant['url']);
        }
    }

    #[Test]
    public function the_api_returns_every_size_for_a_reseller_to_build_a_srcset(): void
    {
        $product = $this->upload(900, 900);

        [, $plain] = ApiKey::issue(User::factory()->create(), 'شريك', ['catalog:read']);

        $response = $this->withHeader('X-Api-Key', $plain)
            ->getJson('/api/v1/catalog/products/'.$product->id)
            ->assertOk();

        $images = $response->json('data.images');

        $this->assertArrayHasKey('thumb', $images);
        $this->assertArrayHasKey('medium', $images);
        $this->assertArrayHasKey('full', $images);
        $this->assertSame(200, $images['thumb']['width']);
        $this->assertStringStartsWith('http', $images['full']['url']);
        $this->assertIsInt($images['medium']['size_bytes']);
    }

    #[Test]
    public function replacing_the_picture_clears_every_old_file(): void
    {
        $product = $this->upload();
        $old = collect($product->images)->pluck('path')->all();

        $this->actingAs(User::factory()->admin()->create())->put('/admin/products/'.$product->id, [
            'name' => 'بطاقة',
            'sku' => 'IMG-VAR-1',
            'platform' => 'Steam',
            'region' => 'EG',
            'price' => '100',
            'is_active' => '1',
            'image' => UploadedFile::fake()->image('new.png', 800, 800),
        ])->assertRedirect();

        $product->refresh();

        foreach ($old as $path) {
            Storage::disk('public')->assertMissing($path);
        }

        $this->assertSame(3, $product->images()->count());
    }

    #[Test]
    public function removing_the_picture_deletes_the_rows_and_the_files(): void
    {
        $product = $this->upload();
        $paths = collect($product->images)->pluck('path')->all();

        $this->actingAs(User::factory()->admin()->create())->put('/admin/products/'.$product->id, [
            'name' => 'بطاقة',
            'sku' => 'IMG-VAR-1',
            'platform' => 'Steam',
            'region' => 'EG',
            'price' => '100',
            'is_active' => '1',
            'remove_image' => '1',
        ])->assertRedirect();

        $product->refresh();

        $this->assertSame(0, $product->images()->count());
        $this->assertNull($product->imageSizes());

        foreach ($paths as $path) {
            Storage::disk('public')->assertMissing($path);
        }
    }
}
