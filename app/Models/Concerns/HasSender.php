<?php

namespace App\Models\Concerns;

use Illuminate\Mail\Mailables\Address;

/**
 * An optional sender (from_email + from_name) that overrides the default
 * sender from Mail settings.
 *
 * @property string|null $from_name
 * @property string|null $from_email
 */
trait HasSender
{
    /**
     * The custom sender, or null to use the default from Mail settings.
     */
    public function sender(): ?Address
    {
        if (blank($this->from_email)) {
            return null;
        }

        return new Address($this->from_email, filled($this->from_name) ? $this->from_name : null);
    }
}
