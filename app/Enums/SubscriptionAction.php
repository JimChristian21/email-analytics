<?php

namespace App\Enums;

enum SubscriptionAction: string
{
    case Unsubscribe = 'unsubscribe';
    case Resubscribe = 'resubscribe';
    case Suppress = 'suppress';
    case Unsuppress = 'unsuppress';
}
