<?php

namespace App\Enums;

enum EmailStatus: string
{
    case Draft = 'draft';
    case Scheduled = 'scheduled';
    case Sending = 'sending';
    case Sent = 'sent';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    /**
     * Drafts and scheduled emails can still be edited, sent or rescheduled.
     */
    public function isEditable(): bool
    {
        return in_array($this, [self::Draft, self::Scheduled], true);
    }
}
