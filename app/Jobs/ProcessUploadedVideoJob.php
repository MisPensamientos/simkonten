<?php

namespace App\Jobs;

use App\Models\ContentFile;
use App\Services\VideoCropService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;

class ProcessUploadedVideoJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 180;

    /**
     * @param  array{zoom?: float|int, panNormX?: float|int, panNormY?: float|int, trimStart?: float|int|null, trimEnd?: float|int|null, coverTime?: float|int|null}  $cropOptions
     */
    public function __construct(
        public readonly int $contentFileId,
        public readonly string $aspectRatio,
        public readonly array $cropOptions = [],
        public readonly ?float $maxDuration = null,
        public readonly bool $extractCover = false,
        public readonly float $coverTime = 0.0,
    ) {}

    public function handle(VideoCropService $videoCropService): void
    {
        $file = ContentFile::query()->find($this->contentFileId);
        if (! $file || ! $file->file_path) {
            return;
        }

        $disk = Storage::disk('local');
        if (! $disk->exists($file->file_path)) {
            return;
        }

        $originalPath = $file->file_path;
        $processedPath = $videoCropService->processStoredVideo(
            $originalPath,
            $this->aspectRatio,
            $this->cropOptions,
            $this->maxDuration,
        );

        $updates = [];
        if ($processedPath !== $originalPath) {
            $updates['file_path'] = $processedPath;
            $updates['file_type'] = 'video/mp4';
            if ($disk->exists($processedPath)) {
                $updates['file_size'] = $disk->size($processedPath);
            }
        }

        if ($this->extractCover && ! $file->cover_path) {
            $coverPath = $videoCropService->extractCoverFrame($processedPath, $this->coverTime);
            if ($coverPath !== null) {
                $updates['cover_path'] = $coverPath;
            }
        }

        if ($updates !== []) {
            $file->update($updates);
        }
    }
}
