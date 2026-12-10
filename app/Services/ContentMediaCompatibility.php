<?php

namespace App\Services;

use App\Models\ContentFile;
use Illuminate\Http\UploadedFile;

/**
 * Aturan kompatibilitas media per canonical Instagram content type (TASK-27).
 *
 * Kelas ini adalah SATU-SATUNYA sumber kebenaran pemetaan slug content type
 * ke format media yang diizinkan. Backend wajib memvalidasi MIME type hasil
 * deteksi server DAN ekstensi file secara bersamaan:
 * - tidak boleh hanya percaya ekstensi (file .jpg yang isinya video harus tolak);
 * - tidak boleh hanya percaya client MIME (file .jpg yang diklaim video/mp4
 *   harus tolak).
 *
 * Slug yang didukung saat ini hanya canonical Instagram:
 * `single_image`, `carousel`, `reels`, `story`.
 * Slug lain (termasuk `null`) TIDAK dibatasi oleh kelas ini, sehingga content
 * type non-Instagram tetap memakai aturan global `UploadContentFileRequest`.
 */
final class ContentMediaCompatibility
{
    /**
     * Canonical Instagram slugs yang memiliki aturan kompatibilitas media.
     *
     * @var list<string>
     */
    public const SUPPORTED_SLUGS = ['single_image', 'carousel', 'reels', 'story'];

    /**
     * Jenis media yang diizinkan untuk tiap slug.
     *
     * @var array<string, list<string>>
     */
    private const ALLOWED_MEDIA_KINDS = [
        'single_image' => ['image'],
        'carousel' => ['image', 'video'],
        'reels' => ['video'],
        'story' => ['image', 'video'],
    ];

    /**
     * Batas durasi video (detik) sesuai spesifikasi Meta Instagram Graph API.
     *
     * @var array<string, array{min: float, max: float}>
     */
    private const VIDEO_DURATION_BOUNDS = [
        'reels' => ['min' => 3.0, 'max' => 900.0],
        'story' => ['min' => 3.0, 'max' => 60.0],
        'carousel' => ['min' => 3.0, 'max' => 60.0],
    ];

    /**
     * MIME types yang diakui sebagai gambar.
     *
     * @var list<string>
     */
    private const IMAGE_MIME_TYPES = [
        'image/jpeg',
        'image/jpg',
        'image/png',
        'image/webp',
        'image/gif',
    ];

