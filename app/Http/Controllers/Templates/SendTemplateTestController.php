<?php

namespace App\Http\Controllers\Templates;

use App\Http\Controllers\Controller;
use App\Models\EmailTemplate;
use App\Services\TemplateRenderer;
use App\Services\TestEmailSender;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Throwable;

class SendTemplateTestController extends Controller
{
    public function __invoke(Request $request, EmailTemplate $template, TemplateRenderer $renderer, TestEmailSender $sender): RedirectResponse
    {
        $to = (string) $request->user()?->email;
        $variables = $renderer->sampleVariables();

        try {
            $sender->send(
                $to,
                $renderer->renderSubject($template->subject, $variables),
                $renderer->renderHtml($template->html_body, $variables),
                $template->sender(),
            );
        } catch (Throwable $e) {
            report($e);
            $this->toast('The test email could not be sent. Check your mail settings.', 'error');

            return back();
        }

        $this->toast("Test email sent to {$to}.");

        return back();
    }
}
