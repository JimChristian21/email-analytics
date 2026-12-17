<?php

namespace App\Models;

use App\Enums\RecipientRole;
use App\Enums\RecipientStatus;
use Database\Factories\EmailRecipientFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $email_id
 * @property int|null $contact_id
 * @property string $email
 * @property string|null $name
 * @property string $token
 * @property RecipientStatus $status
 * @property RecipientRole $role
 * @property string|null $rendered_subject
 * @property string|null $rendered_html
 * @property string|null $provider_message_id
 * @property string|null $error
 * @property int $opens_count
 * @property int $clicks_count
 * @property Carbon|null $sent_at
 * @property Carbon|null $delivered_at
 * @property Carbon|null $bounced_at
 * @property Carbon|null $failed_at
 * @property Carbon|null $first_opened_at
 * @property Carbon|null $first_clicked_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['email_id', 'contact_id', 'email', 'name', 'token', 'status', 'role'])]
#[Hidden(['token'])]
class EmailRecipient extends Model
{
    /** @use HasFactory<EmailRecipientFactory> */
    use HasFactory;

    public static function newToken(): string
    {
        return Str::random(64);
    }

    /**
     * The email (message) this recipient belongs to. Named `message` because
     * `email` is the recipient's address column.
     *
     * @return BelongsTo<Email, $this>
     */
    public function message(): BelongsTo
    {
        return $this->belongsTo(Email::class, 'email_id');
    }

    /**
     * @return BelongsTo<Contact, $this>
     */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    /**
     * @return HasMany<EmailEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(EmailEvent::class);
    }

    /**
     * Atomically moves the recipient from one status to another. Returns
     * false when another process already changed the status, which is how
     * duplicate sends are prevented.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function transition(RecipientStatus $from, RecipientStatus $to, array $attributes = []): bool
    {
        $updated = self::query()
            ->whereKey($this->id)
            ->where('status', $from)
            ->update(['status' => $to, 'updated_at' => now(), ...$attributes]);

        if ($updated === 1) {
            $this->forceFill(['status' => $to, ...$attributes])->syncOriginal();
        }

        return $updated === 1;
    }

    protected function casts(): array
    {
        return [
            'status' => RecipientStatus::class,
            'role' => RecipientRole::class,
            'opens_count' => 'integer',
            'clicks_count' => 'integer',
            'sent_at' => 'datetime',
            'delivered_at' => 'datetime',
            'bounced_at' => 'datetime',
            'failed_at' => 'datetime',
            'first_opened_at' => 'datetime',
            'first_clicked_at' => 'datetime',
        ];
    }
}
