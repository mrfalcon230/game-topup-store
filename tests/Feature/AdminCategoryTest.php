<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The category tree: two levels, a menu built from it, and a delete that
 * refuses while anything still hangs off the node.
 */
class AdminCategoryTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    #[Test]
    public function a_guest_is_redirected_and_a_customer_is_forbidden(): void
    {
        $this->get('/admin/categories')->assertRedirect('/login');

        $this->actingAs(User::factory()->create())->get('/admin/categories')->assertForbidden();
    }

    #[Test]
    public function an_admin_can_open_the_tree_screen(): void
    {
        Category::factory()->create(['name' => 'PlayStation']);

        $this->actingAs($this->admin())
            ->get('/admin/categories')
            ->assertOk()
            ->assertSee('شجرة الفئات')
            ->assertSee('PlayStation');
    }

    #[Test]
    public function a_child_category_can_be_added_under_a_root(): void
    {
        $root = Category::factory()->create(['name' => 'PlayStation']);

        $this->actingAs($this->admin())
            ->post('/admin/categories', [
                'name' => 'PlayStation Plus',
                'parent_id' => $root->id,
                'visible' => '1',
            ])
            ->assertRedirect();

        $child = Category::query()->where('name', 'PlayStation Plus')->firstOrFail();

        $this->assertSame($root->id, $child->parent_id);
        $this->assertSame('playstation-plus', $child->slug);
        $this->assertTrue($child->visible);
    }

    #[Test]
    public function a_third_level_is_refused(): void
    {
        $root = Category::factory()->create(['name' => 'PlayStation']);
        $child = Category::factory()->create(['name' => 'PlayStation Plus', 'parent_id' => $root->id]);

        $this->actingAs($this->admin())
            ->post('/admin/categories', ['name' => 'Plus 3 شهور', 'parent_id' => $child->id])
            ->assertSessionHasErrors('parent_id');

        $this->assertDatabaseMissing('categories', ['name' => 'Plus 3 شهور']);
    }

    #[Test]
    public function a_category_with_products_cannot_be_deleted(): void
    {
        $category = Category::factory()->create(['name' => 'PlayStation']);
        Product::factory()->count(3)->create(['category_id' => $category->id]);

        $this->actingAs($this->admin())
            ->delete("/admin/categories/{$category->id}")
            ->assertSessionHasErrors('category');

        $this->assertDatabaseHas('categories', ['id' => $category->id]);

        $message = session('errors')->first('category');
        $this->assertStringContainsString('3', $message);
        $this->assertStringContainsString('منتج', $message);
    }

    #[Test]
    public function a_category_with_children_cannot_be_deleted(): void
    {
        $root = Category::factory()->create(['name' => 'PlayStation']);
        Category::factory()->create(['name' => 'PlayStation Plus', 'parent_id' => $root->id]);

        $this->actingAs($this->admin())
            ->delete("/admin/categories/{$root->id}")
            ->assertSessionHasErrors('category');

        $this->assertDatabaseHas('categories', ['id' => $root->id]);
        $this->assertStringContainsString('فئة فرعية', session('errors')->first('category'));
    }

    #[Test]
    public function an_empty_category_can_be_deleted(): void
    {
        $category = Category::factory()->create();

        $this->actingAs($this->admin())
            ->delete("/admin/categories/{$category->id}")
            ->assertRedirect('/admin/categories');

        $this->assertDatabaseMissing('categories', ['id' => $category->id]);
    }

    #[Test]
    public function the_storefront_menu_is_built_from_the_tree(): void
    {
        $root = Category::factory()->create(['name' => 'منصة الألعاب', 'sort_order' => 1]);
        Category::factory()->create(['name' => 'اشتراك سنوي', 'parent_id' => $root->id, 'sort_order' => 1]);

        $hidden = Category::factory()->create(['name' => 'فئة مخفية', 'visible' => false]);

        Product::factory()->create(['name' => 'كارت تجريبي']);

        $this->get('/')
            ->assertOk()
            ->assertSee('منصة الألعاب')
            ->assertSee('اشتراك سنوي')
            ->assertDontSee($hidden->name);
    }

    #[Test]
    public function a_category_picture_is_stored_on_the_public_disk(): void
    {
        Storage::fake('public');

        $this->actingAs($this->admin())
            ->post('/admin/categories', [
                'name' => 'Apple',
                'image' => UploadedFile::fake()->image('cover.jpg', 800, 800),
            ])
            ->assertRedirect();

        $category = Category::query()->where('name', 'Apple')->firstOrFail();

        $this->assertNotNull($category->image_path);
        $this->assertStringStartsWith('categories/', $category->image_path);
        Storage::disk('public')->assertExists($category->image_path);
    }

    #[Test]
    public function a_file_that_is_not_an_image_is_refused(): void
    {
        Storage::fake('public');

        $this->actingAs($this->admin())
            ->post('/admin/categories', [
                'name' => 'Apple',
                'image' => UploadedFile::fake()->create('price-list.pdf', 200, 'application/pdf'),
            ])
            ->assertSessionHasErrors('image');

        $this->assertDatabaseMissing('categories', ['name' => 'Apple']);
    }

    #[Test]
    public function removing_the_picture_deletes_the_file(): void
    {
        Storage::fake('public');

        $category = Category::factory()->create(['name' => 'Apple', 'image_path' => 'categories/apple.jpg']);
        Storage::disk('public')->put('categories/apple.jpg', 'x');

        $this->actingAs($this->admin())
            ->put("/admin/categories/{$category->id}", [
                'name' => 'Apple',
                'remove_image' => '1',
                'visible' => '1',
            ])
            ->assertRedirect();

        $this->assertNull($category->fresh()->image_path);
        Storage::disk('public')->assertMissing('categories/apple.jpg');
    }

    #[Test]
    public function the_icon_is_stored_by_name(): void
    {
        $this->actingAs($this->admin())
            ->post('/admin/categories', ['name' => 'PlayStation', 'icon' => 'gamepad'])
            ->assertRedirect();

        $this->assertSame('gamepad', Category::query()->where('name', 'PlayStation')->value('icon'));
    }

    #[Test]
    public function a_product_can_be_moved_to_another_category_from_the_panel(): void
    {
        $playstation = Category::factory()->create(['name' => 'PlayStation']);
        $steam = Category::factory()->create(['name' => 'Steam']);

        $product = Product::factory()->create(['category_id' => $playstation->id]);

        $this->actingAs($this->admin())
            ->put("/admin/products/{$product->id}", [
                'name' => $product->name,
                'sku' => $product->sku,
                'platform' => $product->platform,
                'price' => 120,
                'category_id' => $steam->id,
                'is_active' => '1',
            ])
            ->assertRedirect('/admin/products');

        $this->assertSame($steam->id, $product->fresh()->category_id);
    }

    #[Test]
    public function the_last_admin_cannot_be_demoted(): void
    {
        $admin = User::factory()->admin()->create(['email' => 'only@topup.test']);

        $this->actingAs($admin)
            ->patch("/admin/users/{$admin->id}/role", ['role' => 'customer'])
            ->assertSessionHasErrors('role');

        $this->assertSame('admin', $admin->fresh()->role->value);
    }

    #[Test]
    public function an_admin_can_demote_another_admin_while_one_remains(): void
    {
        $first = User::factory()->admin()->create();
        $second = User::factory()->admin()->create();

        $this->actingAs($first)
            ->patch("/admin/users/{$second->id}/role", ['role' => 'customer'])
            ->assertSessionHasNoErrors();

        $this->assertSame('customer', $second->fresh()->role->value);
    }
}
