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
use Illuminate\Support\Facades\DB;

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

        $recipient = EmailRecipient::query()
            ->with('contact')
            ->where('provider_message_id', (string) Arr::get($payload, 'data.email_id'))
            ->first();

        if ($recipient === null) {
            return 'unknown-recipient';
        }

        $occurredAt = Carbon::parse((string) (Arr::get($payload, 'created_at') ?? now()->toIso8601String()));

        try {
            DB::transaction(function () use ($recipient, $type, $eventId, $payload, $occurredAt): void {
                EmailEvent::query()->create([
                    'email_recipient_id' => $recipient->id,
                    'type' => $type,
                    'provider' => self::PROVIDER,
                    'provider_event_id' => $eventId,
                    'metadata' => $this->metadata($payload),
                    'occurred_at' => $occurredAt,
                ]);

                $this->applyStatus($recipient, $type, $occurredAt);
            });
        } catch (UniqueConstraintViolationException) {
            return 'duplicate';
        }

        match ($type) {
            EmailEventType::Bounced => RecipientBounced::dispatch($recipient, $this->isPermanentBounce($payload)),
            EmailEventType::Complained => RecipientComplained::dispatch($recipient),
            default => null,
        };

        return 'processed';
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
