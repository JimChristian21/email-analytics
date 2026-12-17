<?php

namespace App\Services;

use App\Enums\EmailEventType;
use App\Enums\RecipientStatus;
use App\Models\Email;
use App\Models\EmailAttachment;
use App\Models\EmailEvent;
use App\Models\EmailLink;
use App\Models\EmailRecipient;
use Carbon\CarbonInterface;
use Carbon\CarbonPeriod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Engagement metrics.
 *
 * Definitions (shown in the UI as well):
 * - Sent: accepted by the provider (SMTP/API). Not proof of delivery.
 * - Delivered / bounced: only from verified provider webhooks.
 * - Unique opens/clicks: recipients with at least one open/click.
 * - Rates use (sent - bounced) as the denominator; bounce rate uses sent.
 * - Opens are estimates (image blocking, privacy proxies) — not proof of reading.
 *
 * @phpstan-type Metrics array{
 *     sent: int, delivered: int, bounced: int, failed: int,
 *     opens: int, unique_opens: int, clicks: int, unique_clicks: int,
 *     open_rate: float, click_rate: float, bounce_rate: float
 * }
 */
class AnalyticsService
{
    /**
     * Totals for emails sent within the period (cohort by send time).
     *
     * @return Metrics
     */
    public function summary(CarbonInterface $from, CarbonInterface $to): array
    {
        $failed = EmailRecipient::query()
            ->where('status', RecipientStatus::Failed)
            ->whereBetween('failed_at', [$from, $to])
            ->count();

        return $this->aggregate(
            EmailRecipient::query()->whereBetween('sent_at', [$from, $to]),
            $failed,
        );
    }

    /**
     * Views of uploaded documents linked in an email: clicks on each
     * document's tracked link and distinct recipients who opened it.
     *
     * @return Collection<int, array{name: string, views: int, recipients: int}>
     */
    public function documentViews(Email $email): Collection
    {
        return $email->links()
            ->whereNotNull('document_id')
            ->with('document:id,name')
            ->withCount([
                'events as views_count',
                'events as recipients_count' => fn (Builder $query) => $query->select(DB::raw('COUNT(DISTINCT email_recipient_id)')),
            ])
            ->get()
            ->filter(fn (EmailLink $link) => $link->document !== null)
            ->map(fn (EmailLink $link) => [
                'name' => $link->document->name ?? '',
                'views' => (int) $link->getAttribute('views_count'),
                'recipients' => (int) $link->getAttribute('recipients_count'),
            ])
            ->values();
    }

    /**
     * Opens and clicks of a shared email, for the email as a whole (one copy
     * went to everyone, so nobody can be told apart), with clicks per link.
     *
     * @return array{opens: int, clicks: int, last_activity_at: string|null, links: array<int, array{url: string, document: string|null, clicks: int}>}
     */
    public function sharedEngagement(Email $email): array
    {
        $counts = $email->sharedEvents()
            ->toBase()
            ->selectRaw('type, COUNT(*) as total')
            ->groupBy('type')
            ->pluck('total', 'type');

        $links = $email->links()
            ->with('document:id,name')
            ->withCount(['sharedEvents as clicks_count' => fn (Builder $query) => $query->where('type', EmailEventType::Clicked)])
            ->orderByDesc('clicks_count')
            ->orderBy('id')
            ->get()
            ->map(fn (EmailLink $link) => [
                'url' => $link->url,
                'document' => $link->document?->name,
                'clicks' => (int) $link->getAttribute('clicks_count'),
            ])
            ->values()
            ->all();

        $last = $email->sharedEvents()->max('occurred_at');

        return [
            'opens' => (int) ($counts[EmailEventType::Opened->value] ?? 0),
            'clicks' => (int) ($counts[EmailEventType::Clicked->value] ?? 0),
            'last_activity_at' => $last !== null ? Carbon::parse((string) $last)->toIso8601String() : null,
            'links' => $links,
        ];
    }

    /**
     * Downloads per attachment of an email: total downloads and distinct
     * recipients who downloaded. Downloads also count as clicks.
     *
     * @return Collection<int, array{downloads: int, recipients: int}>
     */
    public function attachmentDownloads(Email $email): Collection
    {
        return $email->attachments()
            ->withCount([
                'downloads',
                'downloads as recipients_count' => fn (Builder $query) => $query->select(DB::raw('COUNT(DISTINCT email_recipient_id)')),
            ])
            ->get()
            ->mapWithKeys(fn (EmailAttachment $file) => [$file->id => [
                'downloads' => (int) $file->downloads_count,
                'recipients' => (int) $file->recipients_count,
            ]]);
    }

