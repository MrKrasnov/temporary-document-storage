<?php

namespace App\Console\Commands;

use App\Actions\DeleteDocument;
use App\Actions\PublishDocumentDeleted;
use App\Models\Document;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('documents:delete-expired')]
#[Description('Delete expired documents and publish pending deletion notices')]
class DeleteExpiredDocuments extends Command
{
    public function handle(DeleteDocument $delete, PublishDocumentDeleted $publish): int
    {
        $publish->publishPending();

        $cutoff = now()->subHours(Document::retentionHours());

        Document::query()
            ->where('created_at', '<=', $cutoff)
            ->chunkById(100, function ($documents) use ($delete): void {
                foreach ($documents as $document) {
                    try {
                        $delete->handle($document, 'automatic');
                    } catch (Throwable $exception) {
                        report($exception);
                    }
                }
            });

        return self::SUCCESS;
    }
}
