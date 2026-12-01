<?php

namespace App\Http\Controllers;

use App\Http\Requests\Analytics\DateRangeRequest;
use App\Http\Resources\EmailResource;
use App\Models\Email;
use App\Services\AnalyticsService;
use Inertia\Inertia;
use Inertia\Response;

class AnalyticsController extends Controller
{
    public function __invoke(DateRangeRequest $request, AnalyticsService $analytics): Response
    {
        $emails = Email::query()
            ->withEngagementCounts()
            ->whereBetween('sent_at', [$request->from(), $request->to()])
            ->latest('sent_at')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('analytics/Index', [
            'range' => $request->range(),
            'metrics' => $analytics->summary($request->from(), $request->to()),
            'daily' => $analytics->daily($request->from(), $request->to()),
            'emails' => EmailResource::collection($emails),
        ]);
    }
}
