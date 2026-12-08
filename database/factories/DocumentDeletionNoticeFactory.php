<?php

namespace Database\Factories;

use App\Models\DocumentDeletionNotice;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DocumentDeletionNotice>
 */
class DocumentDeletionNoticeFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $documentId = fake()->unique()->numberBetween(1, 1000000);

        return [
            'document_id' => $documentId,
            'payload' => [
                'to' => 'notify@example.com',
                'subject' => 'A document was deleted',
                'text' => 'The file "document.pdf" stored at documents/document.pdf was deleted manually.',
                'document_id' => $documentId,
                'original_name' => 'document.pdf',
                'path' => 'documents/document.pdf',
                'reason' => 'manual',
                'deleted_at' => '2026-12-08T12:00:00.000000Z',
            ],
            'published_at' => null,
        ];
    }
}
