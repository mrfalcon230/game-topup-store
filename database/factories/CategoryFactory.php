<?php

namespace Database\Factories;

use App\Models\Category;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Category>
 */
class CategoryFactory extends Factory
{
    public function definition(): array
    {
        $name = 'قسم '.Str::upper(Str::random(5));

        return [
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(4)),
            'position' => fake()->numberBetween(0, 9),
            'parent_id' => null,
            'sort_order' => fake()->numberBetween(0, 9),
            'visible' => true,
        ];
    }

    public function hidden(): static
    {
        return $this->state(fn (): array => ['visible' => false]);
    }
}
