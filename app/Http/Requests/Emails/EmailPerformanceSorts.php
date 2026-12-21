<?php

namespace App\Http\Requests\Emails;

use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Support\Facades\DB;

/**
 * Sort keys of the email performance table (emails list and analytics).
 * They name the Email::withEngagementCounts() aliases, so the query must
 * select from a subquery that holds them (see EmailController::index).
 */
final class EmailPerformanceSorts
{
    /**
     * @return array<string, string|Expression>
     */
    public static function columns(): array
    {
        // Rates are of the recipients reached (accepted minus bounced), as shown.
        $reached = 'NULLIF(accepted_count - bounced_count, 0)';

        return [
            'subject' => 'subject',
            'recipients' => 'recipients_count',
            'sent' => 'accepted_count',
            'open_rate' => DB::raw("opened_count * 1.0 / {$reached}"),
            'ctr' => DB::raw("clicked_count * 1.0 / {$reached}"),
            'date' => DB::raw('COALESCE(sent_at, scheduled_at, updated_at)'),
        ];
    }
}
