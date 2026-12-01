<?php

use App\Actions\Emails\DispatchEmail;
use App\Enums\RecipientStatus;
use App\Jobs\SendRecipientEmail;
use App\Mail\RecipientMessage;
use App\Models\Contact;
use App\Models\Email;
use App\Models\EmailRecipient;
use Illuminate\Queue\Middleware\RateLimited;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Symfony\Component\Mailer\Exception\TransportException;

beforeEach(fn () => Mail::fake());

function pendingRecipient(): EmailRecipient
{
    $email = Email::factory()->create(['status' => 'sending']);
    $contact = Contact::factory()->create();

    return EmailRecipient::factory()->for($email, 'message')->for($contact)->create([
        'email' => $contact->email,
    ]);
}

test('a retried job does not send the same email twice', function () {
    $recipient = pendingRecipient();

    dispatch_sync(new SendRecipientEmail($recipient->id));
    dispatch_sync(new SendRecipientEmail($recipient->id));

    Mail::assertSent(RecipientMessage::class, 1);
    expect($recipient->fresh()?->status)->toBe(RecipientStatus::Sent);
});

test('a recipient left in "sending" by a crashed worker is marked failed, not resent', function () {
    $recipient = pendingRecipient();
    $recipient->update(['status' => RecipientStatus::Sending]);

    dispatch_sync(new SendRecipientEmail($recipient->id));

    Mail::assertNothingSent();
    expect($recipient->fresh()?->status)->toBe(RecipientStatus::Failed)
        ->and($recipient->fresh()?->error)->toContain('interrupted');
});

test('a transport error releases the recipient for retry and final failure marks it failed', function () {
    $recipient = pendingRecipient();
    Mail::shouldReceive('mailer')->andThrow(new TransportException('Connection refused'));

    $job = new SendRecipientEmail($recipient->id);

    expect(fn () => app()->call([$job, 'handle']))->toThrow(TransportException::class);
    expect($recipient->fresh()?->status)->toBe(RecipientStatus::Pending);

    $job->failed(new TransportException('Connection refused'));

    expect($recipient->fresh()?->status)->toBe(RecipientStatus::Failed)
        ->and($recipient->fresh()?->message->status->value)->toBe('sent');
});

test('dispatching the same email twice only creates recipients once', function () {
    Queue::fake();
    $email = Email::factory()->create();
    $email->contacts()->attach(Contact::factory()->count(2)->create());

    $dispatch = app(DispatchEmail::class);

    expect($dispatch->handle($email))->toBeTrue()
        ->and($dispatch->handle($email))->toBeFalse()
        ->and($email->recipients()->count())->toBe(2);

    Queue::assertPushed(SendRecipientEmail::class, 2);
});

test('a contact who unsubscribed after dispatch is skipped at send time', function () {
    $recipient = pendingRecipient();
    $recipient->contact?->unsubscribe();

    dispatch_sync(new SendRecipientEmail($recipient->id));

    Mail::assertNothingSent();
    expect($recipient->fresh()?->status)->toBe(RecipientStatus::Suppressed);
});

test('send jobs are rate limited', function () {
    $middleware = (new SendRecipientEmail(1))->middleware();

    expect($middleware[0])->toBeInstanceOf(RateLimited::class);
});
