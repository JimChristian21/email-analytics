<?php

namespace App\Http\Requests\Settings;

use App\Enums\MailProvider;
use App\Models\MailSetting;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MailSettingsRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $current = MailSetting::current();
        $hasResendKey = $current->exists && $current->provider === MailProvider::Resend
            && filled($current->credentials['api_key'] ?? null);

        $noLineBreaks = 'not_regex:/[\r\n]/';

        return [
            'provider' => ['required', Rule::enum(MailProvider::class)],
            'host' => ['exclude_unless:provider,smtp', 'required', 'string', 'max:255', $noLineBreaks],
            'port' => ['exclude_unless:provider,smtp', 'required', 'integer', 'between:1,65535'],
            'scheme' => ['exclude_unless:provider,smtp', 'required', 'in:smtp,smtps'],
            'username' => ['exclude_unless:provider,smtp', 'nullable', 'string', 'max:255', $noLineBreaks],
            'password' => ['exclude_unless:provider,smtp', 'nullable', 'string', 'max:255'],
            'api_key' => ['exclude_unless:provider,resend', $hasResendKey ? 'nullable' : 'required', 'string', 'max:255', 'starts_with:re_'],
            'from_name' => ['required', 'string', 'max:100', $noLineBreaks],
            'from_email' => ['required', 'email:rfc', 'max:255'],
            'reply_to' => ['nullable', 'email:rfc', 'max:255'],
            'track_opens' => ['boolean'],
            'track_clicks' => ['boolean'],
            'rate_limit_per_minute' => ['required', 'integer', 'between:1,1000'],
            'webhook_secret' => ['nullable', 'string', 'max:255', 'starts_with:whsec_'],
        ];
    }
}
