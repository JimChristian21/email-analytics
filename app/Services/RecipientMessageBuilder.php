<?php

namespace App\Services;

use App\Models\Email;
use App\Models\EmailRecipient;
use Illuminate\Support\Str;

/**
 * Turns an email + recipient into the final personalised content.
 */
class RecipientMessageBuilder
{
    public function __construct(
        private readonly TemplateRenderer $renderer,
        private readonly TrackingInjector $tracking,
    ) {}

    public function build(Email $email, EmailRecipient $recipient): RenderedEmail
    {
        $variables = $this->variablesFor($recipient);
        $unsubscribeUrl = $email->is_marketing ? route('unsubscribe.show', ['token' => $recipient->token]) : null;

        $html = $this->asDocument($this->renderer->renderHtml($email->html_body, $variables));

        if ($unsubscribeUrl !== null) {
            $html = $this->appendUnsubscribeFooter($html, $unsubscribeUrl);
        }

        return new RenderedEmail(
            subject: $this->renderer->renderSubject($email->subject, $variables),
            html: $html,
            trackedHtml: $this->tracking->inject($html, $recipient, $email->track_opens, $email->track_clicks),
            unsubscribeUrl: $unsubscribeUrl,
        );
    }

    /**
     * @return array<string, string>
     */
    private function variablesFor(EmailRecipient $recipient): array
    {
        if ($recipient->contact !== null) {
            return $recipient->contact->templateVariables();
        }

        // Contact deleted after dispatch: fall back to the stored snapshot.
        $name = (string) $recipient->name;

        return [
            'first_name' => Str::before($name, ' '),
            'last_name' => Str::contains($name, ' ') ? Str::after($name, ' ') : '',
            'email' => $recipient->email,
            'company' => '',
        ];
    }

    private function asDocument(string $html): string
    {
        if (stripos($html, '<html') !== false) {
            return $html;
        }

        return '<!DOCTYPE html><html><head><meta charset="utf-8">'
            .'<meta name="viewport" content="width=device-width, initial-scale=1"></head>'
            .'<body>'.$html.'</body></html>';
    }

    private function appendUnsubscribeFooter(string $html, string $url): string
    {
        $footer = '<p style="margin-top:32px;font-family:Arial,sans-serif;font-size:12px;color:#6b7280;">'
            .'You received this email because you are subscribed to our mailing list. '
            .'<a href="'.e($url).'" style="color:#6b7280;">Unsubscribe</a></p>';

        $position = strripos($html, '</body>');

        return $position === false ? $html.$footer : substr_replace($html, $footer, $position, 0);
    }
}
