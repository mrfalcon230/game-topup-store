<?php

namespace App\Http\Resources\Catalog;

use App\Enums\Currency;
use App\Models\Product;
use App\Services\CurrencyService;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Product */
class CatalogProductResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $currencies = app(CurrencyService::class);
        $base = $this->currency ?? $currencies->base();

        // Every enabled currency is priced here, so a reseller never has to do
        // the conversion (or get the decimal count wrong).
        $prices = [];

        foreach ($currencies->enabledRates() as $row) {
            $target = $row->code;
            $amount = $currencies->convert(Money::of($this->price_minor, $base), $target);
            $places = $target->exponent();

            // The "was" price travels in the same currency, and the discount is
            // derived from the two numbers rather than stored anywhere.
            $compareAt = $this->compare_at_price_minor !== null
                ? $currencies->convert(Money::of($this->compare_at_price_minor, $base), $target)
                : null;

            $prices[] = [
                'currency' => $target->value,
                'amount_minor' => $amount->minor,
                'decimals' => $places,
                'formatted' => number_format($amount->minor / (10 ** $places), $places, '.', '').' '.$target->symbol(),
                'compare_at_price_minor' => $compareAt?->minor,
                'compare_at_price_formatted' => $compareAt !== null
                    ? number_format($compareAt->minor / (10 ** $places), $places, '.', '').' '.$target->symbol()
                    : null,
                'discount_percent' => ($compareAt !== null && $compareAt->minor > $amount->minor)
                    ? (int) round(($compareAt->minor - $amount->minor) / $compareAt->minor * 100)
                    : null,
            ];
        }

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
            'prices' => $prices,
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
