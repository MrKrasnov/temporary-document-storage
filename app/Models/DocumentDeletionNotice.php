<?php

namespace App\Models;

use Database\Factories\DocumentDeletionNoticeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['document_id', 'payload'])]
class DocumentDeletionNotice extends Model
{
    /** @use HasFactory<DocumentDeletionNoticeFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'document_id' => 'integer',
            'payload' => 'array',
            'published_at' => 'datetime',
        ];
    }
}
