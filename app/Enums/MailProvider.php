<?php

namespace App\Enums;

/**
 * Supported sending providers. Each case knows how to turn the stored
 * (encrypted) credentials into a Laravel mailer configuration array.
 */
enum MailProvider: string
{
    case Smtp = 'smtp';
    case Resend = 'resend';

    public function label(): string
    {
        return match ($this) {
            self::Smtp => 'SMTP',
            self::Resend => 'Resend',
        };
    }

    /**
     * @param  array<string, mixed>  $credentials
     * @return array<string, mixed>
     */
    public function mailerConfig(array $credentials): array
    {
        return match ($this) {
            self::Smtp => [
                'transport' => 'smtp',
                'scheme' => $credentials['scheme'] ?? 'smtp',
                'host' => $credentials['host'] ?? null,
                'port' => (int) ($credentials['port'] ?? 587),
                'username' => $credentials['username'] ?? null,
                'password' => $credentials['password'] ?? null,
                'timeout' => 30,
            ],
            self::Resend => [
                'transport' => 'resend',
                'key' => $credentials['api_key'] ?? null,
            ],
        };
    }

    /**
     * Credential keys that are secrets and must never leave the server.
     *
     * @return list<string>
     */
    public function secretKeys(): array
    {
        return match ($this) {
            self::Smtp => ['password'],
            self::Resend => ['api_key'],
        };
    }

    /**
     * Whether the provider can confirm delivery/bounces via webhooks.
     */
    public function supportsWebhooks(): bool
    {
        return $this === self::Resend;
    }
}
