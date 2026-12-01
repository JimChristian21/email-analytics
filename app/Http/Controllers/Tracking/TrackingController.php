<?php

namespace App\Http\Controllers\Tracking;

use App\Http\Controllers\Controller;
use App\Models\EmailLink;
use App\Models\EmailRecipient;
use App\Services\EngagementRecorder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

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
}