    /**
     * @return Metrics
     */
    public function forEmail(Email $email): array
    {
        $failed = $email->recipients()->where('status', RecipientStatus::Failed)->count();

        return $this->aggregate($email->recipients()->getQuery(), $failed);
    }

    /**
     * Daily counts of sends and engagement events.
     *
     * @return list<array{date: string, sent: int, opens: int, clicks: int, bounces: int}>
     */
    public function daily(CarbonInterface $from, CarbonInterface $to): array
    {
        $sent = $this->countByDay(EmailRecipient::query()->whereBetween('sent_at', [$from, $to]), 'sent_at');
        $opens = $this->eventsByDay(EmailEventType::Opened, $from, $to);
        $clicks = $this->eventsByDay(EmailEventType::Clicked, $from, $to);
        $bounces = $this->eventsByDay(EmailEventType::Bounced, $from, $to);

        $days = [];

        foreach (CarbonPeriod::create($from->copy()->startOfDay(), '1 day', $to->copy()->startOfDay()) as $day) {
            $key = $day->toDateString();
            $days[] = [
                'date' => $key,
                'sent' => $sent[$key] ?? 0,
                'opens' => $opens[$key] ?? 0,
                'clicks' => $clicks[$key] ?? 0,
                'bounces' => $bounces[$key] ?? 0,
            ];
        }

        return $days;
    }

    /**
     * @return Collection<int, EmailEvent>
     */
    public function recentActivity(int $limit = 10): Collection
    {
        return EmailEvent::query()
            ->with(['recipient:id,email_id,email', 'recipient.message:id,subject'])
            ->latest('occurred_at')
            ->latest('id')
            ->limit($limit)
            ->get();
    }

    /**
     * @param  Builder<EmailRecipient>  $query
     * @return Metrics
     */
    private function aggregate(Builder $query, int $failed): array
    {
        $row = $query->toBase()->selectRaw(
            'COUNT(sent_at) as sent, COUNT(delivered_at) as delivered, COUNT(bounced_at) as bounced,'
            .' COALESCE(SUM(opens_count), 0) as opens,'
            .' COALESCE(SUM(CASE WHEN opens_count > 0 THEN 1 ELSE 0 END), 0) as unique_opens,'
            .' COALESCE(SUM(clicks_count), 0) as clicks,'
            .' COALESCE(SUM(CASE WHEN clicks_count > 0 THEN 1 ELSE 0 END), 0) as unique_clicks'
        )->first();

        $value = fn (string $key): int => (int) ($row->{$key} ?? 0);

        $sent = $value('sent');
        $bounced = $value('bounced');
        $reached = max($sent - $bounced, 0);

        return [
            'sent' => $sent,
            'delivered' => $value('delivered'),
            'bounced' => $bounced,
            'failed' => $failed,
            'opens' => $value('opens'),
            'unique_opens' => $value('unique_opens'),
            'clicks' => $value('clicks'),
            'unique_clicks' => $value('unique_clicks'),
            'open_rate' => $this->rate($value('unique_opens'), $reached),
            'click_rate' => $this->rate($value('unique_clicks'), $reached),
            'bounce_rate' => $this->rate($bounced, $sent),
        ];
    }

    private function rate(int $part, int $whole): float
    {
        return $whole > 0 ? round($part / $whole, 4) : 0.0;
    }

    /**
     * @return array<string, int>
     */
    private function eventsByDay(EmailEventType $type, CarbonInterface $from, CarbonInterface $to): array
    {
        return $this->countByDay(
            EmailEvent::query()->where('type', $type)->whereBetween('occurred_at', [$from, $to]),
            'occurred_at',
        );
    }

    /**
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @param  'sent_at'|'occurred_at'  $column
     * @return array<string, int>
     */
    private function countByDay(Builder $query, string $column): array
    {
        // DATE() is supported by both MySQL and SQLite.
        return $query->toBase()
            ->selectRaw("DATE({$column}) as day, COUNT(*) as total")
            ->groupBy('day')
            ->pluck('total', 'day')
            ->map(fn (mixed $total): int => (int) $total)
            ->all();
    }
}
