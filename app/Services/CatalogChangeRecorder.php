<?php

namespace App\Services;

use App\Enums\ProductCodeStatus;
use App\Jobs\DeliverResellerWebhook;
use App\Models\CatalogChange;
use App\Models\Product;
use App\Models\ResellerWebhook;
use Illuminate\Database\Eloquent\Model;

/**
 * Writes the change feed every reseller reads, then queues a webhook for every
 * subscription that asked for that kind of event.
 */
class CatalogChangeRecorder
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function record(string $type, Model $subject, string $action, array $payload = [], ?string $label = null): CatalogChange
    {
        $change = CatalogChange::query()->create([
            'type' => $type,
            'action' => $action,
            'subject_id' => $subject->getKey(),
            'subject_label' => $label,
            'payload' => $payload,
            'created_at' => now(),
        ]);

        $this->dispatchWebhooks($type, $action, $change);

        return $change;
    }

    public function productChanged(Product $product, string $action = 'updated'): void
    {
        $this->record('product', $product, $action, [
            'sku' => $product->sku,
            'name' => $product->name,
            'is_active' => (bool) $product->is_active,
        ], $product->name);

        if ($action === 'updated' && $product->wasChanged(['price_minor', 'compare_at_price_minor'])) {
            $this->record('price', $product, 'updated', [
                'sku' => $product->sku,
                'price_minor' => (int) $product->price_minor,
                'compare_at_price_minor' => $product->compare_at_price_minor,
                'discount_percent' => $product->discountPercent(),
                'currency' => $product->currency?->value,
            ], $product->name);
        }

        if ($product->wasChanged(['name', 'description', 'image_path']) || $action !== 'updated') {
            $this->record('image', $product, 'updated', [
                'sku' => $product->sku,
                'image_url' => $product->image_url,
            ], $product->name);
        }
    }

    public function stockChanged(Product $product): void
    {
        $available = $product->codes()->where('status', ProductCodeStatus::Available)->count();

        $this->record('stock', $product, 'updated', [
            'sku' => $product->sku,
            'available' => $available,
            'in_stock' => $available > 0,
        ], $product->name);
    }

    private function dispatchWebhooks(string $type, string $action, CatalogChange $change): void
    {
        $event = $type.'.'.$action;

        if (! in_array($event, ResellerWebhook::EVENTS, true)) {
            return;
        }

        $payload = [
            'event' => $event,
            'change_id' => $change->id,
            'subject_id' => $change->subject_id,
            'subject_label' => $change->subject_label,
            'data' => $change->payload,
            'occurred_at' => $change->created_at?->toIso8601String(),
        ];

        ResellerWebhook::query()
            ->where('active', true)
            ->get()
            ->filter(fn (ResellerWebhook $hook): bool => $hook->listensTo($event))
            ->each(function (ResellerWebhook $hook) use ($event, $payload): void {
                $delivery = $hook->deliveries()->create([
                    'event' => $event,
                    'payload' => $payload,
                ]);

                DeliverResellerWebhook::dispatch($delivery);
            });
    }
}
