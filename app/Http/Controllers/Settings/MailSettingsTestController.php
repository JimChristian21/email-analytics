<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\MailSetting;
use App\Services\MailConnectionTester;
use App\Services\TestEmailSender;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Throwable;

class MailSettingsTestController extends Controller
{
    public function connection(MailConnectionTester $tester): RedirectResponse
    {
        $settings = MailSetting::current();

        if (! $settings->exists) {
            $this->toast('Save your settings before testing the connection.', 'warning');

            return back();
        }

        $result = $tester->test($settings);
        $this->toast($result['message'], $result['ok'] ? 'success' : 'error');

        return back();
    }

    public function email(Request $request, TestEmailSender $sender): RedirectResponse
    {
        $to = (string) $request->user()?->email;

        try {
            $sender->send($to, 'Email settings check', '<p>Your email settings are working.</p>');
        } catch (Throwable $e) {
            report($e);
            $this->toast('The test email could not be sent. Check your settings and try "Test connection".', 'error');

            return back();
        }

        $this->toast("Test email sent to {$to}.");

        return back();
    }
}
