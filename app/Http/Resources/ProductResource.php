<?php

namespace App\Http\Resources;

use App\Models\Product;
use App\Support\PriceList;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Product */
class ProductResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'sku' => $this->sku,
            'name' => $this->name,
            'platform' => $this->platform,
            'region' => $this->region,
            'description' => $this->description,
            'price_minor' => $this->price_minor,
            'price' => PriceList::amount($this->price_minor, $this->currency),
            'price_formatted' => PriceList::format($this->price_minor, $this->currency),
            'compare_at_price_minor' => $this->compare_at_price_minor,
            'compare_at_price' => $this->compare_at_price_minor !== null
                ? PriceList::amount($this->compare_at_price_minor, $this->currency)
                : null,
            'compare_at_price_formatted' => $this->compare_at_price_minor !== null
                ? PriceList::format($this->compare_at_price_minor, $this->currency)
                : null,
            'discount_percent' => $this->discountPercent(),
            'prices' => PriceList::for($this->resource),
            'currency' => $this->currency->value,
            'image_url' => $this->image_url,
            'images' => $this->imageSizes(),
            'is_active' => $this->is_active,
            'available_codes' => $this->whenCounted('available_codes'),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
