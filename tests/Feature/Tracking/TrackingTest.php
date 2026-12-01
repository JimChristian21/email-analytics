<?php

use App\Enums\ContactStatus;
use App\Enums\EmailEventType;
use App\Models\Contact;
use App\Models\Email;
use App\Models\EmailEvent;
use App\Models\EmailLink;
use App\Models\EmailRecipient;

function sentRecipient(): EmailRecipient
{
    $contact = Contact::factory()->create();

    return EmailRecipient::factory()->sent()->for($contact)->create(['email' => $contact->email]);
}

test('the open pixel records every open but counts the recipient once as unique', function () {
    $recipient = sentRecipient();

    $this->get(route('tracking.open', $recipient->token))
        ->assertOk()
        ->assertHeader('Content-Type', 'image/gif');
    $this->get(route('tracking.open', $recipient->token));

    $recipient->refresh();
    expect($recipient->opens_count)->toBe(2)
        ->and($recipient->first_opened_at)->not->toBeNull()
        ->and(EmailEvent::where('type', EmailEventType::Opened)->count())->toBe(2);
});

test('unknown tokens still get a pixel but record nothing', function () {
    $this->get(route('tracking.open', str_repeat('x', 64)))->assertOk()->assertHeader('Content-Type', 'image/gif');

    expect(EmailEvent::count())->toBe(0);
});

test('clicks redirect to the stored url and are recorded', function () {
    $recipient = sentRecipient();
    $link = EmailLink::create([
        'email_id' => $recipient->email_id,
        'url' => 'https://example.com/landing',
        'url_hash' => hash('sha256', 'https://example.com/landing'),
        'token' => 'link-token-123',
    ]);

    $this->get(route('tracking.click', [$recipient->token, $link->token]))
        ->assertRedirect('https://example.com/landing');

    $recipient->refresh();
    expect($recipient->clicks_count)->toBe(1)
        ->and($recipient->first_clicked_at)->not->toBeNull()
        ->and(EmailEvent::where('type', EmailEventType::Clicked)->sole()->email_link_id)->toBe($link->id);
});

test('the click endpoint cannot be used as an open redirect', function () {
    $recipient = sentRecipient();
    $otherEmail = Email::factory()->sent()->create();
    $foreignLink = EmailLink::create([
        'email_id' => $otherEmail->id,
        'url' => 'https://evil.example',
        'url_hash' => hash('sha256', 'https://evil.example'),
        'token' => 'foreign-token',
    ]);

    $this->get(route('tracking.click', [$recipient->token, $foreignLink->token]))->assertNotFound();
    $this->get('/t/c/'.$recipient->token.'/https%3A%2F%2Fevil.example')->assertNotFound();
});

test('visiting the unsubscribe link does not unsubscribe (protects against link scanners)', function () {
    $recipient = sentRecipient();

    $this->get(route('unsubscribe.show', $recipient->token))->assertOk();

    expect($recipient->contact?->fresh()?->status())->toBe(ContactStatus::Subscribed);
});

test('confirming unsubscribes the contact once', function () {
    $recipient = sentRecipient();

    $this->post(route('unsubscribe.store', $recipient->token), [], ['X-Inertia' => 'true'])->assertOk();
    $this->post(route('unsubscribe.store', $recipient->token), [], ['X-Inertia' => 'true']);

    expect($recipient->contact?->fresh()?->status())->toBe(ContactStatus::Unsubscribed)
        ->and(EmailEvent::where('type', EmailEventType::Unsubscribed)->count())->toBe(1);
});

test('one-click unsubscribe from mail clients works without a CSRF token', function () {
    $recipient = sentRecipient();

    $this->post(route('unsubscribe.store', $recipient->token), ['List-Unsubscribe' => 'One-Click'])
        ->assertOk();

    expect($recipient->contact?->fresh()?->unsubscribed_at)->not->toBeNull();
});

test('invalid unsubscribe tokens return 404', function () {
    $this->get(route('unsubscribe.show', 'invalid'))->assertNotFound();
    $this->post(route('unsubscribe.store', 'invalid'))->assertNotFound();
});
