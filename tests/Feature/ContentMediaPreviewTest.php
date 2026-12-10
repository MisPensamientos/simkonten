<?php

use App\Models\Content;
use App\Models\ContentFile;
use App\Models\ContentType;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\NewsContentTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

function makeStoredContentFile(Content $content, User $uploader, array $overrides = []): ContentFile
{
    $disk = Storage::disk('local');
    $path = $overrides['file_path'] ?? "content_files/{$content->id}/sample-".uniqid().'.jpg';
    $bytes = $overrides['bytes'] ?? 'fake-image-bytes';
    unset($overrides['bytes']);

    $disk->put($path, $bytes);

    return ContentFile::create(array_merge([
        'content_id' => $content->id,
        'uploaded_by' => $uploader->id,
        'file_name' => 'sample.jpg',
        'file_path' => $path,
        'file_type' => 'image/jpeg',
        'file_size' => strlen($bytes),
        'version' => 1,
        'uploaded_at' => now(),
    ], $overrides));
}

test('admin and content owner can preview image and video files inline while other users are forbidden', function () {
    Storage::fake('local');
    $this->seed(NewsContentTypeSeeder::class);

    $admin = User::factory()->create(['role' => 'admin']);
    $owner = User::factory()->create(['role' => 'user']);
    $otherUser = User::factory()->create(['role' => 'user']);

    $singleImage = ContentType::canonical()->where('slug', 'single_image')->firstOrFail();
    $reels = ContentType::canonical()->where('slug', 'reels')->firstOrFail();

    $imageContent = Content::factory()->create([
        'content_type_id' => $singleImage->id,
        'created_by' => $owner->id,
    ]);
    $imageFile = makeStoredContentFile($imageContent, $owner, [
        'file_name' => 'poster.jpg',
        'file_type' => 'image/jpeg',
    ]);

    $videoContent = Content::factory()->create([
        'content_type_id' => $reels->id,
        'created_by' => $owner->id,
    ]);
    $videoFile = makeStoredContentFile($videoContent, $owner, [
        'file_name' => 'clip.mp4',
        'file_path' => "content_files/{$videoContent->id}/clip.mp4",
        'file_type' => 'video/mp4',
    ]);

    $this->actingAs($admin)
        ->get(route('admin.contents.files.preview', [$imageContent, $imageFile]))
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Content-Type', 'image/jpeg');

    $this->actingAs($owner)
        ->get(route('admin.contents.files.preview', [$videoContent, $videoFile]))
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Content-Type', 'video/mp4');

    $this->actingAs($otherUser)
        ->get(route('admin.contents.files.preview', [$imageContent, $imageFile]))
        ->assertForbidden();

    $this->actingAs($admin)
        ->get(route('admin.contents.files.preview', [$imageContent, $videoFile]))
        ->assertNotFound();
});

test('preview endpoint forces unsafe mime types like svg or html to attachment', function () {
    Storage::fake('local');
    $this->seed(NewsContentTypeSeeder::class);

    $admin = User::factory()->create(['role' => 'admin']);
    $singleImage = ContentType::canonical()->where('slug', 'single_image')->firstOrFail();
    $content = Content::factory()->create([
        'content_type_id' => $singleImage->id,
        'created_by' => $admin->id,
    ]);

    $svgFile = makeStoredContentFile($content, $admin, [
        'file_name' => 'malicious.svg',
        'file_path' => "content_files/{$content->id}/malicious.svg",
        'file_type' => 'image/svg+xml',
        'bytes' => '<svg onload="alert(1)"></svg>',
    ]);

    $response = $this->actingAs($admin)
        ->get(route('admin.contents.files.preview', [$content, $svgFile]))
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Content-Type', 'application/octet-stream');

    expect((string) $response->headers->get('Content-Disposition'))->toContain('attachment');
});

test('content index renders media preview cards for image, video, and empty media while isolating user scope', function () {
    Storage::fake('local');
    $this->seed(NewsContentTypeSeeder::class);

    $admin = User::factory()->create(['role' => 'admin']);
    $owner = User::factory()->create(['role' => 'user']);
    $otherUser = User::factory()->create(['role' => 'user']);

    $singleImage = ContentType::canonical()->where('slug', 'single_image')->firstOrFail();
    $reels = ContentType::canonical()->where('slug', 'reels')->firstOrFail();
    $story = ContentType::canonical()->where('slug', 'story')->firstOrFail();

    $imageContent = Content::factory()->create([
        'content_type_id' => $singleImage->id,
        'created_by' => $owner->id,
        'title' => 'Kartu Gambar Utama',
    ]);
    $imageFile = makeStoredContentFile($imageContent, $owner, [
        'file_name' => 'cover.png',
        'file_type' => 'image/png',
    ]);

    $videoContent = Content::factory()->create([
        'content_type_id' => $reels->id,
        'created_by' => $owner->id,
        'title' => 'Kartu Video Reels',
    ]);
    $videoFile = makeStoredContentFile($videoContent, $owner, [
        'file_name' => 'reels.mp4',
        'file_type' => 'video/mp4',
    ]);

    $emptyContent = Content::factory()->create([
        'content_type_id' => $story->id,
        'created_by' => $otherUser->id,
        'title' => 'Kartu Tanpa Media',
    ]);

    $this->actingAs($admin)
        ->get(route('admin.contents.index'))
        ->assertOk()
        ->assertSee('Kartu Gambar Utama')
        ->assertSee($imageFile->previewUrl(), false)
        ->assertSee('Kartu Video Reels')
        ->assertSee($videoFile->previewUrl(), false)
        ->assertSee('Kartu Tanpa Media')
        ->assertSee('Belum ada media');

    $this->actingAs($owner)
        ->get(route('admin.contents.index'))
        ->assertOk()
        ->assertSee('Kartu Gambar Utama')
        ->assertSee('Kartu Video Reels')
        ->assertDontSee('Kartu Tanpa Media');
});

