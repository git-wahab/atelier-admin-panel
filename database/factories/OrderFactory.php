<?php

namespace Database\Factories;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\ProductVariant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Order>
 */
class OrderFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $subtotal = fake()->randomElement([12000, 24000, 36000]);

        return [
            'order_number' => Order::generateOrderNumber(),
            'status' => OrderStatus::AwaitingConfirmation,
            'email' => fake()->unique()->safeEmail(),
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'phone' => fake()->optional()->phoneNumber(),
            'address_line1' => fake()->streetAddress(),
            'address_line2' => null,
            'city' => fake()->city(),
            'postcode' => fake()->postcode(),
            'country' => fake()->country(),
            'subtotal_minor' => $subtotal,
            'discount_minor' => 0,
            'shipping_minor' => 0,
            'tax_minor' => 0,
            'total_minor' => $subtotal,
            'currency' => 'USD',
            'customer_note' => null,
            'ip_hash' => hash('sha256', fake()->ipv4()),
            'user_agent' => fake()->userAgent(),
        ];
    }

    /**
     * Factory states set the status directly. That is deliberate: test setup
     * should not have to walk the state machine to arrive at a shipped order,
     * while production code may only reach these states through a transition.
     */
    public function readyToDelivery(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => OrderStatus::ReadyToDelivery,
        ]);
    }

    public function shipped(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => OrderStatus::Shipped,
            'shipped_at' => now()->subHour(),
            'tracking_carrier' => 'Royal Mail',
            'tracking_number' => fake()->bothify('??########GB'),
        ]);
    }

    public function delivered(): static
    {
        return $this->shipped()->state(fn (array $attributes) => [
            'status' => OrderStatus::Delivered,
            'delivered_at' => now(),
            'paid_at' => now(),
        ]);
    }

    public function cancelled(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => OrderStatus::Cancelled,
            'cancelled_at' => now()->subHour(),
        ]);
    }

    public function refunded(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => OrderStatus::Refunded,
            'paid_at' => now()->subDays(2),
            'refunded_at' => now()->subHour(),
            'refunded_minor' => $attributes['total_minor'] ?? 12000,
        ]);
    }

    /**
     * An order whose lines point at a real variant, so cancelling it can be
     * observed to return stock.
     */
    public function forVariant(ProductVariant $variant, int $qty = 1): static
    {
        $unitPrice = $variant->resolvedPriceMinor();
        $lineTotal = $unitPrice * $qty;

        return $this->state(fn (array $attributes) => [
            'subtotal_minor' => $lineTotal,
            'total_minor' => $lineTotal,
        ])->afterCreating(function (Order $order) use ($variant, $qty, $unitPrice, $lineTotal) {
            $order->items()->create([
                'product_variant_id' => $variant->getKey(),
                'product_slug' => $variant->product->slug,
                'product_name' => $variant->product->name,
                'size' => $variant->size,
                'unit_price_minor' => $unitPrice,
                'qty' => $qty,
                'line_total_minor' => $lineTotal,
            ]);
        });
    }
}
