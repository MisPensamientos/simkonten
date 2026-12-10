<?php

use App\Models\Content;
use App\Models\ContentFile;
use App\Models\ContentType;
use App\Models\Notification;
use App\Models\Platform;
use App\Models\Publication;
use App\Models\User;
use App\Services\ContentMediaCompatibility;
use App\Services\Publishing\InstagramPublisher;
use App\Services\VideoCropService;
use Database\Seeders\NewsContentTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

test('non-admin user is prohibited from setting scheduled_at on create or update', function () {
    $this->seed(NewsContentTypeSeeder::class);

    $creator = User::factory()->create(['role' => User::ROLE_USER, 'is_active' => true]);
    $single = ContentType::canonical()->where('slug', 'single_image')->firstOrFail();

    $this->actingAs($creator)
        ->post(route('admin.contents.store'), [
            'content_type_id' => $single->id,
            'title' => 'Coba Jadwalkan Sendiri',
            'scheduled_at' => now()->addDays(2)->format('Y-m-d\TH:i'),
        ])
        ->assertSessionHasErrors('scheduled_at');

    $content = Content::factory()->create([
        'content_type_id' => $single->id,
        'created_by' => $creator->id,
        'status' => Content::STATUS_DRAFT,
    ]);

    $this->actingAs($creator)
        ->put(route('admin.contents.update', $content), [
            'content_type_id' => $single->id,
            'title' => 'Update Dengan Jadwal',
            'status' => Content::STATUS_DRAFT,
            'scheduled_at' => now()->addDays(3)->format('Y-m-d\TH:i'),
        ])
        ->assertSessionHasErrors('scheduled_at');
});

test('admin can set initial schedule without filling reason', function () {
    $this->seed(NewsContentTypeSeeder::class);

    $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'is_active' => true]);
    $single = ContentType::canonical()->where('slug', 'single_image')->firstOrFail();

    $content = Content::factory()->create([
        'content_type_id' => $single->id,
        'created_by' => $admin->id,
        'status' => Content::STATUS_APPROVED,
        'scheduled_at' => null,
    ]);

    $this->actingAs($admin)
        ->post(route('admin.contents.schedules.store', $content), [
            'new_scheduled_at' => now()->addDays(2)->format('Y-m-d\TH:i'),
            'reason' => '',
        ])
        ->assertRedirect()
        ->assertSessionHas('success');

    expect($content->fresh()->scheduled_at)->not->toBeNull();
    $this->assertDatabaseHas('schedules', [
        'content_id' => $content->id,
        'reason' => 'Penjadwalan tayang',
    ]);
});

test('publication status and notification unread-summary endpoints return live json and enforce authorization', function () {
    $this->seed(NewsContentTypeSeeder::class);

    $owner = User::factory()->create(['role' => User::ROLE_USER, 'is_active' => true]);
    $other = User::factory()->create(['role' => User::ROLE_USER, 'is_active' => true]);
    $single = ContentType::canonical()->where('slug', 'single_image')->firstOrFail();
    $instagram = Platform::firstOrCreate(['slug' => 'instagram'], ['name' => 'Instagram', 'is_active' => true]);

    $content = Content::factory()->create([
        'content_type_id' => $single->id,
        'created_by' => $owner->id,
        'status' => Content::STATUS_APPROVED,
    ]);

    Publication::create([
        'content_id' => $content->id,
        'platform_id' => $instagram->id,
        'status' => Publication::STATUS_PROCESSING,
        'published_via' => 'composio',
    ]);

    Notification::create([
        'user_id' => $owner->id,
        'content_id' => $content->id,
        'title' => 'Sedang diproses',
        'message' => 'Publikasi sedang berjalan.',
        'type' => 'publication_processing',
        'read_at' => null,
        'created_at' => now(),
    ]);

    $this->actingAs($owner)
        ->getJson(route('admin.contents.publications.status', $content))
        ->assertOk()
        ->assertJsonPath('has_active_job', true)
        ->assertJsonPath('publications.0.status', 'processing');

    $this->actingAs($other)
        ->getJson(route('admin.contents.publications.status', $content))
        ->assertForbidden();

    $this->actingAs($owner)
        ->getJson(route('admin.notifications.unread-summary'))
        ->assertOk()
        ->assertJsonPath('unread_count', 1);
});

