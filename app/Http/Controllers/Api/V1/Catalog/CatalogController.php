<?php

namespace App\Http\Controllers\Api\V1\Catalog;

use App\Enums\ProductCodeStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\Catalog\CatalogProductResource;
use App\Http\Resources\Catalog\CategoryResource;
use App\Models\CatalogChange;
use App\Models\Category;
use App\Models\Product;
use App\Services\CurrencyService;
use App\Support\Money;
use App\Support\PageSize;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * The public catalog for resellers: categories, products, stock and prices.
 * Everything is read-only and priced in every enabled currency.
 */
class CatalogController extends Controller
{
    public function categories(): JsonResponse
    {
        $categories = Category::query()
            ->withCount(['products' => fn ($query) => $query->where('is_active', true)])
            ->orderBy('position')
            ->get();

        return CategoryResource::collection($categories)->response();
    }

    public function products(Request $request): JsonResponse
    {
        $products = Product::query()
            ->active()
            ->with('category')
            ->withCount(['codes as codes_count' => fn ($query) => $query->where('status', ProductCodeStatus::Available)])
            ->when($request->query('platform'), fn ($query, $platform) => $query->where('platform', $platform))
            ->when($request->query('category'), fn ($query, $slug) => $query->whereHas('category', fn ($q) => $q->where('slug', $slug)))
            ->when($request->query('updated_since'), fn ($query, $since) => $query->where(
                'updated_at',
                '>=',
                Carbon::parse((string) $since),
            ))
            ->orderBy('id')
            ->cursorPaginate(PageSize::for($request, 50, 100));

        return CatalogProductResource::collection($products)->response();
    }

    public function product(int $product): JsonResponse
    {
        $model = Product::query()
            ->active()
            ->with('category')
            ->withCount(['codes as codes_count' => fn ($query) => $query->where('status', ProductCodeStatus::Available)])
            ->findOrFail($product);

        return (new CatalogProductResource($model))->response();
    }

    public function stock(): JsonResponse
    {
        $rows = Product::query()
            ->active()
            ->withCount(['codes as available' => fn ($query) => $query->where('status', ProductCodeStatus::Available)])
            ->orderBy('id')
            ->get()
            ->map(function (Product $product): array {
                // Stock comes from our own codes plus whatever the supplier feed
                // says it can fulfil.
                $available = (int) $product->available + (int) ($product->supplier_stock ?? 0);

                return [
                    'sku' => $product->sku,
                    'product_id' => $product->id,
                    'available' => $available,
                    'in_stock' => $available > 0,
                    'supplier_stock' => $product->supplier_stock,
                    'updated_at' => $product->updated_at?->toIso8601String(),
                ];
            });

        return response()->json(['data' => $rows]);
    }

    /**
     * The delta feed: everything that changed since a moment, oldest first, so a
     * reseller can sync without pulling the whole catalog every time.
     */
    public function changes(Request $request): JsonResponse
    {
        // Accept an ISO timestamp and compare as a date, not as text: SQLite
        // stores "Y-m-d H:i:s" and a raw ISO string would compare wrong.
        $since = $request->query('since')
            ? Carbon::parse((string) $request->query('since'))
            : null;

        $changes = CatalogChange::query()
            ->when($since, fn ($query, $value) => $query->where('created_at', '>=', $value))
            ->when($request->query('types'), function ($query, $types) {
                $list = is_array($types) ? $types : explode(',', (string) $types);
                $query->whereIn('type', array_map('trim', $list));
            })
            ->orderBy('id')
            ->limit(min((int) $request->query('limit', 200), 500))
            ->get();

        return response()->json([
            'data' => $changes->map(fn ($change) => [
                'id' => $change->id,
                'type' => $change->type,
                'action' => $change->action,
                'subject_id' => $change->subject_id,
                'subject_label' => $change->subject_label,
                'payload' => $change->payload,
                'changed_at' => $change->created_at?->toIso8601String(),
            ]),
            'meta' => [
                'count' => $changes->count(),
                'next_since' => $changes->last()?->created_at?->toIso8601String(),
            ],
        ]);
    }

    public function prices(CurrencyService $currencies): JsonResponse
    {
        $base = $currencies->base();
        $enabled = $currencies->enabledRates();

        $products = Product::query()
            ->active()
            ->orderBy('id')
            ->get()
            ->map(function (Product $product) use ($currencies, $enabled) {
                $prices = [];

                foreach ($enabled as $row) {
                    $amount = $currencies->convert(Money::of($product->price_minor, $product->currency), $row->code);
                    $places = $row->code->exponent();

                    $compareAt = $product->compare_at_price_minor !== null
                        ? $currencies->convert(Money::of($product->compare_at_price_minor, $product->currency), $row->code)
                        : null;

                    $prices[$row->code->value] = [
                        'amount_minor' => $amount->minor,
                        'decimals' => $places,
                        'formatted' => number_format($amount->minor / (10 ** $places), $places, '.', ''),
                        'compare_at_price_minor' => $compareAt?->minor,
                        'discount_percent' => ($compareAt !== null && $compareAt->minor > $amount->minor)
                            ? (int) round(($compareAt->minor - $amount->minor) / $compareAt->minor * 100)
                            : null,
                    ];
                }

                return [
                    'product_id' => $product->id,
                    'sku' => $product->sku,
                    'base_currency' => $product->currency->value,
                    'base_price_minor' => $product->price_minor,
                    'compare_at_price_minor' => $product->compare_at_price_minor,
                    'discount_percent' => $product->discountPercent(),
                    'prices' => $prices,
                ];
            });

        return response()->json([
            'data' => $products,
            'meta' => [
                'base_currency' => $base->value,
                'rates' => collect($enabled)->mapWithKeys(fn ($row) => [
                    $row->code->value => [
                        'rate' => (float) $row->rate,
                        'decimals' => $row->code->exponent(),
                        'symbol' => $row->code->symbol(),
                        'updated_at' => $row->rates_updated_at?->toIso8601String(),
                    ],
                ]),
            ],
        ]);
    }
}
