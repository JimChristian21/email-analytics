<?php

namespace App\Enums;

enum EmailEventType: string
{
    case Sent = 'sent';
    case Delivered = 'delivered';
    case Opened = 'opened';
    case Clicked = 'clicked';
    case Bounced = 'bounced';
    case Complained = 'complained';
    case Failed = 'failed';
    case Unsubscribed = 'unsubscribed';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
