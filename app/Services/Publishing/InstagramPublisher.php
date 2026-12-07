<?php

namespace App\Services\Publishing;

use App\Exceptions\Publishing\ComposioExecutionException;
use App\Models\Content;
use App\Models\ContentFile;
use App\Models\InstagramAccount;
use App\Models\Publication;
use App\Services\ContentMediaCompatibility;
use App\Services\Instagram\ComposioUserIdResolver;
use App\Services\Publishing\Composio\ComposioClient;

class InstagramPublisher
{
    public function __construct(
        private readonly ComposioClient $composioClient,
        private readonly MediaUrlResolver $mediaUrlResolver,
        private readonly InstagramPublishGuard $guard,
        private readonly ContentMediaCompatibility $compatibility,
        private readonly ?ComposioUserIdResolver $userIdResolver = null,
    ) {}

    /**
     * Publikasikan konten ke Instagram melalui Composio.
     *
     * @param  string  $igUserId  Default "me"
     *
     * @throws \Throwable
     */
    public function publish(Publication $publication, string $igUserId = 'me'): PublicationResult
    {
        $content = $publication->content;
        $platform = $publication->platform;

        // 1. Validasi prakondisi bisnis (guard)
        $this->guard->validate($content, $platform);

        // 2. Cek Idempotency: Jika sudah terpublikasi secara eksternal, kembalikan hasil existing
        if ($publication->isPublished() || ! empty($publication->external_post_id)) {
            return new PublicationResult(
                externalContainerId: $publication->external_container_id ?? '',
                externalPostId: (string) $publication->external_post_id,
                publicationUrl: $publication->publication_url,
                publishedAt: $publication->published_at ?? now(),
                publishedVia: $publication->published_via ?? 'composio'
            );
        }

        // 3. Resolve ContentFile dan temporary signed HTTPS URL
        $file = $this->mediaUrlResolver->resolveFile($content);
        $mediaUrl = $this->mediaUrlResolver->resolveUrl($file);

        // 4. Resolve format media, kredensial akun Composio, dan payload parameter
        $contentTypeSlug = strtolower((string) ($content->contentType?->slug ?? ''));
        $caption = $this->formatCaption($content);

        $account = $publication->instagramAccount;
        $connectedAccountId = null;
        $composioUserId = null;
        $targetIgUserId = $igUserId;

        if ($account !== null
            && $account->status === InstagramAccount::STATUS_CONNECTED
            && $account->superseded_at === null
            && trim((string) $account->connected_account_id) !== '') {
            $connectedAccountId = (string) $account->connected_account_id;
            $targetIgUserId = trim((string) ($account->ig_user_id ?? '')) !== '' ? (string) $account->ig_user_id : $igUserId;
            if ($account->user !== null) {
                $resolver = $this->userIdResolver ?? app(ComposioUserIdResolver::class);
                $composioUserId = $resolver->forUser($account->user);
            }
        }

        // 5. Langkah 1: Buat Media Container (atau gunakan yang sudah ada jika retry)
        $containerId = $publication->external_container_id;

        if (empty($containerId)) {
            $mediaParams = $this->buildMediaParams($contentTypeSlug, $file, $mediaUrl, $caption);

            $createResponse = $connectedAccountId !== null
                ? $this->composioClient->postIgUserMedia(
                    $targetIgUserId,
                    $mediaParams,
                    $connectedAccountId,
                    $composioUserId,
                )
                : $this->composioClient->postIgUserMedia($targetIgUserId, $mediaParams);
            $containerId = (string) ($createResponse['data']['id'] ?? '');

            if (empty($containerId)) {
                throw new ComposioExecutionException(
                    'Composio berhasil dieksekusi namun tidak mengembalikan ID container Instagram (data.id kosong).',
                    toolSlug: 'INSTAGRAM_POST_IG_USER_MEDIA'
                );
            }

            // Simpan container ID segera agar reusable saat retry
            $publication->update([
                'external_container_id' => $containerId,
            ]);
        }

        // 6. Langkah 2: Publikasikan Media Container
        $publishResponse = $connectedAccountId !== null
            ? $this->composioClient->postIgUserMediaPublish(
                $targetIgUserId,
                $containerId,
                maxWaitSeconds: 90,
                connectedAccountId: $connectedAccountId,
                userId: $composioUserId,
            )
            : $this->composioClient->postIgUserMediaPublish(
                $targetIgUserId,
                $containerId,
                maxWaitSeconds: 90,
            );

        $postId = (string) ($publishResponse['data']['id'] ?? '');

        if (empty($postId)) {
            throw new ComposioExecutionException(
                'Composio berhasil mempublikasikan container namun tidak mengembalikan ID post Instagram (data.id kosong).',
                toolSlug: 'INSTAGRAM_POST_IG_USER_MEDIA_PUBLISH'
            );
        }

        // 7. Bentuk URL publikasi jika ID valid
        $publicationUrl = "https://www.instagram.com/p/{$postId}/";

        return new PublicationResult(
            externalContainerId: $containerId,
            externalPostId: $postId,
            publicationUrl: $publicationUrl,
            publishedAt: now(),
            publishedVia: 'composio'
        );
    }

    /**
     * Membentuk parameter media sesuai slug content type dan klasifikasi file.
     *
     * @param  ContentFile  $file
     * @return array<string, mixed>
     */
    private function buildMediaParams(
        string $contentTypeSlug,
        $file,
        string $mediaUrl,
        string $caption
    ): array {
        return match ($contentTypeSlug) {
            'single_image' => [
                'image_url' => $mediaUrl,
                'caption' => $caption,
            ],
            'reels' => [
                'video_url' => $mediaUrl,
                'caption' => $caption,
                'media_type' => 'REELS',
            ],
            'story' => $this->buildStoryParams($file, $mediaUrl),
            default => throw new \InvalidArgumentException("Jenis konten '{$contentTypeSlug}' tidak didukung untuk Instagram."),
        };
    }

    /**
     * Story dapat berupa gambar atau video.
     */
    private function buildStoryParams($file, string $mediaUrl): array
    {
        $kind = $this->compatibility->classifyStored(
            $file->file_type ?? '',
            $file->file_name ?? ''
        );

        if ($kind === 'video') {
            return [
                'video_url' => $mediaUrl,
                'media_type' => 'STORIES',
            ];
        }

        return [
            'image_url' => $mediaUrl,
            'media_type' => 'STORIES',
        ];
    }

    /**
     * Format caption dari konten beserta hashtag bila belum termasuk.
     */
    private function formatCaption(Content $content): string
    {
        $caption = trim((string) ($content->caption ?? $content->description ?? $content->title ?? ''));
        $hashtags = Content::normalizeHashtags($content->hashtags);

        if ($hashtags !== null && ! str_contains($caption, $hashtags)) {
            return trim($caption."\n\n".$hashtags);
        }

        return $caption;
    }
}
