<?php

namespace App\Models;

use App\Enums\EmailEventType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An open or click on a shared (To/CC/BCC) email. Everyone received the same
 * copy, so it belongs to the email, not to a recipient.
 *
 * @property int $id
 * @property int $email_id
 * @property int|null $email_link_id
 * @property EmailEventType $type
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property Carbon $occurred_at
 * @property Carbon|null $created_at
 */
#[Fillable(['email_id', 'email_link_id', 'type', 'ip_address', 'user_agent', 'occurred_at'])]
class SharedEmailEvent extends Model
{
    public const UPDATED_AT = null;

    /**
     * @return BelongsTo<Email, $this>
     */
    public function email(): BelongsTo
    {
        return $this->belongsTo(Email::class);
    }

    /**
     * @return BelongsTo<EmailLink, $this>
     */
    public function link(): BelongsTo
    {
        return $this->belongsTo(EmailLink::class, 'email_link_id');
    }

    protected function casts(): array
    {
        return [
            'type' => EmailEventType::class,
            'occurred_at' => 'datetime',
        ];
    }
}
