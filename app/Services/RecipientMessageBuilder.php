<?php

namespace App\Services;

use App\Models\Email;
use App\Models\EmailAttachment;
use App\Models\EmailRecipient;
use App\Models\MailSetting;
use Illuminate\Support\Collection;
use Illuminate\Support\Number;
use Illuminate\Support\Str;

/**
 * Turns an email + recipient into the final personalised content.
 */
class RecipientMessageBuilder
{
    public function __construct(
        private readonly TemplateRenderer $renderer,
        private readonly TrackingInjector $tracking,
        private readonly LinkDomains $links,
    ) {}

    public function build(Email $email, EmailRecipient $recipient): RenderedEmail
    {
        $variables = $this->variablesFor($recipient);
        $unsubscribeUrl = $email->is_marketing ? route('unsubscribe.show', ['token' => $recipient->token]) : null;

        $body = $this->asDocument($this->renderer->renderHtml($email->html_body, $variables));

        // Attachments are not attached: the sent copy links each file to a
        // tracked download. The stored copy only names them, so previewing
        // it can never record a download.
        $html = $this->appendBlock($body, $this->attachmentList($email->attachments));
        $sendable = $this->appendBlock($body, $this->attachmentList($email->attachments, $recipient));

        if ($unsubscribeUrl !== null) {
            $footer = $this->unsubscribeFooter($unsubscribeUrl);
            $html = $this->appendBlock($html, $footer);
            $sendable = $this->appendBlock($sendable, $footer);
        }

        $base = $this->linkBase($email);

        return new RenderedEmail(
            subject: $this->renderer->renderSubject($email->subject, $variables),
            html: $html,
            trackedHtml: $this->links->rewrite($this->tracking->inject($sendable, $recipient, $email->track_opens, $email->track_clicks), $base),
            unsubscribeUrl: $unsubscribeUrl !== null ? $this->links->rewrite($unsubscribeUrl, $base) : null,
        );
    }

    /**
     * The one message of a shared (To/CC/BCC) email. Nobody's details fill
     * the variables, so they render empty. Tracking, when on, counts opens
     * and clicks for the email as a whole. A marketing email asks for
     * unsubscribe requests by reply, as one link can't tell recipients
     * apart. Attachments are not allowed on shared emails.
     */
    public function buildShared(Email $email): RenderedEmail
    {
        $variables = array_fill_keys(TemplateRenderer::VARIABLES, '');
        $html = $this->asDocument($this->renderer->renderHtml($email->html_body, $variables));

        if ($email->is_marketing) {
            $html = $this->appendBlock($html, '<p style="margin-top:32px;font-family:Arial,sans-serif;font-size:12px;color:#6b7280;">'
                .'To stop receiving these emails, reply with &ldquo;unsubscribe&rdquo;.</p>');
        }

        return new RenderedEmail(
            subject: $this->renderer->renderSubject($email->subject, $variables),
            html: $html,
            trackedHtml: $this->links->rewrite($this->tracking->injectShared($html, $email), $this->linkBase($email)),
            unsubscribeUrl: null,
        );
    }

    /**
     * The sender's own copy: the body as written (variables are left visible),
     * attachments named but not linked, no tracking and no unsubscribe link.
     */
    public function buildCopy(Email $email, int $recipientCount): string
    {
        $note = '<p style="margin:24px 0 0;padding:12px 16px;border-top:1px solid #e5e7eb;font-family:Arial,sans-serif;font-size:12px;color:#6b7280;">'
            .'Your copy of this email, sent to '.number_format($recipientCount).' '.e(Str::plural('recipient', $recipientCount)).'. '
            .'Variables such as {{first_name}} are filled in for each recipient. This copy is not tracked.</p>';

        $html = $this->appendBlock($this->asDocument($email->html_body), $this->attachmentList($email->attachments));

        return $this->links->rewrite($this->appendBlock($html, $note), $this->linkBase($email));
    }

    /**
     * The sending address decides the domain of every URL in the sent copy.
     */
    private function linkBase(Email $email): ?string
    {
        return $this->links->baseFor($email->from_email ?? MailSetting::current()->from_email);
    }

    /**
     * @param  Collection<int, EmailAttachment>  $attachments
     */
    private function attachmentList(Collection $attachments, ?EmailRecipient $recipient = null): string
    {
        if ($attachments->isEmpty()) {
            return '';
        }

        $items = $attachments->map(function (EmailAttachment $file) use ($recipient): string {
            $name = e($file->original_name);
            $size = '<span style="color:#6b7280;">('.e(Number::fileSize($file->size, precision: 1)).')</span>';

            if ($recipient === null) {
                return '<li style="margin:4px 0;">'.$name.' '.$size.'</li>';
            }

            $url = route('tracking.download', ['token' => $recipient->token, 'attachment' => $file->id]);

            return '<li style="margin:4px 0;"><a href="'.e($url).'" style="color:#2563eb;">'.$name.'</a> '.$size.'</li>';
        })->implode('');

        return '<div style="margin-top:24px;padding:16px;border:1px solid #e5e7eb;border-radius:8px;font-family:Arial,sans-serif;font-size:14px;color:#111827;">'
            .'<p style="margin:0 0 8px;font-weight:bold;">Attachments</p>'
            .'<ul style="margin:0;padding-left:20px;">'.$items.'</ul></div>';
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

    private function unsubscribeFooter(string $url): string
    {
        return '<p style="margin-top:32px;font-family:Arial,sans-serif;font-size:12px;color:#6b7280;">'
            .'You received this email because you are subscribed to our mailing list. '
            .'<a href="'.e($url).'" style="color:#6b7280;">Unsubscribe</a></p>';
    }

    /**
     * Inserts the block just before </body>.
     */
    private function appendBlock(string $html, string $block): string
    {
        if ($block === '') {
            return $html;
        }

        $position = strripos($html, '</body>');

        return $position === false ? $html.$block : substr_replace($html, $block, $position, 0);
    }
}
