<?php

namespace Database\Factories;

use App\Models\ProductOptionGroup;
use App\Models\ProductOptionValue;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductOptionValue>
 */
class ProductOptionValueFactory extends Factory
{
    protected $model = ProductOptionValue::class;

    public function definition(): array
    {
        return [
            'product_option_group_id' => ProductOptionGroup::factory(),
            'value' => fake()->unique()->word().' '.fake()->unique()->numberBetween(1, 99999),
            'position' => 0,
        ];
    }
}
