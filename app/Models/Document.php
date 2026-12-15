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
use Illuminate\Support\Str;

/**
 * A file uploaded once and linked from any email. Its public link
 * (documents.view) opens it in the browser; in sent emails the link is
 * rewritten to a tracked click, so every view is attributed to a recipient.
 * Its share link (documents.share) is for use outside emails and counts
 * anonymous opens.
 *
 * @property int $id
 * @property string $name
 * @property string $token
 * @property string $share_token
 * @property string $path
 * @property string $original_name
 * @property string $mime_type
 * @property int $size
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read int|null $links_count
 * @property-read int|null $views_count
 * @property-read int|null $viewers_count
 * @property-read int|null $share_opens_count
 * @property-read string|null $share_opens_max_opened_at
 */
#[Fillable(['name', 'token', 'share_token', 'path', 'original_name', 'mime_type', 'size'])]
class Document extends Model
{
    /** @use HasFactory<DocumentFactory> */
    use HasFactory;

    public const string DISK = 'local';

    protected static function booted(): void
    {
        static::creating(function (self $document): void {
            $document->token ??= Str::random(40);
            $document->share_token ??= Str::random(40);
        });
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

    /**
     * Anonymous opens of the share link.
     *
     * @return HasMany<DocumentShareOpen, $this>
     */
    public function shareOpens(): HasMany
    {
        return $this->hasMany(DocumentShareOpen::class);
    }

    /** Untracked link: opens the PDF; tracked per recipient once in a sent email. */
    public function publicUrl(): string
    {
        return route('documents.view', $this->token);
    }

    /** Share link for use outside emails: every open is counted (anonymously). */
    public function shareUrl(): string
    {
        return route('documents.share', $this->share_token);
    }

    protected function casts(): array
    {
        return [
            'size' => 'integer',
        ];
    }
}