test('instagram publisher publishes mixed carousel with child containers and parent carousel container', function () {
    $this->seed(NewsContentTypeSeeder::class);
    config()->set('services.composio.api_key', 'test_key');
    config()->set('services.composio.connected_account_id', 'ca_default');
    config()->set('services.composio.user_id', 'usr_default');

    $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'is_active' => true]);
    $carousel = ContentType::canonical()->where('slug', 'carousel')->firstOrFail();
    $instagram = Platform::firstOrCreate(['slug' => 'instagram'], ['name' => 'Instagram', 'is_active' => true]);

    $content = Content::factory()->create([
        'content_type_id' => $carousel->id,
        'created_by' => $admin->id,
        'status' => Content::STATUS_APPROVED,
        'caption' => 'Carousel campur tayang otomatis',
    ]);

    ContentFile::create([
        'content_id' => $content->id,
        'uploaded_by' => $admin->id,
        'file_name' => 'slide-1.jpg',
        'file_path' => 'https://cdn.example.test/slide-1.jpg',
        'file_type' => 'image/jpeg',
        'file_size' => 120000,
        'version' => 1,
        'uploaded_at' => now(),
    ]);

    ContentFile::create([
        'content_id' => $content->id,
        'uploaded_by' => $admin->id,
        'file_name' => 'slide-2.mp4',
        'file_path' => 'https://cdn.example.test/slide-2.mp4',
        'file_type' => 'video/mp4',
        'file_size' => 2400000,
        'version' => 2,
        'uploaded_at' => now(),
    ]);

    $publication = Publication::create([
        'content_id' => $content->id,
        'platform_id' => $instagram->id,
        'status' => Publication::STATUS_DRAFT,
        'published_via' => 'composio',
    ]);

    Http::fake([
        '*/tools/execute/INSTAGRAM_POST_IG_USER_MEDIA' => Http::sequence()
            ->push(['successful' => true, 'data' => ['id' => 'child_img_1']], 200)
            ->push(['successful' => true, 'data' => ['id' => 'child_vid_2']], 200)
            ->push(['successful' => true, 'data' => ['id' => 'parent_carousel_99']], 200),
        '*/tools/execute/INSTAGRAM_POST_IG_USER_MEDIA_PUBLISH' => Http::response([
            'successful' => true,
            'data' => ['id' => 'ig_post_carousel_777'],
        ], 200),
    ]);

    $result = app(InstagramPublisher::class)->publish($publication);

    expect($result->externalContainerId)->toBe('parent_carousel_99');
    expect($result->externalPostId)->toBe('ig_post_carousel_777');
    expect($result->publicationUrl)->toBe('https://www.instagram.com/p/ig_post_carousel_777/');
});

test('carousel with single video is rejected while video crop service builds valid ffmpeg filters', function () {
    Storage::fake('local');
    $this->seed(NewsContentTypeSeeder::class);

    $creator = User::factory()->create(['role' => User::ROLE_USER, 'is_active' => true]);
    $carousel = ContentType::canonical()->where('slug', 'carousel')->firstOrFail();

    $this->actingAs($creator)
        ->post(route('admin.contents.store'), [
            'content_type_id' => $carousel->id,
            'title' => 'Carousel Satu Video Saja',
            'media' => [
                UploadedFile::fake()->create('clip.mp4', 1024, 'video/mp4'),
            ],
        ])
        ->assertSessionHasErrors('media');

    $cropService = app(VideoCropService::class);
    $filter45 = $cropService->buildVideoFilter('4/5', ['zoom' => 1.2, 'panNormX' => 0.1, 'panNormY' => -0.05]);
    $filter916 = $cropService->buildVideoFilter('9/16');

    expect($filter45)->toContain('crop=1080:1350');
    expect($filter916)->toContain('crop=1080:1920');
});

test('instagram video duration bounds enforce 3s minimum and 60s story/carousel vs 900s reels maximum', function () {
    $compatibility = app(ContentMediaCompatibility::class);

    expect($compatibility->videoDurationBounds('story'))->toBe(['min' => 3.0, 'max' => 60.0]);
    expect($compatibility->videoDurationBounds('carousel'))->toBe(['min' => 3.0, 'max' => 60.0]);
    expect($compatibility->videoDurationBounds('reels'))->toBe(['min' => 3.0, 'max' => 900.0]);

    expect($compatibility->validateVideoDuration('story', 2.0))->not->toBeNull();
    expect($compatibility->validateVideoDuration('story', 15.0))->toBeNull();
    expect($compatibility->validateVideoDuration('story', 65.0))->not->toBeNull();

    expect($compatibility->validateVideoDuration('carousel', 60.0))->toBeNull();
    expect($compatibility->validateVideoDuration('carousel', 75.0))->not->toBeNull();

    expect($compatibility->validateVideoDuration('reels', 2.5))->not->toBeNull();
    expect($compatibility->validateVideoDuration('reels', 300.0))->toBeNull();
    expect($compatibility->validateVideoDuration('reels', 905.0))->not->toBeNull();
});