test('content detail renders split media stage for image, video, carousel slides, and empty media', function () {
    Storage::fake('local');
    $this->seed(NewsContentTypeSeeder::class);

    $admin = User::factory()->create(['role' => 'admin']);
    $carousel = ContentType::canonical()->where('slug', 'carousel')->firstOrFail();
    $reels = ContentType::canonical()->where('slug', 'reels')->firstOrFail();
    $story = ContentType::canonical()->where('slug', 'story')->firstOrFail();

    $carouselContent = Content::factory()->create([
        'content_type_id' => $carousel->id,
        'created_by' => $admin->id,
        'title' => 'Detail Carousel Dua Slide',
    ]);
    $slide1 = makeStoredContentFile($carouselContent, $admin, [
        'file_name' => 'slide-1.jpg',
        'file_type' => 'image/jpeg',
        'version' => 1,
    ]);
    $slide2 = makeStoredContentFile($carouselContent, $admin, [
        'file_name' => 'slide-2.jpg',
        'file_type' => 'image/jpeg',
        'version' => 2,
    ]);

    $this->actingAs($admin)
        ->get(route('admin.contents.show', $carouselContent))
        ->assertOk()
        ->assertSee('data-media-stage', false)
        ->assertSee($slide1->previewUrl(), false)
        ->assertSee($slide2->previewUrl(), false)
        ->assertSee('1 / 2');

    $reelsContent = Content::factory()->create([
        'content_type_id' => $reels->id,
        'created_by' => $admin->id,
        'title' => 'Detail Video Reels',
    ]);
    $videoFile = makeStoredContentFile($reelsContent, $admin, [
        'file_name' => 'video-reels.mp4',
        'file_type' => 'video/mp4',
        'version' => 1,
    ]);

    $this->actingAs($admin)
        ->get(route('admin.contents.show', $reelsContent))
        ->assertOk()
        ->assertSee('<video', false)
        ->assertSee($videoFile->previewUrl(), false);

    $emptyContent = Content::factory()->create([
        'content_type_id' => $story->id,
        'created_by' => $admin->id,
        'title' => 'Detail Tanpa Media',
    ]);

    $this->actingAs($admin)
        ->get(route('admin.contents.show', $emptyContent))
        ->assertOk()
        ->assertSee('Belum ada media yang diunggah');
});

test('detail, review desk, and content list render instagram preview with playable video for mixed carousel and reels', function () {
    Storage::fake('local');
    $this->seed(NewsContentTypeSeeder::class);

    $admin = User::factory()->create(['role' => 'admin']);
    $carousel = ContentType::canonical()->where('slug', 'carousel')->firstOrFail();

    $mixedCarousel = Content::factory()->create([
        'content_type_id' => $carousel->id,
        'created_by' => $admin->id,
        'title' => 'Carousel Campur Foto dan Video',
        'status' => Content::STATUS_SUBMITTED,
        'submitted_at' => now(),
    ]);

    $imageSlide = makeStoredContentFile($mixedCarousel, $admin, [
        'file_name' => 'slide-foto.jpg',
        'file_type' => 'image/jpeg',
        'version' => 1,
    ]);
    $videoSlide = makeStoredContentFile($mixedCarousel, $admin, [
        'file_name' => 'slide-video.mp4',
        'file_path' => "content_files/{$mixedCarousel->id}/slide-video.mp4",
        'file_type' => 'video/mp4',
        'version' => 2,
    ]);

    $this->actingAs($admin)
        ->get(route('admin.contents.show', $mixedCarousel))
        ->assertOk()
        ->assertSee('data-instagram-preview', false)
        ->assertSee('Pratinjau Instagram')
        ->assertSee('<video', false)
        ->assertSee($imageSlide->previewUrl(), false)
        ->assertSee($videoSlide->previewUrl(), false)
        ->assertSee('1 / 2');

    $this->actingAs($admin)
        ->get(route('admin.review.index', ['content' => $mixedCarousel->id]))
        ->assertOk()
        ->assertSee('data-instagram-preview', false)
        ->assertSee('<video', false)
        ->assertSee($imageSlide->previewUrl(), false)
        ->assertSee($videoSlide->previewUrl(), false)
        ->assertSee('1 / 2');

    $this->actingAs($admin)
        ->get(route('admin.contents.index'))
        ->assertOk()
        ->assertDontSee('data-instagram-preview', false)
        ->assertSee('data-card-carousel', false)
        ->assertSee('data-card-prev', false)
        ->assertSee('data-card-next', false)
        ->assertSee('<video', false);
});

test('external url media files return direct preview url and database seeder populates complete url media', function () {
    $this->seed(DatabaseSeeder::class);

    $admin = User::where('email', 'admin@example.com')->firstOrFail();

    expect(Content::count())->toBe(12);
    expect(ContentFile::count())->toBeGreaterThanOrEqual(18);

    $externalFile = ContentFile::firstOrFail();
    expect($externalFile->isExternalUrl())->toBeTrue();
    expect($externalFile->previewUrl())->toBe($externalFile->file_path);

    $this->actingAs($admin)
        ->get(route('admin.contents.files.preview', [$externalFile->content_id, $externalFile->id]))
        ->assertRedirect($externalFile->file_path);
});
