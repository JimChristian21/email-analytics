<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An anonymous open of a document's share link (not tied to a recipient).
 *
 * @property int $id
 * @property int $document_id
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property Carbon $opened_at
 */
#[Fillable(['document_id', 'ip_address', 'user_agent', 'opened_at'])]
class DocumentShareOpen extends Model
{
    public $timestamps = false;

    /**
     * @return BelongsTo<Document, $this>
     */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    protected function casts(): array
    {
        return [
            'opened_at' => 'datetime',
        ];
    }
}
