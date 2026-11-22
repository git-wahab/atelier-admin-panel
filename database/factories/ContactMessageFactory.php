<?php

namespace Database\Factories;

use App\Enums\ContactMessageStatus;
use App\Models\ContactMessage;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ContactMessage>
 */
class ContactMessageFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->safeEmail(),
            'topic' => fake()->sentence(4),
            'order_reference' => null,
            'message' => fake()->paragraph(),
            'status' => ContactMessageStatus::New,
            'ip_hash' => hash('sha256', fake()->ipv4()),
        ];
    }

    public function handled(?User $by = null): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => ContactMessageStatus::Handled,
            'handled_at' => now()->subHour(),
            // A nested factory in an attribute is resolved on create, so no
            // user is made for a message nobody handled.
            'handled_by' => $by?->getKey() ?? User::factory(),
        ]);
    }
}
