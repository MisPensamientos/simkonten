<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\ContentType;
use App\Models\InstagramAccount;
use App\Models\Platform;
use App\Models\User;
use App\Services\Publishing\PublicationInsightRefresher;
use App\Services\ReportService;
use App\Services\TimezoneService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class ReportController extends Controller
{
    /** @var array<string, array{label: string, title: string, route: string}> */
    private const REPORT_TYPES = [
        'contents' => [
            'label' => 'Laporan Informasi Konten',
            'title' => 'Laporan Informasi Konten',
            'route' => 'admin.reports.contents',
        ],
        'activity-logs' => [
            'label' => 'Laporan Log Aktivitas',
            'title' => 'Laporan Log Aktivitas',
            'route' => 'admin.reports.activity-logs',
        ],
        'schedules' => [
            'label' => 'Laporan Informasi Jadwal',
            'title' => 'Laporan Informasi Jadwal',
            'route' => 'admin.reports.schedules',
        ],
        'publications' => [
            'label' => 'Laporan Riwayat Publikasi',
            'title' => 'Laporan Riwayat Publikasi',
            'route' => 'admin.reports.publications',
        ],
        'performance' => [
            'label' => 'Laporan Performa Konten',
            'title' => 'Laporan Performa Konten',
            'route' => 'admin.reports.performance',
        ],
    ];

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

        return $this->renderHub('contents', $filters, $items->count(), [
            'contentTypes' => $contentTypes,
        ]);
    }

    public function activityLogs(Request $request): View
    {
        $filters = $request->only(['search', 'activity', 'user_id', 'date_from', 'date_to']);
        $items = $this->reports->activityLogReport($filters);
        $activities = ActivityLog::query()
            ->select('activity')
            ->distinct()
            ->orderBy('activity')
            ->pluck('activity');
        $users = User::query()->orderBy('name')->get(['id', 'name', 'email']);

        return $this->renderHub('activity-logs', $filters, $items->count(), [
            'activities' => $activities,
            'users' => $users,
        ]);
    }

    public function schedules(Request $request): View
    {
        $filters = $request->only(['status', 'content_type_id']);
        $items = $this->reports->scheduleComparisonReport($filters);
        $contentTypes = ContentType::canonical()->orderBy('name')->get();

        return $this->renderHub('schedules', $filters, $items->count(), [
            'contentTypes' => $contentTypes,
        ]);
    }

    public function publications(Request $request): View
    {
        $filters = $request->only(['platform_id', 'instagram_account_id', 'status']);
        $items = $this->reports->publicationHistoryReport($filters);
        $platforms = Platform::instagramOnly()->orderBy('name')->get();
        $instagramAccounts = InstagramAccount::query()->whereNull('superseded_at')->orderBy('username')->get();

        return $this->renderHub('publications', $filters, $items->count(), [
            'platforms' => $platforms,
            'instagramAccounts' => $instagramAccounts,
        ]);
    }

    public function performance(Request $request): View
    {
        $filters = $request->only(['platform_id', 'instagram_account_id']);
        $report = $this->reports->contentPerformanceReport($filters);
        $platforms = Platform::instagramOnly()->orderBy('name')->get();
        $instagramAccounts = InstagramAccount::query()->whereNull('superseded_at')->orderBy('username')->get();

        return $this->renderHub('performance', $filters, $report['publications']->count(), [
            'platforms' => $platforms,
            'instagramAccounts' => $instagramAccounts,
        ]);
    }

    public function pdf(Request $request, string $type): Response
    {
        abort_unless(isset(self::REPORT_TYPES[$type]), 404);

        $report = $this->buildPdfPayload($request, $type);

        $pdf = Pdf::loadView('admin.reports.pdf', ['report' => $report])
            ->setPaper('a4', $report['orientation']);

        $slug = str_replace('-', '_', $type);
        $filename = sprintf(
            'Laporan-%s-KanimBanjarmasin-%s.pdf',
            $slug,
            now(TimezoneService::TIMEZONE_WITA)->format('Ymd')
        );

        if ($request->boolean('download')) {
            return $pdf->download($filename);
        }

        return $pdf->stream($filename);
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

    /**
     * @param  array<string, mixed>  $filters
     * @param  array<string, mixed>  $extra
     */
    private function renderHub(string $active, array $filters, int $totalRows, array $extra = []): View
    {
        $cleanFilters = array_filter($filters, fn ($v) => $v !== null && $v !== '');
        $previewUrl = route('admin.reports.pdf', array_merge(['type' => $active], $cleanFilters));
        $downloadUrl = route('admin.reports.pdf', array_merge(['type' => $active], $cleanFilters, ['download' => 1]));

        return view('admin.reports.index', array_merge([
            'active' => $active,
            'title' => self::REPORT_TYPES[$active]['title'],
            'reportTypes' => self::REPORT_TYPES,
            'filters' => $filters,
            'totalRows' => $totalRows,
            'previewUrl' => $previewUrl,
            'downloadUrl' => $downloadUrl,
            'contentTypes' => collect(),
            'activities' => collect(),
            'users' => collect(),
            'platforms' => collect(),
            'instagramAccounts' => collect(),
        ], $extra));
    }

    /**
     * @return array<string, mixed>
     */
    private function buildPdfPayload(Request $request, string $type): array
    {
        $operator = $request->user()?->name ?? 'Administrator';
        $printedAt = TimezoneService::formatHumanWita(now());
        $printedDate = TimezoneService::formatHumanWita(now(), 'd F Y');
        $meta = [
            'operator' => $operator,
            'printed_at' => $printedAt,
            'printed_date' => $printedDate,
        ];

        $statusLabels = [
            'DRAFT' => 'Draf',
            'SUBMITTED' => 'Menunggu tinjauan',
            'REVISION' => 'Perlu revisi',
            'APPROVED' => 'Disetujui',
            'PUBLISHED' => 'Terbit',
        ];

        if ($type === 'contents') {
            $filters = $request->only(['search', 'status', 'content_type_id', 'date_from', 'date_to']);
            $items = $this->reports->contentInformationReport($filters);
            $rows = $items->map(fn ($content) => [
                'title' => $content->title,
                'type' => $content->contentType?->name ?? '-',
                'status' => $statusLabels[$content->status] ?? $content->status,
                'hashtags' => implode(' ', $content->hashtagList()) ?: '-',
                'creator' => $content->creator?->name ?? 'Sistem',
            ])->values()->all();

            return [
                'title' => self::REPORT_TYPES[$type]['title'],
                'subtitle' => 'Total Data: ' . number_format(count($rows), 0, ',', '.') . ' konten · Dicetak oleh: ' . $operator,
                'orientation' => 'landscape',
                'totals_row' => null,
                'columns' => [
                    ['key' => 'title', 'label' => 'Judul Konten'],
                    ['key' => 'type', 'label' => 'Jenis'],
                    ['key' => 'status', 'label' => 'Status'],
                    ['key' => 'hashtags', 'label' => 'Hashtag'],
                    ['key' => 'creator', 'label' => 'Pembuat'],
                ],
                'rows' => $rows,
                'meta' => $meta,
            ];
        }

        if ($type === 'activity-logs') {
            $filters = $request->only(['search', 'activity', 'user_id', 'date_from', 'date_to']);
            $items = $this->reports->activityLogReport($filters);
            $rows = $items->map(fn ($log) => [
                'time' => $log->created_at ? TimezoneService::formatHumanWita($log->created_at) : '-',
                'actor' => $log->user?->name ?? 'Sistem',
                'activity' => str_replace('_', ' ', (string) $log->activity),
                'description' => $log->description ?: '-',
            ])->values()->all();

            return [
                'title' => self::REPORT_TYPES[$type]['title'],
                'subtitle' => 'Total Data: ' . number_format(count($rows), 0, ',', '.') . ' aktivitas · Dicetak oleh: ' . $operator,
                'orientation' => 'landscape',
                'totals_row' => null,
                'columns' => [
                    ['key' => 'time', 'label' => 'Waktu (WITA)'],
                    ['key' => 'actor', 'label' => 'Aktor'],
                    ['key' => 'activity', 'label' => 'Aktivitas'],
                    ['key' => 'description', 'label' => 'Keterangan'],
                ],
                'rows' => $rows,
                'meta' => $meta,
            ];
        }

        if ($type === 'schedules') {
            $filters = $request->only(['status', 'content_type_id']);
            $items = $this->reports->scheduleComparisonReport($filters);
            $rows = $items->map(fn (array $row) => [
                'title' => $row['content']->title,
                'type' => $row['content']->contentType?->name ?? '-',
                'status' => $statusLabels[$row['content']->status] ?? $row['content']->status,
                'scheduled' => $row['content']->scheduled_at ? TimezoneService::formatHumanWita($row['content']->scheduled_at) : 'Belum dijadwalkan',
                'actual' => $row['actual_published_at'] ? TimezoneService::formatHumanWita($row['actual_published_at']) : '-',
                'comparison' => $row['comparison_label'],
            ])->values()->all();

            return [
                'title' => self::REPORT_TYPES[$type]['title'],
                'subtitle' => 'Total Data: ' . number_format(count($rows), 0, ',', '.') . ' jadwal · Dicetak oleh: ' . $operator,
                'orientation' => 'landscape',
                'totals_row' => null,
                'columns' => [
                    ['key' => 'title', 'label' => 'Konten'],
                    ['key' => 'type', 'label' => 'Jenis'],
                    ['key' => 'status', 'label' => 'Status'],
                    ['key' => 'scheduled', 'label' => 'Jadwal Rencana (WITA)'],
                    ['key' => 'actual', 'label' => 'Publikasi Aktual (WITA)'],
                    ['key' => 'comparison', 'label' => 'Ketepatan'],
                ],
                'rows' => $rows,
                'meta' => $meta,
            ];
        }

        if ($type === 'publications') {
            $filters = $request->only(['platform_id', 'instagram_account_id', 'status']);
            $items = $this->reports->publicationHistoryReport($filters);
            $pubLabels = [
                'published' => 'Terbit',
                'processing' => 'Mengirim',
                'pending' => 'Menunggu',
                'failed' => 'Gagal',
                'draft' => 'Draf',
            ];
            $rows = $items->map(fn ($pub) => [
                'title' => $pub->content?->title ?? '-',
                'account' => $pub->instagramAccount ? '@'.ltrim((string) $pub->instagramAccount->username, '@') : ($pub->platform?->name ?? '-'),
                'status' => $pubLabels[$pub->status] ?? $pub->status,
                'published_at' => $pub->published_at ? TimezoneService::formatHumanWita($pub->published_at) : '-',
                'result' => $pub->publication_url ?: ($pub->last_error ?: '-'),
            ])->values()->all();

            return [
                'title' => self::REPORT_TYPES[$type]['title'],
                'subtitle' => 'Total Data: ' . number_format(count($rows), 0, ',', '.') . ' publikasi · Dicetak oleh: ' . $operator,
                'orientation' => 'landscape',
                'totals_row' => null,
                'columns' => [
                    ['key' => 'title', 'label' => 'Konten'],
                    ['key' => 'account', 'label' => 'Akun Instagram'],
                    ['key' => 'status', 'label' => 'Status'],
                    ['key' => 'published_at', 'label' => 'Waktu Terbit (WITA)'],
                    ['key' => 'result', 'label' => 'Tautan / Hasil Proses'],
                ],
                'rows' => $rows,
                'meta' => $meta,
            ];
        }

        // performance
        $filters = $request->only(['platform_id', 'instagram_account_id']);
        $perf = $this->reports->contentPerformanceReport($filters);
        $rows = $perf['publications']->map(function ($pub) {
            $latest = $pub->latestMetric;

            return [
                'title' => $pub->content?->title ?? '-',
                'account' => $pub->instagramAccount ? '@'.ltrim((string) $pub->instagramAccount->username, '@') : ($pub->platform?->name ?? '-'),
                'views' => (int) ($latest?->views ?? 0),
                'likes' => (int) ($latest?->likes ?? 0),
                'comments' => (int) ($latest?->comments ?? 0),
                'shares' => (int) ($latest?->shares ?? 0),
                'recorded_at' => $latest?->recorded_at ? TimezoneService::formatHumanWita($latest->recorded_at) : 'Belum ada data',
            ];
        })->values()->all();

        return [
            'title' => self::REPORT_TYPES[$type]['title'],
            'subtitle' => 'Total Data: ' . number_format(count($rows), 0, ',', '.') . ' publikasi · Dicetak oleh: ' . $operator,
            'orientation' => 'landscape',
            'totals_row' => [
                'label' => 'TOTAL KESELURUHAN (' . number_format(count($rows), 0, ',', '.') . ' Publikasi)',
                'colspan' => 3,
                'cells' => [
                    ['value' => number_format((int) $perf['totals']['views'], 0, ',', '.'), 'align' => 'right'],
                    ['value' => number_format((int) $perf['totals']['likes'], 0, ',', '.'), 'align' => 'right'],
                    ['value' => number_format((int) $perf['totals']['comments'], 0, ',', '.'), 'align' => 'right'],
                    ['value' => number_format((int) $perf['totals']['shares'], 0, ',', '.'), 'align' => 'right'],
                    ['value' => '-', 'align' => 'center'],
                ],
            ],
            'columns' => [
                ['key' => 'title', 'label' => 'Konten'],
                ['key' => 'account', 'label' => 'Akun Instagram'],
                ['key' => 'views', 'label' => 'Views', 'align' => 'right'],
                ['key' => 'likes', 'label' => 'Likes', 'align' => 'right'],
                ['key' => 'comments', 'label' => 'Komentar', 'align' => 'right'],
                ['key' => 'shares', 'label' => 'Shares', 'align' => 'right'],
                ['key' => 'recorded_at', 'label' => 'Terakhir Dicatat'],
            ],
            'rows' => $rows,
            'meta' => $meta,
        ];
    }
}
