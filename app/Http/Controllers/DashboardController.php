<?php

namespace App\Http\Controllers;

use App\Http\Requests\Analytics\DateRangeRequest;
use App\Models\EmailEvent;
use App\Services\AnalyticsService;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(DateRangeRequest $request, AnalyticsService $analytics): Response
    {
        return Inertia::render('Dashboard', [
            'range' => $request->range(),
            'metrics' => $analytics->summary($request->from(), $request->to()),
            'daily' => $analytics->daily($request->from(), $request->to()),
            'activity' => $analytics->recentActivity(10)->map(fn (EmailEvent $event) => [
                'id' => $event->id,
                'type' => $event->type,
                'label' => $event->type->label(),
                'occurred_at' => $event->occurred_at->toIso8601String(),
                'recipient' => $event->recipient->email,
                'recipient_id' => $event->recipient->id,
                'email_id' => $event->recipient->email_id,
                'subject' => $event->recipient->message->subject,
            ]),
        ]);
    }
}
