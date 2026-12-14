<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Memotong rasio, durasi (trim start/end), dan mengekstrak frame cover video menggunakan FFmpeg.
 */
class VideoCropService
{
    /**
     * Resolusi standar Instagram per rasio aspek (lebar x tinggi, genap untuk H.264).
     *
     * @var array<string, array{0: int, 1: int}>
     */
    public const TARGET_DIMENSIONS = [
        '4/5' => [1080, 1350],
        '1/1' => [1080, 1080],
        '9/16' => [1080, 1920],
    ];

    /**
     * Bangun ekspresi filter FFmpeg `-vf` untuk crop & scale sesuai rasio + zoom/pan.
     *
     * @param  array{zoom?: float|int, panNormX?: float|int, panNormY?: float|int}  $crop
     */
    public function buildVideoFilter(string $aspectRatio, array $crop = []): string
    {
        [$outW, $outH] = self::TARGET_DIMENSIONS[$aspectRatio] ?? self::TARGET_DIMENSIONS['4/5'];
        $zoom = max(1.0, min(3.0, (float) ($crop['zoom'] ?? 1.0)));
        $panX = max(-1.5, min(1.5, (float) ($crop['panNormX'] ?? 0.0)));
        $panY = max(-1.5, min(1.5, (float) ($crop['panNormY'] ?? 0.0)));

        $scaledW = (int) (round(($outW * $zoom) / 2) * 2);
        $scaledH = (int) (round(($outH * $zoom) / 2) * 2);

        // FFmpeg crop: geser negatif dari pan karena pan kanan menggeser konten ke kanan (viewport ke kiri)
        $xOffset = sprintf('(iw-%d)/2-(%s*%d)', $outW, number_format($panX, 4, '.', ''), $outW);
        $yOffset = sprintf('(ih-%d)/2-(%s*%d)', $outH, number_format($panY, 4, '.', ''), $outH);

        return sprintf(
            'scale=%d:%d:force_original_aspect_ratio=increase,crop=%d:%d:max(0\,min(iw-%d\,%s)):max(0\,min(ih-%d\,%s)),setsar=1',
            $scaledW,
            $scaledH,
            $outW,
            $outH,
            $outW,
            $xOffset,
            $outH,
            $yOffset,
        );
    }

