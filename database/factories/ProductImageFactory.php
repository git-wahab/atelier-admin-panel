<?php

namespace Database\Factories;

use App\Enums\ImageRole;
use App\Models\Product;
use App\Models\ProductImage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductImage>
 */
class ProductImageFactory extends Factory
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
            'role' => ImageRole::Gallery,
            'path' => 'products/'.fake()->unique()->slug(3).'.webp',
            'alt' => fake()->sentence(6),
            'width' => 843,
            'height' => 1264,
            'position' => 0,
        ];
    }

    public function hoodie(): static
    {
        return $this->state(fn (array $attributes) => ['role' => ImageRole::Hoodie]);
    }

    public function pair(): static
    {
        return $this->state(fn (array $attributes) => ['role' => ImageRole::Pair]);
    }

    public function gallery(): static
    {
        return $this->state(fn (array $attributes) => ['role' => ImageRole::Gallery]);
    }
}
