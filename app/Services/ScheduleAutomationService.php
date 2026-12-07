<?php

namespace App\Services;

use App\Models\Content;
use App\Models\Notification;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ScheduleAutomationService
{
    private const OVERDUE_ELIGIBLE_STATUSES = [Content::STATUS_APPROVED];

    private const REMINDER_ELIGIBLE_STATUSES = [Content::STATUS_DRAFT, Content::STATUS_APPROVED];

    private const REMINDER_DAYS = [7, 3, 1];

    public function __construct(private readonly NotificationService $notifications) {}

    /**
     * Process current schedule deadlines safely for repeated command execution.
     *
     * @return array{processed: int, overdue: int, reminders: int, notifications: int, skipped: int, errors: int}
     */
    public function process(bool $dryRun = false): array
    {
        $report = ['processed' => 0, 'overdue' => 0, 'reminders' => 0, 'notifications' => 0, 'skipped' => 0, 'errors' => 0];
        $now = now();

        Content::query()
            ->whereNotNull('scheduled_at')
            ->where('scheduled_at', '<=', $now)
            ->whereIn('status', self::OVERDUE_ELIGIBLE_STATUSES)
            ->select('id')
            ->chunkById(100, function ($contents) use (&$report, $dryRun, $now) {
                foreach ($contents as $content) {
                    $this->processOverdue($content->id, $now, $dryRun, $report);
                }
            });

        foreach (self::REMINDER_DAYS as $days) {
            [$dayStart, $dayEnd] = $this->witaDayBounds($now->copy()->addDays($days));

            Content::query()
                ->whereNotNull('scheduled_at')
                ->where('scheduled_at', '>=', $dayStart)
                ->where('scheduled_at', '<', $dayEnd)
                ->whereIn('status', self::REMINDER_ELIGIBLE_STATUSES)
                ->select('id')
                ->chunkById(100, function ($contents) use (&$report, $dryRun, $dayStart, $dayEnd, $days) {
                    foreach ($contents as $content) {
                        $this->processReminder($content->id, $dayStart, $dayEnd, $days, $dryRun, $report);
                    }
                });
        }

        [$todayStart, $todayEnd] = $this->witaDayBounds($now);

        Content::query()
            ->whereNotNull('scheduled_at')
            ->where('scheduled_at', '>=', $todayStart)
            ->where('scheduled_at', '<', $todayEnd)
            ->whereIn('status', self::REMINDER_ELIGIBLE_STATUSES)
            ->select('id')
            ->chunkById(100, function ($contents) use (&$report, $dryRun, $todayStart, $todayEnd) {
                foreach ($contents as $content) {
                    $this->processDeadlineDay($content->id, $todayStart, $todayEnd, $dryRun, $report);
                }
            });

        return $report;
    }

    /** @param array<string, int> $report */
    private function processOverdue(int $contentId, Carbon $now, bool $dryRun, array &$report): void
    {
        try {
            DB::transaction(function () use ($contentId, $now, $dryRun, &$report) {
                $content = Content::query()->lockForUpdate()->find($contentId);
                if (! $content || ! $content->scheduled_at || $content->scheduled_at->gt($now) || ! in_array($content->status, self::OVERDUE_ELIGIBLE_STATUSES, true)) {
                    $report['skipped']++;

                    return;
                }

                $report['processed']++;
                if ($dryRun) {
                    $report['overdue']++;

                    return;
                }

                // Di SIMKONTEN v2, keterlambatan dihitung secara runtime dan TIDAK mengubah contents.status
                $report['overdue']++;
                $report['notifications'] += $this->notifyRecipients(
                    $content,
                    'overdue',
                    'Konten melewati jadwal tayang',
                    "Konten '{$content->title}' telah melewati jadwal tayang ".TimezoneService::formatHumanWita($content->scheduled_at).'.',
                    $now,
                );
            });
        } catch (\Throwable $exception) {
            $report['errors']++;
            Log::error('Schedule automation failed while processing overdue content.', ['content_id' => $contentId, 'exception' => $exception]);
        }
    }

    /** @param array<string, int> $report */
    private function processReminder(int $contentId, Carbon $dayStart, Carbon $dayEnd, int $days, bool $dryRun, array &$report): void
    {
        try {
            DB::transaction(function () use ($contentId, $dayStart, $dayEnd, $days, $dryRun, &$report) {
                $content = Content::query()->lockForUpdate()->find($contentId);
                if (! $content || ! $content->scheduled_at || $content->scheduled_at->lt($dayStart) || $content->scheduled_at->gte($dayEnd) || ! in_array($content->status, self::REMINDER_ELIGIBLE_STATUSES, true)) {
                    $report['skipped']++;

                    return;
                }

                $report['processed']++;
                if ($dryRun) {
                    $report['reminders']++;

                    return;
                }

                $report['reminders']++;
                $report['notifications'] += $this->notifyRecipients(
                    $content,
                    'deadline_reminder',
                    "Pengingat jadwal tayang H-{$days}",
                    "Konten '{$content->title}' dijadwalkan tayang pada ".TimezoneService::formatHumanWita($content->scheduled_at)." (H-{$days}).",
                    now(),
                );
            });
        } catch (\Throwable $exception) {
            $report['errors']++;
            Log::error('Schedule automation failed while processing deadline reminder.', ['content_id' => $contentId, 'days' => $days, 'exception' => $exception]);
        }
    }

    /** @param array<string, int> $report */
    private function processDeadlineDay(int $contentId, Carbon $todayStart, Carbon $todayEnd, bool $dryRun, array &$report): void
    {
        try {
            DB::transaction(function () use ($contentId, $todayStart, $todayEnd, $dryRun, &$report) {
                $content = Content::query()->lockForUpdate()->find($contentId);
                if (! $content || ! $content->scheduled_at || $content->scheduled_at->lt($todayStart) || $content->scheduled_at->gte($todayEnd) || ! in_array($content->status, self::REMINDER_ELIGIBLE_STATUSES, true)) {
                    $report['skipped']++;

                    return;
                }

                $report['processed']++;
                if ($dryRun) {
                    $report['reminders']++;

                    return;
                }

                $report['reminders']++;
                $report['notifications'] += $this->notifyRecipients(
                    $content,
                    'deadline_day',
                    'Jadwal tayang hari ini',
                    "Konten '{$content->title}' dijadwalkan tayang hari ini pada ".TimezoneService::formatHumanWita($content->scheduled_at).'.',
                    $todayStart,
                );
            });
        } catch (\Throwable $exception) {
            $report['errors']++;
            Log::error('Schedule automation failed while processing deadline-day reminder.', ['content_id' => $contentId, 'exception' => $exception]);
        }
    }

    /**
     * Batas hari WITA dalam UTC, half-open [start, end).
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    private function witaDayBounds(Carbon $moment): array
    {
        $start = $moment->copy()
            ->setTimezone(TimezoneService::TIMEZONE_WITA)
            ->startOfDay()
            ->utc();

        return [$start, $start->copy()->addDay()];
    }

    private function notifyRecipients(Content $content, string $type, string $title, string $message, Carbon $window): int
    {
        $sent = 0;
        $windowStart = $window->copy()
            ->setTimezone(TimezoneService::TIMEZONE_WITA)
            ->startOfDay()
            ->utc();

        $recipients = User::query()
            ->where('is_active', true)
            ->where('role', User::ROLE_ADMIN)
            ->get(['id']);

        foreach ($recipients as $recipient) {
            $alreadySent = Notification::query()
                ->where('user_id', $recipient->id)
                ->where('content_id', $content->id)
                ->where('type', $type)
                ->where('created_at', '>=', $windowStart)
                ->exists();

            if ($alreadySent) {
                continue;
            }

            $this->notifications->send($recipient->id, $title, $message, $type, $content->id);
            $sent++;
        }

        return $sent;
    }
}
