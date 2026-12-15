<?php

namespace App\Http\Controllers\Emails;

use App\Http\Controllers\Controller;
use App\Models\Email;
use App\Models\EmailEvent;
use App\Models\EmailRecipient;
use Inertia\Inertia;
use Inertia\Response;

class EmailRecipientController extends Controller
{
    public function show(Email $email, EmailRecipient $recipient): Response
    {
        $events = $recipient->events()
            ->with(['link:id,url,document_id', 'link.document:id,name', 'attachment:id,original_name'])
            ->orderBy('occurred_at')
            ->orderBy('id')
            ->get()
            ->map(fn (EmailEvent $event) => [
                'id' => $event->id,
                'type' => $event->type,
                'label' => match (true) {
                    $event->email_attachment_id !== null => 'Downloaded',
                    $event->link?->document_id !== null => 'Viewed document',
                    default => $event->type->label(),
                },
                'occurred_at' => $event->occurred_at->toIso8601String(),
                'url' => $event->link?->document_id === null ? $event->link?->url : null,
                // The downloaded attachment or the viewed document.
                'file' => $event->attachment->original_name ?? $event->link?->document?->name,
                'user_agent' => $event->user_agent,
                'provider' => $event->provider,
                'details' => $event->metadata,
            ]);

        return Inertia::render('emails/Recipient', [
            'email' => ['id' => $email->id, 'subject' => $email->subject],
            'recipient' => [
                'id' => $recipient->id,
                'contact_id' => $recipient->contact_id,
                'email' => $recipient->email,
                'name' => $recipient->name,
                'status' => $recipient->status,
                'status_label' => $recipient->status->label(),
                'rendered_subject' => $recipient->rendered_subject,
                'has_content' => $recipient->rendered_html !== null,
                'provider_message_id' => $recipient->provider_message_id,
                'error' => $recipient->error,
                'opens_count' => $recipient->opens_count,
                'clicks_count' => $recipient->clicks_count,
                'sent_at' => $recipient->sent_at?->toIso8601String(),
                'delivered_at' => $recipient->delivered_at?->toIso8601String(),
                'bounced_at' => $recipient->bounced_at?->toIso8601String(),
                'failed_at' => $recipient->failed_at?->toIso8601String(),
                'first_opened_at' => $recipient->first_opened_at?->toIso8601String(),
                'first_clicked_at' => $recipient->first_clicked_at?->toIso8601String(),
            ],
            'events' => $events,
        ]);
    }
}
