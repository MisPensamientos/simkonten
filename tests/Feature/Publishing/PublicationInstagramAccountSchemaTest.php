<?php

namespace Tests\Feature\Publishing;

use App\Models\Content;
use App\Models\ContentType;
use App\Models\InstagramAccount;
use App\Models\Platform;
use App\Models\Publication;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * M2-DB-02 / M2-DB-04 — schema dan relasi akun Instagram per publikasi.
 *
 * KELAS TEST INI ADA UNTUK MENCEGAH DRIFT MENGULANG DIRI.
 *
 * Database E2E pernah memuat `publications.instagram_account_id` beserta unique
 * index `(content_id, platform_id, instagram_account_id)` TANPA satu pun migration
 * file yang mendefinisikannya. Akibatnya schema live tidak dapat direproduksi
 * dari repository, dan tidak ada test yang gagal saat perubahan itu hilang.
 *
 * Test di bawah mem-pin tiga hal:
 *
 * 1. Kolom, FK, dan unique index baru ADA (bukan hanya terlihat di DB live).
 * 2. Relasi `Publication::instagramAccount()` menunjuk baris akun yang benar.
 * 3. Sifat unique index: dua akun berbeda pada content+platform yang sama BOLEH
 *    hidup berdampingan (OQ-2), sedangkan duplikat untuk akun yang sama DITOLAK.
 *
 * Test memakai `RefreshDatabase`, sehingga ia menjalankan seluruh migration dari
 * nol — justru itu yang menjamin schema benar-benar berasal dari migration file,
 * bukan dari state file sqlite yang kebetulan sudah berubah.
 */
class PublicationInstagramAccountSchemaTest extends TestCase
{
    use RefreshDatabase;

    private Platform $instagram;

    private ContentType $singleImage;

    protected function setUp(): void
    {
        parent::setUp();

        $this->instagram = Platform::firstOrCreate(
            ['slug' => 'instagram'],
            ['name' => 'Instagram', 'is_active' => true]
        );

        $this->singleImage = ContentType::firstOrCreate(
            ['slug' => 'single_image'],
            ['name' => 'Single Image', 'is_active' => true]
        );
    }

    private function makeContent(string $title = 'Konten'): Content
    {
        return Content::create([
            'content_type_id' => $this->singleImage->id,
            'title' => $title,
            'status' => Content::STATUS_DRAFT,
        ]);
    }

    private function makeAccount(User $user, string $igUserId): InstagramAccount
    {
        return InstagramAccount::create([
            'user_id' => $user->id,
            'connected_account_id' => 'ca_'.$igUserId,
            'ig_user_id' => $igUserId,
            'status' => InstagramAccount::STATUS_CONNECTED,
        ]);
    }

    public function test_publications_table_has_instagram_account_id_column(): void
    {
        $this->assertTrue(
            Schema::hasColumn('publications', 'instagram_account_id'),
            'Kolom publications.instagram_account_id tidak ada. Jika ini gagal, migration M2-DB-02 hilang — schema tidak lagi dapat direproduksi dari repository.'
        );
    }

    public function test_unique_index_is_per_account_not_per_platform(): void
    {
        $indexes = Schema::getIndexes('publications');

        $hasPerAccount = false;
        $hasOldTwoColumn = false;

        foreach ($indexes as $index) {
            if (! ($index['unique'] ?? false)) {
                continue;
            }

            $columns = $index['columns'] ?? [];

            if ($columns === ['content_id', 'platform_id', 'instagram_account_id']) {
                $hasPerAccount = true;
            }

            if ($columns === ['content_id', 'platform_id']) {
                $hasOldTwoColumn = true;
            }
        }

        $this->assertTrue(
            $hasPerAccount,
            'Unique index (content_id, platform_id, instagram_account_id) tidak ditemukan. Ini constraint yang diputuskan OQ-2.'
        );

        $this->assertFalse(
            $hasOldTwoColumn,
            'Unique index lama (content_id, platform_id) masih ada. Constraint itu melarang satu content dipublikasikan ke dua akun Instagram pada platform yang sama, sehingga bertentangan dengan OQ-2.'
        );
    }

    public function test_instagram_account_id_is_nullable(): void
    {
        // Publikasi historis tidak punya akun, dan M2-DB-02 melarang backfill.
        $publication = Publication::create([
            'content_id' => $this->makeContent()->id,
            'platform_id' => $this->instagram->id,
            'status' => Publication::STATUS_DRAFT,
        ]);

        $this->assertNull($publication->fresh()->instagram_account_id);
    }

