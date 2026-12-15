<?php

namespace App\Models;

use Database\Factories\DocumentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * A file uploaded once and linked from any email. Its public link
 * (documents.view) opens it in the browser; in sent emails the link is
 * rewritten to a tracked click, so every view is attributed to a recipient.
 *
 * @property int $id
 * @property string $name
 * @property string $token
 * @property string $path
 * @property string $original_name
 * @property string $mime_type
 * @property int $size
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read int|null $links_count
 * @property-read int|null $views_count
 * @property-read int|null $viewers_count
 */
#[Fillable(['name', 'token', 'path', 'original_name', 'mime_type', 'size'])]
class Document extends Model
{
    /** @use HasFactory<DocumentFactory> */
    use HasFactory;

    public const string DISK = 'local';

    protected static function booted(): void
    {
        static::deleted(fn (self $document) => Storage::disk(self::DISK)->delete($document->path));
    }

    /**
     * Tracked links to this document, one per email that linked it.
     *
     * @return HasMany<EmailLink, $this>
     */
    public function links(): HasMany
    {
        return $this->hasMany(EmailLink::class);
    }

    /**
     * Recorded clicks on this document's tracked links (views by recipients).
     *
     * @return HasManyThrough<EmailEvent, EmailLink, $this>
     */
    public function views(): HasManyThrough
    {
        return $this->hasManyThrough(EmailEvent::class, EmailLink::class);
    }

    public function publicUrl(): string
    {
        return route('documents.view', $this->token);
    }

    protected function casts(): array
    {
        return [
            'size' => 'integer',
        ];
    }
}
