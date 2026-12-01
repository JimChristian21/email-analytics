<?php

namespace App\Mail;

use App\Models\EmailAttachment;
use App\Models\MailSetting;
use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Support\Collection;

/**
 * A fully rendered email. All personalisation and tracking has already been
 * applied by the time this mailable is built.
 */
class RecipientMessage extends Mailable
{
    /**
     * @param  Collection<int, EmailAttachment>  $files
     */
    public function __construct(
        public readonly Address $recipient,
        public readonly string $subjectLine,
        public readonly string $body,
        public readonly MailSetting $settings,
        public readonly Collection $files = new Collection,
        public readonly ?string $unsubscribeUrl = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address($this->settings->from_email, $this->settings->from_name),
            to: [$this->recipient],
            replyTo: $this->settings->reply_to ? [new Address($this->settings->reply_to)] : [],
            subject: $this->subjectLine,
        );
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

    /**
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        return $this->files
            ->map(fn (EmailAttachment $file): Attachment => Attachment::fromStorageDisk(EmailAttachment::DISK, $file->path)
                ->as($file->original_name)
                ->withMime($file->mime_type))
            ->values()
            ->all();
    }
}
