<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\PaymentGatewaySetting;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ActivityLogTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function changing_a_product_records_who_changed_what(): void
    {
        $admin = User::factory()->admin()->create();
        $product = Product::factory()->create(['price_minor' => 10000]);

        $this->actingAs($admin);

        $product->update(['price_minor' => 12000]);

        $log = ActivityLog::query()->where('action', 'updated')->latest('id')->firstOrFail();

        $this->assertSame($admin->id, $log->user_id);
        $this->assertSame(Product::class, $log->subject_type);
        $this->assertSame($product->id, $log->subject_id);
        $this->assertSame(10000, $log->changes['before']['price_minor']);
        $this->assertSame(12000, $log->changes['after']['price_minor']);
    }

    #[Test]
    public function creating_and_deleting_are_recorded(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        $product = Product::factory()->create(['name' => 'بطاقة جديدة']);
        $product->delete();

        $this->assertDatabaseHas('activity_logs', [
            'action' => 'created',
            'subject_type' => Product::class,
            'subject_id' => $product->id,
        ]);
        $this->assertDatabaseHas('activity_logs', [
            'action' => 'deleted',
            'subject_type' => Product::class,
            'subject_id' => $product->id,
        ]);
    }

    #[Test]
    public function secrets_never_reach_the_log(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        $setting = PaymentGatewaySetting::query()->create([
            'key' => 'stripe',
            'enabled' => true,
            'credentials' => ['secret_key' => 'sk_live_original'],
            'status' => 'ok',
        ]);

        $setting->update(['credentials' => ['secret_key' => 'sk_live_changed']]);

        $log = ActivityLog::query()->where('subject_type', PaymentGatewaySetting::class)->latest('id')->firstOrFail();
        $encoded = json_encode($log->changes, JSON_UNESCAPED_UNICODE);

        $this->assertStringNotContainsString('sk_live_changed', (string) $encoded);
        $this->assertStringContainsString('***', (string) $encoded);
    }

    #[Test]
    public function an_unchanged_save_writes_nothing(): void
    {
        $admin = User::factory()->admin()->create();
        $product = Product::factory()->create(['name' => 'ثابت']);
        $before = ActivityLog::query()->count();

        $this->actingAs($admin);
        $product->update(['name' => 'ثابت']);

        $this->assertSame($before, ActivityLog::query()->count());
    }

    #[Test]
    public function an_admin_can_read_the_audit_trail(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        Product::factory()->create(['name' => 'بطاقة']);

        Sanctum::actingAs($admin);

        $this->getJson('/api/v1/admin/activity')
            ->assertOk()
            ->assertJsonPath('data.0.subject_type', 'Product');
    }

    #[Test]
    public function a_customer_cannot_read_the_audit_trail(): void
    {
        $customer = User::factory()->create();
        Sanctum::actingAs($customer);

        $this->getJson('/api/v1/admin/activity')->assertForbidden();
    }
}
