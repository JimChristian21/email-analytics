<?php

namespace App\Services;

use App\Models\MailSetting;
use Illuminate\Contracts\Mail\Mailer;
use Illuminate\Support\Facades\Mail;

/**
 * Builds the mailer from the settings stored in the database. When nothing
 * has been saved yet, the default mailer from config/mail.php is used
 * (e.g. Mailpit in local development).
 */
class MailerFactory
{
    public const string MAILER = 'app_settings';

    public function make(?MailSetting $settings = null): Mailer
    {
        $settings ??= MailSetting::current();

        if (! $settings->exists) {
            return Mail::mailer();
        }

        config(['mail.mailers.'.self::MAILER => $settings->mailerConfig()]);

        // Settings may have changed since a long-running worker built the mailer.
        Mail::purge(self::MAILER);

        return Mail::mailer(self::MAILER);
    }
}
