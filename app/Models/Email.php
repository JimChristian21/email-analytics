<?php

namespace App\Models;

use App\Enums\DeliveryMode;
use App\Enums\EmailStatus;
use App\Enums\RecipientStatus;
use App\Models\Concerns\HasSender;
use Database\Factories\EmailFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int|null $email_template_id
 * @property string $subject
 * @property string $html_body
 * @property DeliveryMode $delivery_mode
 * @property string|null $tracking_token
 * @property string|null $from_name
 * @property string|null $from_email
 * @property EmailStatus $status
 * @property bool $is_marketing
 * @property bool $track_opens
 * @property bool $track_clicks
 * @property string|null $copy_to
 * @property Carbon|null $scheduled_at
 * @property Carbon|null $sent_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'email_template_id', 'subject', 'from_name', 'from_email', 'html_body', 'delivery_mode', 'is_marketing',
    'track_opens', 'track_clicks', 'copy_to', 'scheduled_at',
])]
class Email extends Model
{
    /** @use HasFactory<EmailFactory> */
    use HasFactory;

    use HasSender;

    protected $attributes = [
        'status' => 'draft',
        'delivery_mode' => 'individual',
    ];

    protected static function booted(): void
    {
        // Database cascades skip model events; delete attachments explicitly
        // so their stored files are removed too.
        static::deleting(fn (self $email) => $email->attachments->each->delete());
    }

    /**
     * @return BelongsTo<EmailTemplate, $this>
     */
    public function template(): BelongsTo
    {
        return $this->belongsTo(EmailTemplate::class, 'email_template_id');
    }

    /**
     * Contacts selected while composing.
     *
     * @return BelongsToMany<Contact, $this>
     */
    public function contacts(): BelongsToMany
    {
        return $this->belongsToMany(Contact::class)->withPivot('role');
    }

    /**
     * Groups selected while composing.
     *
     * @return BelongsToMany<ContactGroup, $this>
     */
    public function groups(): BelongsToMany
    {
        return $this->belongsToMany(ContactGroup::class)->withPivot('role');
    }

    /**
     * @return HasMany<EmailAttachment, $this>
     */
    public function attachments(): HasMany
    {
        return $this->hasMany(EmailAttachment::class);
    }

    /**
     * @return HasMany<EmailRecipient, $this>
     */
    public function recipients(): HasMany
    {
        return $this->hasMany(EmailRecipient::class);
    }

    /**
     * @return HasMany<EmailLink, $this>
     */
    public function links(): HasMany
    {
        return $this->hasMany(EmailLink::class);
    }

    /**
     * Opens and clicks of a shared email, for the email as a whole.
     *
     * @return HasMany<SharedEmailEvent, $this>
     */
    public function sharedEvents(): HasMany
    {
        return $this->hasMany(SharedEmailEvent::class);
    }

    /**
     * The token of a shared email's tracking pixel and links, created once.
     */
    public function ensureTrackingToken(): string
    {
        if ($this->tracking_token === null) {
            $this->forceFill(['tracking_token' => Str::random(64)])->save();
        }

        return (string) $this->tracking_token;
    }

    /**
     * Marks the email as sent once no recipient is still waiting to be sent.
     * Safe to call concurrently: the update is conditional.
     */
    public function markSentIfComplete(): void
    {
        $outstanding = $this->recipients()
            ->whereIn('status', [RecipientStatus::Pending, RecipientStatus::Sending])
            ->exists();

        if (! $outstanding) {
            self::query()
                ->whereKey($this->id)
                ->where('status', EmailStatus::Sending)
                ->update(['status' => EmailStatus::Sent]);
        }
    }

    /**
     * Adds per-email engagement counts used by lists and reports.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function withEngagementCounts(Builder $query): void
    {
        $query->withCount([
            'recipients',
            'recipients as accepted_count' => fn (Builder $q) => $q->whereNotNull('sent_at'),
            'recipients as bounced_count' => fn (Builder $q) => $q->whereNotNull('bounced_at'),
            'recipients as opened_count' => fn (Builder $q) => $q->where('opens_count', '>', 0),
            'recipients as clicked_count' => fn (Builder $q) => $q->where('clicks_count', '>', 0),
        ]);
    }

    /**
     * One email addressed To/CC/BCC, where recipients see each other.
     */
    public function isShared(): bool
    {
        return $this->delivery_mode === DeliveryMode::Shared;
    }

    protected function casts(): array
    {
        return [
            'status' => EmailStatus::class,
            'delivery_mode' => DeliveryMode::class,
            'is_marketing' => 'boolean',
            'track_opens' => 'boolean',
            'track_clicks' => 'boolean',
            'scheduled_at' => 'datetime',
            'sent_at' => 'datetime',
        ];
    }
}
