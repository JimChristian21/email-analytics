<?php

namespace App\Services;

use App\Models\Document;
use App\Models\EmailLink;
use App\Models\EmailRecipient;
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
            $html = $this->rewriteLinks($html, $recipient);
        }

        if ($trackOpens) {
            $html = $this->appendPixel($html, $recipient);
        }

        return $html;
    }

    private function rewriteLinks(string $html, EmailRecipient $recipient): string
    {
        /** @var array<string, EmailLink> $links */
        $links = [];

        return (string) preg_replace_callback(self::ANCHOR_HREF, function (array $match) use ($recipient, &$links): string {
            $url = html_entity_decode(trim($match[3]), ENT_QUOTES | ENT_HTML5, 'UTF-8');

            if (! $this->isTrackable($url)) {
                return $match[0];
            }

            $links[$url] ??= $this->linkFor($recipient->email_id, $url);

            $trackedUrl = route('tracking.click', ['token' => $recipient->token, 'link' => $links[$url]->token]);

            return $match[1].$match[2].e($trackedUrl).$match[2];
        }, $html);
    }

    private function appendPixel(string $html, EmailRecipient $recipient): string
    {
        $pixel = sprintf(
            '<img src="%s" width="1" height="1" alt="" style="display:block;width:1px;height:1px;border:0;" />',
            e(route('tracking.open', ['token' => $recipient->token])),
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
        return EmailLink::query()->createOrFirst(
            ['email_id' => $emailId, 'url_hash' => hash('sha256', $url)],
            ['url' => $url, 'token' => Str::random(40), 'document_id' => $this->documentId($url)],
        );
    }

    /**
     * Links to an uploaded document (documents.view) are tagged with it, so
     * clicks show up as views of that document.
     */
    private function documentId(string $url): ?int
    {
        $prefix = url('/f').'/';

        if (! str_starts_with($url, $prefix)) {
            return null;
        }

        $token = strtok(substr($url, strlen($prefix)), '/?#');

        if ($token === false) {
            return null;
        }

        $id = Document::query()->where('token', $token)->value('id');

        return is_int($id) ? $id : null;
    }
}
