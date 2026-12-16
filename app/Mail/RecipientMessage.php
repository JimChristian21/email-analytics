<?php

namespace App\Mail;

use App\Models\MailSetting;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;

/**
 * A fully rendered email. All personalisation and tracking has already been
 * applied by the time this mailable is built. Files are never attached:
 * the body links to them as tracked downloads.
 */
class RecipientMessage extends Mailable
{
    public function __construct(
        public readonly Address $recipient,
        public readonly string $subjectLine,
        public readonly string $body,
        public readonly MailSetting $settings,
        public readonly ?string $unsubscribeUrl = null,
        public readonly ?Address $sender = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            from: $this->sender ?? new Address($this->settings->from_email, $this->settings->from_name),
            to: [$this->recipient],
            replyTo: $this->replyToAddresses(),
            subject: $this->subjectLine,
        );
    }

    /**
     * The settings reply-to belongs to the default sender. An email with its
     * own sender gets replies at that address.
     *
     * @return array<int, Address>
     */
    private function replyToAddresses(): array
    {
        return $this->sender === null && filled($this->settings->reply_to)
            ? [new Address((string) $this->settings->reply_to)]
            : [];
    }

    public function content(): Content
    {
        return new Content(htmlString: $this->body);
    }

    public function headers(): Headers
    {
        if ($this->unsubscribeUrl === null) {
            return new Headers;
        }

        // RFC 8058 one-click unsubscribe.
        return new Headers(text: [
            'List-Unsubscribe' => '<'.$this->unsubscribeUrl.'>',
            'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
        ]);
    }
}
