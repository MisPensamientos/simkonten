<?php

namespace App\Http\Controllers;

use App\Models\Content;
use App\Models\Notification;
use App\Models\Publication;
use App\Services\TimezoneService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class WorkspaceDashboardController extends Controller
{
    public function index(Request $request)
    {
        Gate::authorize('viewAny', Content::class);

        $userId = $request->user()->id;

        $counts = Content::query()
            ->where('created_by', $userId)
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $donutStatus = [
            'draft' => (int) $counts->get(Content::STATUS_DRAFT, 0),
            'submitted' => (int) $counts->get(Content::STATUS_SUBMITTED, 0),
            'revision' => (int) $counts->get(Content::STATUS_REVISION, 0),
            'approved' => (int) $counts->get(Content::STATUS_APPROVED, 0),
            'published' => (int) $counts->get(Content::STATUS_PUBLISHED, 0),
        ];

        $windowDays = 30;
        $windowStartWita = now()->subDays($windowDays - 1)->setTimezone(TimezoneService::TIMEZONE_WITA)->startOfDay();
        $windowStartUtc = $windowStartWita->copy()->utc();

        $publishedByDay = Publication::query()
            ->whereHas('content', fn ($q) => $q->where('created_by', $userId))
            ->whereNotNull('published_at')
            ->where('published_at', '>=', $windowStartUtc)
            ->get(['published_at'])
            ->groupBy(fn (Publication $pub) => $pub->published_at->copy()->setTimezone(TimezoneService::TIMEZONE_WITA)->format('Y-m-d'))
            ->map->count();

        $createdByDay = Content::query()
            ->where('created_by', $userId)
            ->where('created_at', '>=', $windowStartUtc)
            ->get(['created_at'])
            ->groupBy(fn (Content $content) => $content->created_at->copy()->setTimezone(TimezoneService::TIMEZONE_WITA)->format('Y-m-d'))
            ->map->count();

        $publicationTrend = [];
        for ($i = $windowDays - 1; $i >= 0; $i--) {
            $day = now()->subDays($i)->setTimezone(TimezoneService::TIMEZONE_WITA);
            $dateKey = $day->format('Y-m-d');

            $publicationTrend[] = [
                'date' => $dateKey,
                'label' => $day->translatedFormat('d M Y'),
                'short_label' => $day->translatedFormat('j M'),
                'created' => (int) ($createdByDay[$dateKey] ?? 0),
                'count' => (int) ($publishedByDay[$dateKey] ?? 0),
            ];
        }

        $tasks = Content::query()
            ->with('contentType')
            ->where('created_by', $userId)
            ->whereIn('status', [Content::STATUS_DRAFT, Content::STATUS_REVISION])
            ->latest('id')
            ->limit(10)
            ->get();

        $submitted = Content::query()
            ->with('contentType')
            ->where('created_by', $userId)
            ->where('status', Content::STATUS_SUBMITTED)
            ->latest('submitted_at')
            ->limit(10)
            ->get();

        $schedules = Content::query()
            ->where('created_by', $userId)
            ->whereNotNull('scheduled_at')
            ->orderBy('scheduled_at')
            ->limit(10)
            ->get();

        $recentNotifications = Notification::query()
            ->where('user_id', $userId)
            ->latest('created_at')
            ->limit(6)
            ->get();

        return view('workspace.dashboard', compact(
            'counts',
            'donutStatus',
            'publicationTrend',
            'tasks',
            'submitted',
            'schedules',
            'recentNotifications',
        ));
    }

    public function schedules(Request $request)
    {
        Gate::authorize('viewAny', Content::class);

        $schedules = Content::query()
            ->where('created_by', $request->user()->id)
            ->whereNotNull('scheduled_at')
            ->orderBy('scheduled_at')
            ->paginate(20);

        return view('workspace.schedules', compact('schedules'));
    }
}
