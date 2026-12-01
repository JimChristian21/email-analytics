<?php

namespace App\Http\Controllers\Tracking;

use App\Http\Controllers\Controller;
use App\Models\EmailRecipient;
use App\Services\EngagementRecorder;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * GET only shows a confirmation page — link scanners prefetch GET requests,
 * so unsubscribing happens on POST (also used by RFC 8058 one-click).
 */
class UnsubscribeController extends Controller
{
    public function show(string $token): Response
    {
        $recipient = EmailRecipient::query()->with('contact:id,unsubscribed_at')->where('token', $token)->firstOrFail();

        return Inertia::render('public/Unsubscribe', [
            'token' => $token,
            'email' => $this->maskEmail($recipient->email),
            'unsubscribed' => $recipient->contact?->unsubscribed_at !== null,
        ]);
    }

    public function store(Request $request, string $token, EngagementRecorder $recorder): Response|HttpResponse
    {
        $recipient = EmailRecipient::query()->with('contact')->where('token', $token)->firstOrFail();

        $recorder->unsubscribe($recipient, $request);

        // One-click requests from mail clients just need a 200.
        if (! $request->header('X-Inertia')) {
            return response('You have been unsubscribed.', 200);
        }

        return Inertia::render('public/Unsubscribe', [
            'token' => $token,
            'email' => $this->maskEmail($recipient->email),
            'unsubscribed' => true,
        ]);
    }

    private function maskEmail(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($local, 0, 2).str_repeat('•', max(mb_strlen($local) - 2, 1)).'@'.$domain;
    }
}
