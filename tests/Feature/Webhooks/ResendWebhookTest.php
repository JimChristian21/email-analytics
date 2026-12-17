<?php

use App\Enums\ContactStatus;
use App\Enums\RecipientStatus;
use App\Enums\SuppressionReason;
use App\Models\Contact;
use App\Models\EmailEvent;
use App\Models\EmailRecipient;
use App\Models\MailSetting;
use Illuminate\Testing\TestResponse;

const WEBHOOK_SECRET = 'whsec_MfKQ9r8GKYqrTwjUPD8ILPZIo2LaLaSw';

beforeEach(function () {
    MailSetting::create([
        'provider' => 'resend',
        'credentials' => ['api_key' => 're_test'],
        'from_name' => 'Me',
        'from_email' => 'me@example.com',
        'webhook_secret' => WEBHOOK_SECRET,
    ]);

    $contact = Contact::factory()->create();
    $this->recipient = EmailRecipient::factory()->sent()->for($contact)->create([
        'email' => $contact->email,
        'provider_message_id' => 'resend-email-id-1',
    ]);
});

/**
 * Sends a webhook signed exactly like Svix/Resend does.
 *
 * @param  array<string, mixed>  $payload
 */
function resendWebhook(array $payload, string $id = 'msg_1', ?int $timestamp = null, ?string $secret = null): TestResponse
{
    $body = json_encode($payload, JSON_THROW_ON_ERROR);
    $timestamp ??= time();
    $key = base64_decode(substr($secret ?? WEBHOOK_SECRET, strlen('whsec_')));
    $signature = base64_encode(hash_hmac('sha256', "{$id}.{$timestamp}.{$body}", $key, true));

    return test()->call('POST', route('webhooks.resend'), [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_SVIX_ID' => $id,
        'HTTP_SVIX_TIMESTAMP' => (string) $timestamp,
        'HTTP_SVIX_SIGNATURE' => 'v1,'.$signature,
    ], $body);
}

/**
 * @param  array<string, mixed>  $data
 * @return array<string, mixed>
 */
function resendEvent(string $type, array $data = []): array
{
    return [
        'type' => $type,
        'created_at' => now()->toIso8601String(),
        'data' => ['email_id' => 'resend-email-id-1', ...$data],
    ];
}

test('a verified delivery webhook confirms delivery', function () {
    resendWebhook(resendEvent('email.delivered'))->assertOk()->assertJson(['status' => 'processed']);

    $recipient = $this->recipient->fresh();
    expect($recipient->status)->toBe(RecipientStatus::Delivered)
        ->and($recipient->delivered_at)->not->toBeNull();
});

test('redelivered webhooks are ignored so statistics are not inflated', function () {
    resendWebhook(resendEvent('email.delivered'), 'msg_same');
    resendWebhook(resendEvent('email.delivered'), 'msg_same')->assertJson(['status' => 'duplicate']);

    expect(EmailEvent::where('provider', 'resend')->count())->toBe(1);
});

test('invalid signatures are rejected', function () {
    resendWebhook(resendEvent('email.delivered'), secret: 'whsec_'.base64_encode('wrong-secret'))
        ->assertUnauthorized();

    expect($this->recipient->fresh()->status)->toBe(RecipientStatus::Sent);
});

test('stale timestamps are rejected to prevent replays', function () {
    resendWebhook(resendEvent('email.delivered'), timestamp: time() - 3600)->assertUnauthorized();
});

test('webhooks are refused when no signing secret is configured', function () {
    MailSetting::query()->update(['webhook_secret' => null]);

    resendWebhook(resendEvent('email.delivered'))->assertStatus(503);
});

test('a permanent bounce marks the recipient bounced and suppresses the contact', function () {
    resendWebhook(resendEvent('email.bounced', ['bounce' => ['type' => 'Permanent', 'message' => 'No such user']]))->assertOk();

    expect($this->recipient->fresh()->status)->toBe(RecipientStatus::Bounced);

    $contact = $this->recipient->contact->fresh();
    expect($contact->status())->toBe(ContactStatus::Suppressed)
        ->and($contact->suppression_reason)->toBe(SuppressionReason::Bounced);
});

test('a transient bounce does not suppress the contact', function () {
    resendWebhook(resendEvent('email.bounced', ['bounce' => ['type' => 'Transient']]));

    expect($this->recipient->contact->fresh()->status())->toBe(ContactStatus::Subscribed);
});

test('a spam complaint suppresses the contact', function () {
    resendWebhook(resendEvent('email.complained'))->assertOk();

    expect($this->recipient->contact->fresh()->suppression_reason)->toBe(SuppressionReason::Complained);
});

test('unrelated event types and unknown emails are acknowledged without changes', function () {
    resendWebhook(resendEvent('email.opened'))->assertJson(['status' => 'ignored']);
    resendWebhook(['type' => 'email.delivered', 'data' => ['email_id' => 'nope']], 'msg_2')
        ->assertJson(['status' => 'unknown-recipient']);

    expect(EmailEvent::count())->toBe(0);
});

describe('shared emails (one message, several recipients)', function () {
    beforeEach(function () {
        $this->others = collect(['b@example.com', 'c@example.com'])->map(fn (string $address) => EmailRecipient::factory()->sent()
            ->for(Contact::factory()->create(['email' => $address]))
            ->create([
                'email_id' => $this->recipient->email_id,
                'email' => $address,
                'provider_message_id' => 'resend-email-id-1',
            ]));
    });

    test('a delivery confirms every recipient of the message', function () {
        resendWebhook(resendEvent('email.delivered'))->assertJson(['status' => 'processed']);

        expect(EmailRecipient::where('status', RecipientStatus::Delivered)->count())->toBe(3)
            ->and(EmailEvent::where('provider', 'resend')->count())->toBe(3);
    });

    test('a bounce naming one address only affects that recipient', function () {
        resendWebhook(resendEvent('email.bounced', ['to' => ['B@example.com']]))->assertJson(['status' => 'processed']);

        expect(EmailRecipient::where('email', 'b@example.com')->sole()->status)->toBe(RecipientStatus::Bounced)
            ->and(Contact::where('email', 'b@example.com')->sole()->status())->toBe(ContactStatus::Suppressed)
            ->and($this->recipient->fresh()->status)->toBe(RecipientStatus::Sent);
    });

    test('a bounce that names no single recipient suppresses no one', function () {
        resendWebhook(resendEvent('email.bounced', ['to' => ['nobody@example.com']]))->assertJson(['status' => 'processed']);

        expect(EmailRecipient::where('status', RecipientStatus::Bounced)->exists())->toBeFalse()
            ->and(Contact::whereNotNull('suppressed_at')->exists())->toBeFalse()
            ->and(EmailEvent::where('provider', 'resend')->count())->toBe(3);
    });

    test('a redelivered webhook for a shared message is ignored', function () {
        resendWebhook(resendEvent('email.delivered'), 'msg_shared');
        resendWebhook(resendEvent('email.delivered'), 'msg_shared')->assertJson(['status' => 'duplicate']);

        expect(EmailEvent::where('provider', 'resend')->count())->toBe(3);
    });
});
