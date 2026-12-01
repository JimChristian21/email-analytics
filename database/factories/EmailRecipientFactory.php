<?php

namespace Database\Factories;

use App\Enums\RecipientStatus;
use App\Models\Email;
use App\Models\EmailRecipient;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EmailRecipient>
 */
class EmailRecipientFactory extends Factory
{
    public function definition(): array
    {
        return [
            'email_id' => Email::factory(),
            'email' => fake()->unique()->safeEmail(),
            'name' => fake()->name(),
            'token' => EmailRecipient::newToken(),
            'status' => RecipientStatus::Pending,
        ];
    }

    public function sent(): static
    {
        return $this->state(fn () => [
            'status' => RecipientStatus::Sent,
            'sent_at' => now(),
            'provider_message_id' => fake()->uuid(),
        ]);
    }
}
