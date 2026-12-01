<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A tracked destination URL. Click redirects only ever go to URLs stored
 * here, which prevents the click endpoint being used as an open redirect.
 *
 * @property int $id
 * @property int $email_id
 * @property string $url
 * @property string $url_hash
 * @property string $token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['email_id', 'url', 'url_hash', 'token'])]
class EmailLink extends Model
{
    /**
     * @return BelongsTo<Email, $this>
     */
    public function email(): BelongsTo
    {
        return $this->belongsTo(Email::class);
    }
}
