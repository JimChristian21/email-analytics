<?php

namespace App\Models;

use App\Enums\ContactStatus;
use App\Enums\SuppressionReason;
use Database\Factories\ContactFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $email
 * @property string|null $first_name
 * @property string|null $last_name
 * @property string|null $company
 * @property Carbon|null $unsubscribed_at
 * @property Carbon|null $suppressed_at
 * @property SuppressionReason|null $suppression_reason
 * @property-read string $full_name
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['email', 'first_name', 'last_name', 'company'])]
class Contact extends Model
{
    /** @use HasFactory<ContactFactory> */
    use HasFactory;

    /**
     * @return BelongsToMany<ContactGroup, $this>
     */
    public function groups(): BelongsToMany
    {
        return $this->belongsToMany(ContactGroup::class);
    }

    /**
     * @return HasMany<EmailRecipient, $this>
     */
    public function emailRecipients(): HasMany
    {
        return $this->hasMany(EmailRecipient::class);
    }

    public function status(): ContactStatus
    {
        return match (true) {
            $this->suppressed_at !== null => ContactStatus::Suppressed,
            $this->unsubscribed_at !== null => ContactStatus::Unsubscribed,
            default => ContactStatus::Subscribed,
        };
    }

    public function canReceiveEmail(): bool
    {
        return $this->status() === ContactStatus::Subscribed;
    }

    /**
     * Template variables available for this contact.
     *
     * @return array<string, string>
     */
    public function templateVariables(): array
    {
        return [
            'first_name' => (string) $this->first_name,
            'last_name' => (string) $this->last_name,
            'email' => $this->email,
            'company' => (string) $this->company,
        ];
    }

    public function unsubscribe(): void
    {
        if ($this->unsubscribed_at === null) {
            $this->forceFill(['unsubscribed_at' => now()])->save();
        }
    }

    public function resubscribe(): void
    {
        $this->forceFill(['unsubscribed_at' => null])->save();
    }

    public function suppress(SuppressionReason $reason): void
    {
        if ($this->suppressed_at === null) {
            $this->forceFill(['suppressed_at' => now(), 'suppression_reason' => $reason])->save();
        }
    }

    public function unsuppress(): void
    {
        $this->forceFill(['suppressed_at' => null, 'suppression_reason' => null])->save();
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function search(Builder $query, ?string $term): void
    {
        if (blank($term)) {
            return;
        }

        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%';

        $query->where(fn (Builder $q) => $q
            ->where('email', 'like', $like)
            ->orWhere('first_name', 'like', $like)
            ->orWhere('last_name', 'like', $like)
            ->orWhere('company', 'like', $like));
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function withStatus(Builder $query, ?ContactStatus $status): void
    {
        match ($status) {
            ContactStatus::Subscribed => $query->whereNull('unsubscribed_at')->whereNull('suppressed_at'),
            ContactStatus::Unsubscribed => $query->whereNotNull('unsubscribed_at'),
            ContactStatus::Suppressed => $query->whereNotNull('suppressed_at'),
            null => null,
        };
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function inGroup(Builder $query, ?int $groupId): void
    {
        if ($groupId !== null) {
            $query->whereHas('groups', fn (Builder $q) => $q->whereKey($groupId));
        }
    }

    /**
     * Emails are stored lower-cased so the unique index prevents duplicates.
     *
     * @return Attribute<string, string>
     */
    protected function email(): Attribute
    {
        return Attribute::make(set: fn (string $value): string => mb_strtolower(trim($value)));
    }

    /**
     * @return Attribute<string, never>
     */
    protected function fullName(): Attribute
    {
        return Attribute::get(fn (): string => trim($this->first_name.' '.$this->last_name));
    }

    protected function casts(): array
    {
        return [
            'unsubscribed_at' => 'datetime',
            'suppressed_at' => 'datetime',
            'suppression_reason' => SuppressionReason::class,
        ];
    }
}
