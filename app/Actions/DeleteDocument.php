<?php

namespace App\Actions;

use App\Models\Document;
use App\Models\DocumentDeletionNotice;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class DeleteDocument
{
    public function __construct(private PublishDocumentDeleted $publish) {}

    public function handle(Document $document, string $reason = 'manual'): void
    {
        $this->publish->recipient();

        $notice = DB::transaction(function () use ($document, $reason): ?DocumentDeletionNotice {
            $deleted = Document::query()->whereKey($document->getKey())->delete();

            if ($deleted !== 1) {
                return null;
            }

            $this->deleteStoredFile($document->path);

            return DocumentDeletionNotice::query()->create([
                'document_id' => $document->getKey(),
                'payload' => $this->publish->payload($document, $reason),
            ]);
        });

        if ($notice === null) {
            return;
        }

        try {
            $this->publish->publish($notice);
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    private function deleteStoredFile(string $path): void
    {
        $disk = Storage::disk(Document::STORAGE_DISK);

        // A missing file is success. An earlier attempt may have removed it
        // before the database transaction committed.
        if (! $disk->exists($path)) {
            return;
        }

        $disk->delete($path);

        if ($disk->exists($path)) {
            throw new RuntimeException('The file could not be deleted.');
        }
    }
}
