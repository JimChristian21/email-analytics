<?php

namespace App\Enums;

/**
 * Derived (not stored) subscription state of a contact, used for filtering.
 */
enum ContactStatus: string
{
    case Subscribed = 'subscribed';
    case Unsubscribed = 'unsubscribed';
    case Suppressed = 'suppressed';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
