<?php

namespace App\Jobs\Publishing;

use App\Models\ActivityLog;
use App\Models\Content;
use App\Models\Publication;
use App\Models\User;
use App\Services\NotificationService;
use App\Services\Publishing\InstagramPublisher;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PublishContentJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Jumlah maksimum percobaan otomatis.
     */
    public int $tries = 1;

    public function __construct(
        public readonly int $publicationId
    ) {}

    public function handle(
        InstagramPublisher $instagramPublisher,
        NotificationService $notifications
    ): void {
        $publication = Publication::with(['content.contentType', 'content.files', 'platform'])
            ->findOrFail($this->publicationId);

        $content = $publication->content;
        $platform = $publication->platform;

        // Idempotency: Jika sudah terpublikasi, jangan lakukan apa-apa
        if ($publication->isPublished() || ! empty($publication->external_post_id)) {
            Log::info("PublishContentJob: Publikasi ID {$this->publicationId} sudah terbit, melewatkan eksekusi.");

            return;
        }

        // Transisi ke status processing & catat percobaan
        $publication->update([
            'status' => Publication::STATUS_PROCESSING,
            'publish_started_at' => now(),
            'attempts' => $publication->attempts + 1,
            'published_via' => 'composio',
        ]);

        try {
            // Resolve aktor ActivityLog. Publikasi terjadwal datang tanpa
            // user (content->created_by bisa null), fallback ke admin aktif.
            $actorId = $this->resolveActorId($content);

            // Saat ini didukung: Instagram via Composio
            $platformSlug = strtolower($platform->slug ?? $platform->name);
            if ($platformSlug !== 'instagram') {
                throw new \InvalidArgumentException("Platform '{$platform->name}' belum didukung untuk penerbitan otomatis.");
            }

            $result = $instagramPublisher->publish($publication);

            // Persist hasil publikasi sukses di dalam transaksi
            DB::transaction(function () use ($publication, $content, $platform, $result, $notifications, $actorId) {
                $publication->update([
                    'status' => Publication::STATUS_PUBLISHED,
                    'external_container_id' => $result->externalContainerId,
                    'external_post_id' => $result->externalPostId,
                    'publication_url' => $result->publicationUrl,
                    'published_at' => $result->publishedAt ?? now(),
                    'published_via' => $result->publishedVia,
                    'last_error' => null,
                ]);

                // Transisi konten: IN_PROGRESS -> PUBLISHED
                if ($content->status === Content::STATUS_APPROVED) {
                    $content->update(['status' => Content::STATUS_PUBLISHED]);
                }

                $formattedTime = now()->format('d M Y H:i');

                // Catat di ActivityLog
                ActivityLog::create([
                    'user_id' => $actorId,
                    'activity' => 'PUBLISH_CONTENT',
                    'description' => "Mempublikasikan konten '{$content->title}' ke {$platform->name} via Composio pada {$formattedTime}. Post ID: {$result->externalPostId}",
                    'created_at' => now(),
                ]);

                // Kirim notifikasi ke admin
                $notificationTitle = 'Konten berhasil dipublikasikan ke Instagram';
                $notificationMessage = "Konten '{$content->title}' berhasil dipublikasikan via Composio ke {$platform->name} pada {$formattedTime}.";

                User::query()
                    ->where('is_active', true)
                    ->where('role', User::ROLE_ADMIN)
                    ->select('id')
                    ->each(function (User $recipient) use ($notifications, $content, $notificationTitle, $notificationMessage) {
                        $notifications->send(
                            user: $recipient,
                            title: $notificationTitle,
                            message: $notificationMessage,
                            type: 'publication_success',
                            contentId: $content->id,
                        );
                    });
            });

            Log::info("PublishContentJob: Konten ID {$content->id} berhasil dipublikasikan ke Instagram via Composio (Post ID: {$result->externalPostId}).");
        } catch (\Throwable $e) {
            $sanitizedError = $this->sanitizeError($e->getMessage());

            $publication->update([
                'status' => Publication::STATUS_FAILED,
                'last_error' => $sanitizedError,
            ]);

            Log::error("PublishContentJob FAILED for Publication ID {$this->publicationId}: {$sanitizedError}");

            throw $e;
        }
    }

    /**
     * Resolve user_id valid untuk ActivityLog. Publikasi terjadwal datang
     * tanpa user (content->created_by bisa null), fallback ke admin aktif.
     */
    private function resolveActorId(Content $content): int
    {
        if ($content->created_by !== null) {
            return (int) $content->created_by;
        }

        $actorId = User::query()
            ->where('is_active', true)
            ->where('role', User::ROLE_ADMIN)
            ->orderBy('id')
            ->value('id');

        if ($actorId === null) {
            throw new \InvalidArgumentException(
                'Penerbitan terjadwal tidak dapat dilanjutkan: tidak ada admin aktif sebagai aktor ActivityLog.'
            );
        }

        return (int) $actorId;
    }

    /**
     * Pastikan secret tidak disimpan dalam last_error database.
     */
    private function sanitizeError(string $message): string
    {
        $apiKey = config('services.composio.api_key');
        if (! empty($apiKey)) {
            $message = str_replace($apiKey, '[REDACTED]', $message);
        }

        return mb_substr($message, 0, 2000);
    }
}
