<?php

use App\Models\Content;
use App\Models\ContentFile;
use App\Models\ContentType;
use App\Models\InstagramAccount;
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
use Illuminate\Support\Facades\Queue;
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

    Http::assertSent(function ($request) {
        $args = $request['arguments'] ?? [];

        return str_contains($request->url(), 'INSTAGRAM_POST_IG_USER_MEDIA')
            && ($args['media_type'] ?? null) === 'CAROUSEL'
            && ($args['children'] ?? null) === ['child_img_1', 'child_vid_2'];
    });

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

test('admin can batch publish contents to single or different instagram accounts and poll live card status', function () {
    Queue::fake();
    $this->seed(NewsContentTypeSeeder::class);

    $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'is_active' => true]);
    $single = ContentType::canonical()->where('slug', 'single_image')->firstOrFail();
    $instagram = Platform::firstOrCreate(['slug' => 'instagram'], ['name' => 'Instagram', 'is_active' => true]);

    $accA = InstagramAccount::factory()->create([
        'user_id' => $admin->id,
        'username' => 'akun_satu',
        'status' => InstagramAccount::STATUS_CONNECTED,
        'superseded_at' => null,
    ]);
    $accB = InstagramAccount::factory()->create([
        'user_id' => $admin->id,
        'username' => 'akun_dua',
        'status' => InstagramAccount::STATUS_CONNECTED,
        'superseded_at' => null,
    ]);

    $c1 = Content::factory()->create(['content_type_id' => $single->id, 'created_by' => $admin->id, 'status' => Content::STATUS_APPROVED]);
    $c2 = Content::factory()->create(['content_type_id' => $single->id, 'created_by' => $admin->id, 'status' => Content::STATUS_APPROVED]);

    foreach ([$c1, $c2] as $idx => $c) {
        ContentFile::create([
            'content_id' => $c->id,
            'uploaded_by' => $admin->id,
            'file_name' => "photo-{$idx}.jpg",
            'file_path' => "https://cdn.example.test/photo-{$idx}.jpg",
            'file_type' => 'image/jpeg',
            'file_size' => 100000,
            'version' => 1,
            'uploaded_at' => now(),
        ]);
    }

    // Mode per_content: beda akun per konten
    $this->actingAs($admin)
        ->post(route('admin.contents.publish.batch'), [
            'mode' => 'per_content',
            'content_ids' => [$c1->id, $c2->id],
            'account_map' => [
                $c1->id => $accA->id,
                $c2->id => $accB->id,
            ],
        ])
        ->assertRedirect()
        ->assertSessionHas('success');

    $this->assertDatabaseHas('publications', [
        'content_id' => $c1->id,
        'platform_id' => $instagram->id,
        'instagram_account_id' => $accA->id,
        'status' => Publication::STATUS_PENDING,
    ]);
    $this->assertDatabaseHas('publications', [
        'content_id' => $c2->id,
        'platform_id' => $instagram->id,
        'instagram_account_id' => $accB->id,
        'status' => Publication::STATUS_PENDING,
    ]);

    // Live polling endpoint untuk badge kartu
    $this->actingAs($admin)
        ->getJson(route('admin.contents.publications.batch-status', ['ids' => "{$c1->id},{$c2->id}"]))
        ->assertOk()
        ->assertJsonPath('has_active_job', true)
        ->assertJsonPath("items.{$c1->id}.pub_status", 'pending')
        ->assertJsonPath("items.{$c1->id}.account_username", '@akun_satu')
        ->assertJsonPath("items.{$c2->id}.account_username", '@akun_dua');
});

