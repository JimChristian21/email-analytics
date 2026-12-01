<?php

namespace Database\Factories;

use App\Enums\SuppressionReason;
use App\Models\Contact;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Contact>
 */
class ContactFactory extends Factory
{
    public function definition(): array
    {
        return [
            'email' => fake()->unique()->safeEmail(),
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'company' => fake()->company(),
        ];
    }

    public function unsubscribed(): static
    {
        return $this->state(fn () => ['unsubscribed_at' => now()]);
    }

    public function suppressed(SuppressionReason $reason = SuppressionReason::Bounced): static
    {
        return $this->state(fn () => ['suppressed_at' => now(), 'suppression_reason' => $reason]);
    }
}
