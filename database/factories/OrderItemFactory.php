<?php

namespace Database\Factories;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ProductVariant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OrderItem>
 */
class OrderItemFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $unitPrice = 12000;
        $qty = fake()->numberBetween(1, 3);

        return [
            'order_id' => Order::factory(),
            'product_variant_id' => ProductVariant::factory(),
            'product_slug' => fake()->unique()->slug(3),
            'product_name' => fake()->words(3, true),
            'size' => fake()->randomElement(['XS', 'S', 'M', 'L', 'XL']),
            'unit_price_minor' => $unitPrice,
            'qty' => $qty,
            'line_total_minor' => $unitPrice * $qty,
        ];
    }

    /**
     * A line whose variant has since been deleted. Cancelling an order with
     * one of these skips the restock and records the skip.
     */
    public function orphaned(): static
    {
        return $this->state(fn (array $attributes) => ['product_variant_id' => null]);
    }
}
