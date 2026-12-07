<?php

use App\Jobs\Publishing\PublishContentJob;
use App\Models\Content;
use App\Models\ContentFile;
use App\Models\ContentType;
use App\Models\InstagramAccount;
use App\Models\Platform;
use App\Models\Publication;
use App\Models\User;
use App\Services\Publishing\Composio\ComposioClient;
use App\Services\Publishing\MediaUrlResolver;
use App\Services\Publishing\ScheduledPublicationService;
use Database\Seeders\NewsContentTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

test('scheduler only auto-publishes approved due content via composio with account credentials and hashtags', function () {
    Storage::fake('local');
    $this->seed(NewsContentTypeSeeder::class);

    $admin = User::factory()->create(['role' => 'admin']);
    $singleImage = ContentType::canonical()->where('slug', 'single_image')->firstOrFail();
    $instagram = Platform::create(['name' => 'Instagram', 'slug' => 'instagram', 'is_active' => true]);

    $account = InstagramAccount::factory()->create([
        'user_id' => $admin->id,
        'connected_account_id' => 'ca_sched_99',
        'ig_user_id' => '17841400001',
        'username' => 'simkonten.auto',
        'status' => InstagramAccount::STATUS_CONNECTED,
        'superseded_at' => null,
    ]);

    $approvedContent = Content::factory()->create([
        'content_type_id' => $singleImage->id,
        'created_by' => $admin->id,
        'title' => 'Konten Terjadwal Otomatis',
        'caption' => 'Caption otomatis untuk Instagram.',
        'hashtags' => '#simkonten #otomatis',
        'status' => Content::STATUS_APPROVED,
        'scheduled_at' => now()->subMinutes(5),
    ]);

    $path = "content_files/{$approvedContent->id}/auto.jpg";
    Storage::disk('local')->put($path, 'fake-image');
    ContentFile::create([
        'content_id' => $approvedContent->id,
        'uploaded_by' => $admin->id,
        'file_name' => 'auto.jpg',
        'file_path' => $path,
        'file_type' => 'image/jpeg',
        'file_size' => 1024,
        'version' => 1,
        'uploaded_at' => now(),
    ]);

    $publication = Publication::create([
        'content_id' => $approvedContent->id,
        'platform_id' => $instagram->id,
        'instagram_account_id' => $account->id,
        'status' => Publication::STATUS_DRAFT,
        'published_via' => 'composio',
    ]);

    // Konten SUBMITTED yang jatuh tempo TIDAK boleh dipublikasikan otomatis
    $submittedContent = Content::factory()->create([
        'content_type_id' => $singleImage->id,
        'created_by' => $admin->id,
        'status' => Content::STATUS_SUBMITTED,
        'scheduled_at' => now()->subMinutes(10),
    ]);
    Publication::create([
        'content_id' => $submittedContent->id,
        'platform_id' => $instagram->id,
        'instagram_account_id' => $account->id,
        'status' => Publication::STATUS_DRAFT,
    ]);

    $mediaResolver = Mockery::mock(MediaUrlResolver::class)->makePartial();
    $mediaResolver->shouldReceive('resolveUrl')->andReturn('https://cdn.example.com/auto.jpg');
    app()->instance(MediaUrlResolver::class, $mediaResolver);

    $composio = Mockery::mock(ComposioClient::class);
    $composio->shouldReceive('postIgUserMedia')
        ->once()
        ->with(
            '17841400001',
            Mockery::on(fn (array $params): bool => str_contains((string) ($params['caption'] ?? ''), '#simkonten #otomatis')),
            'ca_sched_99',
            Mockery::type('string'),
        )
        ->andReturn(['successful' => true, 'data' => ['id' => 'container_123']]);

    $composio->shouldReceive('postIgUserMediaPublish')
        ->once()
        ->with('17841400001', 'container_123', 90, null, 'ca_sched_99', Mockery::type('string'))
        ->andReturn(['successful' => true, 'data' => ['id' => 'post_456']]);

    app()->instance(ComposioClient::class, $composio);

    $report = app(ScheduledPublicationService::class)->process();

    expect($report['published'])->toBe(1)
        ->and($publication->fresh()->status)->toBe(Publication::STATUS_PUBLISHED)
        ->and($publication->fresh()->external_post_id)->toBe('post_456')
        ->and($approvedContent->fresh()->status)->toBe(Content::STATUS_PUBLISHED)
        ->and($submittedContent->fresh()->status)->toBe(Content::STATUS_SUBMITTED);

    // Idempoten: pemanggilan ulang tidak mengirim publikasi ganda
    $secondReport = app(ScheduledPublicationService::class)->process();
    expect($secondReport['published'])->toBe(0);
});

test('scheduling approved content with target instagram account prepares draft publication for scheduler', function () {
    Queue::fake();
    $this->seed(NewsContentTypeSeeder::class);

    $admin = User::factory()->create(['role' => 'admin']);
    $singleImage = ContentType::canonical()->where('slug', 'single_image')->firstOrFail();
    $instagram = Platform::create(['name' => 'Instagram', 'slug' => 'instagram', 'is_active' => true]);

    $account = InstagramAccount::factory()->create([
        'user_id' => $admin->id,
        'status' => InstagramAccount::STATUS_CONNECTED,
        'superseded_at' => null,
    ]);

    $content = Content::factory()->create([
        'content_type_id' => $singleImage->id,
        'created_by' => $admin->id,
        'status' => Content::STATUS_APPROVED,
    ]);

    $this->actingAs($admin)
        ->post(route('admin.contents.schedules.store', $content), [
            'new_scheduled_at' => now()->addHours(2)->setTimezone('Asia/Makassar')->format('Y-m-d\TH:i'),
            'reason' => 'Jadwal tayang otomatis lewat Composio.',
            'instagram_account_id' => $account->id,
        ])
        ->assertSessionHas('success');

    $this->assertDatabaseHas('publications', [
        'content_id' => $content->id,
        'platform_id' => $instagram->id,
        'instagram_account_id' => $account->id,
        'status' => Publication::STATUS_DRAFT,
        'published_via' => 'composio',
    ]);

    Queue::assertNotPushed(PublishContentJob::class);
});
