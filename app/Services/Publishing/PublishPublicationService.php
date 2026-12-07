<?php

namespace App\Services\Publishing;

use App\Exceptions\Publishing\InvalidPublicationStateException;
use App\Jobs\Publishing\PublishContentJob;
use App\Models\Content;
use App\Models\InstagramAccount;
use App\Models\Platform;
use App\Models\Publication;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class PublishPublicationService
{
    public function __construct(
        private readonly InstagramPublishGuard $instagramGuard
    ) {}

    /**
     * Memulai proses penerbitan konten ke platform target.
     *
     *
     * @throws AuthorizationException
     * @throws InvalidPublicationStateException
     */
    public function publish(
        Content $content,
        Platform $platform,
        ?User $user = null,
        ?InstagramAccount $instagramAccount = null,
    ): Publication {
        // 1. Validasi Guard sesuai platform target
        $platformSlug = strtolower($platform->slug ?? $platform->name);
        if ($platformSlug === 'instagram') {
            $this->instagramGuard->validate($content, $platform);
        } else {
            throw new InvalidPublicationStateException("Penerbitan otomatis untuk platform '{$platform->name}' belum didukung.");
        }

        // 2. Otorisasi (jika user diberikan)
        if ($user !== null && ! Gate::forUser($user)->allows('publish', $content)) {
            throw new AuthorizationException('Anda tidak memiliki izin untuk mempublikasikan konten ini.');
        }

        // 3. Database transaction: Ambil atau buat record Publication
        $publication = DB::transaction(function () use ($content, $platform, $instagramAccount) {
            $lockedContent = Content::query()->lockForUpdate()->findOrFail($content->id);
            $lockedPlatform = Platform::query()->lockForUpdate()->findOrFail($platform->id);

            $existingQuery = Publication::query()
                ->where('content_id', $lockedContent->id)
                ->where('platform_id', $lockedPlatform->id);

            if ($instagramAccount !== null) {
                $existingQuery->where('instagram_account_id', $instagramAccount->id);
            } else {
                $existingQuery->whereNull('instagram_account_id');
            }

            $existing = $existingQuery->lockForUpdate()->first();

            if ($existing) {
                if ($existing->isPublished() || ! empty($existing->external_post_id)) {
                    throw new InvalidPublicationStateException("Konten ini sudah berhasil dipublikasikan ke {$lockedPlatform->name}.");
                }

                if ($existing->status === Publication::STATUS_PENDING || $existing->isProcessing()) {
                    throw new InvalidPublicationStateException("Penerbitan konten ke {$lockedPlatform->name} sedang berlangsung.");
                }

                $existing->update([
                    'status' => Publication::STATUS_PENDING,
                    'published_via' => 'composio',
                    'last_error' => null,
                ]);

                return $existing;
            }

            try {
                return Publication::create([
                    'content_id' => $lockedContent->id,
                    'platform_id' => $lockedPlatform->id,
                    'instagram_account_id' => $instagramAccount?->id,
                    'status' => Publication::STATUS_PENDING,
                    'published_via' => 'composio',
                    'attempts' => 0,
                ]);
            } catch (QueryException $e) {
                // Unique(content_id, platform_id) menjaga agar dua dispatch konkuren
                // tidak pernah menghasilkan dua record publikasi. Pada race yang sangat
                // sempit, pemenang sudah membuat record di antara SELECT ... lock dan
                // INSERT ini; muat ulang record pemenang dan patuhi aturan idempotensi.
                if ($e->getCode() !== '23000' && ! str_contains($e->getMessage(), 'UNIQUE')) {
                    throw $e;
                }

                $winner = Publication::query()
                    ->where('content_id', $lockedContent->id)
                    ->where('platform_id', $lockedPlatform->id)
                    ->lockForUpdate()
                    ->first();

                if (! $winner) {
                    throw $e;
                }

                if ($winner->isPublished() || ! empty($winner->external_post_id)) {
                    throw new InvalidPublicationStateException("Konten ini sudah berhasil dipublikasikan ke {$lockedPlatform->name}.");
                }

                if ($winner->status === Publication::STATUS_PENDING || $winner->isProcessing()) {
                    throw new InvalidPublicationStateException("Penerbitan konten ke {$lockedPlatform->name} sedang berlangsung.");
                }

                $winner->update([
                    'status' => Publication::STATUS_PENDING,
                    'published_via' => 'composio',
                    'last_error' => null,
                ]);

                return $winner;
            }
        });

        // 4. Dispatch background job
        PublishContentJob::dispatch($publication->id);

        return $publication;
    }
}
