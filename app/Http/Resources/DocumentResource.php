<?php

namespace App\Http\Resources;

use App\Models\Document;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Document
 */
class DocumentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'original_name' => $this->original_name,
            'size' => $this->size,
            'url' => $this->publicUrl(),
            'created_at' => $this->created_at?->toIso8601String(),
            'emails_count' => $this->whenCounted('links'),
            'views_count' => $this->whenCounted('views'),
            'viewers_count' => $this->whenCounted('viewers'),
        ];
    }
}
