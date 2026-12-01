<?php

namespace App\Http\Controllers\Settings;

use App\Actions\Settings\UpdateMailSettings;
use App\Enums\MailProvider;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\MailSettingsRequest;
use App\Models\MailSetting;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class MailSettingsController extends Controller
{
    public function edit(): Response
    {
        $settings = MailSetting::current();

        return Inertia::render('settings/Mail', [
            'settings' => [
                'configured' => $settings->exists,
                'provider' => $settings->provider,
                'credentials' => $settings->publicCredentials(),
                'from_name' => $settings->from_name,
                'from_email' => $settings->from_email,
                'reply_to' => $settings->reply_to,
                'track_opens' => $settings->track_opens,
                'track_clicks' => $settings->track_clicks,
                'rate_limit_per_minute' => $settings->rate_limit_per_minute,
                'webhook_secret_set' => filled($settings->webhook_secret),
            ],
            'providers' => array_map(
                fn (MailProvider $provider) => ['value' => $provider->value, 'label' => $provider->label()],
                MailProvider::cases(),
            ),
            'webhookUrl' => route('webhooks.resend'),
        ]);
    }

    public function update(MailSettingsRequest $request, UpdateMailSettings $update): RedirectResponse
    {
        $update->handle($request->validated());

        $this->toast('Mail settings saved.');

        return to_route('mail-settings.edit');
    }
}
