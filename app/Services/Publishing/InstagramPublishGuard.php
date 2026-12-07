<?php

namespace App\Services\Publishing;

use App\Exceptions\Publishing\InvalidPublicationStateException;
use App\Models\Content;
use App\Models\Platform;
use App\Services\ContentMediaCompatibility;

class InstagramPublishGuard
{
    public const SUPPORTED_CONTENT_TYPES = [
        'single_image',
        'reels',
        'story',
    ];

    public function __construct(
        private readonly ContentMediaCompatibility $compatibility
    ) {}

    /**
     * Memvalidasi bahwa konten dan platform memenuhi semua prakondisi publikasi Instagram.
     *
     * @throws InvalidPublicationStateException
     */
    public function validate(Content $content, Platform $platform): void
    {
        // 1. Validasi status platform
        if (! $platform->is_active) {
            throw new InvalidPublicationStateException("Platform {$platform->name} sedang tidak aktif.");
        }

        $platformSlug = strtolower($platform->slug ?? $platform->name);
        if ($platformSlug !== 'instagram') {
            throw new InvalidPublicationStateException('Guard ini hanya memvalidasi publikasi untuk platform Instagram.');
        }

        // 2. Validasi status workflow konten (Human Gate)
        if ($content->status === Content::STATUS_DRAFT) {
            throw new InvalidPublicationStateException(
                'Konten berstatus DRAFT tidak dapat dipublikasikan. Konten harus melalui review human admin dan berstatus IN_PROGRESS.'
            );
        }

        $allowedStatuses = [Content::STATUS_APPROVED, Content::STATUS_PUBLISHED];
        if (! in_array($content->status, $allowedStatuses, true)) {
            throw new InvalidPublicationStateException(
                "Status konten '{$content->status}' tidak diizinkan untuk dipublikasikan."
            );
        }

        // 3. Validasi jenis konten (Content Type)
        $contentTypeSlug = strtolower((string) ($content->contentType?->slug ?? ''));

        if ($contentTypeSlug === 'carousel') {
            throw new InvalidPublicationStateException(
                'Publikasi format Carousel tidak didukung pada scope TASK-28.'
            );
        }

        if (! in_array($contentTypeSlug, self::SUPPORTED_CONTENT_TYPES, true)) {
            throw new InvalidPublicationStateException(
                "Jenis konten '{$contentTypeSlug}' tidak didukung untuk publikasi Instagram."
            );
        }

        // 4. Validasi keberadaan dan kompatibilitas file media
        $file = $content->files()->orderByDesc('version')->first();
        if (! $file) {
            throw new InvalidPublicationStateException(
                "Konten '{$content->title}' belum memiliki file media yang diunggah."
            );
        }

        $error = $this->compatibility->validateStoredFile(
            $contentTypeSlug,
            $file->file_type,
            $file->file_name
        );

        if ($error !== null) {
            throw new InvalidPublicationStateException(
                "File materi tidak kompatibel dengan jenis konten '{$contentTypeSlug}': {$error}"
            );
        }
    }
}
