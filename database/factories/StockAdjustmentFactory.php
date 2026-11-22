<?php

namespace Database\Factories;

use App\Enums\StockAdjustmentReason;
use App\Models\ProductVariant;
use App\Models\StockAdjustment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StockAdjustment>
 */
class StockAdjustmentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $before = fake()->numberBetween(0, 50);
        $delta = fake()->numberBetween(1, 10);

        return [
            'product_variant_id' => ProductVariant::factory(),
            'user_id' => null,
            'order_id' => null,
            'reason' => fake()->randomElement(StockAdjustmentReason::staffSelectable()),
            'stock_before' => $before,
            'stock_after' => $before + $delta,
            'delta' => $delta,
            'note' => null,
        ];
    }
}
