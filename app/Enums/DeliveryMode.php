<?php

namespace App\Enums;

/**
 * How an email reaches its recipients.
 */
enum DeliveryMode: string
{
    /** One tracked email per recipient; nobody sees anyone else's address. */
    case Individual = 'individual';

    /** One email addressed To/CC/BCC; recipients see each other. Not tracked. */
    case Shared = 'shared';

    public function label(): string
    {
        return match ($this) {
            self::Individual => 'Individual',
            self::Shared => 'Shared (To/CC/BCC)',
        };
    }
}