test('admin can batch schedule contents from Jadwal page with chosen instagram account', function () {
    $this->seed(NewsContentTypeSeeder::class);

    $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'is_active' => true]);
    $single = ContentType::canonical()->where('slug', 'single_image')->firstOrFail();
    $acc = InstagramAccount::factory()->create([
        'user_id' => $admin->id,
        'username' => 'akun_jadwal',
        'status' => InstagramAccount::STATUS_CONNECTED,
        'superseded_at' => null,
    ]);
    $content = Content::factory()->create([
        'content_type_id' => $single->id,
        'created_by' => $admin->id,
        'status' => Content::STATUS_APPROVED,
        'scheduled_at' => null,
    ]);

    $futureWita = now('Asia/Makassar')->addDays(2)->format('Y-m-d\TH:i');

    $this->actingAs($admin)
        ->post(route('admin.calendar.schedule'), [
            'content_ids' => [$content->id],
            'mode' => 'single',
            'instagram_account_id' => $acc->id,
            'new_scheduled_at' => $futureWita,
            'reason' => 'Tayang pagi WITA',
        ])
        ->assertRedirect(route('admin.calendar'))
        ->assertSessionHas('success');

    $content->refresh();
    expect($content->scheduled_at)->not->toBeNull();
    $this->assertDatabaseHas('publications', [
        'content_id' => $content->id,
        'instagram_account_id' => $acc->id,
        'status' => Publication::STATUS_DRAFT,
    ]);

    // Auto-refresh JSON status endpoint untuk halaman Jadwal
    $this->actingAs($admin)
        ->getJson(route('admin.calendar.status', [
            'year' => now('Asia/Makassar')->addDays(2)->year,
            'month' => now('Asia/Makassar')->addDays(2)->month,
        ]))
        ->assertOk()
        ->assertJsonPath("items.{$content->id}.content_status", Content::STATUS_APPROVED)
        ->assertJsonPath("items.{$content->id}.pub_status", Publication::STATUS_DRAFT);
});

test('published contents display Buka di Instagram link on index cards, detail page, and batch status', function () {
    $this->seed(NewsContentTypeSeeder::class);

    $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'is_active' => true]);
    $reels = ContentType::canonical()->where('slug', 'reels')->firstOrFail();
    $instagram = Platform::firstOrCreate(['slug' => 'instagram'], ['name' => 'Instagram', 'is_active' => true]);
    $acc = InstagramAccount::factory()->create([
        'user_id' => $admin->id,
        'username' => 'narvianews',
        'status' => InstagramAccount::STATUS_CONNECTED,
        'superseded_at' => null,
    ]);

    $published = Content::factory()->create([
        'content_type_id' => $reels->id,
        'created_by' => $admin->id,
        'status' => Content::STATUS_PUBLISHED,
        'title' => 'Reels Terbit Uji',
    ]);

    Publication::create([
        'content_id' => $published->id,
        'platform_id' => $instagram->id,
        'instagram_account_id' => $acc->id,
        'status' => Publication::STATUS_PUBLISHED,
        'external_post_id' => '17970229610982160',
        'publication_url' => 'https://www.instagram.com/reel/Dg6zrnTijvi/',
        'published_at' => now(),
        'published_via' => 'composio',
    ]);

    $draft = Content::factory()->create([
        'content_type_id' => $reels->id,
        'created_by' => $admin->id,
        'status' => Content::STATUS_DRAFT,
        'title' => 'Reels Draf Uji',
    ]);

    $indexResponse = $this->actingAs($admin)
        ->get(route('admin.contents.index'))
        ->assertOk()
        ->assertSee('https://www.instagram.com/reel/Dg6zrnTijvi/')
        ->assertSee('aria-label="Buka di Instagram"', false)
        ->assertSee('<span class="sr-only">Buka di Instagram</span>', false);

    $indexHtml = $indexResponse->getContent();
    expect(substr_count($indexHtml, 'aria-label="Buka di Instagram"'))->toBe(2);
    expect(substr_count($indexHtml, 'https://www.instagram.com/reel/Dg6zrnTijvi/'))->toBe(1);

    $this->actingAs($admin)
        ->get(route('admin.contents.show', $published))
        ->assertOk()
        ->assertSee('https://www.instagram.com/reel/Dg6zrnTijvi/')
        ->assertSee('Buka di Instagram')
        ->assertSee('@narvianews');

    $this->actingAs($admin)
        ->get(route('admin.contents.show', $draft))
        ->assertOk()
        ->assertDontSee('Buka di Instagram');

    $this->actingAs($admin)
        ->getJson(route('admin.contents.publications.batch-status', ['ids' => "{$published->id},{$draft->id}"]))
        ->assertOk()
        ->assertJsonPath("items.{$published->id}.publication_url", 'https://www.instagram.com/reel/Dg6zrnTijvi/')
        ->assertJsonPath("items.{$draft->id}.publication_url", null);
});
