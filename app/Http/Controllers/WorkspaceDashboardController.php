<?php

namespace App\Http\Controllers;

use App\Models\Content;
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

        return view('workspace.dashboard', compact('counts', 'tasks', 'submitted', 'schedules'));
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
