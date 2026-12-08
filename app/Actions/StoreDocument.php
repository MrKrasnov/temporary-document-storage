<?php

namespace App\Actions;

use App\Models\Document;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class StoreDocument
{
    public function handle(UploadedFile $file): Document
    {
        $path = $file->store('documents', Document::STORAGE_DISK);
        $size = $file->getSize();

        if ($path === false || $size === false) {
            if (is_string($path)) {
                Storage::disk(Document::STORAGE_DISK)->delete($path);
            }

            throw new RuntimeException('The file could not be stored.');
        }

        try {
            return Document::query()->create([
                'original_name' => $this->originalName($file),
                'path' => $path,
                'mime_type' => $file->getMimeType() ?? 'application/octet-stream',
                'size' => $size,
            ]);
        } catch (Throwable $exception) {
            Storage::disk(Document::STORAGE_DISK)->delete($path);

            throw $exception;
        }
    }

    private function originalName(UploadedFile $file): string
    {
        $name = basename(str_replace('\\', '/', $file->getClientOriginalName()));

        if ($name === '' || $name === '.' || $name === '..') {
            return 'document.'.($file->guessExtension() ?: 'bin');
        }

        return mb_substr($name, 0, 255);
    }
}
