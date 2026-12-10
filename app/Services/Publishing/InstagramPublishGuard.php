<?php

namespace App\Services\Publishing;

use App\Exceptions\Publishing\InvalidPublicationStateException;
use App\Models\Content;
use App\Models\ContentFile;
use App\Models\Platform;
use App\Services\ContentMediaCompatibility;
use App\Services\VideoCropService;

class InstagramPublishGuard
{
    public const SUPPORTED_CONTENT_TYPES = [
        'single_image',
        'carousel',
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

        if (! in_array($contentTypeSlug, self::SUPPORTED_CONTENT_TYPES, true)) {
            throw new InvalidPublicationStateException(
                "Jenis konten '{$contentTypeSlug}' tidak didukung untuk publikasi Instagram."
            );
        }

        // 4. Validasi keberadaan dan kompatibilitas file media
        if ($contentTypeSlug === 'carousel') {
            $files = $content->files()->orderBy('version')->get();
            if ($files->count() < 2) {
                throw new InvalidPublicationStateException(
                    "Konten Carousel '{$content->title}' memerlukan minimal 2 slide media untuk dipublikasikan."
                );
            }

            if ($files->count() > 10) {
                throw new InvalidPublicationStateException(
                    "Konten Carousel '{$content->title}' maksimal memiliki 10 slide media."
                );
            }

            foreach ($files as $carouselFile) {
                $error = $this->compatibility->validateStoredFile(
                    $contentTypeSlug,
                    $carouselFile->file_type,
                    $carouselFile->file_name
                );

                if ($error !== null) {
                    throw new InvalidPublicationStateException(
                        "File materi '{$carouselFile->file_name}' tidak kompatibel dengan jenis konten 'carousel': {$error}"
                    );
                }

                $this->assertVideoDurationValid($contentTypeSlug, $carouselFile);
            }

            return;
        }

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

        $this->assertVideoDurationValid($contentTypeSlug, $file);
    }

    private function assertVideoDurationValid(string $contentTypeSlug, ContentFile $file): void
    {
        if (! $file->isVideo()) {
            return;
        }

        $duration = app(VideoCropService::class)->probeDuration((string) $file->file_path);
        if ($duration === null) {
            return;
        }

        $durationError = $this->compatibility->validateVideoDuration($contentTypeSlug, $duration);
        if ($durationError !== null) {
            throw new InvalidPublicationStateException(
                "Video '{$file->file_name}' tidak memenuhi syarat durasi Instagram: {$durationError}"
            );
        }
    }
}
