<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AdminAuditLogTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin', 'name' => 'أمين المتجر']);
    }

    #[Test]
    public function a_price_change_is_logged_with_the_old_and_the_new_value(): void
    {
        $product = Product::factory()->create(['price_minor' => 10000, 'currency' => 'EGP']);
        $admin = $this->admin();

        $this->actingAs($admin)->put('/admin/products/'.$product->id, [
            'name' => $product->name,
            'sku' => $product->sku,
            'platform' => $product->platform,
            'price' => '150',
            'is_active' => '1',
        ])->assertRedirect();

        $log = ActivityLog::query()
            ->where('subject_type', Product::class)
            ->where('subject_id', $product->id)
            ->where('action', ActivityLog::ACTION_UPDATED)
            ->latest('id')
            ->sole();

        $this->assertSame($admin->id, $log->user_id);
        $this->assertSame(10000, $log->changes['before']['price_minor']);
        $this->assertSame(15000, $log->changes['after']['price_minor']);
    }

    #[Test]
    public function a_category_edit_is_logged_too(): void
    {
        $category = Category::query()->create(['name' => 'بطاقات', 'slug' => 'cards']);

        $this->actingAs($this->admin())->put('/admin/categories/'.$category->id, [
            'name' => 'بطاقات واشتراكات',
        ])->assertRedirect();

        $this->assertDatabaseHas('activity_logs', [
            'subject_type' => Category::class,
            'subject_id' => $category->id,
            'action' => ActivityLog::ACTION_UPDATED,
        ]);
    }

    #[Test]
    public function the_log_can_be_filtered_by_person_and_by_type(): void
    {
        $admin = $this->admin();
        $other = User::factory()->create(['role' => 'admin']);

        $first = Product::factory()->create(['price_minor' => 10000, 'currency' => 'EGP']);
        $second = Product::factory()->create(['price_minor' => 20000, 'currency' => 'EGP']);

        $this->actingAs($admin)->put('/admin/products/'.$first->id, [
            'name' => $first->name, 'sku' => $first->sku, 'platform' => $first->platform, 'price' => '110', 'is_active' => '1',
        ]);

        $this->actingAs($other)->put('/admin/products/'.$second->id, [
            'name' => $second->name, 'sku' => $second->sku, 'platform' => $second->platform, 'price' => '220', 'is_active' => '1',
        ]);

        $this->actingAs($admin)
            ->get('/admin/activity?user_id='.$admin->id)
            ->assertOk()
            ->assertSee($first->name)
            ->assertDontSee($second->name);

        $this->actingAs($admin)
            ->get('/admin/activity?subject_type='.urlencode(Product::class))
            ->assertOk()
            ->assertSee($first->name)
            ->assertSee($second->name);
    }

    #[Test]
    public function the_log_page_shows_the_before_and_after_values(): void
    {
        $product = Product::factory()->create(['price_minor' => 10000, 'currency' => 'EGP']);

        $this->actingAs($this->admin())->put('/admin/products/'.$product->id, [
            'name' => $product->name, 'sku' => $product->sku, 'platform' => $product->platform, 'price' => '175', 'is_active' => '1',
        ]);

        $this->actingAs($this->admin())
            ->get('/admin/activity')
            ->assertOk()
            ->assertSee('السعر')
            ->assertDontSee('price_minor')
            // Money is stored in minor units and shown in pounds: 100.00 -> 175.00.
            ->assertSee('100.00')
            ->assertSee('175.00');
    }

    #[Test]
    public function a_customer_cannot_read_the_audit_log(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/admin/activity')
            ->assertForbidden();
    }
}
