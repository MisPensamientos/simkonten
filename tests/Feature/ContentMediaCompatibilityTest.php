<?php

namespace Tests\Feature;

use App\Http\Requests\UploadContentFileRequest;
use App\Models\Content;
use App\Models\ContentFile;
use App\Models\ContentType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Validasi kompatibilitas jenis konten dengan format media (TASK-27).
 *
 * Fokus: canonical Instagram content types (`single_image`, `carousel`,
 * `reels`, `story`). Backend menolak file yang tidak kompatibel sebelum file
 * disimpan sehingga tidak pernah ada file orphan atau baris `content_files`.
 */
class ContentMediaCompatibilityTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Storage::fake('local');
        $this->admin = User::factory()->create(['is_active' => true]);
    }

    private function createContent(?string $typeSlug, string $status = Content::STATUS_DRAFT): Content
    {
        $contentType = ContentType::factory()->create(['slug' => $typeSlug]);

        return Content::create([
            'created_by' => $this->admin->id,
            'content_type_id' => $contentType->id,
            'title' => 'Konten Uji Kompatibilitas Media',
            'status' => $status,
        ]);
    }

    private function upload(Content $content, UploadedFile $file): TestResponse
    {
        return $this->actingAs($this->admin)->post(
            route('admin.contents.files.store', $content),
            ['file' => $file],
        );
    }

    private function assertFileErrorContains(TestResponse $response, string $needle): void
    {
        $response->assertSessionHasErrors('file');

        $messages = session('errors')->get('file');

        $this->assertTrue(
            collect($messages)->contains(fn (string $message): bool => str_contains($message, $needle)),
            "Pesan error 'file' tidak memuat \"{$needle}\". Pesan aktual: ".implode(' | ', $messages),
        );
    }

    private function assertNoStoredFile(Content $content, TestResponse $response): void
    {
        $response->assertSessionHasErrors('file');

        self::assertSame(0, $content->files()->count(), 'Tidak boleh ada baris content_files pada unggahan yang gagal.');
        self::assertCount(
            0,
            Storage::disk('local')->files('content_files/'.$content->id),
            'Tidak boleh ada file fisik tersimpan pada unggahan yang gagal.',
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Upload: single_image
    |--------------------------------------------------------------------------
    */

    public function test_single_image_accepts_image_file(): void
    {
        $content = $this->createContent('single_image');

        $response = $this->upload($content, UploadedFile::fake()->create('poster.png', 512, 'image/png'));

        $response->assertSessionHas('success');
        $response->assertSessionHasNoErrors();

        $this->assertDatabaseHas('content_files', [
            'content_id' => $content->id,
            'file_name' => 'poster.png',
            'version' => 1,
        ]);
    }

    public function test_single_image_rejects_video_file(): void
    {
        $content = $this->createContent('single_image');

        $response = $this->upload($content, UploadedFile::fake()->create('klip.mp4', 2048, 'video/mp4'));

        $this->assertNoStoredFile($content, $response);
        $this->assertFileErrorContains($response, 'hanya menerima file gambar');
    }

    public function test_single_image_accepts_jpeg_extension(): void
    {
        $content = $this->createContent('single_image');

        $response = $this->upload($content, UploadedFile::fake()->create('banner.jpeg', 256, 'image/jpeg'));

        $response->assertSessionHas('success');

        $this->assertDatabaseHas('content_files', [
            'content_id' => $content->id,
            'file_name' => 'banner.jpeg',
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Upload: carousel
    |--------------------------------------------------------------------------
    */

    public function test_carousel_accepts_image_file(): void
    {
        $content = $this->createContent('carousel');

        $response = $this->upload($content, UploadedFile::fake()->create('slide_1.webp', 300, 'image/webp'));

        $response->assertSessionHas('success');

        $this->assertDatabaseHas('content_files', [
            'content_id' => $content->id,
            'file_name' => 'slide_1.webp',
        ]);
    }

    public function test_carousel_accepts_video_file_for_mixed_carousel(): void
    {
        $content = $this->createContent('carousel');

        $response = $this->upload($content, UploadedFile::fake()->create('slide_video.mp4', 2048, 'video/mp4'));

        $response->assertSessionHas('success');
        $this->assertDatabaseHas('content_files', [
            'content_id' => $content->id,
            'file_name' => 'slide_video.mp4',
        ]);
    }

    public function test_carousel_rejects_non_media_file(): void
    {
        $content = $this->createContent('carousel');

        $response = $this->upload($content, UploadedFile::fake()->create('dokumen.pdf', 512, 'application/pdf'));

        $this->assertNoStoredFile($content, $response);
        $this->assertFileErrorContains($response, 'Carousel menerima file gambar');
    }

    /*
    |--------------------------------------------------------------------------
    | Upload: reels
    |--------------------------------------------------------------------------
    */

    public function test_reels_accepts_video_file(): void
    {
        $content = $this->createContent('reels');

        $response = $this->upload($content, UploadedFile::fake()->create('reels_1.mp4', 4096, 'video/mp4'));

        $response->assertSessionHas('success');

        $this->assertDatabaseHas('content_files', [
            'content_id' => $content->id,
            'file_name' => 'reels_1.mp4',
        ]);
    }

    public function test_reels_accepts_quicktime_extension(): void
    {
        $content = $this->createContent('reels');

        $response = $this->upload($content, UploadedFile::fake()->create('reels_1.mov', 4096, 'video/quicktime'));

        $response->assertSessionHas('success');

        $this->assertDatabaseHas('content_files', [
            'content_id' => $content->id,
            'file_name' => 'reels_1.mov',
        ]);
    }

    public function test_reels_rejects_image_file(): void
    {
        $content = $this->createContent('reels');

        $response = $this->upload($content, UploadedFile::fake()->create('thumbnail.png', 128, 'image/png'));

        $this->assertNoStoredFile($content, $response);
        $this->assertFileErrorContains($response, 'hanya menerima file video');
    }

    public function test_reels_rejects_document_that_is_allowed_globally(): void
    {
        $content = $this->createContent('reels');

        // PDF lolos aturan global `mimes` UploadContentFileRequest, sehingga
        // penolakan di sini membuktikan aturan kompatibilitas media bekerja.
        $response = $this->upload($content, UploadedFile::fake()->create('naskah.pdf', 400, 'application/pdf'));

        $this->assertNoStoredFile($content, $response);
        $this->assertFileErrorContains($response, 'hanya menerima file video');
    }

    /*
    |--------------------------------------------------------------------------
    | Upload: story
    |--------------------------------------------------------------------------
    */

    public function test_story_accepts_image_file(): void
    {
        $content = $this->createContent('story');

        $response = $this->upload($content, UploadedFile::fake()->create('story_1.gif', 256, 'image/gif'));

        $response->assertSessionHas('success');

        $this->assertDatabaseHas('content_files', [
            'content_id' => $content->id,
            'file_name' => 'story_1.gif',
        ]);
    }

    public function test_story_accepts_video_file(): void
    {
        $content = $this->createContent('story');

        $response = $this->upload($content, UploadedFile::fake()->create('story_1.mp4', 2048, 'video/mp4'));

        $response->assertSessionHas('success');

        $this->assertDatabaseHas('content_files', [
            'content_id' => $content->id,
            'file_name' => 'story_1.mp4',
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Upload: MIME dan ekstensi yang saling bertentangan
    |--------------------------------------------------------------------------
    */

    public function test_story_rejects_video_mime_with_image_extension(): void
    {
        $content = $this->createContent('story');

        // Deteksi server mengembalikan video/mp4, namun nama file .jpg.
        $file = UploadedFile::fake()->create('samaran.jpg', 1024, 'video/mp4');

        $response = $this->upload($content, $file);

        $this->assertNoStoredFile($content, $response);
        $this->assertFileErrorContains($response, 'Story menerima');
    }

    public function test_reels_rejects_image_mime_with_video_extension(): void
    {
        $content = $this->createContent('reels');

        // Deteksi server mengembalikan image/png, namun nama file .mp4.
        $file = UploadedFile::fake()->create('samaran.mp4', 1024, 'image/png');

        $response = $this->upload($content, $file);

        $this->assertNoStoredFile($content, $response);
        $this->assertFileErrorContains($response, 'hanya menerima file video');
    }

    /*
    |--------------------------------------------------------------------------
    | Upload: content type di luar canonical Instagram
    |--------------------------------------------------------------------------
    */

    public function test_content_type_without_slug_keeps_existing_upload_behavior(): void
    {
        $content = $this->createContent(null);

        // Jenis konten non-Instagram tidak dibatasi TASK-27: dokumen tetap boleh.
        $response = $this->upload($content, UploadedFile::fake()->create('materi.pdf', 400, 'application/pdf'));

        $response->assertSessionHas('success');

        $this->assertDatabaseHas('content_files', [
            'content_id' => $content->id,
            'file_name' => 'materi.pdf',
        ]);
    }

    public function test_unknown_slug_is_not_restricted_by_media_rules(): void
    {
        $content = $this->createContent('infographic');

        $response = $this->upload($content, UploadedFile::fake()->create('video_lama.mp4', 2048, 'video/mp4'));

        $response->assertSessionHas('success');

        $this->assertDatabaseHas('content_files', [
            'content_id' => $content->id,
            'file_name' => 'video_lama.mp4',
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Upload: versioning, authorization, dan guard controller
    |--------------------------------------------------------------------------
    */

    public function test_reels_accepts_consecutive_compatible_versions(): void
    {
        $content = $this->createContent('reels', Content::STATUS_APPROVED);

        $this->upload($content, UploadedFile::fake()->create('reels_v1.mp4', 2048, 'video/mp4'))
            ->assertSessionHas('success');

        $this->upload($content, UploadedFile::fake()->create('reels_v2.mp4', 2048, 'video/mp4'))
            ->assertSessionHas('success');

        self::assertSame([1, 2], $content->files()->orderBy('version')->pluck('version')->all());
    }

    public function test_inactive_admin_still_blocked_from_uploading(): void
    {
        $inactive = User::factory()->create(['is_active' => false]);
        $content = $this->createContent('single_image');

        $response = $this->actingAs($inactive)->post(
            route('admin.contents.files.store', $content),
            ['file' => UploadedFile::fake()->create('poster.png', 128, 'image/png')],
        );

        $response->assertForbidden();
        self::assertSame(0, $content->files()->count());
    }

    public function test_failed_upload_does_not_create_a_content_file_record(): void
    {
        $content = $this->createContent('single_image');

        self::assertSame(0, ContentFile::query()->count());

        $this->upload($content, UploadedFile::fake()->create('klip.mp4', 2048, 'video/mp4'))
            ->assertSessionHasErrors('file');

        self::assertSame(0, ContentFile::query()->count());
    }

    public function test_controller_guard_blocks_incompatible_file_when_request_validation_is_bypassed(): void
    {
        $content = $this->createContent('reels');
        $file = UploadedFile::fake()->create('poster.png', 128, 'image/png');

        // Simulasi kondisi di mana validasi FormRequest tidak berjalan (mis. karena
        // perubahan konfigurasi di masa depan): guard di controller tetap menolak
        // file sebelum disimpan.
        $bypassed = UploadContentFileRequest::create(
            route('admin.contents.files.store', $content),
            'POST',
            [],
            [],
            ['file' => $file],
        );

        $this->app->instance(UploadContentFileRequest::class, $bypassed);

        $response = $this->upload($content, $file);

        $this->assertNoStoredFile($content, $response);
        $this->assertFileErrorContains($response, 'hanya menerima file video');
    }

    /*
    |--------------------------------------------------------------------------
    | Halaman materi: atribut accept & petunjuk format
    |--------------------------------------------------------------------------
    */

    public function test_files_page_exposes_media_guard_for_supported_content_type(): void
    {
        $content = $this->createContent('reels');

        $response = $this->actingAs($this->admin)->get(route('admin.contents.files.index', $content));

        $response->assertOk();
        $response->assertSee('accept=".mp4,.mov,.avi"', false);
        $response->assertSee('data-media-guard', false);
        $response->assertSee('data-media-allowed="video"', false);
        $response->assertSee('Jenis konten ini hanya menerima file video: MP4, MOV, atau AVI.');
    }

    public function test_files_page_shows_image_and_video_hint_for_story(): void
    {
        $content = $this->createContent('story');

        $response = $this->actingAs($this->admin)->get(route('admin.contents.files.index', $content));

        $response->assertOk();
        $response->assertSee('accept=".jpg,.jpeg,.png,.webp,.gif,.mp4,.mov,.avi"', false);
        $response->assertSee('data-media-allowed="image,video"', false);
    }

    public function test_files_page_does_not_expose_media_guard_for_unrestricted_content_type(): void
    {
        $content = $this->createContent(null);

        $response = $this->actingAs($this->admin)->get(route('admin.contents.files.index', $content));

        $response->assertOk();
        $response->assertDontSee('data-media-guard', false);
        $response->assertDontSee('data-media-allowed', false);
    }

    /*
    |--------------------------------------------------------------------------
    | Update konten: perubahan jenis konten dengan file existing
    |--------------------------------------------------------------------------
    */

    public function test_content_type_change_is_blocked_when_existing_video_conflicts_with_new_type(): void
    {
        $content = $this->createContent(null);
        $this->upload($content, UploadedFile::fake()->create('materi.mp4', 2048, 'video/mp4'))
            ->assertSessionHas('success');

        // `single_image` hanya menerima gambar, sehingga file video existing konflik.
        $singleImage = ContentType::factory()->create(['slug' => 'single_image']);

        $response = $this->actingAs($this->admin)->put(route('admin.contents.update', $content), [
            'content_type_id' => $singleImage->id,
            'title' => $content->title,
            'status' => Content::STATUS_DRAFT,
        ]);

        $response->assertSessionHasErrors('content_type_id');

        $messages = session('errors')->get('content_type_id');

        $this->assertTrue(
            collect($messages)->contains(
                fn (string $message): bool => str_contains($message, 'materi.mp4')
                    && str_contains($message, 'Ganti atau hapus file tersebut terlebih dahulu.'),
            ),
            'Pesan error harus menyebut file yang tidak kompatibel. Pesan aktual: '.implode(' | ', $messages),
        );

        self::assertSame(
            (int) $content->content_type_id,
            (int) $content->fresh()->content_type_id,
            'Jenis konten tidak boleh berubah saat permintaan ditolak.',
        );

        self::assertSame(1, $content->files()->count(), 'File existing tidak boleh dihapus.');
    }

    public function test_content_type_change_is_blocked_when_existing_image_conflicts_with_new_type(): void
    {
        $content = $this->createContent(null);
        $this->upload($content, UploadedFile::fake()->create('poster.jpg', 512, 'image/jpeg'))
            ->assertSessionHas('success');

        $reels = ContentType::factory()->create(['slug' => 'reels']);

        $response = $this->actingAs($this->admin)->put(route('admin.contents.update', $content), [
            'content_type_id' => $reels->id,
            'title' => $content->title,
            'status' => Content::STATUS_DRAFT,
        ]);

        $response->assertSessionHasErrors('content_type_id');

        $messages = session('errors')->get('content_type_id');

        $this->assertTrue(
            collect($messages)->contains(
                fn (string $message): bool => str_contains($message, 'poster.jpg')
                    && str_contains($message, 'Ganti atau hapus file tersebut terlebih dahulu.'),
            ),
            'Pesan error harus menyebut file yang tidak kompatibel. Pesan aktual: '.implode(' | ', $messages),
        );
    }

    public function test_content_type_change_is_allowed_when_existing_files_are_compatible(): void
    {
        $content = $this->createContent(null);
        $this->upload($content, UploadedFile::fake()->create('poster.png', 512, 'image/png'))
            ->assertSessionHas('success');

        $singleImage = ContentType::factory()->create(['slug' => 'single_image']);

        $response = $this->actingAs($this->admin)->put(route('admin.contents.update', $content), [
            'content_type_id' => $singleImage->id,
            'title' => $content->title,
            'status' => Content::STATUS_DRAFT,
        ]);

        $response->assertSessionHasNoErrors();
        $response->assertRedirect(route('admin.contents.index'));

        self::assertSame((int) $singleImage->id, (int) $content->fresh()->content_type_id);
    }

    public function test_content_type_change_is_allowed_for_target_without_media_rules(): void
    {
        $content = $this->createContent('reels');
        $this->upload($content, UploadedFile::fake()->create('reels_1.mp4', 2048, 'video/mp4'))
            ->assertSessionHas('success');

        $story = ContentType::factory()->create(['slug' => 'story']);

        $response = $this->actingAs($this->admin)->put(route('admin.contents.update', $content), [
            'content_type_id' => $story->id,
            'title' => $content->title,
            'status' => Content::STATUS_DRAFT,
        ]);

        $response->assertSessionHasNoErrors();
        self::assertSame((int) $story->id, (int) $content->fresh()->content_type_id);
    }

    public function test_resubmitting_the_same_content_type_is_not_blocked_by_incompatible_existing_files(): void
    {
        $content = $this->createContent('reels');

        // Baris file legacy yang tidak kompatibel (mis. dibuat sebelum TASK-27).
        ContentFile::create([
            'content_id' => $content->id,
            'uploaded_by' => $this->admin->id,
            'file_name' => 'legacy_thumbnail.png',
            'file_path' => 'content_files/'.$content->id.'/legacy.png',
            'file_type' => 'image/png',
            'file_size' => 1024,
            'version' => 1,
            'uploaded_at' => now(),
        ]);

        $response = $this->actingAs($this->admin)->put(route('admin.contents.update', $content), [
            'content_type_id' => $content->content_type_id,
            'title' => 'Judul Diperbarui',
            'status' => Content::STATUS_DRAFT,
        ]);

        $response->assertSessionHasNoErrors();
        self::assertSame('Judul Diperbarui', $content->fresh()->title);
    }

    public function test_content_type_change_is_allowed_when_content_has_no_files(): void
    {
        $content = $this->createContent(null);

        $reels = ContentType::factory()->create(['slug' => 'reels']);

        $response = $this->actingAs($this->admin)->put(route('admin.contents.update', $content), [
            'content_type_id' => $reels->id,
            'title' => $content->title,
            'status' => Content::STATUS_DRAFT,
        ]);

        $response->assertSessionHasNoErrors();
        self::assertSame((int) $reels->id, (int) $content->fresh()->content_type_id);
    }

    public function test_story_target_accepts_existing_image_and_video_files(): void
    {
        $content = $this->createContent(null);
        $this->upload($content, UploadedFile::fake()->create('poster.png', 512, 'image/png'))
            ->assertSessionHas('success');
        $this->upload($content, UploadedFile::fake()->create('klip.mp4', 2048, 'video/mp4'))
            ->assertSessionHas('success');

        $story = ContentType::factory()->create(['slug' => 'story']);

        $response = $this->actingAs($this->admin)->put(route('admin.contents.update', $content), [
            'content_type_id' => $story->id,
            'title' => $content->title,
            'status' => Content::STATUS_DRAFT,
        ]);

        $response->assertSessionHasNoErrors();
        self::assertSame((int) $story->id, (int) $content->fresh()->content_type_id);
    }

    public function test_content_type_change_still_requires_an_active_content_type(): void
    {
        $content = $this->createContent(null);
        $this->upload($content, UploadedFile::fake()->create('materi.mp4', 2048, 'video/mp4'))
            ->assertSessionHas('success');

        $inactiveReels = ContentType::factory()->create(['slug' => 'reels', 'is_active' => false]);

        $response = $this->actingAs($this->admin)->put(route('admin.contents.update', $content), [
            'content_type_id' => $inactiveReels->id,
            'title' => $content->title,
            'status' => Content::STATUS_DRAFT,
        ]);

        // Aturan `exists ... is_active` tetap berlaku; aturan media tidak menimpanya.
        $response->assertSessionHasErrors('content_type_id');
        self::assertSame(
            (int) $content->content_type_id,
            (int) $content->fresh()->content_type_id,
        );
    }

    public function test_content_type_change_to_single_image_allows_existing_single_image_file(): void
    {
        $content = $this->createContent(null);
        $this->upload($content, UploadedFile::fake()->create('poster.webp', 512, 'image/webp'))
            ->assertSessionHas('success');

        $singleImage = ContentType::factory()->create(['slug' => 'single_image']);

        $response = $this->actingAs($this->admin)->put(route('admin.contents.update', $content), [
            'content_type_id' => $singleImage->id,
            'title' => $content->title,
            'status' => Content::STATUS_APPROVED,
        ]);

        $response->assertSessionHasNoErrors();
        self::assertSame((int) $singleImage->id, (int) $content->fresh()->content_type_id);
        self::assertSame(Content::STATUS_APPROVED, $content->fresh()->status);
    }
}
