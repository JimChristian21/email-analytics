<?php

namespace App\Services;

use App\Enums\EmailEventType;
use App\Models\Email;
use App\Models\EmailAttachment;
use App\Models\EmailEvent;
use App\Models\EmailLink;
use App\Models\EmailRecipient;
use App\Models\SharedEmailEvent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Records opens, clicks and unsubscribes coming from recipients.
 *
 * Every hit is stored as an event (total engagement); the counters and
 * first_* timestamps on the recipient give unique engagement cheaply.
 */
class EngagementRecorder
{
    public function recordOpen(EmailRecipient $recipient, Request $request): void
    {
        DB::transaction(function () use ($recipient, $request): void {
            $this->event($recipient, EmailEventType::Opened, $request);

            EmailRecipient::query()->whereKey($recipient->id)->increment('opens_count');
            EmailRecipient::query()->whereKey($recipient->id)->whereNull('first_opened_at')->update(['first_opened_at' => now()]);
        });
    }

    public function recordClick(EmailRecipient $recipient, EmailLink $link, Request $request): void
    {
        $this->click($recipient, $request, link: $link);
    }

    /**
     * A download is a click on the attachment's link, so it counts towards
     * clicks and click rate like any other link.
     */
    public function recordDownload(EmailRecipient $recipient, EmailAttachment $attachment, Request $request): void
    {
        $this->click($recipient, $request, attachment: $attachment);
    }

    private function click(EmailRecipient $recipient, Request $request, ?EmailLink $link = null, ?EmailAttachment $attachment = null): void
    {
        DB::transaction(function () use ($recipient, $request, $link, $attachment): void {
            $this->event($recipient, EmailEventType::Clicked, $request, $link, $attachment);

            EmailRecipient::query()->whereKey($recipient->id)->increment('clicks_count');
            EmailRecipient::query()->whereKey($recipient->id)->whereNull('first_clicked_at')->update(['first_clicked_at' => now()]);
        });
    }

    /**
     * Shared emails: one copy for everyone, so the open belongs to the email.
     */
    public function recordSharedOpen(Email $email, Request $request): void
    {
        $this->sharedEvent($email, EmailEventType::Opened, $request);
    }

    public function recordSharedClick(Email $email, EmailLink $link, Request $request): void
    {
        $this->sharedEvent($email, EmailEventType::Clicked, $request, $link);
    }

    private function sharedEvent(Email $email, EmailEventType $type, Request $request, ?EmailLink $link = null): void
    {
        SharedEmailEvent::query()->create([
            'email_id' => $email->id,
            'email_link_id' => $link?->id,
            'type' => $type,
            'ip_address' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 500, ''),
            'occurred_at' => now(),
        ]);
    }

    public function unsubscribe(EmailRecipient $recipient, Request $request): void
    {
        DB::transaction(function () use ($recipient, $request): void {
            $alreadyRecorded = $recipient->events()->where('type', EmailEventType::Unsubscribed)->exists();

            if (! $alreadyRecorded) {
                $this->event($recipient, EmailEventType::Unsubscribed, $request);
            }

            $recipient->contact?->unsubscribe();
        });
    }

    private function event(
        EmailRecipient $recipient,
        EmailEventType $type,
        Request $request,
        ?EmailLink $link = null,
        ?EmailAttachment $attachment = null,
    ): void {
        EmailEvent::query()->create([
            'email_recipient_id' => $recipient->id,
            'email_link_id' => $link?->id,
            'email_attachment_id' => $attachment?->id,
            'type' => $type,
            'ip_address' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 500, ''),
            'occurred_at' => now(),
        ]);
    }
}
