<?php

namespace Tests\Feature;

use App\Models\ContentType;
use Database\Seeders\NewsContentTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Seeder jenis konten Instagram canonical (TASK-26).
 *
 * Seeder ini menyediakan baris `content_types.slug` yang dipakai pemetaan
 * deterministik recommendation.content_type → content_types.id.
 */
class NewsContentTypeSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_creates_every_allowed_instagram_content_type(): void
    {
        $this->seed(NewsContentTypeSeeder::class);

        $slugs = ContentType::CANONICAL_SLUGS;

        self::assertSame(4, ContentType::count());

        foreach ($slugs as $slug) {
            $type = ContentType::query()->where('slug', $slug)->first();

            self::assertNotNull($type, "ContentType slug {$slug} tidak dibuat.");
            self::assertTrue($type->is_active);
            self::assertNotSame('', trim((string) $type->name));
        }

        self::assertSame(
            ['carousel', 'reels', 'single_image', 'story'],
            ContentType::query()->orderBy('slug')->pluck('slug')->all(),
        );
    }

    public function test_seeder_is_idempotent(): void
    {
        $this->seed(NewsContentTypeSeeder::class);
        $this->seed(NewsContentTypeSeeder::class);

        self::assertSame(4, ContentType::count());
    }

    public function test_seeder_does_not_overwrite_an_existing_slug_row(): void
    {
        ContentType::factory()->create([
            'name' => 'Label Manual',
            'slug' => 'reels',
            'description' => 'Deskripsi manual.',
            'is_active' => false,
        ]);

        $this->seed(NewsContentTypeSeeder::class);

        $type = ContentType::query()->where('slug', 'reels')->firstOrFail();

        self::assertSame('Label Manual', $type->name);
        self::assertSame('Deskripsi manual.', $type->description);
        self::assertFalse($type->is_active);

        // Tiga slug lainnya tetap dibuat.
        self::assertSame(4, ContentType::count());
    }

    public function test_seeder_does_not_touch_legacy_rows_or_contents(): void
    {
        // Baris jenis konten legacy tanpa slug (mis. dari DatabaseSeeder).
        ContentType::factory()->create(['name' => 'Reels Legacy', 'slug' => null]);

        $this->seed(NewsContentTypeSeeder::class);

        self::assertSame(1, ContentType::whereNull('slug')->count());
        self::assertSame(['Reels Legacy'], ContentType::whereNull('slug')->pluck('name')->all());
        self::assertSame(0, DB::table('contents')->count());
    }
}
