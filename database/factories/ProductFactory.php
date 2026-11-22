<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    private static int $number = 0;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $words = fake()->words(3);
        $name = Str::title(implode(' ', $words));
        $tail = Str::title($words[2]);
        $lead = Str::title($words[0].' '.$words[1]);

        return [
            'slug' => Str::slug($name).'-'.fake()->unique()->numberBetween(1, 99999),
            'name' => $name,
            'name_lead' => $lead,
            'name_tail' => $tail,
            'number' => str_pad((string) (++self::$number), 2, '0', STR_PAD_LEFT),
            'fleece' => fake()->randomElement(['Ivory', 'Charcoal', 'Sand', 'Slate']),
            'dot_hex' => fake()->hexColor(),
            'threads' => implode(', ', fake()->words(3)),
            'price_minor' => fake()->randomElement([12000, 13000, 14500]),
            'short' => fake()->sentence(12),
            'description' => fake()->paragraph(),
            'motif' => Str::title(implode(' and ', fake()->words(2))),
            'motif_note' => fake()->sentence(8),
            'art_heading_lead' => Str::title(fake()->words(2, true)).',',
            'art_heading_tail' => Str::lower(fake()->word()).'.',
            'story' => fake()->paragraphs(2, true),
            'close_heading_lead' => Str::title(fake()->words(2, true)).',',
            'close_heading_tail' => Str::lower(fake()->word()).'.',
            'position' => 0,
            'is_active' => true,
            'is_featured' => false,
            'published_at' => now()->subDay(),
        ];
    }

    /**
     * A product the public API must not return.
     */
    public function unpublished(): static
    {
        return $this->state(fn (array $attributes) => ['published_at' => null]);
    }

    public function scheduled(): static
    {
        return $this->state(fn (array $attributes) => ['published_at' => now()->addWeek()]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => ['is_active' => false]);
    }

    public function featured(): static
    {
        return $this->state(fn (array $attributes) => ['is_featured' => true]);
    }

    /**
     * XS through XL, the normal case the admin's "generate standard sizes"
     * button produces.
     */
    public function withStandardSizes(int $stock = 10): static
    {
        return $this->afterCreating(function (Product $product) use ($stock) {
            foreach (['XS', 'S', 'M', 'L', 'XL'] as $position => $size) {
                ProductVariant::factory()->for($product)->create([
                    'size' => $size,
                    'position' => $position,
                    'stock' => $stock,
                ]);
            }
        });
    }

    /**
     * The one hoodie and one pair image every product must carry.
     */
    public function withRequiredImages(): static
    {
        return $this->afterCreating(function (Product $product) {
            ProductImageFactory::new()->for($product)->hoodie()->create();
            ProductImageFactory::new()->for($product)->pair()->create();
        });
    }
}
