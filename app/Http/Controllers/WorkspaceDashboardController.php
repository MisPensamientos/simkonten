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

        $publicationTrend = [];
        for ($i = 6; $i >= 0; $i--) {
            $day = now()->subDays($i)->setTimezone(TimezoneService::TIMEZONE_WITA);
            $dayStart = $day->copy()->startOfDay()->utc();
            $dayEnd = $dayStart->copy()->addDay();

            $publicationTrend[] = [
                'date' => $day->format('Y-m-d'),
                'label' => $day->translatedFormat('d M'),
                'short_label' => $day->format('d/m'),
                'count' => Publication::query()
                    ->whereHas('content', fn ($q) => $q->where('created_by', $userId))
                    ->where('published_at', '>=', $dayStart)
                    ->where('published_at', '<', $dayEnd)
                    ->count(),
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
