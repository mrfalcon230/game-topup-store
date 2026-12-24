<?php

namespace Database\Factories;

use App\Enums\Currency;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    public function definition(): array
    {
        return [
            'sku' => 'SKU-'.Str::upper(Str::random(8)),
            'name' => fake()->randomElement(['PlayStation Store', 'Xbox Live', 'Steam Wallet', 'Google Play']).' '.fake()->numberBetween(10, 100).' USD',
            'platform' => fake()->randomElement(['PlayStation', 'Xbox', 'Steam', 'Google Play']),
            'region' => fake()->randomElement(['EG', 'US', 'SA']),
            'description' => fake()->sentence(),
            'price_minor' => fake()->numberBetween(50, 5000) * 100,
            'currency' => Currency::EGP,
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => ['is_active' => false]);
    }

    public function pricedAt(int $minor, Currency $currency = Currency::EGP): static
    {
        return $this->state(fn (array $attributes) => [
            'price_minor' => $minor,
            'currency' => $currency,
        ]);
    }
}
