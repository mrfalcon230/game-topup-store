<?php

namespace Tests\Feature;

use App\Enums\Currency;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ProductImageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'بطاقة بلايستيشن',
            'sku' => 'PSN-IMG-1',
            'platform' => 'PlayStation',
            'region' => 'EG',
            'price' => '150',
            'is_active' => '1',
        ], $overrides);
    }

    #[Test]
    public function uploading_an_image_saves_the_path_and_exposes_a_url(): void
    {
        $this->actingAs($this->admin())->post('/admin/products', $this->payload([
            'image' => UploadedFile::fake()->image('cover.png', 600, 600),
        ]))->assertRedirect();

        $product = Product::query()->sole();

        $this->assertNotNull($product->image_path);
        $this->assertStringStartsWith('products/', $product->image_path);
        Storage::disk('public')->assertExists($product->image_path);
        $this->assertStringContainsString('/storage/'.$product->image_path, (string) $product->image_url);
    }

    #[Test]
    public function a_file_that_is_not_an_image_is_refused(): void
    {
        $this->actingAs($this->admin())->post('/admin/products', $this->payload([
            'image' => UploadedFile::fake()->createWithContent('cover.png', '<?php echo 1; ?>'),
        ]))->assertSessionHasErrors('image');

        $this->assertSame(0, Product::query()->count());
    }

    #[Test]
    public function replacing_the_image_deletes_the_old_file(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post('/admin/products', $this->payload([
            'image' => UploadedFile::fake()->image('first.png'),
        ]));

        $product = Product::query()->sole();
        $first = $product->image_path;

        $this->actingAs($admin)->put('/admin/products/'.$product->id, $this->payload([
            'image' => UploadedFile::fake()->image('second.png'),
        ]));

        $product->refresh();

        Storage::disk('public')->assertMissing($first);
        Storage::disk('public')->assertExists($product->image_path);
        $this->assertNotSame($first, $product->image_path);
    }

    #[Test]
    public function the_seller_can_remove_the_image(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post('/admin/products', $this->payload([
            'image' => UploadedFile::fake()->image('cover.png'),
        ]));

        $product = Product::query()->sole();
        $path = $product->image_path;

        $this->actingAs($admin)->put('/admin/products/'.$product->id, $this->payload(['remove_image' => '1']));

        $product->refresh();

        $this->assertNull($product->image_path);
        $this->assertNull($product->image_url);
        Storage::disk('public')->assertMissing($path);
    }

    #[Test]
    public function deleting_the_product_for_good_removes_the_file(): void
    {
        $this->actingAs($this->admin())->post('/admin/products', $this->payload([
            'image' => UploadedFile::fake()->image('cover.png'),
        ]));

        $product = Product::query()->sole();
        $path = $product->image_path;

        $product->forceDelete();

        Storage::disk('public')->assertMissing($path);
    }

    #[Test]
    public function a_product_without_an_image_reports_null(): void
    {
        $product = Product::factory()->create(['currency' => Currency::EGP]);

        $this->assertNull($product->image_url);
        $this->getJson('/api/v1/products/'.$product->id)
            ->assertOk()
            ->assertJsonPath('data.image_url', null);
    }
}
