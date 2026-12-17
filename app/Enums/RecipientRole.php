<?php

namespace App\Enums;

/**
 * Where a recipient appears in the message headers. Individual emails always use To.
 */
enum RecipientRole: string
{
    case To = 'to';
    case Cc = 'cc';
    case Bcc = 'bcc';

    public function label(): string
    {
        return strtoupper($this->value);
    }
}
