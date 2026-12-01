<?php

namespace App\Models;

use App\Enums\MailProvider;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Single-row table holding the sending configuration.
 *
 * @property int $id
 * @property MailProvider $provider
 * @property array<string, mixed>|null $credentials
 * @property string $from_name
 * @property string $from_email
 * @property string|null $reply_to
 * @property bool $track_opens
 * @property bool $track_clicks
 * @property int $rate_limit_per_minute
 * @property string|null $webhook_secret
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'provider', 'credentials', 'from_name', 'from_email', 'reply_to',
    'track_opens', 'track_clicks', 'rate_limit_per_minute', 'webhook_secret',
])]
#[Hidden(['credentials', 'webhook_secret'])]
class MailSetting extends Model
{
    /**
     * Returns the saved settings, or unsaved defaults derived from config/mail.php.
     */
    public static function current(): self
    {
        return self::query()->first() ?? new self([
            'provider' => MailProvider::Smtp,
            'from_name' => (string) config('mail.from.name'),
            'from_email' => (string) config('mail.from.address'),
            'track_opens' => true,
            'track_clicks' => true,
            'rate_limit_per_minute' => 60,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function mailerConfig(): array
    {
        return $this->provider->mailerConfig($this->credentials ?? []);
    }

    /**
     * Credentials safe to send to the browser: secrets are replaced by a
     * boolean flag telling whether a value is stored.
     *
     * @return array<string, mixed>
     */
    public function publicCredentials(): array
    {
        $credentials = $this->credentials ?? [];
        $public = [];

        foreach ($credentials as $key => $value) {
            if (in_array($key, $this->provider->secretKeys(), true)) {
                $public[$key.'_set'] = filled($value);

                continue;
            }

            $public[$key] = $value;
        }

        return $public;
    }

    protected function casts(): array
    {
        return [
            'provider' => MailProvider::class,
            'credentials' => 'encrypted:array',
            'webhook_secret' => 'encrypted',
            'track_opens' => 'boolean',
            'track_clicks' => 'boolean',
            'rate_limit_per_minute' => 'integer',
        ];
    }
}
