<?php

namespace Database\Factories;

use App\Models\EmailTemplate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EmailTemplate>
 */
class EmailTemplateFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->words(3, true),
            'subject' => 'Hello {{first_name}}',
            'html_body' => '<p>Hi {{first_name}}, visit <a href="https://example.com/page">our site</a>.</p>',
        ];
    }
}
