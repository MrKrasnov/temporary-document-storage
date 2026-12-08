<?php

namespace App\Actions;

use App\Models\Document;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class DeleteDocument
{
    public function __construct(private PublishDocumentDeleted $publish) {}

    public function handle(Document $document, string $reason = 'manual'): void
    {
        $this->publish->recipient();

        $path = $document->path;

        if (! $document->delete()) {
            throw new RuntimeException('The document could not be deleted.');
        }

        Storage::disk(Document::STORAGE_DISK)->delete($path);

        $this->publish->handle($document, $reason);
    }
}
