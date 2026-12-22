<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\ProductImage;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ProductImage>
 */
class ProductImageFactory extends Factory
{
    protected $model = ProductImage::class;

    public function definition(): array
    {
        $id = (string) Str::uuid();
        $base = "catalogue/products/test/{$id}";

        return [
            'product_id' => Product::factory()->withoutDefaultVariant(),
            'path' => $base,
            'original_path' => "{$base}-original.jpg",
            'alt_text' => fake()->sentence(5),
            'width' => 1200,
            'height' => 1200,
            'position' => 0,
            'is_primary' => false,
            'source_url' => null,
        ];
    }

    public function primary(): static
    {
        return $this->state(fn () => [
            'is_primary' => true,
        ]);
    }
}
