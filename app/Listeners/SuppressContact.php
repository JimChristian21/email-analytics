<?php

namespace App\Listeners;

use App\Enums\SuppressionReason;
use App\Events\RecipientBounced;
use App\Events\RecipientComplained;

/**
 * Stops future sends to addresses that hard-bounced or marked us as spam.
 */
class SuppressContact
{
    public function handle(RecipientBounced|RecipientComplained $event): void
    {
        $contact = $event->recipient->contact;

        if ($contact === null) {
            return;
        }

        if ($event instanceof RecipientComplained) {
            $contact->suppress(SuppressionReason::Complained);
        } elseif ($event->permanent) {
            $contact->suppress(SuppressionReason::Bounced);
        }
    }
}
