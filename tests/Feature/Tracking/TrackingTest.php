<?php

use App\Enums\ContactStatus;
use App\Enums\EmailEventType;
use App\Models\Contact;
use App\Models\Email;
use App\Models\EmailAttachment;
use App\Models\EmailEvent;
use App\Models\EmailLink;
use App\Models\EmailRecipient;
use Illuminate\Support\Facades\Storage;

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

function attachmentFor(Email $email, string $name = 'report.pdf'): EmailAttachment
{
    $path = 'attachments/'.$email->id.'/'.$name;
    Storage::disk(EmailAttachment::DISK)->put($path, 'file-contents');

    return $email->attachments()->create([
        'path' => $path,
        'original_name' => $name,
        'mime_type' => 'application/pdf',
        'size' => 13,
    ]);
}

test('attachment downloads serve the file and are recorded as clicks', function () {
    Storage::fake(EmailAttachment::DISK);
    $recipient = sentRecipient();
    $attachment = attachmentFor($recipient->message);

    $response = $this->get(route('tracking.download', [$recipient->token, $attachment->id]))
        ->assertOk()
        ->assertDownload('report.pdf')
        ->assertHeader('X-Content-Type-Options', 'nosniff');
    expect($response->streamedContent())->toBe('file-contents');

    $recipient->refresh();
    $event = EmailEvent::where('type', EmailEventType::Clicked)->sole();
    expect($recipient->clicks_count)->toBe(1)
        ->and($recipient->first_clicked_at)->not->toBeNull()
        ->and($event->email_attachment_id)->toBe($attachment->id)
        ->and($event->email_link_id)->toBeNull();
});

test('the email page shows downloads per attachment and splits link clicks from downloads', function () {
    Storage::fake(EmailAttachment::DISK);
    $alice = sentRecipient();
    $email = $alice->message;
    $bob = EmailRecipient::factory()->sent()->for($email, 'message')->create();
    $report = attachmentFor($email);
    $unopened = attachmentFor($email, 'price-list.pdf');
    $link = EmailLink::create([
        'email_id' => $email->id,
        'url' => 'https://example.com/landing',
        'url_hash' => hash('sha256', 'https://example.com/landing'),
        'token' => 'link-token-456',
    ]);

    $this->get(route('tracking.download', [$alice->token, $report->id]))->assertOk();
    $this->get(route('tracking.download', [$alice->token, $report->id]))->assertOk();
    $this->get(route('tracking.download', [$bob->token, $report->id]))->assertOk();
    $this->get(route('tracking.click', [$alice->token, $link->token]))->assertRedirect();

    signIn();
    $this->get(route('emails.show', $email))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where("attachmentDownloads.{$report->id}", ['downloads' => 3, 'recipients' => 2])
            ->where("attachmentDownloads.{$unopened->id}", ['downloads' => 0, 'recipients' => 0])
            ->where('recipients.data.0.id', $alice->id)
            ->where('recipients.data.0.clicks_count', 3)
            ->where('recipients.data.0.link_clicks_count', 1)
            ->where('recipients.data.0.downloads_count', 2)
            ->where('recipients.data.1.link_clicks_count', 0)
            ->where('recipients.data.1.downloads_count', 1));
});

test('downloads are served but not recorded when click tracking is off', function () {
    Storage::fake(EmailAttachment::DISK);
    $recipient = sentRecipient();
    $recipient->message->update(['track_clicks' => false]);
    $attachment = attachmentFor($recipient->message);

    $this->get(route('tracking.download', [$recipient->token, $attachment->id]))->assertOk();

    expect(EmailEvent::count())->toBe(0)
        ->and($recipient->fresh()->clicks_count)->toBe(0);
});

test('only attachments of the recipient\'s own email can be downloaded', function () {
    Storage::fake(EmailAttachment::DISK);
    $recipient = sentRecipient();
    $foreign = attachmentFor(Email::factory()->sent()->create(), 'secret.pdf');

    $this->get(route('tracking.download', [$recipient->token, $foreign->id]))->assertNotFound();
    $this->get(route('tracking.download', [str_repeat('x', 64), $foreign->id]))->assertNotFound();

    expect(EmailEvent::count())->toBe(0);
});

test('a missing attachment file returns 404 and records nothing', function () {
    Storage::fake(EmailAttachment::DISK);
    $recipient = sentRecipient();
    $attachment = attachmentFor($recipient->message);
    Storage::disk(EmailAttachment::DISK)->delete($attachment->path);

    $this->get(route('tracking.download', [$recipient->token, $attachment->id]))->assertNotFound();

    expect(EmailEvent::count())->toBe(0);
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
