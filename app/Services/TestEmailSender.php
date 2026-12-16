<?php

namespace App\Services;

use App\Mail\RecipientMessage;
use App\Models\MailSetting;
use Illuminate\Mail\Mailables\Address;

/**
 * Sends one-off test emails (settings check, template preview). Test emails
 * are never tracked and are not recorded in analytics.
 */
class TestEmailSender
{
    public function __construct(private readonly MailerFactory $mailers) {}

    public function send(string $to, string $subject, string $html, ?Address $sender = null): void
    {
        $settings = MailSetting::current();

        $this->mailers->make($settings)->send(
            new RecipientMessage(new Address($to), '[Test] '.$subject, $html, $settings, sender: $sender),
        );
    }
}