    /**
     * Ekstensi file yang diakui sebagai gambar.
     *
     * @var list<string>
     */
    private const IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'gif'];

    /**
     * MIME types yang diakui sebagai video.
     *
     * `application/mp4` disertakan karena sebagian sumber (termasuk metadata
     * klien) melaporkan MP4 sebagai `application/mp4`, bukan `video/mp4`.
     *
     * @var list<string>
     */
    private const VIDEO_MIME_TYPES = [
        'video/mp4',
        'application/mp4',
        'video/quicktime',
        'video/x-msvideo',
    ];

    /**
     * Ekstensi file yang diakui sebagai video.
     *
     * @var list<string>
     */
    private const VIDEO_EXTENSIONS = ['mp4', 'mov', 'avi'];

    /**
     * Batas durasi video (detik) untuk slug jenis konten Instagram.
     *
     * @return array{min: float, max: float}
     */
    public function videoDurationBounds(?string $contentTypeSlug): array
    {
        $key = strtolower(trim((string) $contentTypeSlug));

        return self::VIDEO_DURATION_BOUNDS[$key] ?? ['min' => 3.0, 'max' => 60.0];
    }

    /**
     * Validasi durasi video (detik) terhadap batas minimal/maksimal Instagram.
     */
    public function validateVideoDuration(?string $contentTypeSlug, float $durationSeconds): ?string
    {
        $bounds = $this->videoDurationBounds($contentTypeSlug);
        $min = $bounds['min'];
        $max = $bounds['max'];

        // Toleransi kecil 0.15 dtk untuk pembulatan frame FFmpeg
        if ($durationSeconds + 0.15 < $min) {
            return 'Durasi video minimal '.(int) $min.' detik untuk dipublikasikan ke Instagram.';
        }

        if ($durationSeconds - 0.5 > $max) {
            $maxLabel = $max >= 60 ? ((int) ($max / 60)).' menit' : ((int) $max).' detik';

            return "Durasi video melebihi batas maksimal {$maxLabel} untuk jenis konten ini.";
        }

        return null;
    }

    /**
     * Jenis media yang diizinkan untuk slug; kosong bila slug tidak dibatasi.
     *
     * @return list<string>
     */
    public function allowedKinds(?string $slug): array
    {
        $normalized = $this->normalizeSlug($slug);

        return $normalized === null ? [] : self::ALLOWED_MEDIA_KINDS[$normalized];
    }

    /**
     * Nilai atribut `accept` untuk file input sesuai jenis media yang diizinkan.
     * `null` berarti tidak ada pembatasan tambahan dari TASK-27.
     */
    public function acceptAttribute(?string $slug): ?string
    {
        $extensions = [];

        foreach ($this->allowedKinds($slug) as $kind) {
            $extensions = array_merge($extensions, $kind === 'video' ? self::VIDEO_EXTENSIONS : self::IMAGE_EXTENSIONS);
        }

        if ($extensions === []) {
            return null;
        }

        return implode(',', array_map(static fn (string $extension): string => '.'.$extension, $extensions));
    }

    /**
     * Petunjuk format file untuk ditampilkan pada UI; `null` bila tidak dibatasi.
     */
    public function hint(?string $slug): ?string
    {
        $normalized = $this->normalizeSlug($slug);

        return match ($normalized) {
            'single_image' => 'Jenis konten ini hanya menerima satu file gambar: JPG, JPEG, PNG, WEBP, atau GIF.',
            'carousel' => 'Carousel menerima file gambar (JPG, JPEG, PNG, WEBP, GIF) atau video (MP4, MOV, AVI), termasuk campuran keduanya.',
            'reels' => 'Jenis konten ini hanya menerima file video: MP4, MOV, atau AVI.',
            'story' => 'Story menerima file gambar (JPG, JPEG, PNG, WEBP, GIF) atau video (MP4, MOV, AVI).',
            default => null,
        };
    }

    /**
     * Kembalikan pesan error bila file tidak kompatibel dengan slug content type,
     * atau `null` bila kompatibel/tidak dibatasi.
     */
    public function compatibilityError(?string $slug, UploadedFile $file): ?string
    {
        $normalized = $this->normalizeSlug($slug);

        if ($normalized === null) {
            return null;
        }

        if (! $file->isValid() || $file->getPathname() === '' || ! is_readable($file->getPathname())) {
            return 'File gagal diunggah ke server. Pastikan ukuran file tidak melebihi batas unggahan server dan coba lagi.';
        }

        $kind = $this->classify(
            $file->getMimeType() ?: '',
            pathinfo($file->getClientOriginalName(), PATHINFO_EXTENSION),
        );

        return $this->allowedError($normalized, $kind);
    }

    /**
     * Kembalikan pesan error untuk file yang sudah tersimpan di `content_files`.
     */
    public function validateStoredFile(?string $slug, ?string $fileType, ?string $fileName): ?string
    {
        $normalized = $this->normalizeSlug($slug);

        if ($normalized === null) {
            return null;
        }

        $kind = $this->classifyStored(
            $fileType ?? '',
            $fileName ?? '',
        );

        return $this->allowedError($normalized, $kind);
    }

    /**
     * Nama file tersimpan yang tidak kompatibel dengan slug target.
     *
     * @param  iterable<ContentFile>  $files
     * @return list<string>
     */
    public function incompatibleStoredFileNames(?string $slug, iterable $files): array
    {
        $incompatible = [];

        foreach ($files as $file) {
            $error = $this->validateStoredFile(
                $slug,
                $file->file_type ?? null,
                $file->file_name ?? null,
            );

            if ($error !== null) {
                $incompatible[] = $file->file_name;
            }
        }

        return $incompatible;
    }

    /**
     * Klasifikasi file yang baru diunggah: MIME hasil deteksi server DAN
     * ekstensi wajib mengarah ke jenis media yang sama. Mismatch
     * (mis. MIME video + ekstensi gambar) langsung dianggap invalid.
     *
     * @return 'image'|'video'|'invalid'
     */
    private function classify(string $mimeType, string $extension): string
    {
        $kindFromMime = $this->kindFromMime($mimeType);
        $kindFromExtension = $this->kindFromExtension($extension);

        if ($kindFromMime === null || $kindFromMime !== $kindFromExtension) {
            return 'invalid';
        }

        return $kindFromMime;
    }

    /**
     * Klasifikasi file yang sudah tersimpan di `content_files`.
     *
     * `content_files.file_type` menyimpan MIME dari metadata klien (bisa
     * `application/octet-stream` atau varian non-standar), sehingga ekstensi
     * dipakai sebagai penentu utama dan MIME hanya dipakai untuk mendeteksi
     * pertentangan yang nyata.
     *
     * @return 'image'|'video'|'invalid'
     */
    public function classifyStored(string $mimeType, string $fileName): string
    {
        $kindFromExtension = $this->kindFromExtension(pathinfo($fileName, PATHINFO_EXTENSION));

        if ($kindFromExtension === null) {
            return 'invalid';
        }

        $kindFromMime = $this->kindFromMime($mimeType);

        if ($kindFromMime !== null && $kindFromMime !== $kindFromExtension) {
            return 'invalid';
        }

        return $kindFromExtension;
    }

    /**
     * @return 'image'|'video'|null
     */
    private function kindFromMime(string $mimeType): ?string
    {
        $mimeType = strtolower(trim($mimeType));

        if (in_array($mimeType, self::IMAGE_MIME_TYPES, true)) {
            return 'image';
        }

        if (in_array($mimeType, self::VIDEO_MIME_TYPES, true)) {
            return 'video';
        }

        return null;
    }

    /**
     * @return 'image'|'video'|null
     */
    private function kindFromExtension(string $extension): ?string
    {
        $extension = strtolower(trim($extension));

        if (in_array($extension, self::IMAGE_EXTENSIONS, true)) {
            return 'image';
        }

        if (in_array($extension, self::VIDEO_EXTENSIONS, true)) {
            return 'video';
        }

        return null;
    }

    private function allowedError(string $slug, string $kind): ?string
    {
        if (in_array($kind, self::ALLOWED_MEDIA_KINDS[$slug], true)) {
            return null;
        }

        return match ($slug) {
            'single_image' => 'File tidak kompatibel dengan jenis konten ini. Jenis konten ini hanya menerima file gambar (JPG, JPEG, PNG, WEBP, GIF) dengan ekstensi yang sesuai.',
            'carousel' => 'File tidak kompatibel dengan jenis konten ini. Carousel menerima file gambar (JPG, JPEG, PNG, WEBP, GIF) atau video (MP4, MOV, AVI) dengan ekstensi yang sesuai.',
            'reels' => 'File tidak kompatibel dengan jenis konten ini. Jenis konten ini hanya menerima file video (MP4, MOV, AVI) dengan ekstensi yang sesuai.',
            'story' => 'File tidak kompatibel dengan jenis konten ini. Story menerima file gambar (JPG, JPEG, PNG, WEBP, GIF) atau video (MP4, MOV, AVI) dengan ekstensi yang sesuai.',
            default => null,
        };
    }

    private function normalizeSlug(?string $slug): ?string
    {
        if ($slug === null) {
            return null;
        }

        $normalized = strtolower($slug);

        return in_array($normalized, self::SUPPORTED_SLUGS, true) ? $normalized : null;
    }
}
