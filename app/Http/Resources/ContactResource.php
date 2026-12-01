<?php

namespace App\Http\Resources;

use App\Models\Contact;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Contact
 */
class ContactResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'email' => $this->email,
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'full_name' => $this->full_name,
            'company' => $this->company,
            'status' => $this->status(),
            'unsubscribed_at' => $this->unsubscribed_at?->toIso8601String(),
            'suppressed_at' => $this->suppressed_at?->toIso8601String(),
            'suppression_reason' => $this->suppression_reason?->label(),
            'groups' => ContactGroupResource::collection($this->whenLoaded('groups')),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
