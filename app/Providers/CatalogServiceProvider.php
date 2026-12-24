<?php

namespace App\Providers;

use App\Models\Category;
use App\Models\CurrencyRate;
use App\Models\Product;
use App\Models\ProductCode;
use App\Services\CatalogCache;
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
        Product::restored($forget);
        ProductCode::saved($forget);
        ProductCode::deleted($forget);
        Category::saved($forget);
        Category::deleted($forget);
        CurrencyRate::saved($forget);
    }
}
