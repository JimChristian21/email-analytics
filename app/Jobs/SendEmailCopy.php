<?php

namespace App\Jobs;

use App\Mail\RecipientMessage;
use App\Models\Email;
use App\Models\MailSetting;
use App\Services\MailerFactory;
use App\Services\RecipientMessageBuilder;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Queue\Middleware\RateLimited;

/**
 * Sends the sender's own copy of a dispatched email ("Send me a copy").
 * The copy is never tracked and is not recorded as a recipient, so it does
 * not affect analytics. A failed copy never affects the campaign itself.
 */
class SendEmailCopy implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [30, 120];

    public function __construct(public readonly int $emailId, public readonly int $recipientCount) {}

    /**
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [new RateLimited('email-sending')];
    }

    public function handle(MailerFactory $mailers, RecipientMessageBuilder $builder): void
    {
        $email = Email::query()->with('attachments')->find($this->emailId);

        if ($email === null || blank($email->copy_to)) {
            return;
        }

        $settings = MailSetting::current();

        $mailers->make($settings)->send(new RecipientMessage(
            new Address((string) $email->copy_to),
            '[Copy] '.$email->subject,
            $builder->buildCopy($email, $this->recipientCount),
            $settings,
            sender: $email->sender(),
        ));
    }
}
