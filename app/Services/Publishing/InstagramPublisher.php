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

        // 3. Resolve format media, kredensial akun Composio, dan caption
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

        // 4. Langkah 1: Buat Media Container (atau gunakan yang sudah ada jika retry)
        $containerId = $publication->external_container_id;

        if ($contentTypeSlug !== 'carousel') {
            $file = $this->mediaUrlResolver->resolveFile($content);
            $mediaUrl = $this->mediaUrlResolver->resolveUrl($file);
        }

        if (empty($containerId)) {
            if ($contentTypeSlug === 'carousel') {
                $containerId = $this->createCarouselContainer(
                    content: $content,
                    caption: $caption,
                    targetIgUserId: $targetIgUserId,
                    connectedAccountId: $connectedAccountId,
                    composioUserId: $composioUserId,
                );
            } else {
                $mediaParams = $this->buildMediaParams($contentTypeSlug, $file, $mediaUrl, $caption);

                $createResponse = $this->postMediaContainer(
                    $targetIgUserId,
                    $mediaParams,
                    $connectedAccountId,
                    $composioUserId,
                );
                $containerId = (string) ($createResponse['data']['id'] ?? '');
            }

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
        $publishWaitSeconds = $contentTypeSlug === 'reels' ? 180 : 90;
        $publishResponse = $connectedAccountId !== null
            ? $this->composioClient->postIgUserMediaPublish(
                $targetIgUserId,
                $containerId,
                maxWaitSeconds: $publishWaitSeconds,
                connectedAccountId: $connectedAccountId,
                userId: $composioUserId,
            )
            : $this->composioClient->postIgUserMediaPublish(
                $targetIgUserId,
                $containerId,
                maxWaitSeconds: $publishWaitSeconds,
            );

        $postId = (string) ($publishResponse['data']['id'] ?? '');

        if (empty($postId)) {
            throw new ComposioExecutionException(
                'Composio berhasil mempublikasikan container namun tidak mengembalikan ID post Instagram (data.id kosong).',
                toolSlug: 'INSTAGRAM_POST_IG_USER_MEDIA_PUBLISH'
            );
        }

        // 7. Ambil permalink asli dari Instagram Graph API (fallback ke /p/{postId}/ bila belum tersedia)
        $publicationUrl = $this->resolvePermalink(
            postId: $postId,
            contentTypeSlug: $contentTypeSlug,
            targetIgUserId: $targetIgUserId,
            account: $account,
            connectedAccountId: $connectedAccountId,
            composioUserId: $composioUserId,
        );

        return new PublicationResult(
            externalContainerId: $containerId,
            externalPostId: $postId,
            publicationUrl: $publicationUrl,
            publishedAt: now(),
            publishedVia: 'composio'
        );
    }

    /**
     * Membuat child container per slide lalu menggabungkannya ke parent container CAROUSEL.
     */
    private function createCarouselContainer(
        Content $content,
        string $caption,
        string $targetIgUserId,
        ?string $connectedAccountId,
        ?string $composioUserId,
    ): string {
        $files = $this->mediaUrlResolver->resolveFiles($content);
        $childContainerIds = [];
        $hasVideoChild = false;

        foreach ($files as $slideFile) {
            $slideUrl = $this->mediaUrlResolver->resolveUrl($slideFile);
            $kind = $this->compatibility->classifyStored(
                $slideFile->file_type ?? '',
                $slideFile->file_name ?? ''
            );

            if ($kind === 'video') {
                $hasVideoChild = true;
            }

            $childParams = $kind === 'video'
                ? [
                    'video_url' => $slideUrl,
                    'media_type' => 'VIDEO',
                    'is_carousel_item' => true,
                ]
                : [
                    'image_url' => $slideUrl,
                    'is_carousel_item' => true,
                ];

            $childResponse = $this->postMediaContainer(
                $targetIgUserId,
                $childParams,
                $connectedAccountId,
                $composioUserId,
            );

            $childId = (string) ($childResponse['data']['id'] ?? '');
            if ($childId === '') {
                throw new ComposioExecutionException(
                    "Composio gagal membuat child container Carousel untuk berkas '{$slideFile->file_name}'.",
                    toolSlug: 'INSTAGRAM_POST_IG_USER_MEDIA'
                );
            }

            $childContainerIds[] = $childId;
        }

        $parentResponse = $this->postMediaContainer(
            $targetIgUserId,
            [
                'media_type' => 'CAROUSEL',
                'children' => array_values($childContainerIds),
                'caption' => $caption,
            ],
            $connectedAccountId,
            $composioUserId,
            maxAttempts: $hasVideoChild ? 5 : 3,
            retryDelaySeconds: $hasVideoChild ? 6 : 4,
        );

        return (string) ($parentResponse['data']['id'] ?? '');
    }

    /**
     * @param  array<string, mixed>  $mediaParams
     * @return array<string, mixed>
     */
    private function postMediaContainer(
        string $targetIgUserId,
        array $mediaParams,
        ?string $connectedAccountId,
        ?string $composioUserId,
        int $maxAttempts = 3,
        int $retryDelaySeconds = 4,
    ): array {
        $attempt = 0;

        while (true) {
            $attempt++;

            try {
                return $connectedAccountId !== null
                    ? $this->composioClient->postIgUserMedia(
                        $targetIgUserId,
                        $mediaParams,
                        $connectedAccountId,
                        $composioUserId,
                    )
                    : $this->composioClient->postIgUserMedia($targetIgUserId, $mediaParams);
            } catch (ComposioExecutionException $e) {
                if ($attempt >= $maxAttempts || ! $this->isTransientContainerError($e->getMessage())) {
                    throw $e;
                }

                sleep($retryDelaySeconds);
            }
        }
    }

    private function isTransientContainerError(string $message): bool
    {
        $lower = strtolower($message);

        return str_contains($lower, 'status 500')
            || str_contains($lower, 'unexpected error')
            || str_contains($lower, 'media id is not available')
            || str_contains($lower, 'not ready')
            || str_contains($lower, 'please retry');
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
            'reels' => array_filter([
                'video_url' => $mediaUrl,
                'caption' => $caption,
                'media_type' => 'REELS',
                'cover_url' => ! empty($file->cover_path) ? $this->mediaUrlResolver->resolveCoverUrl($file) : null,
            ], fn ($v) => $v !== null),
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

    /**
     * Mengambil permalink asli postingan dari Instagram agar tombol "Buka di Instagram" mengarah ke URL valid.
     */
    private function resolvePermalink(
        string $postId,
        string $contentTypeSlug,
        string $targetIgUserId,
        ?InstagramAccount $account,
        ?string $connectedAccountId,
        ?string $composioUserId,
    ): string {
        if ($contentTypeSlug === 'story') {
            $username = trim((string) ($account?->username ?? ''), " \t\n\r\0\x0B@");

            return $username !== ''
                ? "https://www.instagram.com/stories/{$username}/{$postId}/"
                : "https://www.instagram.com/p/{$postId}/";
        }

        try {
            $response = $connectedAccountId !== null
                ? $this->composioClient->getUserMedia(
                    $targetIgUserId,
                    10,
                    $connectedAccountId,
                    $composioUserId,
                )
                : $this->composioClient->getUserMedia($targetIgUserId, 10);

            $items = $response['data']['data'] ?? [];
            if (is_array($items)) {
                foreach ($items as $item) {
                    if ((string) ($item['id'] ?? '') === $postId && ! empty($item['permalink'])) {
                        return (string) $item['permalink'];
                    }
                }
            }
        } catch (\Throwable) {
            // Fallback ke format berbasis ID bila endpoint/mock tidak mengembalikan permalink
        }

        return "https://www.instagram.com/p/{$postId}/";
    }
}
