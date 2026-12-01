<?php

namespace Database\Factories;

use App\Enums\EmailStatus;
use App\Models\Email;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Email>
 */
class EmailFactory extends Factory
{
    public function definition(): array
    {
        return [
            'subject' => 'Hello {{first_name}}',
            'html_body' => '<p>Hi {{first_name}}, visit <a href="https://example.com/page">our site</a>.</p>',
            'status' => EmailStatus::Draft,
            'is_marketing' => true,
            'track_opens' => true,
            'track_clicks' => true,
        ];
    }

    public function scheduled(?\DateTimeInterface $at = null): static
    {
        return $this->state(fn () => [
            'status' => EmailStatus::Scheduled,
            'scheduled_at' => $at ?? now()->subMinute(),
        ]);
    }

    public function sent(): static
    {
        return $this->state(fn () => ['status' => EmailStatus::Sent, 'sent_at' => now()]);
    }
}
