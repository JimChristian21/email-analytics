<?php

use App\Mail\RecipientMessage;
use App\Models\Contact;
use App\Models\Email;
use App\Models\EmailEvent;
use App\Models\EmailRecipient;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->user = signIn();
    Mail::fake();
    Storage::fake('local');
});

function copyPayload(array $overrides = []): array
{
    return [
        'intent' => 'send',
        'subject' => 'Hello {{first_name}}',
        'html_body' => '<p>Hi {{first_name}}, see <a href="https://example.com">this</a>.</p>',
        'is_marketing' => true,
        'track_opens' => true,
        'track_clicks' => true,
        'group_ids' => [],
        ...$overrides,
    ];
}

test('send me a copy delivers one untracked copy to the signed-in user', function () {
    $contacts = Contact::factory()->count(2)->create();

    $this->post(route('emails.store'), copyPayload([
        'contact_ids' => $contacts->pluck('id')->all(),
        'send_copy' => true,
        'from_email' => 'info@xtrastock.ca',
        'attachments' => [UploadedFile::fake()->create('specs.pdf', 10, 'application/pdf')],
    ]))->assertSessionHasNoErrors();

    expect(Email::sole()->copy_to)->toBe($this->user->email);

    Mail::assertSentCount(3);
    Mail::assertSent(RecipientMessage::class, fn (RecipientMessage $mail) => $mail->hasTo($this->user->email)
        && $mail->subjectLine === '[Copy] Hello {{first_name}}'
        && $mail->envelope()->from?->address === 'info@xtrastock.ca'
        && $mail->unsubscribeUrl === null
        && str_contains($mail->body, 'Hi {{first_name}}')
        && str_contains($mail->body, 'href="https://example.com"')
        && str_contains($mail->body, 'specs.pdf')
        && str_contains($mail->body, 'sent to 2 recipients')
        && ! str_contains($mail->body, '/t/o/')
        && ! str_contains($mail->body, '/t/c/')
        && ! str_contains($mail->body, '/t/d/'));

    // The copy is not a recipient and records nothing.
    expect(EmailRecipient::count())->toBe(2)
        ->and(EmailRecipient::where('email', $this->user->email)->exists())->toBeFalse()
        ->and(EmailEvent::whereNotIn('email_recipient_id', EmailRecipient::pluck('id'))->exists())->toBeFalse()
        ->and(EmailEvent::count())->toBe(2); // one "sent" event per real recipient
});

test('no copy is sent when the option is off', function () {
    $contact = Contact::factory()->create();

    $this->post(route('emails.store'), copyPayload(['contact_ids' => [$contact->id]]))->assertSessionHasNoErrors();

    expect(Email::sole()->copy_to)->toBeNull();
    Mail::assertSentCount(1);
    Mail::assertNotSent(RecipientMessage::class, fn (RecipientMessage $mail) => $mail->hasTo($this->user->email));
});

test('the copy address cannot be chosen from the form', function () {
    $this->post(route('emails.store'), copyPayload([
        'intent' => 'draft',
        'send_copy' => true,
        'copy_to' => 'someone-else@example.com',
    ]))->assertSessionHasNoErrors();

    expect(Email::sole()->copy_to)->toBe($this->user->email);
});

test('a scheduled email sends the copy when it is dispatched', function () {
    $contact = Contact::factory()->create();

    $this->post(route('emails.store'), copyPayload([
        'intent' => 'schedule',
        'scheduled_at' => now()->addMinutes(5)->toIso8601String(),
        'contact_ids' => [$contact->id],
        'send_copy' => true,
    ]))->assertSessionHasNoErrors();

    Mail::assertNothingSent();

    $this->travel(6)->minutes();
    $this->artisan('emails:dispatch-scheduled')->assertSuccessful();

    Mail::assertSent(RecipientMessage::class, fn (RecipientMessage $mail) => $mail->hasTo($this->user->email)
        && str_starts_with($mail->subjectLine, '[Copy] '));
});

test('the edit form shows whether a copy was requested', function () {
    $this->post(route('emails.store'), copyPayload(['intent' => 'draft', 'send_copy' => true]));

    $this->get(route('emails.edit', Email::sole()))
        ->assertInertia(fn (Assert $page) => $page->where('values.send_copy', true));
});
