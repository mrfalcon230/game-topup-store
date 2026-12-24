<?php

namespace App\Providers;

use App\Models\Category;
use App\Models\CurrencyRate;
use App\Models\Product;
use App\Models\ProductCode;
use App\Services\CatalogCache;
use App\Services\CatalogChangeRecorder;
use Illuminate\Support\ServiceProvider;

/**
 * Anything that changes a price, a name or the stock behind a product makes the
 * cached catalog pages stale, so each of those writes retires the cache.
 */
class CatalogServiceProvider extends ServiceProvider
{
    public function boot(CatalogCache $catalog): void
    {
        $forget = fn () => $catalog->flush();

        Product::saved($forget);
        Product::deleted($forget);

        // Every change a reseller can see also lands in the change feed.
        Product::created(function (Product $product): void {
            app(CatalogChangeRecorder::class)->productChanged($product, 'created');
        });

        Product::updated(function (Product $product): void {
            app(CatalogChangeRecorder::class)->productChanged($product, 'updated');
        });

        Product::deleted(function (Product $product): void {
            app(CatalogChangeRecorder::class)->productChanged($product, 'deleted');
        });

        // Stock moves when a code is reserved, sold or released — not when a
        // batch is imported, which would flood the feed.
        ProductCode::updated(function (ProductCode $code): void {
            if (! $code->wasChanged('status')) {
                return;
            }

            $product = $code->product;

            if ($product !== null) {
                app(CatalogChangeRecorder::class)->stockChanged($product);
            }
        });
        Product::restored($forget);
        ProductCode::saved($forget);
        ProductCode::deleted($forget);
        Category::saved($forget);
        Category::deleted($forget);
        CurrencyRate::saved($forget);
    }
}
