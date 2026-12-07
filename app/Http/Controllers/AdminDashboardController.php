<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Content;
use App\Models\Notification;
use App\Models\Publication;
use App\Models\PublicationMetric;
use App\Services\TimezoneService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AdminDashboardController extends Controller
{
    /**
     * Menampilkan ringkasan operasional dan analitik untuk Dashboard Admin SIMKONTEN.
     */
    public function index(Request $request): View
    {
        $statusCounts = Content::query()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $kpis = [
            'total_content' => Content::count(),
            'draft' => (int) $statusCounts->get(Content::STATUS_DRAFT, 0),
            'in_progress' => (int) $statusCounts->get(Content::STATUS_APPROVED, 0),
            'scheduled' => Content::whereNotNull('scheduled_at')->count(),
            'published' => (int) $statusCounts->get(Content::STATUS_PUBLISHED, 0),
            'overdue' => Content::overdue()->count(),
        ];

        $donutStatus = [
            'draft' => (int) $statusCounts->get(Content::STATUS_DRAFT, 0),
            'in_progress' => (int) $statusCounts->get(Content::STATUS_APPROVED, 0),
            'published' => (int) $statusCounts->get(Content::STATUS_PUBLISHED, 0),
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
                    ->where('published_at', '>=', $dayStart)
                    ->where('published_at', '<', $dayEnd)
                    ->count(),
            ];
        }

        $contentByType = Content::query()
            ->join('content_types', 'contents.content_type_id', '=', 'content_types.id')
            ->selectRaw('content_types.name, count(contents.id) as total')
            ->groupBy('content_types.id', 'content_types.name')
            ->orderByDesc('total')
            ->limit(5)
            ->get();

        $publicationByPlatform = Publication::query()
            ->join('platforms', 'publications.platform_id', '=', 'platforms.id')
            ->where('platforms.is_active', true)
            ->selectRaw('platforms.name, count(publications.id) as total')
            ->groupBy('platforms.id', 'platforms.name')
            ->orderByDesc('total')
            ->get();

        $latestMetricIds = PublicationMetric::query()
            ->selectRaw('max(id) as id')
            ->groupBy('publication_id')
            ->pluck('id');

        $metricSummary = (object) [
            'views' => (int) PublicationMetric::query()->whereIn('id', $latestMetricIds)->sum('views'),
            'likes' => (int) PublicationMetric::query()->whereIn('id', $latestMetricIds)->sum('likes'),
            'comments' => (int) PublicationMetric::query()->whereIn('id', $latestMetricIds)->sum('comments'),
            'shares' => (int) PublicationMetric::query()->whereIn('id', $latestMetricIds)->sum('shares'),
        ];

        $topPerformingPublications = Publication::with(['content', 'platform', 'latestMetric'])
            ->whereHas('latestMetric')
            ->get()
            ->sortByDesc(fn (Publication $pub): int => (int) ($pub->latestMetric?->views ?? 0))
            ->take(5)
            ->values();

        $activityByAction = ActivityLog::query()
            ->selectRaw('activity, count(*) as total')
            ->groupBy('activity')
            ->orderByDesc('total')
            ->limit(6)
            ->get();

        $upcomingContents = Content::with(['contentType', 'creator'])
            ->whereNotNull('scheduled_at')
            ->where('scheduled_at', '>=', now())
            ->orderBy('scheduled_at')
            ->limit(6)
            ->get();

        $overdueContents = Content::with(['contentType', 'creator'])
            ->overdue()
            ->orderBy('scheduled_at')
            ->limit(5)
            ->get();

        $recentNotifications = Notification::query()
            ->where('user_id', $request->user()->id)
            ->latest('created_at')
            ->limit(6)
            ->get();

        $recentActivities = ActivityLog::with('user')
            ->latest('created_at')
            ->limit(6)
            ->get();

        return view('admin.dashboard', compact(
            'kpis',
            'statusCounts',
            'donutStatus',
            'publicationTrend',
            'contentByType',
            'publicationByPlatform',
            'metricSummary',
            'topPerformingPublications',
            'activityByAction',
            'upcomingContents',
            'overdueContents',
            'recentNotifications',
            'recentActivities',
        ));
    }
}
