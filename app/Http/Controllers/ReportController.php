<?php

namespace App\Http\Controllers;

use App\Models\ContentType;
use App\Models\InstagramAccount;
use App\Models\Platform;
use App\Services\Publishing\PublicationInsightRefresher;
use App\Services\ReportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ReportController extends Controller
{
    public function __construct(
        private readonly ReportService $reports,
    ) {}

    public function index(): RedirectResponse
    {
        return redirect()->route('admin.reports.contents');
    }

    public function contents(Request $request): View
    {
        $filters = $request->only(['search', 'status', 'content_type_id', 'date_from', 'date_to']);
        $items = $this->reports->contentInformationReport($filters);
        $contentTypes = ContentType::canonical()->orderBy('name')->get();

        return view('admin.reports.contents', compact('items', 'contentTypes', 'filters'));
    }

    public function media(Request $request): View
    {
        $filters = $request->only(['search', 'content_type_id']);
        $items = $this->reports->mediaReport($filters);
        $contentTypes = ContentType::canonical()->orderBy('name')->get();

        return view('admin.reports.media', compact('items', 'contentTypes', 'filters'));
    }

    public function schedules(Request $request): View
    {
        $filters = $request->only(['status', 'content_type_id']);
        $items = $this->reports->scheduleComparisonReport($filters);
        $contentTypes = ContentType::canonical()->orderBy('name')->get();

        return view('admin.reports.schedules', compact('items', 'contentTypes', 'filters'));
    }

    public function publications(Request $request): View
    {
        $filters = $request->only(['platform_id', 'instagram_account_id', 'status']);
        $items = $this->reports->publicationHistoryReport($filters);
        $platforms = Platform::instagramOnly()->orderBy('name')->get();
        $instagramAccounts = InstagramAccount::query()->whereNull('superseded_at')->orderBy('username')->get();

        return view('admin.reports.publications', compact('items', 'platforms', 'instagramAccounts', 'filters'));
    }

    public function performance(Request $request): View
    {
        $filters = $request->only(['platform_id', 'instagram_account_id']);
        $report = $this->reports->contentPerformanceReport($filters);
        $platforms = Platform::instagramOnly()->orderBy('name')->get();
        $instagramAccounts = InstagramAccount::query()->whereNull('superseded_at')->orderBy('username')->get();

        return view('admin.reports.performance', [
            'totals' => $report['totals'],
            'publications' => $report['publications'],
            'history' => $report['history'],
            'platforms' => $platforms,
            'instagramAccounts' => $instagramAccounts,
            'filters' => $filters,
        ]);
    }

    public function refreshPerformance(Request $request, PublicationInsightRefresher $refresher): RedirectResponse
    {
        $result = $refresher->refresh($request->user());

        $message = "Sinkronisasi metrik Instagram selesai: {$result['refreshed']} diperbarui, {$result['skipped']} dilewati.";
        if ($result['cooldown'] > 0) {
            $message .= " ({$result['cooldown']} masih dalam jeda cooldown 1 menit.)";
        }

        $redirect = redirect()->route('admin.reports.performance')->with('success', $message);

        if ($result['warnings'] !== []) {
            $redirect->with('report_warnings', $result['warnings']);
        }

        return $redirect;
    }
}