    /**
     * Membaca durasi video (detik) pada disk `local` menggunakan `ffprobe`.
     * Mengembalikan null bila file tidak ditemukan atau `ffprobe` tidak tersedia.
     */
    public function probeDuration(string $storedPath): ?float
    {
        if ($storedPath === '' || filter_var($storedPath, FILTER_VALIDATE_URL)) {
            return null;
        }

        $disk = Storage::disk('local');
        if (! $disk->exists($storedPath)) {
            return null;
        }

        $fullPath = $disk->path($storedPath);

        try {
            $result = Process::timeout(15)->run([
                'ffprobe',
                '-v', 'error',
                '-show_entries', 'format=duration',
                '-of', 'default=noprint_wrappers=1:nokey=1',
                $fullPath,
            ]);

            if (! $result->successful()) {
                return null;
            }

            $raw = trim($result->output());

            return is_numeric($raw) && (float) $raw > 0 ? (float) $raw : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Proses crop rasio + potong durasi video di disk `local`.
     * Mengembalikan path baru (atau path asal bila FFmpeg tidak tersedia / gagal).
     *
     * @param  array{zoom?: float|int, panNormX?: float|int, panNormY?: float|int, trimStart?: float|int|null, trimEnd?: float|int|null}  $options
     */
    public function processStoredVideo(
        string $storedPath,
        string $aspectRatio,
        array $options = [],
        ?float $maxDuration = null,
    ): string {
        $disk = Storage::disk('local');
        if (! $disk->exists($storedPath)) {
            return $storedPath;
        }

        $inputFullPath = $disk->path($storedPath);
        $directory = dirname($storedPath);
        $outputRelative = ($directory !== '.' ? $directory.'/' : '').Str::random(40).'.mp4';
        $outputFullPath = $disk->path($outputRelative);

        $trimStart = isset($options['trimStart']) && is_numeric($options['trimStart'])
            ? max(0.0, (float) $options['trimStart'])
            : null;
        $trimEnd = isset($options['trimEnd']) && is_numeric($options['trimEnd'])
            ? max(0.0, (float) $options['trimEnd'])
            : null;

        $command = ['ffmpeg', '-y'];

        if ($trimStart !== null && $trimStart > 0.0) {
            $command[] = '-ss';
            $command[] = number_format($trimStart, 2, '.', '');
        }

        $command[] = '-i';
        $command[] = $inputFullPath;

        if ($trimEnd !== null && $trimEnd > 0.0 && ($trimStart === null || $trimEnd > $trimStart)) {
            $duration = $trimStart !== null ? ($trimEnd - $trimStart) : $trimEnd;
            if ($maxDuration !== null && $maxDuration > 0.0) {
                $duration = min($duration, $maxDuration);
            }
            $command[] = '-t';
            $command[] = number_format(max(0.5, $duration), 2, '.', '');
        } elseif ($maxDuration !== null && $maxDuration > 0.0) {
            $command[] = '-t';
            $command[] = number_format($maxDuration, 2, '.', '');
        }

        $command = array_merge($command, [
            '-vf', $this->buildVideoFilter($aspectRatio, $options),
            '-c:v', 'libx264',
            '-preset', 'veryfast',
            '-threads', '0',
            '-crf', '23',
            '-pix_fmt', 'yuv420p',
            '-c:a', 'aac',
            '-b:a', '128k',
            '-movflags', '+faststart',
            $outputFullPath,
        ]);

        try {
            $result = Process::timeout(120)->run($command);

            if ($result->successful() && is_file($outputFullPath) && filesize($outputFullPath) > 0) {
                $disk->delete($storedPath);

                return $outputRelative;
            }

            if (is_file($outputFullPath)) {
                @unlink($outputFullPath);
            }
        } catch (\Throwable $e) {
            Log::warning('VideoCropService FFmpeg processing skipped.', [
                'path' => $storedPath,
                'message' => $e->getMessage(),
            ]);
            if (is_file($outputFullPath)) {
                @unlink($outputFullPath);
            }
        }

        return $storedPath;
    }

    /**
     * Ekstrak 1 frame JPEG dari video sebagai cover di disk `local`.
     */
    public function extractCoverFrame(string $storedVideoPath, float $timestampSec = 0.0): ?string
    {
        $disk = Storage::disk('local');
        if (! $disk->exists($storedVideoPath)) {
            return null;
        }

        $inputFullPath = $disk->path($storedVideoPath);
        $directory = dirname($storedVideoPath);
        $coverRelative = ($directory !== '.' ? $directory.'/' : '').'cover-'.Str::random(32).'.jpg';
        $coverFullPath = $disk->path($coverRelative);

        $command = [
            'ffmpeg', '-y',
            '-ss', number_format(max(0.0, $timestampSec), 2, '.', ''),
            '-i', $inputFullPath,
            '-vframes', '1',
            '-q:v', '3',
            $coverFullPath,
        ];

        try {
            $result = Process::timeout(30)->run($command);
            if ($result->successful() && is_file($coverFullPath) && filesize($coverFullPath) > 0) {
                return $coverRelative;
            }

            if (is_file($coverFullPath)) {
                @unlink($coverFullPath);
            }
        } catch (\Throwable $e) {
            Log::warning('VideoCropService cover extraction skipped.', [
                'path' => $storedVideoPath,
                'message' => $e->getMessage(),
            ]);
            if (is_file($coverFullPath)) {
                @unlink($coverFullPath);
            }
        }

        return null;
    }
}
