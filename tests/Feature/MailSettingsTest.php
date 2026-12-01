<?php

use App\Enums\MailProvider;
use App\Mail\RecipientMessage;
use App\Models\MailSetting;
use App\Services\MailerFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => $this->user = signIn());

function smtpSettings(array $overrides = []): array
{
    return [
        'provider' => 'smtp',
        'host' => 'smtp.example.com',
        'port' => 587,
        'scheme' => 'smtp',
        'username' => 'user',
        'password' => 'super-secret',
        'from_name' => 'Me',
        'from_email' => 'me@example.com',
        'reply_to' => '',
        'track_opens' => true,
        'track_clicks' => false,
        'rate_limit_per_minute' => 30,
        'webhook_secret' => '',
        ...$overrides,
    ];
}

test('settings are saved with encrypted credentials', function () {
    $this->put(route('mail-settings.update'), smtpSettings())->assertSessionHasNoErrors();

    $settings = MailSetting::sole();
    expect($settings->credentials['password'])->toBe('super-secret')
        ->and($settings->track_clicks)->toBeFalse();

    $raw = DB::table('mail_settings')->value('credentials');
    expect($raw)->not->toContain('super-secret');
});

test('secrets are never sent to the browser', function () {
    $this->put(route('mail-settings.update'), smtpSettings(['webhook_secret' => 'whsec_abc']));

    $this->get(route('mail-settings.edit'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/Mail')
            ->where('settings.credentials.password_set', true)
            ->missing('settings.credentials.password')
            ->where('settings.webhook_secret_set', true))
        ->assertDontSee('super-secret')
        ->assertDontSee('whsec_abc');
});

test('a blank secret keeps the stored value', function () {
    $this->put(route('mail-settings.update'), smtpSettings());
    $this->put(route('mail-settings.update'), smtpSettings(['password' => '', 'host' => 'new.example.com']));

    $settings = MailSetting::sole();
    expect($settings->credentials['password'])->toBe('super-secret')
        ->and($settings->credentials['host'])->toBe('new.example.com');
});

test('resend requires an api key and builds a resend mailer', function () {
    $this->put(route('mail-settings.update'), smtpSettings(['provider' => 'resend']))
        ->assertSessionHasErrors('api_key');

    $this->put(route('mail-settings.update'), smtpSettings(['provider' => 'resend', 'api_key' => 're_test_123']))
        ->assertSessionHasNoErrors();

    $settings = MailSetting::sole();
    expect($settings->provider)->toBe(MailProvider::Resend)
        ->and($settings->mailerConfig())->toBe(['transport' => 'resend', 'key' => 're_test_123']);
});

test('header injection in the sender name is rejected', function () {
    $this->put(route('mail-settings.update'), smtpSettings(['from_name' => "Me\r\nBcc: x@example.com"]))
        ->assertSessionHasErrors('from_name');
});

test('the mailer factory uses the saved settings', function () {
    $this->put(route('mail-settings.update'), smtpSettings());

    app(MailerFactory::class)->make();

    expect(config('mail.mailers.'.MailerFactory::MAILER.'.host'))->toBe('smtp.example.com');
});

test('a test email can be sent to the signed-in user', function () {
    Mail::fake();

    $this->post(route('mail-settings.test-email'))->assertSessionHasNoErrors();

    Mail::assertSent(RecipientMessage::class, fn (RecipientMessage $mail) => $mail->hasTo($this->user->email));
});
