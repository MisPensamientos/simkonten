<?php

namespace Tests\Feature\Publishing;

use App\Exceptions\Publishing\InvalidPublicationStateException;
use App\Models\Content;
use App\Models\ContentFile;
use App\Models\ContentType;
use App\Models\Platform;
use App\Models\User;
use App\Services\Publishing\InstagramPublishGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InstagramPublishGuardTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Platform $instagram;

    private ContentType $singleImage;

    private ContentType $carousel;

    private ContentType $reels;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $this->instagram = Platform::firstOrCreate(
            ['slug' => 'instagram'],
            ['name' => 'Instagram', 'is_active' => true]
        );

        $this->singleImage = ContentType::firstOrCreate(
            ['slug' => 'single_image'],
            ['name' => 'Single Image', 'is_active' => true]
        );

        $this->carousel = ContentType::firstOrCreate(
            ['slug' => 'carousel'],
            ['name' => 'Carousel', 'is_active' => true]
        );

        $this->reels = ContentType::firstOrCreate(
            ['slug' => 'reels'],
            ['name' => 'Reels', 'is_active' => true]
        );
    }

    public function test_it_passes_for_valid_in_progress_single_image_with_jpeg(): void
    {
        $content = Content::factory()->create([
            'created_by' => $this->user->id,
            'content_type_id' => $this->singleImage->id,
            'status' => Content::STATUS_APPROVED,
        ]);

        ContentFile::create([
            'content_id' => $content->id,
            'uploaded_by' => $this->user->id,
            'file_name' => 'photo.jpg',
            'file_path' => 'content_files/1/photo.jpg',
            'file_type' => 'image/jpeg',
            'file_size' => 1024,
            'version' => 1,
            'uploaded_at' => now(),
        ]);

        $guard = app(InstagramPublishGuard::class);
        $guard->validate($content, $this->instagram);

        $this->assertTrue(true); // Passed without exception
    }

    public function test_it_throws_when_platform_is_inactive(): void
    {
        $this->instagram->update(['is_active' => false]);

        $content = Content::factory()->create([
            'created_by' => $this->user->id,
            'content_type_id' => $this->singleImage->id,
            'status' => Content::STATUS_APPROVED,
        ]);

        $guard = app(InstagramPublishGuard::class);

        $this->expectException(InvalidPublicationStateException::class);
        $this->expectExceptionMessage('Platform Instagram sedang tidak aktif');

        $guard->validate($content, $this->instagram);
    }

    public function test_it_throws_when_platform_is_not_instagram(): void
    {
        $tiktok = Platform::firstOrCreate(
            ['slug' => 'tiktok'],
            ['name' => 'TikTok', 'is_active' => true]
        );

        $content = Content::factory()->create([
            'created_by' => $this->user->id,
            'content_type_id' => $this->singleImage->id,
            'status' => Content::STATUS_APPROVED,
        ]);

        $guard = app(InstagramPublishGuard::class);

        $this->expectException(InvalidPublicationStateException::class);
        $this->expectExceptionMessage('hanya memvalidasi publikasi untuk platform Instagram');

        $guard->validate($content, $tiktok);
    }

    public function test_it_enforces_human_gate_and_rejects_draft_status(): void
    {
        $content = Content::factory()->create([
            'created_by' => $this->user->id,
            'content_type_id' => $this->singleImage->id,
            'status' => Content::STATUS_DRAFT,
        ]);

        $guard = app(InstagramPublishGuard::class);

        $this->expectException(InvalidPublicationStateException::class);
        $this->expectExceptionMessage('Konten berstatus DRAFT tidak dapat dipublikasikan');

        $guard->validate($content, $this->instagram);
    }

    public function test_it_rejects_carousel_format_out_of_scope(): void
    {
        $content = Content::factory()->create([
            'created_by' => $this->user->id,
            'content_type_id' => $this->carousel->id,
            'status' => Content::STATUS_APPROVED,
        ]);

        $guard = app(InstagramPublishGuard::class);

        $this->expectException(InvalidPublicationStateException::class);
        $this->expectExceptionMessage('Carousel tidak didukung pada scope TASK-28');

        $guard->validate($content, $this->instagram);
    }

    public function test_it_rejects_when_content_has_no_uploaded_files(): void
    {
        $content = Content::factory()->create([
            'created_by' => $this->user->id,
            'content_type_id' => $this->singleImage->id,
            'status' => Content::STATUS_APPROVED,
        ]);

        $guard = app(InstagramPublishGuard::class);

        $this->expectException(InvalidPublicationStateException::class);
        $this->expectExceptionMessage('belum memiliki file media');

        $guard->validate($content, $this->instagram);
    }

    public function test_it_rejects_incompatible_media_file(): void
    {
        $content = Content::factory()->create([
            'created_by' => $this->user->id,
            'content_type_id' => $this->singleImage->id,
            'status' => Content::STATUS_APPROVED,
        ]);

        // Uploading video file for single_image
        ContentFile::create([
            'content_id' => $content->id,
            'uploaded_by' => $this->user->id,
            'file_name' => 'video.mp4',
            'file_path' => 'content_files/1/video.mp4',
            'file_type' => 'video/mp4',
            'file_size' => 10240,
            'version' => 1,
            'uploaded_at' => now(),
        ]);

        $guard = app(InstagramPublishGuard::class);

        $this->expectException(InvalidPublicationStateException::class);
        $this->expectExceptionMessage('File materi tidak kompatibel');

        $guard->validate($content, $this->instagram);
    }
}
