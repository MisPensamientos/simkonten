<?php

namespace App\Http\Controllers;

use App\Http\Requests\CalendarMonthRequest;
use App\Models\ActivityLog;
use App\Models\Content;
use App\Models\InstagramAccount;
use App\Models\Platform;
use App\Models\Publication;
use App\Models\Schedule;
use App\Services\TimezoneService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CalendarController extends Controller
{
    /**
     * Menampilkan month view calendar untuk shared Admin workspace (SIMKONTEN v2).
     */
    public function index(CalendarMonthRequest $request)
    {
        $validated = $request->validated();
        $todayWita = now()->setTimezone(TimezoneService::TIMEZONE_WITA);

        $month = Carbon::create(
            $validated['year'] ?? $todayWita->year,
            $validated['month'] ?? $todayWita->month,
            1,
            0,
            0,
            0,
            TimezoneService::TIMEZONE_WITA,
        )->startOfMonth();
        $monthEnd = $month->copy()->endOfMonth();

        // Database menyimpan UTC; batas bulan dihitung di WITA lalu dikonversi.
        $rangeStart = $month->copy()->utc();
        $rangeEnd = $monthEnd->copy()->utc();

        $query = Content::query()
            ->select(['id', 'content_type_id', 'created_by', 'title', 'status', 'scheduled_at'])
            ->with([
                'contentType:id,name',
                'creator:id,name',
                'publications' => fn ($q) => $q->orderByDesc('id'),
            ])
            ->whereNotNull('scheduled_at')
            ->whereBetween('scheduled_at', [$rangeStart, $rangeEnd])
            ->orderBy('scheduled_at');

        $eventsByDate = $query->get()->groupBy(
            fn (Content $content) => TimezoneService::toWita($content->scheduled_at)?->toDateString(),
        );

        $calendarDays = [];
        $day = $month->copy()->startOfWeek();
        $gridEnd = $monthEnd->copy()->endOfWeek();
        while ($day->lte($gridEnd)) {
            $calendarDays[] = $day->copy();
            $day->addDay();
        }

        $schedulableContents = Content::query()
            ->with('contentType:id,name')
            ->whereIn('status', [Content::STATUS_APPROVED, Content::STATUS_DRAFT, Content::STATUS_REVISION])
            ->latest('id')
            ->limit(60)
            ->get(['id', 'content_type_id', 'title', 'status', 'scheduled_at']);

        $instagramAccounts = InstagramAccount::query()
            ->where('status', InstagramAccount::STATUS_CONNECTED)
            ->whereNull('superseded_at')
            ->orderBy('username')
            ->get();

        return view('calendar.index', [
            'month' => $month,
            'calendarDays' => $calendarDays,
            'eventsByDate' => $eventsByDate,
            'isAdmin' => true,
            'routeName' => 'admin.calendar',
            'schedulableContents' => $schedulableContents,
            'instagramAccounts' => $instagramAccounts,
        ]);
    }

    /**
     * Menjadwalkan 1 atau beberapa konten sekaligus dari halaman Jadwal (Scheduler) dengan Choosing Account.
     */
    public function scheduleBatch(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'content_ids' => ['required', 'array', 'min:1'],
            'content_ids.*' => ['integer', 'exists:contents,id'],
            'new_scheduled_at' => ['required', 'date', 'after:now'],
            'mode' => ['nullable', 'in:single,per_content'],
            'instagram_account_id' => ['nullable', 'integer', 'exists:instagram_accounts,id'],
            'account_map' => ['nullable', 'array'],
            'account_map.*' => ['nullable', 'integer', 'exists:instagram_accounts,id'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ], [
            'content_ids.required' => 'Pilih minimal satu konten untuk dijadwalkan.',
            'new_scheduled_at.required' => 'Tanggal dan jam tayang wajib diisi.',
            'new_scheduled_at.after' => 'Jadwal tayang harus di masa depan.',
        ]);

        $newScheduledAtUtc = TimezoneService::toUtcFromWita($validated['new_scheduled_at']);
        $reason = trim((string) ($validated['reason'] ?? '')) ?: 'Penjadwalan tayang';
        $mode = $validated['mode'] ?? 'single';

        $platform = Platform::instagramOnly()->first()
            ?? Platform::firstOrCreate(['slug' => 'instagram'], ['name' => 'Instagram', 'is_active' => true]);

        $contents = Content::query()
            ->whereIn('id', $validated['content_ids'])
            ->get();

        $scheduledCount = 0;

        DB::transaction(function () use ($request, $contents, $newScheduledAtUtc, $reason, $mode, $validated, $platform, &$scheduledCount): void {
            foreach ($contents as $content) {
                if (! $request->user()->can('reschedule', $content)) {
                    continue;
                }

                $oldScheduledAt = $content->scheduled_at;
                $content->update(['scheduled_at' => $newScheduledAtUtc]);

                Schedule::create([
                    'content_id' => $content->id,
                    'old_scheduled_at' => $oldScheduledAt,
                    'new_scheduled_at' => $newScheduledAtUtc,
                    'reason' => $reason,
                    'created_by' => $request->user()->id,
                    'created_at' => now(),
                ]);

                $accountId = $mode === 'per_content'
                    ? ($validated['account_map'][$content->id] ?? null)
                    : ($validated['instagram_account_id'] ?? null);

                if (! empty($accountId)) {
                    Publication::updateOrCreate(
                        [
                            'content_id' => $content->id,
                            'platform_id' => $platform->id,
                        ],
                        [
                            'instagram_account_id' => (int) $accountId,
                            'status' => Publication::STATUS_DRAFT,
                            'published_via' => 'composio',
                        ]
                    );
                }

                ActivityLog::create([
                    'user_id' => $request->user()->id,
                    'activity' => 'SCHEDULE_CONTENT',
                    'description' => "Menjadwalkan konten '{$content->title}' pada ".TimezoneService::formatHumanWita($newScheduledAtUtc),
                    'created_at' => now(),
                ]);

                $scheduledCount++;
            }
        });

        $message = $scheduledCount === 1
            ? '1 konten berhasil dijadwalkan untuk tayang otomatis.'
            : "{$scheduledCount} konten berhasil dijadwalkan untuk tayang otomatis.";

        return redirect()
            ->route('admin.calendar')
            ->with('success', $message);
    }

    /**
     * Endpoint JSON ringan untuk auto-refresh status jadwal & publikasi di halaman Jadwal.
     */
    public function status(CalendarMonthRequest $request)
    {
        $validated = $request->validated();
        $todayWita = now()->setTimezone(TimezoneService::TIMEZONE_WITA);

        $month = Carbon::create(
            $validated['year'] ?? $todayWita->year,
            $validated['month'] ?? $todayWita->month,
            1,
            0,
            0,
            0,
            TimezoneService::TIMEZONE_WITA,
        )->startOfMonth();

        $rangeStart = $month->copy()->utc();
        $rangeEnd = $month->copy()->endOfMonth()->utc();

        $contents = Content::query()
            ->select(['id', 'title', 'status', 'scheduled_at'])
            ->with(['publications' => fn ($q) => $q->orderByDesc('id')])
            ->whereNotNull('scheduled_at')
            ->whereBetween('scheduled_at', [$rangeStart, $rangeEnd])
            ->get();

        $items = [];
        $hasActiveJob = false;

        foreach ($contents as $content) {
            $latestPub = $content->publications->first();
            $pubStatus = $latestPub?->status;

            if (in_array($pubStatus, [Publication::STATUS_PENDING, Publication::STATUS_PROCESSING], true)) {
                $hasActiveJob = true;
            }

            $items[(string) $content->id] = [
                'title' => $content->title,
                'content_status' => $content->status,
                'pub_status' => $pubStatus,
                'last_error' => $latestPub?->last_error,
            ];
        }

        return response()->json([
            'has_active_job' => $hasActiveJob,
            'items' => $items,
        ]);
    }
}
