<?php

namespace App\Console\Commands;

use App\Actions\DeleteDocument;
use App\Models\Document;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('documents:delete-expired')]
#[Description('Delete documents older than the configured retention period')]
class DeleteExpiredDocuments extends Command
{
    public function handle(DeleteDocument $delete): int
    {
        $cutoff = now()->subHours(Document::retentionHours());

        Document::query()
            ->where('created_at', '<=', $cutoff)
            ->chunkById(100, function ($documents) use ($delete): void {
                $documents->each(fn (Document $document) => $delete->handle($document, 'automatic'));
            });

        return self::SUCCESS;
    }
}
