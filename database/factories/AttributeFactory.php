<?php

namespace Database\Factories;

use App\Models\Attribute;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Attribute>
 */
class AttributeFactory extends Factory
{
    protected $model = Attribute::class;

    public function definition(): array
    {
        $name = Str::title(fake()->unique()->words(2, true));

        return [
            'name' => $name,
            'slug' => Str::slug($name).'-'.fake()->unique()->numberBetween(1000, 99999),
            'type' => Attribute::TYPE_TEXT,
            'unit' => null,
            'is_filterable' => true,
            'position' => 0,
        ];
    }

    public function number(?string $unit = null): static
    {
        return $this->state(fn () => [
            'type' => Attribute::TYPE_NUMBER,
            'unit' => $unit,
        ]);
    }

    public function boolean(): static
    {
        return $this->state(fn () => [
            'type' => Attribute::TYPE_BOOLEAN,
        ]);
    }
}
