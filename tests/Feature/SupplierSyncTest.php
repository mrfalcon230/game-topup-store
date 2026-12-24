<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Supplier;
use App\Models\SupplierMapping;
use App\Models\SupplierProduct;
use App\Models\User;
use App\Suppliers\SupplierSyncService;
use Database\Seeders\CurrencySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SupplierSyncTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        $this->seed(CurrencySeeder::class);
    }

    private function supplier(array $overrides = []): Supplier
    {
        $supplier = Supplier::query()->create(array_merge([
            'name' => 'مورد الأكواد',
            'base_url' => 'https://supplier.example/api/catalog',
            'adapter' => 'generic-json',
            'active' => true,
            'currency' => 'EGP',
            'items_root' => 'data.items',
            'markup_percent' => 10,
        ], $overrides));

        $mappings = [
            ['field' => 'external_id', 'source_path' => 'sku', 'required' => true],
            ['field' => 'name', 'source_path' => 'title', 'required' => true],
            ['field' => 'price', 'source_path' => 'price.amount', 'transform' => 'divide_100', 'required' => true],
            ['field' => 'stock', 'source_path' => 'qty', 'transform' => 'int'],
        ];

        foreach ($mappings as $row) {
            $supplier->mappings()->create($row);
        }

        return $supplier;
    }

    private function feed(array $items): void
    {
        Http::fake([
            'supplier.example/*' => Http::response(['data' => ['items' => $items]], 200),
        ]);
    }

    /**
     * One response per call, in order, so a second sync sees a different feed.
     */
    private function feedSequence(array ...$feeds): void
    {
        $sequence = Http::fakeSequence();

        foreach ($feeds as $items) {
            $sequence->push(['data' => ['items' => $items]], 200);
        }
    }

    #[Test]
    public function a_feed_becomes_products_with_the_markup_applied(): void
    {
        $supplier = $this->supplier();
        $this->feed([
            ['sku' => 'PSN-100', 'title' => 'بطاقة بلايستيشن ١٠٠', 'price' => ['amount' => 10000], 'qty' => 12],
            ['sku' => 'PSN-250', 'title' => 'بطاقة بلايستيشن ٢٥٠', 'price' => ['amount' => 25000], 'qty' => 4],
        ]);

        $report = app(SupplierSyncService::class)->sync($supplier);

        $this->assertSame(2, $report['created']);
        $this->assertSame(0, $report['skipped']);

        $product = Product::query()->where('sku', 'PSN-100')->sole();
        $this->assertSame(11000, $product->price_minor);
        $this->assertSame(12, $product->supplier_stock);
        $this->assertSame('بطاقة بلايستيشن ١٠٠', $product->name);
    }

    #[Test]
    public function an_item_missing_a_required_field_is_skipped_not_fatal(): void
    {
        $supplier = $this->supplier();
        $this->feed([
            ['sku' => 'OK-1', 'title' => 'سليم', 'price' => ['amount' => 5000], 'qty' => 2],
            ['sku' => 'BAD-1', 'title' => 'من غير سعر', 'qty' => 9],
        ]);

        $report = app(SupplierSyncService::class)->sync($supplier);

        $this->assertSame(1, $report['created']);
        $this->assertSame(1, $report['skipped']);
        $this->assertCount(1, $report['errors']);
        $this->assertDatabaseHas('products', ['sku' => 'OK-1']);
        $this->assertDatabaseMissing('products', ['sku' => 'BAD-1']);
        $this->assertSame('partial', $supplier->refresh()->last_status);
    }

    #[Test]
    public function a_second_sync_updates_instead_of_duplicating(): void
    {
        $supplier = $this->supplier();
        $this->feedSequence(
            [['sku' => 'PSN-100', 'title' => 'بطاقة', 'price' => ['amount' => 10000], 'qty' => 5]],
            [['sku' => 'PSN-100', 'title' => 'بطاقة', 'price' => ['amount' => 12000], 'qty' => 3]],
        );

        app(SupplierSyncService::class)->sync($supplier);
        $report = app(SupplierSyncService::class)->sync($supplier);

        $this->assertSame(1, $report['updated']);
        $this->assertSame(1, Product::query()->count());
        $this->assertSame(13200, Product::query()->sole()->price_minor);
        $this->assertSame(3, Product::query()->sole()->supplier_stock);
    }

    #[Test]
    public function a_product_the_supplier_dropped_keeps_existing_with_zero_stock(): void
    {
        $supplier = $this->supplier();
        $this->feedSequence(
            [
                ['sku' => 'KEEP', 'title' => 'باقي', 'price' => ['amount' => 10000], 'qty' => 5],
                ['sku' => 'GONE', 'title' => 'هيتشال', 'price' => ['amount' => 10000], 'qty' => 5],
            ],
            [['sku' => 'KEEP', 'title' => 'باقي', 'price' => ['amount' => 10000], 'qty' => 5]],
        );

        app(SupplierSyncService::class)->sync($supplier);
        $report = app(SupplierSyncService::class)->sync($supplier);

        $this->assertSame(1, $report['missing']);

        $gone = Product::query()->where('sku', 'GONE')->sole();
        $this->assertSame(0, $gone->supplier_stock);
        $this->assertTrue(SupplierProduct::query()->where('external_id', 'GONE')->sole()->missing);
        $this->assertNotNull($gone->fresh());
    }

    #[Test]
    public function a_hand_edited_price_is_never_overwritten(): void
    {
        $supplier = $this->supplier();
        $this->feedSequence(
            [['sku' => 'PSN-100', 'title' => 'بطاقة', 'price' => ['amount' => 10000], 'qty' => 5]],
            [['sku' => 'PSN-100', 'title' => 'بطاقة', 'price' => ['amount' => 20000], 'qty' => 5]],
        );

        app(SupplierSyncService::class)->sync($supplier);

        $product = Product::query()->sole();
        $product->forceFill(['price_minor' => 99999, 'manual_override' => true])->save();

        app(SupplierSyncService::class)->sync($supplier);

        $this->assertSame(99999, Product::query()->sole()->price_minor);
    }

    #[Test]
    public function the_preview_shows_the_result_without_writing(): void
    {
        $supplier = $this->supplier();
        $this->feed([['sku' => 'PSN-100', 'title' => 'بطاقة', 'price' => ['amount' => 10000], 'qty' => 7]]);

        Sanctum::actingAs(User::factory()->admin()->create());

        $response = $this->postJson('/api/v1/admin/suppliers/'.$supplier->id.'/preview')->assertOk();

        $this->assertSame('PSN-100', $response->json('data.0.external_id'));
        $this->assertSame(11000, $response->json('data.0.price_minor'));
        $this->assertSame(7, $response->json('data.0.stock'));
        $this->assertSame(0, Product::query()->count());
        $this->assertSame(0, SupplierProduct::query()->count());
    }

    #[Test]
    public function a_supplier_that_errors_raises_an_alert_and_keeps_the_catalog(): void
    {
        $supplier = $this->supplier();
        Product::factory()->create(['sku' => 'UNTOUCHED']);

        Http::fake(['supplier.example/*' => Http::response('boom', 500)]);

        $report = app(SupplierSyncService::class)->sync($supplier);

        $this->assertSame('failed', $report['status']);
        $this->assertDatabaseHas('admin_alerts', ['type' => 'fulfillment_failed']);
        $this->assertDatabaseHas('products', ['sku' => 'UNTOUCHED']);
    }

    #[Test]
    public function a_second_sync_cannot_start_while_one_is_running(): void
    {
        $supplier = $this->supplier();
        $this->feed([]);

        $lock = Cache::lock('supplier-sync:'.$supplier->id, 600);
        $this->assertTrue($lock->get());

        $report = app(SupplierSyncService::class)->sync($supplier);

        $this->assertSame('locked', $report['status']);

        $lock->release();
    }

    #[Test]
    public function the_command_syncs_every_due_supplier(): void
    {
        $supplier = $this->supplier();
        $this->feed([['sku' => 'PSN-100', 'title' => 'بطاقة', 'price' => ['amount' => 10000], 'qty' => 1]]);

        $this->artisan('suppliers:sync')->assertSuccessful();

        $this->assertSame(1, Product::query()->count());
        $this->assertNotNull($supplier->refresh()->last_sync_at);
    }

    #[Test]
    public function mappings_can_be_saved_from_the_admin_api(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());

        $supplierId = $this->postJson('/api/v1/admin/suppliers', [
            'name' => 'مورد',
            'base_url' => 'https://supplier.example/api/catalog',
            'items_root' => 'data.items',
            'markup_percent' => 5,
        ])->assertCreated()->json('data.id');

        $this->putJson('/api/v1/admin/suppliers/'.$supplierId.'/mappings', [
            'mappings' => [
                ['field' => 'external_id', 'source_path' => 'sku', 'required' => true],
                ['field' => 'price', 'source_path' => 'price.amount', 'transform' => 'divide_100', 'required' => true],
            ],
        ])->assertOk();

        $this->assertSame(2, SupplierMapping::query()->where('supplier_id', $supplierId)->count());
    }

    #[Test]
    public function a_customer_cannot_touch_suppliers(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/admin/suppliers')->assertForbidden();
    }
}
