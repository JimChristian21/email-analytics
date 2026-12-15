<?php

namespace App\Models;

use App\Enums\EmailEventType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $email_recipient_id
 * @property int|null $email_link_id
 * @property int|null $email_attachment_id
 * @property EmailEventType $type
 * @property string|null $provider
 * @property string|null $provider_event_id
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property array<string, mixed>|null $metadata
 * @property Carbon $occurred_at
 * @property Carbon|null $created_at
 */
#[Fillable([
    'email_recipient_id', 'email_link_id', 'email_attachment_id', 'type', 'provider', 'provider_event_id',
    'ip_address', 'user_agent', 'metadata', 'occurred_at',
])]
class EmailEvent extends Model
{
    public const UPDATED_AT = null;

    /**
     * @return BelongsTo<EmailRecipient, $this>
     */
    public function recipient(): BelongsTo
    {
        return $this->belongsTo(EmailRecipient::class, 'email_recipient_id');
    }

    /**
     * @return BelongsTo<EmailLink, $this>
     */
    public function link(): BelongsTo
    {
        return $this->belongsTo(EmailLink::class, 'email_link_id');
    }

    /**
     * Set when the event is a tracked attachment download.
     *
     * @return BelongsTo<EmailAttachment, $this>
     */
    public function attachment(): BelongsTo
    {
        return $this->belongsTo(EmailAttachment::class, 'email_attachment_id');
    }

    protected function casts(): array
    {
        return [
            'type' => EmailEventType::class,
            'metadata' => 'array',
            'occurred_at' => 'datetime',
        ];
    }
}
