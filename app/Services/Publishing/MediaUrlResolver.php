<?php

namespace App\Services\Publishing;

use App\Exceptions\Publishing\MediaUrlResolutionException;
use App\Models\Content;
use App\Models\ContentFile;
use Illuminate\Support\Facades\URL;

class MediaUrlResolver
{
    /**
     * Resolve ContentFile aktif/terbaru untuk konten yang akan dipublikasikan.
     *
     * @throws MediaUrlResolutionException
     */
    public function resolveFile(Content $content): ContentFile
    {
        $file = $content->files()->orderByDesc('version')->first();

        if (! $file) {
            throw new MediaUrlResolutionException(
                "Konten '{$content->title}' belum memiliki file materi untuk dipublikasikan."
            );
        }

        return $file;
    }

    /**
     * Buat temporary signed HTTPS URL untuk ContentFile.
     *
     * @param  int  $validMinutes  Masa berlaku tautan sementara dalam menit (default 60 menit)
     *
     * @throws MediaUrlResolutionException
     */
    public function resolveUrl(ContentFile $file, int $validMinutes = 60): string
    {
        $url = URL::temporarySignedRoute(
            'media.temporary-signed',
            now()->addMinutes($validMinutes),
            ['contentFile' => $file->id]
        );

        if (! str_starts_with($url, 'https://')) {
            throw new MediaUrlResolutionException(
                "Gagal menghasilkan media URL publik HTTPS. Skema URL saat ini bukan HTTPS ('{$url}'). ".
                'Meta Instagram Graph API mewajibkan URL HTTPS yang dapat diakses publik. '.
                'Pastikan APP_URL di file .env menggunakan https://.'
            );
        }

        return $url;
    }
}
