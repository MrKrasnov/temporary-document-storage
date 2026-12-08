<?php

namespace App\Actions;

use App\Models\Document;
use App\Models\DocumentDeletionNotice;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Throwable;

class PublishDocumentDeleted
{
    /**
     * @return array<string, mixed>
     */
    public function payload(Document $document, string $reason): array
    {
        return [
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
        ];
    }

    public function publish(DocumentDeletionNotice $notice): void
    {
        $lock = Cache::lock('document-deletion-notice:'.$notice->getKey(), 10);

        try {
            $lock->block(5);
        } catch (LockTimeoutException) {
            return;
        }

        try {
            $notice->refresh();

            if ($notice->published_at !== null) {
                return;
            }

            $payload = $notice->payload;

            if (! is_array($payload)) {
                throw new RuntimeException('The deletion notice payload is missing.');
            }

            Queue::connection((string) config('queue.default'))->pushRaw(
                json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                (string) config('documents.notification_queue'),
            );

            $notice->forceFill([
                'published_at' => now(),
            ])->save();
        } finally {
            $lock->release();
        }
    }

    public function publishPending(): void
    {
        DocumentDeletionNotice::query()
            ->whereNull('published_at')
            ->chunkById(100, function ($notices): void {
                foreach ($notices as $notice) {
                    try {
                        $this->publish($notice);
                    } catch (Throwable $exception) {
                        report($exception);
                    }
                }
            });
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
