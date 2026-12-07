<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePublicationMetricRequest;
use App\Models\ActivityLog;
use App\Models\Content;
use App\Models\Publication;
use App\Models\PublicationMetric;
use App\Services\TimezoneService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class PublicationMetricController extends Controller
{
    /**
     * Menampilkan histori snapshot metrics untuk publikasi spesifik pada konten tertentu.
     */
    public function index(Request $request, Content $content, Publication $publication)
    {
        // Proteksi IDOR: Pastikan publikasi benar-benar milik konten dalam URL
        if ($publication->content_id !== $content->id) {
            abort(404, 'Publikasi tidak ditemukan pada konten yang dipilih.');
        }

        Gate::authorize('viewMetrics', $content);

        $canRecord = $request->user()->can('recordMetrics', $content);

        $metrics = $publication->metrics()
            ->orderByDesc('recorded_at')
            ->orderByDesc('id')
            ->get();

        $latestMetric = $metrics->first();

        $publication->loadMissing('platform');

        return view('admin.contents.publications.metrics.index', compact('content', 'publication', 'metrics', 'latestMetric', 'canRecord'));
    }

    /**
     * Mencatat snapshot metrics baru untuk publikasi konten.
     */
    public function store(StorePublicationMetricRequest $request, Content $content, Publication $publication)
    {
        // Proteksi IDOR: Pastikan publikasi benar-benar milik konten dalam URL
        if ($publication->content_id !== $content->id) {
            abort(404, 'Publikasi tidak ditemukan pada konten yang dipilih.');
        }

        Gate::authorize('recordMetrics', $content);

        // Input pengguna dari form datetime-local diperlakukan sebagai WITA
        // (Asia/Makassar) lalu dikonversi ke UTC untuk penyimpanan.
        $recordedAt = TimezoneService::toUtcFromWita($request->validated('recorded_at')) ?? now();

        $metric = PublicationMetric::create([
            'publication_id' => $publication->id,
            'views' => $request->input('views') !== null ? (int) $request->input('views') : null,
            'likes' => $request->input('likes') !== null ? (int) $request->input('likes') : null,
            'comments' => $request->input('comments') !== null ? (int) $request->input('comments') : null,
            'shares' => $request->input('shares') !== null ? (int) $request->input('shares') : null,
            'recorded_at' => $recordedAt,
        ]);

        $publication->loadMissing('platform');
        $platformName = $publication->platform?->name ?? 'Platform';

        ActivityLog::create([
            'user_id' => $request->user()->id,
            'activity' => 'RECORD_PUBLICATION_METRICS',
            'description' => "Mencatat snapshot metrik publikasi konten '{$content->title}' di {$platformName} (Views: ".($metric->views ?? 'N/A').', Likes: '.($metric->likes ?? 'N/A').', Comments: '.($metric->comments ?? 'N/A').', Shares: '.($metric->shares ?? 'N/A').')',
            'created_at' => now(),
        ]);

        return back()->with('success', "Snapshot metrik untuk platform {$platformName} berhasil disimpan.");
    }
}
