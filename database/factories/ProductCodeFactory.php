<?php

namespace Database\Factories;

use App\Enums\ProductCodeStatus;
use App\Models\Product;
use App\Models\ProductCode;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ProductCode>
 */
class ProductCodeFactory extends Factory
{
    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'code' => strtoupper(Str::random(4).'-'.Str::random(4).'-'.Str::random(4)),
            'status' => ProductCodeStatus::Available,
            'sold_at' => null,
        ];
    }

    public function sold(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => ProductCodeStatus::Sold,
            'sold_at' => now(),
        ]);
    }
}
