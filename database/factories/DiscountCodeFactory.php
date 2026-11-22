<?php

namespace Database\Factories;

use App\Enums\DiscountType;
use App\Models\DiscountCode;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DiscountCode>
 */
class DiscountCodeFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->bothify('????##')),
            'type' => DiscountType::Percent,
            'value' => 10,
            'min_subtotal_minor' => null,
            'max_redemptions' => null,
            'times_redeemed' => 0,
            'starts_at' => null,
            'ends_at' => null,
            'is_active' => true,
        ];
    }

    public function percent(int $value = 10): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => DiscountType::Percent,
            'value' => $value,
        ]);
    }

    public function fixed(int $valueMinor = 1000): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => DiscountType::Fixed,
            'value' => $valueMinor,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => ['is_active' => false]);
    }

    public function notStarted(): static
    {
        return $this->state(fn (array $attributes) => ['starts_at' => now()->addWeek()]);
    }

    public function expired(): static
    {
        return $this->state(fn (array $attributes) => ['ends_at' => now()->subDay()]);
    }

    public function exhausted(): static
    {
        return $this->state(fn (array $attributes) => [
            'max_redemptions' => 5,
            'times_redeemed' => 5,
        ]);
    }

    public function withMinimum(int $minSubtotalMinor): static
    {
        return $this->state(fn (array $attributes) => [
            'min_subtotal_minor' => $minSubtotalMinor,
        ]);
    }
}
