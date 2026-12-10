<?php

namespace App\Http\Controllers;

use App\Http\Requests\RescheduleContentRequest;
use App\Models\ActivityLog;
use App\Models\Content;
use App\Models\Platform;
use App\Models\Publication;
use App\Models\Schedule;
use App\Services\Publishing\InstagramPublishGuard;
use App\Services\TimezoneService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ContentScheduleController extends Controller
{
    /**
     * Menampilkan jadwal publikasi aktif dan histori penjadwalan ulang (shared admin workspace).
     */
    public function index(Request $request, Content $content)
    {
        Gate::authorize('viewSchedule', $content);

        $canReschedule = $request->user()->can('reschedule', $content);

        $schedules = $content->schedules()
            ->with('creator')
            ->latest('id')
            ->get();

        return view('admin.contents.schedules.index', compact('content', 'schedules', 'canReschedule'));
    }

    /**
     * Menyimpan perubahan jadwal publikasi (reschedule) secara atomik.
     */
    public function store(RescheduleContentRequest $request, Content $content)
    {
        Gate::authorize('reschedule', $content);

        DB::transaction(function () use ($request, $content) {
            $content = Content::query()->lockForUpdate()->findOrFail($content->id);

            $allowedStatuses = [Content::STATUS_DRAFT, Content::STATUS_REVISION, Content::STATUS_APPROVED];
            if (! in_array($content->status, $allowedStatuses, true)) {
                abort(403, "Konten dengan status {$content->status} tidak dapat di-reschedule.");
            }

            $oldScheduledAt = $content->scheduled_at;
            $newScheduledAt = TimezoneService::toUtcFromWita($request->validated('new_scheduled_at'));

            $content->update([
                'scheduled_at' => $newScheduledAt,
            ]);

            $reason = trim((string) $request->validated('reason')) ?: 'Penjadwalan tayang';

            Schedule::create([
                'content_id' => $content->id,
                'old_scheduled_at' => $oldScheduledAt,
                'new_scheduled_at' => $newScheduledAt,
                'reason' => $reason,
                'created_by' => $request->user()->id,
                'created_at' => now(),
            ]);

            // TASK-28.1: Pastikan Publication draft ada jika content type adalah format Instagram
            $contentTypeSlug = strtolower((string) ($content->contentType?->slug ?? ''));
            if (in_array($contentTypeSlug, InstagramPublishGuard::SUPPORTED_CONTENT_TYPES, true)) {
                $instagram = Platform::query()->where('slug', 'instagram')->first();
                if ($instagram) {
                    $instagramAccountId = $request->validated('instagram_account_id');
                    $match = [
                        'content_id' => $content->id,
                        'platform_id' => $instagram->id,
                        'instagram_account_id' => $instagramAccountId,
                    ];

                    Publication::firstOrCreate(
                        $match,
                        [
                            'status' => Publication::STATUS_DRAFT,
                            'published_via' => 'composio',
                        ]
                    );
                }
            }

            $oldDateStr = $oldScheduledAt ? TimezoneService::formatHumanWita($oldScheduledAt) : 'belum ditentukan';
            $newDateStr = TimezoneService::formatHumanWita($newScheduledAt);
            $reason = $request->validated('reason');

            ActivityLog::create([
                'user_id' => $request->user()->id,
                'activity' => 'RESCHEDULE_CONTENT',
                'description' => "Mengubah jadwal konten '{$content->title}' dari {$oldDateStr} ke {$newDateStr}. Alasan: {$reason}",
                'created_at' => now(),
            ]);
        });

        return back()->with('success', "Jadwal publikasi konten '{$content->title}' berhasil diperbarui.");
    }
}
