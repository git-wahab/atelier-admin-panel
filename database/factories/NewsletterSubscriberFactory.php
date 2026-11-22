<?php

namespace Database\Factories;

use App\Enums\SubscriberStatus;
use App\Models\NewsletterSubscriber;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<NewsletterSubscriber>
 */
class NewsletterSubscriberFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'email' => fake()->unique()->safeEmail(),
            'status' => SubscriberStatus::Subscribed,
            'source' => fake()->randomElement(['footer', 'homepage']),
            'subscribed_at' => now()->subDays(fake()->numberBetween(1, 90)),
            'ip_hash' => hash('sha256', fake()->ipv4()),
        ];
    }

    public function unsubscribed(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => SubscriberStatus::Unsubscribed,
            'unsubscribed_at' => now()->subDay(),
        ]);
    }
}
