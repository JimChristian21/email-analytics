<?php

namespace App\Mail;

use App\Models\MailSetting;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;

/**
 * One email addressed to several people (To/CC/BCC), who see the To and CC
 * addresses. Rendered without tracking.
 */
class SharedMessage extends Mailable
{
    /**
     * @param  array<int, Address>  $toAddresses
     * @param  array<int, Address>  $ccAddresses
     * @param  array<int, Address>  $bccAddresses
     */
    public function __construct(
        public readonly array $toAddresses,
        public readonly array $ccAddresses,
        public readonly array $bccAddresses,
        public readonly string $subjectLine,
        public readonly string $body,
        public readonly MailSetting $settings,
        public readonly ?Address $sender = null,
        public readonly bool $marketing = false,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            from: $this->fromAddress(),
            to: $this->toAddresses,
            cc: $this->ccAddresses,
            bcc: $this->bccAddresses,
            replyTo: $this->replyToAddresses(),
            subject: $this->subjectLine,
        );
    }

    public function content(): Content
    {
        return new Content(htmlString: $this->body);
    }

    public function headers(): Headers
    {
        if (! $this->marketing) {
            return new Headers;
        }

        // A shared link can't tell recipients apart: unsubscribe requests come by email.
        $address = $this->replyToAddresses()[0] ?? $this->fromAddress();

        return new Headers(text: [
            'List-Unsubscribe' => '<mailto:'.$address->address.'?subject=unsubscribe>',
        ]);
    }

    private function fromAddress(): Address
    {
        return $this->sender ?? new Address($this->settings->from_email, $this->settings->from_name);
    }

    /**
     * The settings reply-to belongs to the default sender, as in RecipientMessage.
     *
     * @return array<int, Address>
     */
    private function replyToAddresses(): array
    {
        return $this->sender === null && filled($this->settings->reply_to)
            ? [new Address((string) $this->settings->reply_to)]
            : [];
    }
}
