<?php

namespace App\Jobs;

use App\Enums\EmailEventType;
use App\Enums\RecipientStatus;
use App\Mail\RecipientMessage;
use App\Models\EmailEvent;
use App\Models\EmailRecipient;
use App\Models\MailSetting;
use App\Services\MailerFactory;
use App\Services\RecipientMessageBuilder;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Queue\Middleware\RateLimited;
use Illuminate\Support\Str;
use Throwable;

/**
 * Sends one email to one recipient.
 *
 * Duplicate prevention: the recipient is atomically claimed (pending ->
 * sending) before anything is sent. A retry that cannot claim it does
 * nothing. Finding the recipient in "sending" means an earlier attempt died
 * mid-send; we cannot know whether the provider accepted it, so it is marked
 * failed instead of risking a duplicate (at-most-once delivery).
 */
class SendRecipientEmail implements ShouldQueue
{
    use Queueable;

    /** Transport errors tolerated before giving up. Rate-limit releases don't count. */
    public int $maxExceptions = 3;

    public int $timeout = 120;

    /** @var array<int, int> */
    public array $backoff = [30, 120, 600];

    public function __construct(public readonly int $recipientId) {}

    /**
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [new RateLimited('email-sending')];
    }

    public function retryUntil(): DateTimeInterface
    {
        return now()->addDay();
    }

    public function handle(MailerFactory $mailers, RecipientMessageBuilder $builder): void
    {
        $recipient = EmailRecipient::query()->with(['message.attachments', 'contact'])->find($this->recipientId);

        if ($recipient === null) {
            return;
        }

        if (! $recipient->transition(RecipientStatus::Pending, RecipientStatus::Sending)) {
            $this->handleUnclaimable($recipient);

            return;
        }

        $email = $recipient->message;

        // The contact may have unsubscribed between dispatch and sending.
        if ($recipient->contact !== null && ! $recipient->contact->canReceiveEmail()) {
            $recipient->transition(RecipientStatus::Sending, RecipientStatus::Suppressed);
            $email->markSentIfComplete();

            return;
        }

        $settings = MailSetting::current();
        $rendered = $builder->build($email, $recipient);

        $recipient->forceFill([
            'rendered_subject' => $rendered->subject,
            'rendered_html' => $rendered->html,
        ])->save();

        try {
            $sent = $mailers->make($settings)
                ->send(new RecipientMessage(
                    new Address($recipient->email, $recipient->name),
                    $rendered->subject,
                    $rendered->trackedHtml,
                    $settings,
                    $email->attachments,
                    $rendered->unsubscribeUrl,
                ));
        } catch (Throwable $e) {
            // Release the claim so the queue retry can send it.
            $recipient->transition(RecipientStatus::Sending, RecipientStatus::Pending, ['error' => $this->errorMessage($e)]);

            throw $e;
        }

        $recipient->transition(RecipientStatus::Sending, RecipientStatus::Sent, [
            'sent_at' => now(),
            'provider_message_id' => $sent?->getMessageId(),
            'error' => null,
        ]);

        $this->recordEvent($recipient, EmailEventType::Sent);
        $email->markSentIfComplete();
    }

    /**
     * Called by the queue once all retries are exhausted.
     */
    public function failed(?Throwable $exception): void
    {
        $recipient = EmailRecipient::query()->with('message')->find($this->recipientId);

        if ($recipient === null) {
            return;
        }

        $this->markFailed($recipient, $exception ? $this->errorMessage($exception) : 'Sending failed.');
    }

    private function handleUnclaimable(EmailRecipient $recipient): void
    {
        if ($recipient->status === RecipientStatus::Sending) {
            $this->markFailed($recipient, 'Sending was interrupted; delivery is unknown. Not retried to avoid a duplicate.');
        }
    }

    private function markFailed(EmailRecipient $recipient, string $error): void
    {
        foreach ([RecipientStatus::Pending, RecipientStatus::Sending] as $from) {
            if ($recipient->transition($from, RecipientStatus::Failed, ['failed_at' => now(), 'error' => $error])) {
                $this->recordEvent($recipient, EmailEventType::Failed, ['error' => $error]);
                break;
            }
        }

        $recipient->message->markSentIfComplete();
    }

    /**
     * @param  array<string, mixed>|null  $metadata
     */
    private function recordEvent(EmailRecipient $recipient, EmailEventType $type, ?array $metadata = null): void
    {
        EmailEvent::query()->create([
            'email_recipient_id' => $recipient->id,
            'type' => $type,
            'metadata' => $metadata,
            'occurred_at' => now(),
        ]);
    }

    private function errorMessage(Throwable $e): string
    {
        return Str::limit($e->getMessage(), 1000);
    }
}
