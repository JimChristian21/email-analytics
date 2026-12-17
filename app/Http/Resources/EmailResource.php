<?php

namespace App\Http\Resources;

use App\Models\Email;
use App\Models\EmailAttachment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Email
 */
class EmailResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'subject' => $this->subject,
            'status' => $this->status,
            'status_label' => $this->status->label(),
            'delivery_mode' => $this->delivery_mode,
            'is_marketing' => $this->is_marketing,
            'track_opens' => $this->track_opens,
            'track_clicks' => $this->track_clicks,
            'scheduled_at' => $this->scheduled_at?->toIso8601String(),
            'sent_at' => $this->sent_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'recipients_count' => $this->whenCounted('recipients'),
            'accepted_count' => $this->whenHas('accepted_count'),
            'opened_count' => $this->whenHas('opened_count'),
            'clicked_count' => $this->whenHas('clicked_count'),
            'attachments' => $this->whenLoaded('attachments', fn () => $this->attachments->map(fn (EmailAttachment $file) => [
                'id' => $file->id,
                'name' => $file->original_name,
                'size' => $file->size,
                'mime_type' => $file->mime_type,
            ])->values()),
        ];
    }
}
