<?php

use App\Enums\DeliveryMode;
use App\Enums\EmailEventType;
use App\Enums\EmailStatus;
use App\Enums\RecipientRole;
use App\Enums\RecipientStatus;
use App\Jobs\SendSharedEmail;
use App\Mail\RecipientMessage;
use App\Mail\SharedMessage;
use App\Models\Contact;
use App\Models\ContactGroup;
use App\Models\Email;
use App\Models\EmailRecipient;
use App\Models\SharedEmailEvent;
use Illuminate\Http\UploadedFile;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->user = signIn();
    Mail::fake();
    Storage::fake('local');
});

function sharedPayload(array $overrides = []): array
{
    return [
        'intent' => 'send',
        'delivery_mode' => 'shared',
        'subject' => 'Buyer Alert {{first_name}}',
        'html_body' => '<p>Hi {{first_name}}, read <a href="https://example.com/doc">this</a>.</p>',
        'is_marketing' => true,
        'track_opens' => true,
        'track_clicks' => true,
        ...$overrides,
    ];
}

/**
 * @param  array<int, Address>  $addresses
 * @return array<int, string>
 */
function addressList(array $addresses): array
{
    return collect($addresses)->map(fn (Address $address) => $address->address)->sort()->values()->all();
}

test('a shared email is one message addressed To, CC and BCC', function () {
    $toGroup = ContactGroup::factory()->create();
    $toContacts = Contact::factory()->count(2)->create();
    $toGroup->contacts()->attach($toContacts);
    $cc = Contact::factory()->create();
    $bcc = Contact::factory()->create();

    $this->post(route('emails.store'), sharedPayload([
        'from_email' => 'info@ydnpowerfiles.com',
        'group_ids' => [$toGroup->id],
        'cc_contact_ids' => [$cc->id],
        'bcc_contact_ids' => [$bcc->id],
        'send_copy' => true,
    ]))->assertSessionHasNoErrors();

    $email = Email::sole();
    expect($email->delivery_mode)->toBe(DeliveryMode::Shared)
        ->and($email->tracking_token)->toHaveLength(64)
        ->and($email->status)->toBe(EmailStatus::Sent);

    // One shared message plus the sender's own copy.
    Mail::assertSentCount(2);
    Mail::assertSent(SharedMessage::class, function (SharedMessage $mail) use ($toContacts, $cc, $bcc, $email) {
        $envelope = $mail->envelope();

        return addressList($envelope->to) === $toContacts->pluck('email')->sort()->values()->all()
            && addressList($envelope->cc) === [$cc->email]
            && addressList($envelope->bcc) === [$bcc->email]
            && $envelope->from?->address === 'info@ydnpowerfiles.com'
            && $mail->subjectLine === 'Buyer Alert'
            && str_contains($mail->body, 'reply with &ldquo;unsubscribe&rdquo;')
            // One pixel and one set of links for everyone, keyed by the email.
            && str_contains($mail->body, '/t/so/'.$email->tracking_token)
            && str_contains($mail->body, '/t/sc/'.$email->tracking_token.'/')
            && ! str_contains($mail->body, 'href="https://example.com/doc"')
            && ! str_contains($mail->body, '/t/o/')
            && $mail->headers()->text['List-Unsubscribe'] === '<mailto:info@ydnpowerfiles.com?subject=unsubscribe>';
    });
    Mail::assertSent(RecipientMessage::class, fn (RecipientMessage $mail) => $mail->hasTo($this->user->email)
        && str_contains($mail->body, 'sent to 4 recipients'));

    $recipients = EmailRecipient::orderBy('id')->get();
    expect($recipients)->toHaveCount(4)
        ->and($recipients->every(fn (EmailRecipient $r) => $r->status === RecipientStatus::Sent))->toBeTrue()
        ->and($recipients->where('role', RecipientRole::To))->toHaveCount(2)
        ->and($recipients->firstWhere('email', $cc->email)->role)->toBe(RecipientRole::Cc)
        ->and($recipients->firstWhere('email', $bcc->email)->role)->toBe(RecipientRole::Bcc)
        ->and($recipients->every(fn (EmailRecipient $r) => str_contains((string) $r->rendered_html, 'example.com/doc')))->toBeTrue();
});

