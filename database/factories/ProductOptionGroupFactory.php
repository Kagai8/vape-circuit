<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\ProductOptionGroup;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductOptionGroup>
 */
class ProductOptionGroupFactory extends Factory
{
    protected $model = ProductOptionGroup::class;

    public function definition(): array
    {
        return [
            'product_id' => Product::factory()->withoutDefaultVariant(),
            'name' => fake()->randomElement(['Strength', 'Flavour', 'Colour', 'Size']).' '.fake()->unique()->numberBetween(1, 99999),
            'position' => 0,
        ];
    }
}
