<?php

namespace Database\Factories;

use App\Models\Document;
use App\Models\DocumentChunk;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DocumentChunk>
 */
class DocumentChunkFactory extends Factory
{
    public function definition(): array
    {
        return [
            'document_id' => Document::factory(),
            'section' => fake()->sentence(3),
            'position' => fake()->unique()->numberBetween(1, 30000),
            'content' => fake()->paragraph(),
        ];
    }
}
