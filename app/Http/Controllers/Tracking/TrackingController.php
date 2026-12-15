<?php

namespace App\Http\Controllers\Tracking;

use App\Http\Controllers\Controller;
use App\Models\EmailAttachment;
use App\Models\EmailLink;
use App\Models\EmailRecipient;
use App\Services\EngagementRecorder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Public endpoints hit by recipients' mail clients.
 */
class TrackingController extends Controller
{
    /** 1x1 transparent GIF. */
    private const string PIXEL = 'R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';

    public function __construct(private readonly EngagementRecorder $recorder) {}

    /**
     * Always returns the pixel, even for unknown tokens, so the endpoint
     * reveals nothing about which tokens are valid.
     */
    public function open(Request $request, string $token): Response
    {
        $recipient = EmailRecipient::query()->where('token', $token)->first();

        if ($recipient !== null && $recipient->sent_at !== null) {
            $this->recorder->recordOpen($recipient, $request);
        }

        return new Response((string) base64_decode(self::PIXEL), 200, [
            'Content-Type' => 'image/gif',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
            'Expires' => '0',
        ]);
    }

    /**
     * Redirects only to the URL stored for this email, never to user input,
     * so the endpoint cannot be abused as an open redirect.
     */
    public function click(Request $request, string $token, string $link): RedirectResponse
    {
        $recipient = EmailRecipient::query()->where('token', $token)->firstOrFail();

        $emailLink = EmailLink::query()
            ->where('email_id', $recipient->email_id)
            ->where('token', $link)
            ->firstOrFail();

        $this->recorder->recordClick($recipient, $emailLink, $request);

        return redirect()->away($emailLink->url);
    }

    /**
     * Serves an attachment of the recipient's email from the private disk.
     * Only attachments belonging to that email are reachable, and the
     * download is recorded as a click when click tracking is on.
     */
    public function download(Request $request, string $token, int $attachment): StreamedResponse
    {
        $recipient = EmailRecipient::query()->with('message')->where('token', $token)->firstOrFail();

        $file = EmailAttachment::query()
            ->where('email_id', $recipient->email_id)
            ->whereKey($attachment)
            ->firstOrFail();

        $disk = Storage::disk(EmailAttachment::DISK);
        abort_unless($disk->exists($file->path), 404);

        if ($recipient->sent_at !== null && $recipient->message->track_clicks) {
            $this->recorder->recordDownload($recipient, $file, $request);
        }

        return $disk->download($file->path, $file->original_name, [
            'Content-Type' => $file->mime_type,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
