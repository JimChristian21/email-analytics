<?php

namespace App\Jobs;

use App\Enums\EmailEventType;
use App\Enums\RecipientRole;
use App\Enums\RecipientStatus;
use App\Mail\SharedMessage;
use App\Models\Email;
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
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Throwable;

/**
 * Sends a shared email: one message addressed To/CC/BCC to all its pending
 * recipients.
 *
 * Duplicate prevention mirrors SendRecipientEmail: the pending recipients are
 * claimed (pending -> sending) before sending. Recipients found in "sending"
 * at job start mean an earlier attempt died mid-send; they are marked failed
 * rather than risk everyone receiving it twice (at-most-once delivery).
 */
class SendSharedEmail implements ShouldQueue
{
    use Queueable;

    /** Transport errors tolerated before giving up. Rate-limit releases don't count. */
    public int $maxExceptions = 3;

    public int $timeout = 120;

    /** @var array<int, int> */
    public array $backoff = [30, 120, 600];

    public function __construct(public readonly int $emailId) {}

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
        $email = Email::query()->find($this->emailId);

        if ($email === null) {
            return;
        }

        if ($email->recipients()->where('status', RecipientStatus::Sending)->exists()) {
            $this->markFailed($email, 'Sending was interrupted; delivery is unknown. Not retried to avoid a duplicate.');

            return;
        }

        $claimed = $email->recipients()
            ->where('status', RecipientStatus::Pending)
            ->update(['status' => RecipientStatus::Sending, 'updated_at' => now()]);

        if ($claimed === 0) {
            return;
        }

        $recipients = $this->sendableRecipients($email);

        if ($recipients->isEmpty()) {
            $email->markSentIfComplete();

            return;
        }

        if (! $recipients->contains(fn (EmailRecipient $recipient) => $recipient->role === RecipientRole::To)) {
            $this->markFailed($email, 'No To recipient is left to send to (the others are unsubscribed or suppressed).');

            return;
        }

        $settings = MailSetting::current();
        $rendered = $builder->buildShared($email);
        $ids = $recipients->map(fn (EmailRecipient $recipient): int => $recipient->id)->values()->all();

        EmailRecipient::query()->whereKey($ids)->update([
            'rendered_subject' => $rendered->subject,
            'rendered_html' => $rendered->html,
        ]);

        try {
            $sent = $mailers->make($settings)->send(new SharedMessage(
                $this->addresses($recipients, RecipientRole::To),
                $this->addresses($recipients, RecipientRole::Cc),
                $this->addresses($recipients, RecipientRole::Bcc),
                $rendered->subject,
                $rendered->trackedHtml,
                $settings,
                $email->sender(),
                $email->is_marketing,
            ));
        } catch (Throwable $e) {
            // Release the claim so the queue retry can send it.
            $this->move($ids, RecipientStatus::Sending, RecipientStatus::Pending, ['error' => $this->errorMessage($e)]);

            throw $e;
        }

        $this->move($ids, RecipientStatus::Sending, RecipientStatus::Sent, [
            'sent_at' => now(),
            'provider_message_id' => $sent?->getMessageId(),
            'error' => null,
        ]);

        $this->recordEvents($ids, EmailEventType::Sent);
        $email->markSentIfComplete();
    }

    /**
     * Called by the queue once all retries are exhausted.
     */
    public function failed(?Throwable $exception): void
    {
        $email = Email::query()->find($this->emailId);

        if ($email !== null) {
            $this->markFailed($email, $exception ? $this->errorMessage($exception) : 'Sending failed.');
        }
    }

    /**
     * The claimed recipients, minus contacts who unsubscribed after dispatch.
     *
     * @return Collection<int, EmailRecipient>
     */
    private function sendableRecipients(Email $email): Collection
    {
        $claimed = $email->recipients()
            ->with('contact')
            ->where('status', RecipientStatus::Sending)
            ->orderBy('id')
            ->get();

        [$sendable, $blocked] = $claimed->partition(
            fn (EmailRecipient $recipient) => $recipient->contact === null || $recipient->contact->canReceiveEmail(),
        );

        $this->move($blocked->modelKeys(), RecipientStatus::Sending, RecipientStatus::Suppressed);

        return $sendable->values()->collect();
    }

    /**
     * @param  Collection<int, EmailRecipient>  $recipients
     * @return array<int, Address>
     */
    private function addresses(Collection $recipients, RecipientRole $role): array
    {
        return $recipients
            ->filter(fn (EmailRecipient $recipient) => $recipient->role === $role)
            ->map(fn (EmailRecipient $recipient) => new Address($recipient->email, $recipient->name))
            ->values()
            ->all();
    }

    private function markFailed(Email $email, string $error): void
    {
        $ids = $email->recipients()
            ->whereIn('status', [RecipientStatus::Pending, RecipientStatus::Sending])
            ->pluck('id')
            ->all();

        $failed = EmailRecipient::query()
            ->whereKey($ids)
            ->whereIn('status', [RecipientStatus::Pending, RecipientStatus::Sending])
            ->update(['status' => RecipientStatus::Failed, 'failed_at' => now(), 'error' => $error, 'updated_at' => now()]);

        if ($failed > 0) {
            $this->recordEvents($ids, EmailEventType::Failed, ['error' => $error]);
        }

        $email->markSentIfComplete();
    }

    /**
     * @param  array<int, int>  $ids
     * @param  array<string, mixed>  $attributes
     */
    private function move(array $ids, RecipientStatus $from, RecipientStatus $to, array $attributes = []): void
    {
        if ($ids === []) {
            return;
        }

        EmailRecipient::query()
            ->whereKey($ids)
            ->where('status', $from)
            ->update(['status' => $to, 'updated_at' => now(), ...$attributes]);
    }

    /**
     * @param  array<int, int>  $ids
     * @param  array<string, mixed>|null  $metadata
     */
    private function recordEvents(array $ids, EmailEventType $type, ?array $metadata = null): void
    {
        foreach ($ids as $id) {
            EmailEvent::query()->create([
                'email_recipient_id' => $id,
                'type' => $type,
                'metadata' => $metadata,
                'occurred_at' => now(),
            ]);
        }
    }

    private function errorMessage(Throwable $e): string
    {
        return Str::limit($e->getMessage(), 1000);
    }
}
