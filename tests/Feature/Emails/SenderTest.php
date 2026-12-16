<?php

use App\Mail\RecipientMessage;
use App\Models\Contact;
use App\Models\Email;
use App\Models\EmailTemplate;
use App\Models\MailSetting;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->user = signIn();
    Mail::fake();
});

function senderPayload(array $overrides = []): array
{
    return [
        'intent' => 'send',
        'subject' => 'Containers for sale',
        'html_body' => '<p>Hello</p>',
        'is_marketing' => true,
        'track_opens' => true,
        'track_clicks' => true,
        'group_ids' => [],
        ...$overrides,
    ];
}

test('an email with its own sender is sent from that address', function () {
    $contact = Contact::factory()->create();

    $this->post(route('emails.store'), senderPayload([
        'contact_ids' => [$contact->id],
        'from_name' => 'Xtra Stock',
        'from_email' => 'info@xtrastock.ca',
    ]))->assertSessionHasNoErrors();

    expect(Email::sole())->from_email->toBe('info@xtrastock.ca')->from_name->toBe('Xtra Stock');

    Mail::assertSent(RecipientMessage::class, function (RecipientMessage $mail) {
        $from = $mail->envelope()->from;

        return $from?->address === 'info@xtrastock.ca' && $from->name === 'Xtra Stock';
    });
});

test('an email without a sender uses the default from mail settings', function () {
    $contact = Contact::factory()->create();
    $default = MailSetting::current();

    $this->post(route('emails.store'), senderPayload(['contact_ids' => [$contact->id]]))->assertSessionHasNoErrors();

    expect(Email::sole()->sender())->toBeNull();

    Mail::assertSent(RecipientMessage::class, fn (RecipientMessage $mail) => $mail->envelope()->from?->address === $default->from_email
        && $mail->envelope()->from->name === $default->from_name);
});

test('a sender name without an address is not stored', function () {
    $this->post(route('emails.store'), senderPayload(['intent' => 'draft', 'from_name' => 'Xtra Stock']))
        ->assertSessionHasNoErrors();

    expect(Email::sole())->from_name->toBeNull()->from_email->toBeNull();
});

test('the sender is validated', function (array $input, string $error) {
    $this->post(route('emails.store'), senderPayload(['intent' => 'draft', ...$input]))
        ->assertSessionHasErrors($error);
})->with([
    'invalid address' => [['from_email' => 'not-an-email'], 'from_email'],
    'line break in name' => [['from_email' => 'info@xtrastock.ca', 'from_name' => "Xtra\r\nBcc: x@example.com"], 'from_name'],
]);

test('the settings reply-to only applies to the default sender', function () {
    $settings = new MailSetting(['from_name' => 'YDN', 'from_email' => 'info@ydnpowerfiles.com', 'reply_to' => 'replies@ydnpowerfiles.com']);
    $to = new Address('ann@example.com');

    $default = new RecipientMessage($to, 'Hi', '<p>Hi</p>', $settings);
    $custom = new RecipientMessage($to, 'Hi', '<p>Hi</p>', $settings, sender: new Address('info@xtrastock.ca'));

    expect($default->envelope()->from?->address)->toBe('info@ydnpowerfiles.com')
        ->and($default->envelope()->replyTo[0]->address)->toBe('replies@ydnpowerfiles.com')
        ->and($custom->envelope()->from?->address)->toBe('info@xtrastock.ca')
        ->and($custom->envelope()->replyTo)->toBe([]);
});

test('a template stores a sender that prefills new emails and its test send', function () {
    $this->post(route('templates.store'), [
        'name' => 'Mining Containers',
        'subject' => 'For sale',
        'from_name' => '',
        'from_email' => 'info@xtrastock.ca',
        'html_body' => '<p>Hello</p>',
    ])->assertSessionHasNoErrors();

    $template = EmailTemplate::sole();
    expect($template->from_email)->toBe('info@xtrastock.ca')->and($template->from_name)->toBeNull();

    $this->get(route('emails.create', ['template' => $template->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('values.from_email', 'info@xtrastock.ca')
            ->where('templates.0.from_email', 'info@xtrastock.ca')
            ->has('defaultSender.email'));

    $this->post(route('templates.test', $template))->assertSessionHasNoErrors();

    Mail::assertSent(RecipientMessage::class, fn (RecipientMessage $mail) => $mail->hasTo($this->user->email)
        && $mail->envelope()->from?->address === 'info@xtrastock.ca');
});

test('the email page shows the sender', function () {
    $email = Email::factory()->create(['from_email' => 'info@xtrastock.ca', 'from_name' => null]);

    $this->get(route('emails.show', $email))
        ->assertInertia(fn (Assert $page) => $page->where('sender', ['name' => null, 'email' => 'info@xtrastock.ca']));
});
