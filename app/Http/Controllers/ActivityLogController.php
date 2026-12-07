<?php

namespace App\Http\Controllers;

use App\Http\Requests\FilterActivityLogRequest;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

class ActivityLogController extends Controller
{
    /**
     * Menampilkan audit trail global secara read-only untuk Admin.
     */
    public function index(FilterActivityLogRequest $request)
    {
        Gate::authorize('viewAny', ActivityLog::class);

        $filters = $request->validated();

        $query = ActivityLog::query()
            ->with('user')
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if (! empty($filters['activity'])) {
            $query->where('activity', $filters['activity']);
        }

        if (! empty($filters['user_id'])) {
            $query->where('user_id', $filters['user_id']);
        }

        if (! empty($filters['date_from'])) {
            $query->whereDate('created_at', '>=', $filters['date_from']);
        }

        if (! empty($filters['date_to'])) {
            $query->whereDate('created_at', '<=', $filters['date_to']);
        }

        $activityLogs = $query->paginate(15)->withQueryString();
        $activities = ActivityLog::query()->distinct()->orderBy('activity')->pluck('activity');
        $actors = User::query()->whereHas('activityLogs')->orderBy('name')->get(['id', 'name']);

        return view('admin.activity-logs.index', compact('activityLogs', 'activities', 'actors', 'filters'));
    }
}
