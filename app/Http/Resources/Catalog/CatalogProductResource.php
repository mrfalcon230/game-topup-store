<?php

namespace App\Http\Resources\Catalog;

use App\Models\Product;
use App\Services\CurrencyService;
use App\Support\PriceList;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Product */
class CatalogProductResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $base = $this->currency ?? app(CurrencyService::class)->base();

        return [
            'id' => $this->id,
            'sku' => $this->sku,
            'name' => $this->name,
            'platform' => $this->platform,
            'region' => $this->region,
            'description' => $this->description,
            'currency' => $base->value,
            'price_minor' => $this->price_minor,
            'compare_at_price_minor' => $this->compare_at_price_minor,
            'discount_percent' => $this->discountPercent(),
            'prices' => PriceList::for($this->resource, $base),
            'image_url' => $this->image_url,
            // Absolute, cookie-free URLs for every size, with the numbers a
            // srcset needs.
            'images' => $this->imageSizes(),
            'stock' => $this->whenCounted('codes'),
            'category' => $this->whenLoaded('category', fn () => [
                'id' => $this->category?->id,
                'slug' => $this->category?->slug,
                'name' => $this->category?->name,
            ]),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
