<?php

namespace App\Suppliers;

use App\Enums\Currency;
use App\Models\AdminAlert;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\SupplierMapping;
use App\Models\SupplierProduct;
use App\Services\AlertService;
use App\Services\CatalogChangeRecorder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * Pulls a supplier feed into the catalog.
 *
 * Rules the seller relies on:
 *  - a required field that is missing or the wrong shape skips that item and
 *    lands in the error report; the rest of the feed still syncs;
 *  - a product the supplier stopped listing gets stock 0 and a "missing" flag,
 *    never a delete;
 *  - a product the seller edited by hand keeps its price;
 *  - two syncs of the same supplier never run at once.
 */
class SupplierSyncService
{
    public function __construct(
        private readonly SupplierAdapterManager $adapters,
        private readonly CatalogChangeRecorder $changes,
        private readonly AlertService $alerts,
    ) {}

    /**
     * Fetch a few items and show what they would become — without writing.
     *
     * @return array{items: array<int, array<string, mixed>>, errors: array<int, string>}
     */
    public function preview(Supplier $supplier, int $limit = 5): array
    {
        $items = $this->adapters->driver($supplier->adapter)->fetch($supplier, $limit);
        $mappings = $this->mappings($supplier);

        $mapped = [];
        $errors = [];

        foreach ($items as $index => $item) {
            try {
                $mapped[] = $this->mapItem($supplier, $item, $mappings);
            } catch (Throwable $e) {
                $errors[] = 'العنصر '.($index + 1).': '.$e->getMessage();
            }
        }

        return ['items' => $mapped, 'errors' => $errors];
    }

