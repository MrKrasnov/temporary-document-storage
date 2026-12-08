<?php

namespace App\Actions;

use App\Models\Document;
use Illuminate\Support\Facades\Queue;
use RuntimeException;

class PublishDocumentDeleted
{
    public function handle(Document $document, string $reason): void
    {
        $payload = json_encode([
            'to' => $this->recipient(),
            'subject' => 'A document was deleted',
            'text' => sprintf(
                'The file "%s" stored at %s was deleted %s.',
                $document->original_name,
                $document->path,
                match ($reason) {
                    'manual' => 'manually',
                    'automatic' => 'automatically',
                    default => $reason,
                },
            ),
            'document_id' => $document->id,
            'original_name' => $document->original_name,
            'path' => $document->path,
            'reason' => $reason,
            'deleted_at' => now()->toJSON(),
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        Queue::connection((string) config('queue.default'))->pushRaw(
            $payload,
            (string) config('documents.notification_queue'),
        );
    }

    public function recipient(): string
    {
        $email = config('documents.notification_email');

        if (! is_string($email) || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new RuntimeException('The document notification address is not configured.');
        }

        return $email;
    }
}
