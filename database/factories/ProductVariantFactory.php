<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductVariant>
 */
class ProductVariantFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'size' => fake()->randomElement(['XS', 'S', 'M', 'L', 'XL']),
            'sku' => fake()->unique()->bothify('AT-####-??'),
            'stock' => fake()->numberBetween(1, 25),
            'price_minor' => null,
            'is_active' => true,
            'position' => 0,
        ];
    }

    public function size(string $size, int $position = 0): static
    {
        return $this->state(fn (array $attributes) => [
            'size' => $size,
            'position' => $position,
        ]);
    }

    /**
     * Sold out: the size stays in the picker and is disabled.
     */
    public function outOfStock(): static
    {
        return $this->state(fn (array $attributes) => ['stock' => 0]);
    }

    /**
     * Discontinued: the size leaves the picker entirely.
     */
    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => ['is_active' => false]);
    }
}