    /**
     * @return array<string, mixed> a report the seller can read
     */
    public function sync(Supplier $supplier): array
    {
        $lock = Cache::lock('supplier-sync:'.$supplier->id, 600);

        if (! $lock->get()) {
            return ['status' => 'locked', 'message' => 'فيه مزامنة شغالة للمورد ده دلوقتي.'];
        }

        try {
            return $this->runSync($supplier);
        } finally {
            $lock->release();
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function runSync(Supplier $supplier): array
    {
        try {
            $mappings = $this->mappings($supplier);
            $items = $this->adapters->driver($supplier->adapter)->fetch($supplier);
        } catch (Throwable $e) {
            $supplier->forceFill([
                'last_status' => 'failed',
                'last_error' => mb_substr($e->getMessage(), 0, 250),
                'last_sync_at' => now(),
            ])->save();

            $this->alerts->raise(
                AdminAlert::TYPE_FULFILLMENT_FAILED,
                'فشلت مزامنة المورد: '.$supplier->name,
                $e->getMessage(),
                ['supplier_id' => $supplier->id],
            );

            return ['status' => 'failed', 'message' => $e->getMessage()];
        }

        $report = [
            'status' => 'ok',
            'seen' => count($items),
            'created' => 0,
            'updated' => 0,
            'skipped' => 0,
            'missing' => 0,
            'errors' => [],
        ];

        $seenIds = [];

        foreach ($items as $item) {
            try {
                $mapped = $this->mapItem($supplier, $item, $mappings);
            } catch (Throwable $e) {
                $report['skipped']++;
                $report['errors'][] = $e->getMessage();

                continue;
            }

            $seenIds[] = (string) $mapped['external_id'];
            $report[$this->upsert($supplier, $mapped)]++;
        }

        // Anything the feed no longer lists: zero stock, keep the product.
        $missing = SupplierProduct::query()
            ->where('supplier_id', $supplier->id)
            ->whereNotIn('external_id', $seenIds)
            ->where('missing', false)
            ->get();

        foreach ($missing as $row) {
            $row->forceFill(['missing' => true, 'last_synced_at' => now()])->save();
            $report['missing']++;

            $product = $row->product;

            if ($product !== null && $product->supplier_stock !== 0) {
                $product->forceFill(['supplier_stock' => 0])->save();
                $this->changes->record('stock', $product, 'updated', [
                    'sku' => $product->sku,
                    'available' => 0,
                    'in_stock' => false,
                    'supplier_missing' => true,
                ], $product->name);
            }
        }

        $supplier->forceFill([
            'last_sync_at' => now(),
            'last_status' => $report['errors'] === [] ? 'ok' : 'partial',
            'last_error' => $report['errors'] === [] ? null : mb_substr(implode(' | ', $report['errors']), 0, 250),
        ])->save();

        return $report;
    }

    /**
     * @param  array<int, SupplierMapping>  $mappings
     * @return array<string, mixed>
     */
    private function mapItem(Supplier $supplier, array $item, array $mappings): array
    {
        $mapped = [];

        foreach ($mappings as $mapping) {
            $value = $this->transform(Arr::get($item, $mapping->source_path), $mapping->transform);

            if ($mapping->required && ($value === null || $value === '')) {
                throw new RuntimeException("الحقل {$mapping->field} مطلوب ومش موجود ({$mapping->source_path}).");
            }

            $mapped[$mapping->field] = $value;
        }

        if (! isset($mapped['external_id']) || $mapped['external_id'] === '') {
            throw new RuntimeException('مفيش external_id للعنصر.');
        }

        if (isset($mapped['price'])) {
            $markup = (float) $supplier->markup_percent;
            $mapped['price_minor'] = (int) round((float) $mapped['price'] * (1 + $markup / 100) * 100);
        }

        return $mapped;
    }

    private function transform(mixed $value, string $transform): mixed
    {
        return match ($transform) {
            'divide_100' => $value === null ? null : ((float) $value) / 100,
            'multiply_100' => $value === null ? null : ((float) $value) * 100,
            'int' => $value === null ? null : (int) $value,
            'string' => $value === null ? null : (string) $value,
            default => $value,
        };
    }

    /**
     * @param  array<string, mixed>  $mapped
     * @return string created|updated
     */
    private function upsert(Supplier $supplier, array $mapped): string
    {
        return DB::transaction(function () use ($supplier, $mapped): string {
            $link = SupplierProduct::query()->firstOrNew([
                'supplier_id' => $supplier->id,
                'external_id' => (string) $mapped['external_id'],
            ]);

            $product = $link->product_id !== null
                ? Product::query()->find($link->product_id)
                : Product::query()->where('sku', (string) $mapped['external_id'])->first();

            $created = false;

            if ($product === null) {
                $product = Product::query()->create([
                    'sku' => (string) $mapped['external_id'],
                    'name' => (string) ($mapped['name'] ?? $mapped['external_id']),
                    'platform' => (string) ($mapped['platform'] ?? $supplier->name),
                    'description' => $mapped['description'] ?? null,
                    'price_minor' => (int) ($mapped['price_minor'] ?? 0),
                    'currency' => Currency::tryFrom((string) $supplier->currency) ?? Currency::EGP,
                    'is_active' => true,
                ]);
                $created = true;
            }

            $updates = ['supplier_stock' => (int) ($mapped['stock'] ?? 0)];

            // The seller's own price wins over anything the feed says.
            if (! $product->manual_override && isset($mapped['price_minor']) && $mapped['price_minor'] > 0) {
                $updates['price_minor'] = (int) $mapped['price_minor'];
            }

            if (! empty($mapped['name'])) {
                $updates['name'] = (string) $mapped['name'];
            }

            $product->fill($updates)->save();

            $link->fill([
                'product_id' => $product->id,
                'last_payload' => $mapped,
                'missing' => false,
                'last_synced_at' => now(),
            ])->save();

            $this->changes->record('stock', $product, 'updated', [
                'sku' => $product->sku,
                'available' => (int) ($mapped['stock'] ?? 0),
                'in_stock' => (int) ($mapped['stock'] ?? 0) > 0,
                'supplier' => $supplier->name,
            ], $product->name);

            return $created ? 'created' : 'updated';
        });
    }

    /**
     * @return array<int, SupplierMapping>
     */
    private function mappings(Supplier $supplier): array
    {
        $mappings = $supplier->mappings()->get()->all();

        if ($mappings === []) {
            throw new RuntimeException('المورد ملهوش mapping. حدد الحقول الأول.');
        }

        return $mappings;
    }
}
