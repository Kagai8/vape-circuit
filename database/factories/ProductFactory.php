<?php

namespace Database\Factories;

use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    protected $model = Product::class;

    public function definition(): array
    {
        $name = Str::title(fake()->unique()->words(3, true));

        return [
            'category_id' => CategoryFactory::new(),
            'name' => $name,
            'slug' => Str::slug($name).'-'.fake()->unique()->numberBetween(1000, 99999),
            'short_description' => fake()->sentence(10),
            'description' => fake()->paragraphs(2, true),
            'status' => Product::STATUS_PUBLISHED,
            'is_featured' => false,
            'meta_title' => null,
            'meta_description' => null,
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (Product $product): void {
            $product->variants()->create([
                'name' => 'Default',
                'sku' => 'VC-'.strtoupper(Str::random(8)),
                'price' => 2500,
                'compare_at_price' => null,
                'stock' => 10,
                'is_active' => true,
                'option_signature' => '',
                'position' => 0,
            ]);
        });
    }

    public function withoutDefaultVariant(): static
    {
        return $this->afterCreating(function (Product $product): void {
            $product->variants()->delete();
        });
    }

    public function draft(): static
    {
        return $this->state(fn () => [
            'status' => Product::STATUS_DRAFT,
        ]);
    }

    public function featured(): static
    {
        return $this->state(fn () => [
            'is_featured' => true,
        ]);
    }
}
