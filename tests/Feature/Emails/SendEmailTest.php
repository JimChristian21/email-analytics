<?php

use App\Enums\EmailStatus;
use App\Enums\RecipientStatus;
use App\Mail\RecipientMessage;
use App\Models\Contact;
use App\Models\ContactGroup;
use App\Models\Email;
use App\Models\EmailRecipient;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    signIn();
    Mail::fake();
    Storage::fake('local');
});

function composePayload(array $overrides = []): array
{
    return [
        'intent' => 'draft',
        'subject' => 'Hello {{first_name}}',
        'html_body' => '<p>Hi {{first_name}} at {{company}}, read <a href="https://example.com/post?a=1&amp;b=2">this</a>.</p>',
        'is_marketing' => true,
        'track_opens' => true,
        'track_clicks' => true,
        'contact_ids' => [],
        'group_ids' => [],
        ...$overrides,
    ];
}

test('a draft is saved with recipients and attachments', function () {
    $contact = Contact::factory()->create();
    $group = ContactGroup::factory()->create();

    $this->post(route('emails.store'), composePayload([
        'contact_ids' => [$contact->id],
        'group_ids' => [$group->id],
        'attachments' => [UploadedFile::fake()->create('report.pdf', 100, 'application/pdf')],
    ]))->assertSessionHasNoErrors();

    $email = Email::sole();
    expect($email->status)->toBe(EmailStatus::Draft)
        ->and($email->contacts()->pluck('contacts.id')->all())->toBe([$contact->id])
        ->and($email->groups()->pluck('contact_groups.id')->all())->toBe([$group->id])
        ->and($email->attachments)->toHaveCount(1);

    Storage::disk('local')->assertExists($email->attachments->first()->path);
    Mail::assertNothingSent();
});

test('dangerous attachment types are rejected', function () {
    $this->post(route('emails.store'), composePayload([
        'attachments' => [UploadedFile::fake()->create('shell.php', 1, 'application/x-php')],
    ]))->assertSessionHasErrors('attachments.0');
});

test('sending requires at least one recipient', function () {
    $this->post(route('emails.store'), composePayload(['intent' => 'send']))
        ->assertSessionHasErrors('recipients');
});

test('sending personalises content, skips suppressed contacts and deduplicates group members', function () {
    $group = ContactGroup::factory()->create();
    $ann = Contact::factory()->create(['email' => 'ann@example.com', 'first_name' => 'Ann', 'company' => 'Acme']);
    $bob = Contact::factory()->create(['email' => 'bob@example.com', 'first_name' => 'Bob']);
    $unsubscribed = Contact::factory()->unsubscribed()->create();
    $bounced = Contact::factory()->suppressed()->create();
    $group->contacts()->attach([$ann->id, $bob->id, $bounced->id]);

    $this->post(route('emails.store'), composePayload([
        'intent' => 'send',
        'contact_ids' => [$ann->id, $unsubscribed->id],
        'group_ids' => [$group->id],
    ]))->assertSessionHasNoErrors();

    $email = Email::sole();

    expect($email->status)->toBe(EmailStatus::Sent)
        ->and($email->recipients()->count())->toBe(4)
        ->and($email->recipients()->where('status', RecipientStatus::Sent)->count())->toBe(2)
        ->and($email->recipients()->where('status', RecipientStatus::Suppressed)->count())->toBe(2);

    Mail::assertSentCount(2);
    Mail::assertSent(RecipientMessage::class, fn (RecipientMessage $mail) => $mail->hasTo('ann@example.com')
        && $mail->subjectLine === 'Hello Ann'
        && str_contains($mail->body, 'Hi Ann at Acme'));
});

test('the stored copy excludes tracking while the sent message includes it', function () {
    $contact = Contact::factory()->create(['first_name' => 'Ann']);

    $this->post(route('emails.store'), composePayload(['intent' => 'send', 'contact_ids' => [$contact->id]]));

    $recipient = EmailRecipient::sole();

    expect($recipient->rendered_subject)->toBe('Hello Ann')
        ->and($recipient->rendered_html)->toContain('Hi Ann')
        ->and($recipient->rendered_html)->toContain('https://example.com/post?a=1&amp;b=2')
        ->and($recipient->rendered_html)->not->toContain('/t/o/')
        ->and($recipient->rendered_html)->toContain(route('unsubscribe.show', $recipient->token));

    Mail::assertSent(RecipientMessage::class, function (RecipientMessage $mail) use ($recipient) {
        $link = $recipient->message->links()->sole();

        return str_contains($mail->body, route('tracking.open', $recipient->token))
            && str_contains($mail->body, e(route('tracking.click', [$recipient->token, $link->token])))
            && ! str_contains($mail->body, 'href="https://example.com/post')
            && $link->url === 'https://example.com/post?a=1&b=2'
            && $mail->unsubscribeUrl === route('unsubscribe.show', $recipient->token);
    });
});

