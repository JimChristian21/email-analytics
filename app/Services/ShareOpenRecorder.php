<?php

namespace App\Services;

use App\Models\Document;
use App\Models\DocumentShareOpen;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Counts opens of a document's share link. Anonymous: it records when, not who.
 *
 * Not counted: link-preview bots and crawlers (chat apps fetch a link to build
 * its preview), HEAD and partial range requests, and repeat opens from the
 * same browser within REPEAT_WINDOW_MINUTES (reloads).
 */
class ShareOpenRecorder
{
    public const int REPEAT_WINDOW_MINUTES = 30;

    private const string BOT_PATTERN = '/bot|crawl|spider|slurp|preview|facebookexternalhit|facebookcatalog|whatsapp|telegram|slack|discord|skype|linkedin|pinterest|embedly|vkshare|bitlyurl|curl|wget|python|go-http|okhttp|java\/|headless|lighthouse|scanner|proofpoint|mimecast|barracuda/i';

    public function record(Document $document, Request $request): void
    {
        if (! $this->countable($request)) {
            return;
        }

        $ip = $request->ip();
        $userAgent = Str::limit((string) $request->userAgent(), 500, '');

        $isRepeat = DocumentShareOpen::query()
            ->where('document_id', $document->id)
            ->where('ip_address', $ip)
            ->where('user_agent', $userAgent)
            ->where('opened_at', '>=', now()->subMinutes(self::REPEAT_WINDOW_MINUTES))
            ->exists();

        if ($isRepeat) {
            return;
        }

        DocumentShareOpen::query()->create([
            'document_id' => $document->id,
            'ip_address' => $ip,
            'user_agent' => $userAgent,
            'opened_at' => now(),
        ]);
    }

    private function countable(Request $request): bool
    {
        if (! $request->isMethod('GET')) {
            return false;
        }

        $range = (string) $request->header('Range');

        if ($range !== '' && ! preg_match('/^bytes=0-/', $range)) {
            return false;
        }

        $userAgent = (string) $request->userAgent();

        return $userAgent !== '' && preg_match(self::BOT_PATTERN, $userAgent) !== 1;
    }
}
