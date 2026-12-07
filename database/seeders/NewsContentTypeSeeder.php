<?php

namespace Database\Seeders;

use App\Models\ContentType;
use Illuminate\Database\Seeder;

/**
 * Seed canonical Instagram content types (TASK-26).
 *
 * Membuat baris `content_types` dengan `slug` stabil untuk pemetaan
 * deterministik recommendation.content_type → content_types.id. Hanya format
 * Instagram yang diperlukan TASK-26.
 *
 * Sifat:
 * - idempotent: `firstOrCreate` berbasis `slug` unik;
 * - non-destruktif: tidak menyentuh/menimpa `content_types` existing (slug NULL
 *   atau nama lain dibiarkan);
 * - hanya menyentuh tabel `content_types`.
 */
class NewsContentTypeSeeder extends Seeder
{
    /**
     * Label display untuk tiap canonical Instagram type.
     *
     * @var array<string, string>
     */
    private const LABELS = [
        'single_image' => 'Instagram Single Image',
        'carousel' => 'Instagram Carousel',
        'reels' => 'Instagram Reels',
        'story' => 'Instagram Story',
    ];

    public function run(): void
    {
        foreach (ContentType::CANONICAL_SLUGS as $slug) {
            ContentType::firstOrCreate(
                ['slug' => $slug],
                [
                    'name' => ContentType::CANONICAL_LABELS[$slug],
                    'description' => 'Jenis konten '.ContentType::CANONICAL_LABELS[$slug],
                    'is_active' => true,
                ],
            );
        }
    }
}
