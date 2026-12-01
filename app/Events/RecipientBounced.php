<?php

namespace App\Events;

use App\Models\EmailRecipient;
use Illuminate\Foundation\Events\Dispatchable;

class RecipientBounced
{
    use Dispatchable;

    public function __construct(
        public readonly EmailRecipient $recipient,
        public readonly bool $permanent,
    ) {}
}