    public function test_foreign_key_references_instagram_accounts(): void
    {
        $keys = Schema::getForeignKeys('publications');

        $targetsInstagramAccounts = false;
        $onDelete = null;

        foreach ($keys as $key) {
            $columns = $key['columns'] ?? [];

            if ($columns === ['instagram_account_id']) {
                $targetsInstagramAccounts = true;
                $onDelete = $key['on_delete'] ?? null;
            }
        }

        $this->assertTrue(
            $targetsInstagramAccounts,
            'Tidak ada foreign key untuk publications.instagram_account_id.'
        );

        $this->assertSame(
            'set null',
            strtolower((string) $onDelete),
            'Menghapus baris akun tidak boleh ikut menghapus riwayat publikasi (M2-DB-02).'
        );
    }

    public function test_relation_resolves_the_account_row(): void
    {
        $user = User::factory()->create(['role' => User::ROLE_ADMIN, 'is_active' => true]);
        $account = $this->makeAccount($user, '38603084786005293');

        $publication = Publication::create([
            'content_id' => $this->makeContent()->id,
            'platform_id' => $this->instagram->id,
            'instagram_account_id' => $account->id,
            'status' => Publication::STATUS_DRAFT,
        ]);

        $this->assertTrue($publication->fresh()->relationLoaded('instagramAccount') === false);
        $this->assertSame($account->id, $publication->fresh()->instagramAccount->id);
        $this->assertSame('38603084786005293', $publication->fresh()->instagramAccount->ig_user_id);
    }

    public function test_two_different_accounts_on_same_content_and_platform_both_succeed(): void
    {
        $user = User::factory()->create(['role' => User::ROLE_ADMIN, 'is_active' => true]);
        $content = $this->makeContent('Konten multi-akun');

        $accountA = $this->makeAccount($user, '38603084786005293');
        $accountB = $this->makeAccount($user, '27125733673791730');

        $first = Publication::create([
            'content_id' => $content->id,
            'platform_id' => $this->instagram->id,
            'instagram_account_id' => $accountA->id,
            'status' => Publication::STATUS_DRAFT,
        ]);

        $second = Publication::create([
            'content_id' => $content->id,
            'platform_id' => $this->instagram->id,
            'instagram_account_id' => $accountB->id,
            'status' => Publication::STATUS_DRAFT,
        ]);

        $this->assertNotSame($first->id, $second->id);
        $this->assertSame(
            2,
            Publication::query()->where('content_id', $content->id)->count(),
            'Satu content harus dapat memuat publikasi untuk dua akun berbeda pada platform yang sama (OQ-2, §6.4 kriteria 10).'
        );
    }

    public function test_duplicate_for_the_same_account_is_rejected(): void
    {
        $user = User::factory()->create(['role' => User::ROLE_ADMIN, 'is_active' => true]);
        $content = $this->makeContent('Konten duplikat');
        $account = $this->makeAccount($user, '38603084786005293');

        Publication::create([
            'content_id' => $content->id,
            'platform_id' => $this->instagram->id,
            'instagram_account_id' => $account->id,
            'status' => Publication::STATUS_DRAFT,
        ]);

        $this->expectException(UniqueConstraintViolationException::class);

        Publication::create([
            'content_id' => $content->id,
            'platform_id' => $this->instagram->id,
            'instagram_account_id' => $account->id,
            'status' => Publication::STATUS_DRAFT,
        ]);
    }

    public function test_deleting_the_account_keeps_the_publication(): void
    {
        $user = User::factory()->create(['role' => User::ROLE_ADMIN, 'is_active' => true]);
        $account = $this->makeAccount($user, '38603084786005293');

        $publication = Publication::create([
            'content_id' => $this->makeContent()->id,
            'platform_id' => $this->instagram->id,
            'instagram_account_id' => $account->id,
            'status' => Publication::STATUS_PUBLISHED,
            'external_post_id' => 'ext_123',
        ]);

        $account->delete();

        $this->assertDatabaseHas('publications', [
            'id' => $publication->id,
            'status' => Publication::STATUS_PUBLISHED,
            'external_post_id' => 'ext_123',
            'instagram_account_id' => null,
        ]);
    }
}
