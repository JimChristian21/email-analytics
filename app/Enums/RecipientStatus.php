<?php

namespace App\Enums;

enum RecipientStatus: string
{
    /** Queued, not yet handed to the mail provider. */
    case Pending = 'pending';
    /** Claimed by a worker; the provider call is in progress. */
    case Sending = 'sending';
    /** Accepted by the provider (SMTP/API). Not proof of delivery. */
    case Sent = 'sent';
    /** Delivery confirmed by a provider webhook. */
    case Delivered = 'delivered';
    case Bounced = 'bounced';
    case Failed = 'failed';
    /** Skipped because the contact is unsubscribed or suppressed. */
    case Suppressed = 'suppressed';

    public function label(): string
    {
        return match ($this) {
            self::Sent => 'Sent (accepted)',
            default => ucfirst($this->value),
        };
    }

    public function isFinal(): bool
    {
        return ! in_array($this, [self::Pending, self::Sending], true);
    }

    /**
     * @return list<self>
     */
    public static function accepted(): array
    {
        return [self::Sent, self::Delivered, self::Bounced];
    }
}
