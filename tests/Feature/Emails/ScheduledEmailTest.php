<?php

use App\Enums\EmailStatus;
use App\Mail\RecipientMessage;
use App\Models\Contact;
use App\Models\Email;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    signIn();
    Mail::fake();
});

test('an email can be scheduled for the future', function () {
    $contact = Contact::factory()->create();
    $at = now()->addDay()->startOfMinute();

    $this->post(route('emails.store'), [
        'intent' => 'schedule',
        'subject' => 'Later',
        'html_body' => '<p>Later</p>',
        'contact_ids' => [$contact->id],
        'scheduled_at' => $at->toIso8601String(),
    ])->assertSessionHasNoErrors();

    $email = Email::sole();
    expect($email->status)->toBe(EmailStatus::Scheduled)
        ->and($email->scheduled_at?->equalTo($at))->toBeTrue();

    Mail::assertNothingSent();
});

test('scheduling in the past is rejected', function () {
    $contact = Contact::factory()->create();

    $this->post(route('emails.store'), [
        'intent' => 'schedule',
        'subject' => 'Past',
        'html_body' => '<p>x</p>',
        'contact_ids' => [$contact->id],
        'scheduled_at' => now()->subHour()->toIso8601String(),
    ])->assertSessionHasErrors('scheduled_at');
});

test('the scheduler dispatches only due emails', function () {
    $contact = Contact::factory()->create();
    $due = Email::factory()->scheduled(now()->subMinute())->create();
    $due->contacts()->attach($contact);
    $future = Email::factory()->scheduled(now()->addHour())->create();
    $future->contacts()->attach($contact);

    $this->artisan('emails:dispatch-scheduled')->assertSuccessful();

    expect($due->fresh()?->status)->toBe(EmailStatus::Sent)
        ->and($future->fresh()?->status)->toBe(EmailStatus::Scheduled);

    Mail::assertSentCount(1);
});

test('running the scheduler twice never sends twice', function () {
    $contact = Contact::factory()->create();
    $email = Email::factory()->scheduled()->create();
    $email->contacts()->attach($contact);

    $this->artisan('emails:dispatch-scheduled');
    $this->artisan('emails:dispatch-scheduled');

    expect($email->recipients()->count())->toBe(1);
    Mail::assertSent(RecipientMessage::class, 1);
});

test('the scheduler is registered to run every minute', function () {
    $this->artisan('schedule:list')->expectsOutputToContain('emails:dispatch-scheduled');
});

test('a scheduled email can be cancelled back to a draft', function () {
    $email = Email::factory()->scheduled(now()->addDay())->create();

    $this->post(route('emails.cancel', $email))->assertRedirect(route('emails.show', $email));

    expect($email->fresh()?->status)->toBe(EmailStatus::Draft)
        ->and($email->fresh()?->scheduled_at)->toBeNull();
});
