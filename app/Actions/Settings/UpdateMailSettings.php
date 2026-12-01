<?php

namespace App\Actions\Settings;

use App\Enums\MailProvider;
use App\Models\MailSetting;

class UpdateMailSettings
{
    /**
     * Saves the settings. Secret fields left blank keep their stored value
     * (the browser never receives the stored secrets).
     *
     * @param  array<string, mixed>  $data
     */
    public function handle(array $data): MailSetting
    {
        $settings = MailSetting::current();
        $provider = MailProvider::from((string) $data['provider']);
        $previous = $settings->exists && $settings->provider === $provider ? ($settings->credentials ?? []) : [];

        $credentials = match ($provider) {
            MailProvider::Smtp => [
                'host' => $data['host'],
                'port' => (int) $data['port'],
                'scheme' => $data['scheme'],
                'username' => $data['username'] ?? null,
                'password' => filled($data['password'] ?? null) ? $data['password'] : ($previous['password'] ?? null),
            ],
            MailProvider::Resend => [
                'api_key' => filled($data['api_key'] ?? null) ? $data['api_key'] : ($previous['api_key'] ?? null),
            ],
        };

        $settings->fill([
            'provider' => $provider,
            'credentials' => $credentials,
            'from_name' => $data['from_name'],
            'from_email' => $data['from_email'],
            'reply_to' => $data['reply_to'] ?? null,
            'track_opens' => (bool) ($data['track_opens'] ?? false),
            'track_clicks' => (bool) ($data['track_clicks'] ?? false),
            'rate_limit_per_minute' => (int) $data['rate_limit_per_minute'],
        ]);

        if (filled($data['webhook_secret'] ?? null)) {
            $settings->webhook_secret = (string) $data['webhook_secret'];
        }

        $settings->save();

        return $settings;
    }
}
