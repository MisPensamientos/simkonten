<?php

namespace App\Services\Publishing;

use App\Exceptions\Publishing\InvalidPublicationStateException;
use App\Models\Content;
use App\Models\Platform;
use App\Models\Publication;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ScheduledPublicationService
{
    public function __construct(
        private readonly PublishPublicationService $publishService,
        private readonly InstagramPublishGuard $instagramGuard
    ) {}

    /**
     * Memproses seluruh publikasi terjadwal yang telah jatuh tempo secara aman dan idempoten.
     *
     * @return array{processed: int, published: int, skipped: int, errors: int}
     */
    public function process(bool $dryRun = false): array
    {
        $report = [
            'processed' => 0,
            'published' => 0,
            'skipped' => 0,
            'errors' => 0,
        ];

        $now = now();

        // 1. Temukan publikasi kandidat yang berstatus DRAFT dan memiliki konten APPROVED dengan jadwal jatuh tempo
        $candidateIds = Publication::query()
            ->where('status', Publication::STATUS_DRAFT)
            ->whereNull('external_post_id')
            ->whereHas('content', function ($query) use ($now) {
                $query->whereNotNull('scheduled_at')
                    ->where('scheduled_at', '<=', $now)
                    ->where('status', Content::STATUS_APPROVED);
            })
            ->whereHas('platform', function ($query) {
                $query->where('is_active', true)
                    ->where('slug', 'instagram');
            })
            ->pluck('id');

        foreach ($candidateIds as $publicationId) {
            $this->processPublication($publicationId, $now, $dryRun, $report);
        }

        return $report;
    }

    /**
     * Memproses satu publikasi secara atomik untuk mencegah race condition antar-worker/scheduler.
     *
     * @param  array<string, int>  $report
     */
    private function processPublication(int $publicationId, Carbon $now, bool $dryRun, array &$report): void
    {
        try {
            // Evaluasi atomik dengan lockForUpdate
            $eligible = DB::transaction(function () use ($publicationId, $now) {
                $publication = Publication::query()
                    ->where('id', $publicationId)
                    ->where('status', Publication::STATUS_DRAFT)
                    ->lockForUpdate()
                    ->first();

                if (! $publication) {
                    return null;
                }

                $content = Content::query()->lockForUpdate()->find($publication->content_id);
                $platform = Platform::query()->lockForUpdate()->find($publication->platform_id);

                if (! $this->isEligible($publication, $content, $platform, $now)) {
                    return null;
                }

                return [$publication, $content, $platform];
            });

            if (! $eligible) {
                $report['skipped']++;

                return;
            }

            [$publication, $content, $platform] = $eligible;
            $report['processed']++;

            if ($dryRun) {
                $report['published']++;

                return;
            }

            // Panggil PublishPublicationService untuk validasi guard, transisi status ke pending, dan dispatch job
            $this->publishService->publish(
                $content,
                $platform,
                user: null,
                instagramAccount: $publication->instagramAccount,
            );
            $report['published']++;

            Log::info("Scheduled publication triggered successfully for Publication ID {$publicationId} (Content ID {$content->id})");
        } catch (InvalidPublicationStateException $e) {
            // Guard atau idempotency menolak (misal sudah diproses oleh worker paralel atau media tidak valid)
            $report['skipped']++;
            Log::info("Scheduled publication skipped for Publication ID {$publicationId}: {$e->getMessage()}");
        } catch (\Throwable $e) {
            $report['errors']++;
            Log::error("Scheduled publication execution failed for Publication ID {$publicationId}: {$e->getMessage()}", [
                'exception' => $e,
            ]);
        }
    }

    /**
     * Memeriksa seluruh kriteria eligibilitas TASK-28.1 untuk publikasi terjadwal.
     */
    private function isEligible(Publication $publication, ?Content $content, ?Platform $platform, Carbon $now): bool
    {
        // 1. Publikasi harus ada dan berstatus DRAFT tanpa external post ID
        if ($publication->status !== Publication::STATUS_DRAFT || ! empty($publication->external_post_id)) {
            return false;
        }

        // 2. Platform harus ada dan aktif
        if (! $platform || ! $platform->is_active) {
            return false;
        }

        // 3. Platform harus didukung (saat ini: Instagram)
        $platformSlug = strtolower($platform->slug ?? $platform->name);
        if ($platformSlug !== 'instagram') {
            return false;
        }

        // 4. Konten harus ada dan memiliki jadwal publikasi yang telah jatuh tempo
        if (! $content || ! $content->scheduled_at || $content->scheduled_at->gt($now)) {
            return false;
        }

        // 5. Konten wajib berstatus APPROVED (Human Gate harus dipatuhi)
        if ($content->status !== Content::STATUS_APPROVED) {
            return false;
        }

        // 6. Validasi kesiapan media sesuai guard
        try {
            $this->instagramGuard->validate($content, $platform);
        } catch (\Throwable $e) {
            Log::warning("Scheduled publication guard validation rejected Content ID {$content->id}: {$e->getMessage()}");

            return false;
        }

        return true;
    }
}