test('tracking and the unsubscribe link can be disabled', function () {
    $contact = Contact::factory()->create();

    $this->post(route('emails.store'), composePayload([
        'intent' => 'send',
        'contact_ids' => [$contact->id],
        'track_opens' => false,
        'track_clicks' => false,
        'is_marketing' => false,
    ]));

    Mail::assertSent(RecipientMessage::class, fn (RecipientMessage $mail) => ! str_contains($mail->body, '/t/o/')
        && ! str_contains($mail->body, '/t/c/')
        && $mail->unsubscribeUrl === null
        && ! str_contains($mail->body, 'Unsubscribe'));
});

test('attachments are sent as tracked download links, not attached files', function () {
    $contact = Contact::factory()->create();

    $this->post(route('emails.store'), composePayload([
        'intent' => 'send',
        'contact_ids' => [$contact->id],
        'attachments' => [UploadedFile::fake()->create('report.pdf', 10, 'application/pdf')],
    ]));

    $recipient = EmailRecipient::sole();
    $attachment = Email::sole()->attachments->sole();
    $downloadUrl = e(route('tracking.download', ['token' => $recipient->token, 'attachment' => $attachment->id]));

    Mail::assertSent(RecipientMessage::class, fn (RecipientMessage $mail) => $mail->attachments === [] && $mail->rawAttachments === []
        && str_contains($mail->body, 'href="'.$downloadUrl.'"')
        && str_contains($mail->body, 'report.pdf'));

    // The stored copy names the file but carries no download link.
    expect($recipient->rendered_html)->toContain('report.pdf')
        ->not->toContain('/t/d/');
});

test('attachment download links are included even with click tracking off', function () {
    $contact = Contact::factory()->create();

    $this->post(route('emails.store'), composePayload([
        'intent' => 'send',
        'track_clicks' => false,
        'contact_ids' => [$contact->id],
        'attachments' => [UploadedFile::fake()->create('report.pdf', 10, 'application/pdf')],
    ]));

    Mail::assertSent(RecipientMessage::class, fn (RecipientMessage $mail) => str_contains($mail->body, '/t/d/')
        && ! str_contains($mail->body, '/t/c/'));
});

test('sent emails can no longer be edited', function () {
    $email = Email::factory()->sent()->create();

    $this->get(route('emails.edit', $email))->assertRedirect(route('emails.show', $email));
    $this->put(route('emails.update', $email), composePayload())->assertForbidden();
});

test('deleting an email removes its attachment files', function () {
    $contact = Contact::factory()->create();
    $this->post(route('emails.store'), composePayload([
        'contact_ids' => [$contact->id],
        'attachments' => [UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')],
    ]));
    $email = Email::sole();
    $path = $email->attachments->first()->path;

    $this->delete(route('emails.destroy', $email))->assertRedirect(route('emails.index'));

    Storage::disk('local')->assertMissing($path);
    expect(Email::count())->toBe(0);
});

test('email pages render', function () {
    $email = Email::factory()->sent()->create();
    $recipient = EmailRecipient::factory()->sent()->for($email, 'message')->create(['rendered_html' => '<p>Stored</p>']);

    $this->get(route('emails.index'))->assertOk();
    $this->get(route('emails.create'))->assertOk();
    $this->get(route('emails.show', $email))->assertOk();
    $this->get(route('emails.recipients.show', [$email, $recipient]))->assertOk();

    $content = $this->get(route('emails.recipients.content', [$email, $recipient]))->assertOk();
    expect($content->headers->get('Content-Security-Policy'))->toStartWith('sandbox');
});

test('recipient routes are scoped to their email', function () {
    $recipient = EmailRecipient::factory()->sent()->create();
    $otherEmail = Email::factory()->sent()->create();

    $this->get(route('emails.recipients.show', [$otherEmail, $recipient]))->assertNotFound();
});
