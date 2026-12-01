<?php

namespace App\Services;

use App\Enums\MailProvider;
use App\Models\MailSetting;
use Illuminate\Mail\Mailer as LaravelMailer;
use Illuminate\Support\Str;
use Resend;
use Resend\Exceptions\ErrorException;
use Symfony\Component\Mailer\Transport\Smtp\SmtpTransport;
use Throwable;

/**
 * Verifies the saved provider credentials without sending an email.
 */
class MailConnectionTester
{
    public function __construct(private readonly MailerFactory $mailers) {}

    /**
     * @return array{ok: bool, message: string}
     */
    public function test(MailSetting $settings): array
    {
        try {
            match ($settings->provider) {
                MailProvider::Smtp => $this->testSmtp($settings),
                MailProvider::Resend => $this->testResend($settings),
            };
        } catch (Throwable $e) {
            report($e);

            return ['ok' => false, 'message' => $this->safeMessage($e, $settings)];
        }

        return ['ok' => true, 'message' => 'Connection successful.'];
    }

    private function testSmtp(MailSetting $settings): void
    {
        $mailer = $this->mailers->make($settings);
        $transport = $mailer instanceof LaravelMailer ? $mailer->getSymfonyTransport() : null;

        if (! $transport instanceof SmtpTransport) {
            throw new \RuntimeException('SMTP transport is not configured.');
        }

        $transport->start();
        $transport->stop();
    }

    private function testResend(MailSetting $settings): void
    {
        $key = $settings->credentials['api_key'] ?? null;

        if (! is_string($key) || $key === '') {
            throw new \RuntimeException('Resend API key is not set.');
        }

        try {
            Resend::client($key)->domains->list();
        } catch (ErrorException $e) {
            // Sending-only keys cannot list domains, but the key itself is valid.
            if (! str_contains(strtolower($e->getErrorType().' '.$e->getMessage()), 'restricted')) {
                throw $e;
            }
        }
    }

    /**
     * Error messages may echo credentials back; strip any secret values.
     */
    private function safeMessage(Throwable $e, MailSetting $settings): string
    {
        $message = $e->getMessage();

        foreach ($settings->provider->secretKeys() as $key) {
            $secret = $settings->credentials[$key] ?? null;

            if (is_string($secret) && $secret !== '') {
                $message = str_replace($secret, '********', $message);
            }
        }

        return 'Connection failed: '.Str::limit($message, 300);
    }
}