test('a contact picked in several fields is sent once in the most visible one', function () {
    $contact = Contact::factory()->create();
    $group = ContactGroup::factory()->create();
    $group->contacts()->attach($contact);

    $this->post(route('emails.store'), sharedPayload([
        'cc_group_ids' => [$group->id],
        'contact_ids' => [$contact->id],
        'bcc_contact_ids' => [$contact->id],
    ]))->assertSessionHasNoErrors();

    expect(EmailRecipient::sole()->role)->toBe(RecipientRole::To);
    Mail::assertSent(SharedMessage::class, fn (SharedMessage $mail) => addressList($mail->envelope()->to) === [$contact->email]
        && $mail->envelope()->cc === [] && $mail->envelope()->bcc === []);
});

test('unsubscribed contacts are left out of a shared email', function () {
    $to = Contact::factory()->create();
    $gone = Contact::factory()->create(['unsubscribed_at' => now()]);

    $this->post(route('emails.store'), sharedPayload([
        'contact_ids' => [$to->id],
        'cc_contact_ids' => [$gone->id],
    ]))->assertSessionHasNoErrors();

    expect(EmailRecipient::where('email', $gone->email)->sole()->status)->toBe(RecipientStatus::Suppressed);
    Mail::assertSent(SharedMessage::class, fn (SharedMessage $mail) => $mail->envelope()->cc === []);
});

test('a shared email needs a To recipient', function () {
    $cc = Contact::factory()->create();

    $this->post(route('emails.store'), sharedPayload(['cc_contact_ids' => [$cc->id]]))
        ->assertSessionHasErrors(['recipients' => 'Choose at least one To contact or group.']);

    Mail::assertNothingSent();
});

test('a shared email cannot have attachments', function () {
    $to = Contact::factory()->create();

    $this->post(route('emails.store'), sharedPayload([
        'contact_ids' => [$to->id],
        'attachments' => [UploadedFile::fake()->create('specs.pdf', 10, 'application/pdf')],
    ]))->assertSessionHasErrors('attachments');
});

test('a shared email is limited to 50 addresses', function () {
    $group = ContactGroup::factory()->create();
    $group->contacts()->attach(Contact::factory()->count(51)->create());

    $this->post(route('emails.store'), sharedPayload(['group_ids' => [$group->id]]))
        ->assertSessionHasErrors('recipients');
});

test('CC and BCC are ignored for individual emails', function () {
    $to = Contact::factory()->create();
    $cc = Contact::factory()->create();

    $this->post(route('emails.store'), sharedPayload([
        'delivery_mode' => 'individual',
        'contact_ids' => [$to->id],
        'cc_contact_ids' => [$cc->id],
    ]))->assertSessionHasNoErrors();

    $email = Email::sole();
    expect($email->delivery_mode)->toBe(DeliveryMode::Individual)
        ->and($email->track_opens)->toBeTrue()
        ->and($email->contacts()->pluck('contacts.id')->all())->toBe([$to->id]);
    Mail::assertSentCount(1);
    Mail::assertSent(RecipientMessage::class, fn (RecipientMessage $mail) => $mail->hasTo($to->email));
});

test('a shared send interrupted mid-send is never repeated', function () {
    Queue::fake();
    $to = Contact::factory()->create();

    $this->post(route('emails.store'), sharedPayload(['contact_ids' => [$to->id]]))->assertSessionHasNoErrors();
    Queue::assertPushed(SendSharedEmail::class, 1);

    // A worker claimed the recipients, then died before recording the result.
    EmailRecipient::query()->update(['status' => RecipientStatus::Sending]);

    app()->call([new SendSharedEmail(Email::sole()->id), 'handle']);

    Mail::assertNothingSent();
    expect(EmailRecipient::sole()->status)->toBe(RecipientStatus::Failed)
        ->and(Email::sole()->status)->toBe(EmailStatus::Sent);
});

