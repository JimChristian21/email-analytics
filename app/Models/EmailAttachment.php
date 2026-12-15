<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * @property int $id
 * @property int $email_id
 * @property string $path
 * @property string $original_name
 * @property string $mime_type
 * @property int $size
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read int|null $downloads_count
 * @property-read int|null $recipients_count
 */
#[Fillable(['path', 'original_name', 'mime_type', 'size'])]
class EmailAttachment extends Model
{
    public const string DISK = 'local';

    protected static function booted(): void
    {
        static::deleted(fn (self $attachment) => Storage::disk(self::DISK)->delete($attachment->path));
    }

    /**
     * @return BelongsTo<Email, $this>
     */
    public function email(): BelongsTo
    {
        return $this->belongsTo(Email::class);
    }

    /**
     * Download events: clicks on this file's tracked link in sent emails.
     *
     * @return HasMany<EmailEvent, $this>
     */
    public function downloads(): HasMany
    {
        return $this->hasMany(EmailEvent::class);
    }
}
