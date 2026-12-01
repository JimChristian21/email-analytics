<?php

use App\Enums\EmailEventType;
use App\Enums\RecipientStatus;
use App\Models\Email;
use App\Models\EmailEvent;
use App\Models\EmailRecipient;
use App\Services\AnalyticsService;
use Inertia\Testing\AssertableInertia as Assert;

function seedAnalytics(): Email
{
    $email = Email::factory()->sent()->create();
    $make = fn (array $attributes) => EmailRecipient::factory()->sent()->for($email, 'message')->create($attributes);

    $make(['status' => RecipientStatus::Delivered, 'delivered_at' => now(), 'opens_count' => 3, 'clicks_count' => 2]);
    $make(['status' => RecipientStatus::Delivered, 'delivered_at' => now(), 'opens_count' => 1]);
    $make(['status' => RecipientStatus::Sent]);
    $make(['status' => RecipientStatus::Bounced, 'bounced_at' => now()]);
    EmailRecipient::factory()->for($email, 'message')->create(['status' => RecipientStatus::Failed, 'failed_at' => now()]);
    EmailRecipient::factory()->for($email, 'message')->create(['status' => RecipientStatus::Suppressed]);

    return $email;
}

test('summary metrics distinguish totals, uniques and confirmed delivery', function () {
    seedAnalytics();

    $metrics = app(AnalyticsService::class)->summary(now()->subDay(), now()->addDay());

    expect($metrics)->toMatchArray([
        'sent' => 4,          // accepted by the provider
        'delivered' => 2,     // only provider-confirmed
        'bounced' => 1,
        'failed' => 1,
        'opens' => 4,
        'unique_opens' => 2,
        'clicks' => 2,
        'unique_clicks' => 1,
    ]);

    // Rates use (sent - bounced) = 3 as the denominator.
    expect($metrics['open_rate'])->toBe(round(2 / 3, 4))
        ->and($metrics['click_rate'])->toBe(round(1 / 3, 4))
        ->and($metrics['bounce_rate'])->toBe(0.25);
});

test('metrics are zero-safe when nothing was sent', function () {
    $metrics = app(AnalyticsService::class)->summary(now()->subDay(), now());

    expect($metrics['sent'])->toBe(0)->and($metrics['open_rate'])->toBe(0.0);
});

test('per-email metrics match the email', function () {
    $email = seedAnalytics();
    seedAnalytics(); // another email must not leak in

    $metrics = app(AnalyticsService::class)->forEmail($email);

    expect($metrics['sent'])->toBe(4)->and($metrics['unique_opens'])->toBe(2);
});

test('the daily series covers every day in the range', function () {
    $recipient = EmailRecipient::factory()->sent()->create();
    EmailEvent::create(['email_recipient_id' => $recipient->id, 'type' => EmailEventType::Opened, 'occurred_at' => now()]);

    $daily = app(AnalyticsService::class)->daily(now()->subDays(6)->startOfDay(), now()->endOfDay());

    expect($daily)->toHaveCount(7)
        ->and(end($daily))->toMatchArray(['date' => now()->toDateString(), 'sent' => 1, 'opens' => 1]);
});

test('dashboard and analytics pages render with a date filter', function () {
    signIn();
    seedAnalytics();

    $this->get(route('dashboard', ['from' => now()->subDays(7)->toDateString(), 'to' => now()->toDateString()]))
        ->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
            ->where('metrics.sent', 4)
            ->has('daily', 8)
            ->has('activity'));

    $this->get(route('analytics.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('analytics/Index')
            ->has('emails.data', 1)
            ->where('emails.data.0.opened_count', 2));
});

test('invalid date ranges are rejected', function () {
    signIn();

    $this->get(route('dashboard', ['from' => '2026-02-01', 'to' => '2026-01-01']))->assertSessionHasErrors('to');
});
