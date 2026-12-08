<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\DocumentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Number;
use Illuminate\Support\Str;

#[Fillable(['original_name', 'path', 'mime_type', 'size'])]
class Document extends Model
{
    /**
     * Private disk that holds the file referenced by path.
     */
    public const STORAGE_DISK = 'local';

    /** @use HasFactory<DocumentFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'size' => 'integer',
        ];
    }

    public function formattedSize(): string
    {
        return Number::fileSize($this->size);
    }

    public static function retentionHours(): float
    {
        return (float) config('documents.retention_hours');
    }

    public static function retentionLabel(): string
    {
        $hours = self::retentionHours();
        $amount = rtrim(rtrim(number_format($hours, 2, '.', ''), '0'), '.');

        return $amount.' '.Str::plural('hour', $hours == 1.0 ? 1 : 2);
    }

    public function timeRemaining(): string
    {
        $expiresAt = $this->created_at->copy()->addHours(self::retentionHours());

        if ($expiresAt->lessThanOrEqualTo(now())) {
            return 'Expired';
        }

        return $expiresAt->diffForHumans(now(), [
            'syntax' => CarbonInterface::DIFF_ABSOLUTE,
            'parts' => 2,
            'join' => true,
        ]);
    }
}
