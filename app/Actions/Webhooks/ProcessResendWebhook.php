<?php

namespace App\Actions\Webhooks;

use App\Enums\EmailEventType;
use App\Enums\RecipientStatus;
use App\Events\RecipientBounced;
use App\Events\RecipientComplained;
use App\Models\EmailEvent;
use App\Models\EmailRecipient;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Applies a verified Resend webhook. Idempotent: the Svix message id is
 * stored as provider_event_id with a unique index, so redelivered webhooks
 * never inflate statistics or change state twice.
 */
class ProcessResendWebhook
{
    public const string PROVIDER = 'resend';

    private const array TYPES = [
        'email.delivered' => EmailEventType::Delivered,
        'email.bounced' => EmailEventType::Bounced,
        'email.complained' => EmailEventType::Complained,
        'email.failed' => EmailEventType::Failed,
    ];

    /**
     * @param  array<string, mixed>  $payload
     * @return string short outcome, useful for logs/tests
     */
    public function handle(string $eventId, array $payload): string
    {
        $type = self::TYPES[Arr::get($payload, 'type')] ?? null;

        if ($type === null) {
            return 'ignored';
        }

        $recipients = $this->recipientsFor($payload);

        if ($recipients->isEmpty()) {
            return 'unknown-recipient';
        }

        // A shared email is one message for several recipients. A bounce or
        // complaint that can't be pinned to one address is recorded, but
        // changes no status and suppresses no one.
        $ambiguous = $recipients->count() > 1
            && in_array($type, [EmailEventType::Bounced, EmailEventType::Complained], true);

        $occurredAt = Carbon::parse((string) (Arr::get($payload, 'created_at') ?? now()->toIso8601String()));

        try {
            DB::transaction(function () use ($recipients, $type, $eventId, $payload, $occurredAt, $ambiguous): void {
                foreach ($recipients->values() as $index => $recipient) {
                    EmailEvent::query()->create([
                        'email_recipient_id' => $recipient->id,
                        'type' => $type,
                        'provider' => self::PROVIDER,
                        // Unique per webhook: carried by the first event only.
                        'provider_event_id' => $index === 0 ? $eventId : null,
                        'metadata' => $this->metadata($payload),
                        'occurred_at' => $occurredAt,
                    ]);

                    if (! $ambiguous) {
                        $this->applyStatus($recipient, $type, $occurredAt);
                    }
                }
            });
        } catch (UniqueConstraintViolationException) {
            return 'duplicate';
        }

        if (! $ambiguous) {
            $recipients->each(fn (EmailRecipient $recipient) => match ($type) {
                EmailEventType::Bounced => RecipientBounced::dispatch($recipient, $this->isPermanentBounce($payload)),
                EmailEventType::Complained => RecipientComplained::dispatch($recipient),
                default => null,
            });
        }

        return 'processed';
    }

    /**
     * Recipients of the provider message. For a shared email, narrowed to the
     * addresses the event names when it names any of them.
     *
     * @param  array<string, mixed>  $payload
     * @return Collection<int, EmailRecipient>
     */
    private function recipientsFor(array $payload): Collection
    {
        $recipients = EmailRecipient::query()
            ->with('contact')
            ->where('provider_message_id', (string) Arr::get($payload, 'data.email_id'))
            ->orderBy('id')
            ->get()
            ->collect();

        if ($recipients->count() < 2) {
            return $recipients;
        }

        $named = array_map(
            // Accepts "a@b.com" and "Name <a@b.com>".
            fn (mixed $address): string => Str::lower(trim(Str::between((string) $address, '<', '>'))),
            Arr::wrap(Arr::get($payload, 'data.to', [])),
        );

        $matching = $recipients->filter(fn (EmailRecipient $recipient) => in_array(Str::lower($recipient->email), $named, true));

        return $matching->isNotEmpty() ? $matching->values() : $recipients;
    }

    private function applyStatus(EmailRecipient $recipient, EmailEventType $type, Carbon $at): void
    {
        $query = EmailRecipient::query()->whereKey($recipient->id);

        match ($type) {
            // Only provider confirmation moves a recipient to "delivered".
            EmailEventType::Delivered => $query->where('status', RecipientStatus::Sent)
                ->update(['status' => RecipientStatus::Delivered, 'delivered_at' => $at]),
            EmailEventType::Bounced => $query->whereIn('status', [RecipientStatus::Sent, RecipientStatus::Delivered])
                ->update(['status' => RecipientStatus::Bounced, 'bounced_at' => $at]),
            EmailEventType::Failed => $query->where('status', RecipientStatus::Sent)
                ->update(['status' => RecipientStatus::Failed, 'failed_at' => $at]),
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function isPermanentBounce(array $payload): bool
    {
        $bounceType = strtolower((string) Arr::get($payload, 'data.bounce.type', 'permanent'));

        return ! in_array($bounceType, ['transient', 'temporary', 'undetermined'], true);
    }

    /**
     * Keep only non-personal diagnostic fields.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function metadata(array $payload): array
    {
        return array_filter([
            'bounce' => Arr::only((array) Arr::get($payload, 'data.bounce', []), ['type', 'subType', 'message']),
            'failed' => Arr::only((array) Arr::get($payload, 'data.failed', []), ['reason']),
        ]);
    }
}
