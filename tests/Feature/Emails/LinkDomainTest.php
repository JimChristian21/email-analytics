<?php

use App\Mail\RecipientMessage;
use App\Mail\SharedMessage;
use App\Models\Contact;
use App\Models\Email;
use App\Models\EmailRecipient;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    config(['app.url' => 'http://localhost', 'links.domains' => ['xtrastock.ca' => 'https://go.xtrastock.ca']]);
    $this->user = signIn();
    Mail::fake();
});

function linkPayload(array $overrides = []): array
{
    return [
        'intent' => 'send',
        'subject' => 'Containers for sale',
        'html_body' => '<p><a href="http://localhost/email-assets/x/img.jpg"><img src="http://localhost/email-assets/x/img.jpg"></a> '
            .'<a href="https://example.com/specs">specs</a></p>',
        'is_marketing' => true,
        'track_opens' => true,
        'track_clicks' => true,
        ...$overrides,
    ];
}

test('emails from a link-domain sender show only that domain to recipients', function () {
    $contact = Contact::factory()->create();

    $this->post(route('emails.store'), linkPayload([
        'from_email' => 'info@xtrastock.ca',
        'contact_ids' => [$contact->id],
        'send_copy' => true,
    ]))->assertSessionHasNoErrors();

    Mail::assertSent(RecipientMessage::class, fn (RecipientMessage $mail) => $mail->hasTo($contact->email)
        && str_contains($mail->body, 'src="https://go.xtrastock.ca/email-assets/x/img.jpg"')
        && str_contains($mail->body, 'https://go.xtrastock.ca/t/o/')
        && str_contains($mail->body, 'https://go.xtrastock.ca/t/c/')
        && str_contains((string) $mail->unsubscribeUrl, 'https://go.xtrastock.ca/unsubscribe/')
        && ! str_contains($mail->body, 'http://localhost'));

    // The sender's own copy too.
    Mail::assertSent(RecipientMessage::class, fn (RecipientMessage $mail) => $mail->hasTo($this->user->email)
        && str_contains($mail->body, 'https://go.xtrastock.ca/email-assets/')
        && ! str_contains($mail->body, 'http://localhost'));

    // The stored copy (shown in the app) keeps the app's own URLs.
    expect(EmailRecipient::sole()->rendered_html)->toContain('http://localhost/email-assets/x/img.jpg');
});

test('emails from other senders keep the app domain', function () {
    $contact = Contact::factory()->create();

    $this->post(route('emails.store'), linkPayload(['contact_ids' => [$contact->id]]))->assertSessionHasNoErrors();

    Mail::assertSent(RecipientMessage::class, fn (RecipientMessage $mail) => str_contains($mail->body, rtrim(url('/'), '/').'/t/o/')
        && ! str_contains($mail->body, 'go.xtrastock.ca'));
});

test('shared emails from a link-domain sender use that domain', function () {
    $contact = Contact::factory()->create();

    $this->post(route('emails.store'), linkPayload([
        'delivery_mode' => 'shared',
        'from_email' => 'info@xtrastock.ca',
        'contact_ids' => [$contact->id],
    ]))->assertSessionHasNoErrors();

    Mail::assertSent(SharedMessage::class, fn (SharedMessage $mail) => str_contains($mail->body, 'https://go.xtrastock.ca/t/so/')
        && ! str_contains($mail->body, 'http://localhost'));
});

test('a link domain serves only public routes', function () {
    $this->get('https://go.xtrastock.ca/')->assertRedirect('https://xtrastock.ca');
    $this->get('https://go.xtrastock.ca/login')->assertNotFound();
    $this->get('https://go.xtrastock.ca/dashboard')->assertNotFound();
    $this->get('https://go.xtrastock.ca/emails')->assertNotFound();
    $this->get('https://go.xtrastock.ca/t/o/'.str_repeat('x', 64))->assertOk()->assertHeader('Content-Type', 'image/gif');
});

test('a tracked click on the link domain stays on that domain', function () {
    $contact = Contact::factory()->create();
    $this->post(route('emails.store'), linkPayload([
        'from_email' => 'info@xtrastock.ca',
        'contact_ids' => [$contact->id],
    ]))->assertSessionHasNoErrors();

    $recipient = EmailRecipient::sole();
    $image = Email::sole()->links()->where('url', 'http://localhost/email-assets/x/img.jpg')->sole();
    $external = Email::sole()->links()->where('url', 'https://example.com/specs')->sole();

    $this->get("https://go.xtrastock.ca/t/c/{$recipient->token}/{$image->token}")
        ->assertRedirect('https://go.xtrastock.ca/email-assets/x/img.jpg');
    $this->get("https://go.xtrastock.ca/t/c/{$recipient->token}/{$external->token}")
        ->assertRedirect('https://example.com/specs');
    expect($recipient->fresh()->clicks_count)->toBe(2);
});
