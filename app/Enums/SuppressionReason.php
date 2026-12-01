<?php

namespace App\Enums;

enum SuppressionReason: string
{
    case Bounced = 'bounced';
    case Complained = 'complained';
    case Manual = 'manual';

    public function label(): string
    {
        return match ($this) {
            self::Bounced => 'Hard bounce',
            self::Complained => 'Spam complaint',
            self::Manual => 'Manually suppressed',
        };
    }
}
