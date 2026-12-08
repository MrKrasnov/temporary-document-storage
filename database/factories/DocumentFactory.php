<?php

namespace Database\Factories;

use App\Models\Document;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Document>
 */
class DocumentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->lexify('document-????').'.pdf';

        return [
            'original_name' => $name,
            'path' => 'documents/'.fake()->uuid().'.pdf',
            'mime_type' => 'application/pdf',
            'size' => fake()->numberBetween(1, 10 * 1024 * 1024),
        ];
    }

    /**
     * A DOCX file stored beside the PDF default.
     */
    public function docx(): static
    {
        return $this->state(function (): array {
            $name = fake()->unique()->lexify('document-????').'.docx';

            return [
                'original_name' => $name,
                'path' => 'documents/'.fake()->uuid().'.docx',
                'mime_type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            ];
        });
    }
}
