<?php

namespace App\Services;

use App\Enums\ProductCodeStatus;
use App\Models\ProductCode;
use Illuminate\Support\Facades\Cache;

/**
 * What the storefront is allowed to say about delivery, and nothing about who
 * bought.
 *
 * One delivery here is one code handed to an order. The code's sold_at is
 * written in the same transaction that stamps the order's fulfilled_at, so it
 * is the delivery moment itself. No buyer, order or reference leaves this
 * service, and no average delivery time is published: the two timestamps are
 * written together, so the difference would only mislead.
 *
 * Both the public API endpoint and the home page read it, so the number a
 * visitor sees on the page is the number the API publishes.
 */
class DeliveryStats
{
    private const CACHE_KEY = 'stats:deliveries';

    private const CACHE_SECONDS = 30;

    /**
     * @return array{recent: array<int, array{product: ?string, category: ?string, fulfilled_at: ?string}>, available_now: int, total_delivered: int}
     */
    public function snapshot(): array
    {
        return Cache::remember(self::CACHE_KEY, self::CACHE_SECONDS, function (): array {
            $recent = ProductCode::query()
                ->where('status', ProductCodeStatus::Sold)
                ->whereNotNull('sold_at')
                ->with([
                    // A product that has since been taken down still has a
                    // delivery history, so its name stays readable here.
                    'product' => fn ($query) => $query->withTrashed()->select('id', 'name', 'category_id'),
                    'product.category' => fn ($query) => $query->select('id', 'name'),
                ])
                ->orderByDesc('sold_at')
                ->limit(10)
                ->get()
                ->map(fn (ProductCode $code): array => [
                    'product' => $code->product?->name,
                    'category' => $code->product?->category?->name,
                    'fulfilled_at' => $code->sold_at?->toIso8601String(),
                ])
                ->all();

            return [
                'recent' => $recent,
                'available_now' => ProductCode::query()->where('status', ProductCodeStatus::Available)->count(),
                'total_delivered' => ProductCode::query()->where('status', ProductCodeStatus::Sold)->count(),
            ];
        });
    }
}