test('the edit form returns recipients per field', function () {
    $to = Contact::factory()->create();
    $cc = Contact::factory()->create();
    $group = ContactGroup::factory()->create();

    $this->post(route('emails.store'), sharedPayload([
        'intent' => 'draft',
        'contact_ids' => [$to->id],
        'cc_contact_ids' => [$cc->id],
        'bcc_group_ids' => [$group->id],
    ]))->assertSessionHasNoErrors();

    $this->get(route('emails.edit', Email::sole()))
        ->assertInertia(fn (Assert $page) => $page
            ->where('values.delivery_mode', 'shared')
            ->where('values.contacts.0.id', $to->id)
            ->where('values.cc_contacts.0.id', $cc->id)
            ->where('values.bcc_group_ids', [$group->id])
            ->where('values.group_ids', [])
            ->etc());
});

test('opens and clicks of a shared email are counted for the email as a whole', function () {
    $to = Contact::factory()->create();

    $this->post(route('emails.store'), sharedPayload(['contact_ids' => [$to->id]]))->assertSessionHasNoErrors();

    $email = Email::sole();
    $link = $email->links()->sole();

    $this->get(route('tracking.shared.open', ['token' => $email->tracking_token]))->assertOk()->assertHeader('Content-Type', 'image/gif');
    $this->get(route('tracking.shared.open', ['token' => $email->tracking_token]))->assertOk();
    $this->get(route('tracking.shared.click', ['token' => $email->tracking_token, 'link' => $link->token]))
        ->assertRedirect('https://example.com/doc');

    expect(SharedEmailEvent::where('type', EmailEventType::Opened)->count())->toBe(2)
        ->and(SharedEmailEvent::where('type', EmailEventType::Clicked)->sole()->email_link_id)->toBe($link->id)
        // Per-recipient stats stay untouched: nobody can be told apart.
        ->and(EmailRecipient::sole()->opens_count)->toBe(0)
        ->and(EmailRecipient::sole()->clicks_count)->toBe(0);

    $this->get(route('emails.show', $email))
        ->assertInertia(fn (Assert $page) => $page
            ->where('sharedEngagement.opens', 2)
            ->where('sharedEngagement.clicks', 1)
            ->where('sharedEngagement.links.0.url', 'https://example.com/doc')
            ->where('sharedEngagement.links.0.clicks', 1)
            ->etc());
});

test('shared tracking links only redirect to the email\'s own stored links', function () {
    $to = Contact::factory()->create();
    $this->post(route('emails.store'), sharedPayload(['contact_ids' => [$to->id]]))->assertSessionHasNoErrors();
    $email = Email::sole();

    $this->get(route('tracking.shared.click', ['token' => $email->tracking_token, 'link' => str_repeat('x', 40)]))->assertNotFound();
    $this->get(route('tracking.shared.click', ['token' => str_repeat('y', 64), 'link' => $email->links()->sole()->token]))->assertNotFound();
    $this->get(route('tracking.shared.open', ['token' => str_repeat('y', 64)]))->assertOk();

    expect(SharedEmailEvent::count())->toBe(0);
});

test('a shared email sent without tracking has no pixel or tracked links', function () {
    $to = Contact::factory()->create();

    $this->post(route('emails.store'), sharedPayload([
        'contact_ids' => [$to->id],
        'track_opens' => false,
        'track_clicks' => false,
    ]))->assertSessionHasNoErrors();

    expect(Email::sole()->tracking_token)->toBeNull();
    Mail::assertSent(SharedMessage::class, fn (SharedMessage $mail) => str_contains($mail->body, 'href="https://example.com/doc"')
        && ! str_contains($mail->body, '/t/s'));
});
