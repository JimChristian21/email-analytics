<?php

namespace App\Services;

use App\Models\Document;
use App\Models\Email;
use App\Models\EmailLink;
use App\Models\EmailRecipient;
use Closure;
use Illuminate\Support\Str;

/**
 * Adds the open-tracking pixel and rewrites links to tracked redirect URLs.
 */
class TrackingInjector
{
    private const string ANCHOR_HREF = '/(<a\b[^>]*?\bhref\s*=\s*)(["\'])(.*?)\2/is';

    public function inject(string $html, EmailRecipient $recipient, bool $trackOpens, bool $trackClicks): string
    {
        if ($trackClicks) {
            $html = $this->rewriteLinks($html, $recipient->email_id, fn (EmailLink $link) => route('tracking.click', ['token' => $recipient->token, 'link' => $link->token]));
        }

        if ($trackOpens) {
            $html = $this->appendPixel($html, route('tracking.open', ['token' => $recipient->token]));
        }

        return $html;
    }

    /**
     * Tracking for a shared email: one pixel and one set of links for
     * everyone, keyed by the email's own token.
     */
    public function injectShared(string $html, Email $email): string
    {
        if (! $email->track_opens && ! $email->track_clicks) {
            return $html;
        }

        $token = $email->ensureTrackingToken();

        if ($email->track_clicks) {
            $html = $this->rewriteLinks($html, $email->id, fn (EmailLink $link) => route('tracking.shared.click', ['token' => $token, 'link' => $link->token]));
        }

        if ($email->track_opens) {
            $html = $this->appendPixel($html, route('tracking.shared.open', ['token' => $token]));
        }

        return $html;
    }

    /**
     * @param  Closure(EmailLink): string  $trackedUrl
     */
    private function rewriteLinks(string $html, int $emailId, Closure $trackedUrl): string
    {
        /** @var array<string, EmailLink> $links */
        $links = [];

        return (string) preg_replace_callback(self::ANCHOR_HREF, function (array $match) use ($emailId, $trackedUrl, &$links): string {
            $url = html_entity_decode(trim($match[3]), ENT_QUOTES | ENT_HTML5, 'UTF-8');

            if (! $this->isTrackable($url)) {
                return $match[0];
            }

            $links[$url] ??= $this->linkFor($emailId, $url);

            return $match[1].$match[2].e($trackedUrl($links[$url])).$match[2];
        }, $html);
    }

    private function appendPixel(string $html, string $pixelUrl): string
    {
        $pixel = sprintf(
            '<img src="%s" width="1" height="1" alt="" style="display:block;width:1px;height:1px;border:0;" />',
            e($pixelUrl),
        );

        $position = strripos($html, '</body>');

        return $position === false
            ? $html.$pixel
            : substr_replace($html, $pixel, $position, 0);
    }

    /**
     * Only absolute http(s) links are tracked; unsubscribe links and the
     * app's own tracking links (e.g. attachment downloads) never are.
     */
    private function isTrackable(string $url): bool
    {
        return preg_match('#^https?://#i', $url) === 1
            && ! str_starts_with($url, url('/unsubscribe/'))
            && ! str_starts_with($url, url('/t/'))
            && strlen($url) <= 2048;
    }

    private function linkFor(int $emailId, string $url): EmailLink
    {
        $document = $this->documentFor($url);

        return EmailLink::query()->createOrFirst(
            ['email_id' => $emailId, 'url_hash' => hash('sha256', $url)],
            [
                // A pasted share link redirects to the plain link, so the view
                // counts once (for the recipient), not also as a share open.
                'url' => $document?->publicUrl() ?? $url,
                'token' => Str::random(40),
                'document_id' => $document?->id,
            ],
        );
    }

    /**
     * Links to an uploaded document (its plain or share link) are tagged with
     * it, so clicks show up as views of that document.
     */
    private function documentFor(string $url): ?Document
    {
        foreach (['token' => url('/f').'/', 'share_token' => url('/s').'/'] as $column => $prefix) {
            if (! str_starts_with($url, $prefix)) {
                continue;
            }

            $token = strtok(substr($url, strlen($prefix)), '/?#');

            return $token === false ? null : Document::query()->where($column, $token)->first();
        }

        return null;
    }
}
