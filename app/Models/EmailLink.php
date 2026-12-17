<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A tracked destination URL. Click redirects only ever go to URLs stored
 * here, which prevents the click endpoint being used as an open redirect.
 *
 * @property int $id
 * @property int $email_id
 * @property int|null $document_id
 * @property string $url
 * @property string $url_hash
 * @property string $token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['email_id', 'document_id', 'url', 'url_hash', 'token'])]
class EmailLink extends Model
{
    /**
     * @return BelongsTo<Email, $this>
     */
    public function email(): BelongsTo
    {
        return $this->belongsTo(Email::class);
    }

    /**
     * The uploaded document this link opens, if any.
     *
     * @return BelongsTo<Document, $this>
     */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    /**
     * @return HasMany<EmailEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(EmailEvent::class);
    }

    /**
     * Clicks on this link in a shared email.
     *
     * @return HasMany<SharedEmailEvent, $this>
     */
    public function sharedEvents(): HasMany
    {
        return $this->hasMany(SharedEmailEvent::class, 'email_link_id');
    }
}
