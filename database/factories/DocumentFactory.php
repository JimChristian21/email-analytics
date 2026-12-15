<?php

namespace Database\Factories;

use App\Models\Document;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Document>
 */
class DocumentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $file = fake()->slug(3).'.pdf';

        return [
            'name' => Str::headline(Str::beforeLast($file, '.pdf')),
            'token' => Str::random(40),
            'path' => 'documents/'.Str::random(40).'.pdf',
            'original_name' => $file,
            'mime_type' => 'application/pdf',
            'size' => fake()->numberBetween(10_000, 5_000_000),
        ];
    }
}
