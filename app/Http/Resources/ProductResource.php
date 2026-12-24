<?php

namespace App\Http\Resources;

use App\Models\Product;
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
            'price' => number_format($this->price_minor / 100, 2, '.', ''),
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
