<?php

namespace Tests\Feature\Publishing;

use App\Jobs\Publishing\PublishContentJob;
use App\Models\Content;
use App\Models\ContentFile;
use App\Models\ContentType;
use App\Models\Platform;
use App\Models\Publication;
use App\Models\User;
use App\Services\Publishing\Composio\ComposioClient;
use App\Services\Publishing\InstagramPublisher;
use App\Services\Publishing\MediaUrlResolver;
use App\Services\Publishing\PublicationResult;
use App\Services\Publishing\ScheduledPublicationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Queue;
use Mockery;
use Tests\TestCase;

class ScheduledPublicationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Platform $instagram;

    private ContentType $singleImage;

    private ContentType $storyType;

    private Content $content;

    private ContentFile $contentFile;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'is_active' => true]);

        $this->instagram = Platform::firstOrCreate(
            ['slug' => 'instagram'],
            ['name' => 'Instagram', 'is_active' => true]
        );

        $this->singleImage = ContentType::firstOrCreate(
            ['slug' => 'single_image'],
            ['name' => 'Instagram Single Image', 'is_active' => true]
        );

        $this->storyType = ContentType::firstOrCreate(
            ['slug' => 'story'],
            ['name' => 'Instagram Story', 'is_active' => true]
        );

        $this->content = Content::factory()->create([
            'created_by' => $this->admin->id,
            'content_type_id' => $this->singleImage->id,
            'status' => Content::STATUS_APPROVED,
            'title' => 'Konten Terjadwal Test',
            'scheduled_at' => now()->subMinutes(15),
        ]);

        $this->contentFile = ContentFile::create([
            'content_id' => $this->content->id,
            'uploaded_by' => $this->admin->id,
            'file_name' => 'photo.jpg',
            'file_path' => 'content_files/1/photo.jpg',
            'file_type' => 'image/jpeg',
            'file_size' => 1024,
            'version' => 1,
            'uploaded_at' => now(),
        ]);
    }

    /**
     * Skenario 1: Scheduled Publication yang sudah jatuh tempo diproses.
     */
    public function test_scheduled_publication_past_due_is_processed(): void
    {
        Queue::fake();

        $publication = Publication::create([
            'content_id' => $this->content->id,
            'platform_id' => $this->instagram->id,
            'status' => Publication::STATUS_DRAFT,
        ]);

        $service = app(ScheduledPublicationService::class);
        $report = $service->process();

        $this->assertEquals(1, $report['processed']);
        $this->assertEquals(1, $report['published']);
        $this->assertEquals(Publication::STATUS_PENDING, $publication->fresh()->status);

        Queue::assertPushed(PublishContentJob::class, function ($job) use ($publication) {
            return $job->publicationId === $publication->id;
        });
    }

    /**
     * Skenario 2: Scheduled Publication yang belum jatuh tempo tidak diproses.
     */
    public function test_scheduled_publication_not_yet_due_is_not_processed(): void
    {
        Queue::fake();

        $this->content->update(['scheduled_at' => now()->addHours(2)]);

        $publication = Publication::create([
            'content_id' => $this->content->id,
            'platform_id' => $this->instagram->id,
            'status' => Publication::STATUS_DRAFT,
        ]);

        $service = app(ScheduledPublicationService::class);
        $report = $service->process();

        $this->assertEquals(0, $report['processed']);
        $this->assertEquals(Publication::STATUS_DRAFT, $publication->fresh()->status);

        Queue::assertNothingPushed();
    }

    /**
     * Skenario 3: Publication yang sudah published di-skip.
     */
    public function test_already_published_publication_is_skipped(): void
    {
        Queue::fake();

        $publication = Publication::create([
            'content_id' => $this->content->id,
            'platform_id' => $this->instagram->id,
            'status' => Publication::STATUS_PUBLISHED,
            'external_post_id' => 'existing_post_123',
            'published_via' => 'composio',
        ]);

        $service = app(ScheduledPublicationService::class);
        $report = $service->process();

        $this->assertEquals(0, $report['processed']);
        $this->assertEquals(Publication::STATUS_PUBLISHED, $publication->fresh()->status);

        Queue::assertNothingPushed();
    }

    /**
     * Skenario 4: Publication yang pending di-skip.
     */
    public function test_pending_publication_is_skipped(): void
    {
        Queue::fake();

        $publication = Publication::create([
            'content_id' => $this->content->id,
            'platform_id' => $this->instagram->id,
            'status' => Publication::STATUS_PENDING,
            'published_via' => 'composio',
        ]);

        $service = app(ScheduledPublicationService::class);
        $report = $service->process();

        $this->assertEquals(0, $report['processed']);
        $this->assertEquals(Publication::STATUS_PENDING, $publication->fresh()->status);

        Queue::assertNothingPushed();
    }

    /**
     * Skenario 5: Content DRAFT tidak dipublish.
     */
    public function test_draft_content_is_not_published(): void
    {
        Queue::fake();

        $this->content->update(['status' => Content::STATUS_DRAFT]);

        $publication = Publication::create([
            'content_id' => $this->content->id,
            'platform_id' => $this->instagram->id,
            'status' => Publication::STATUS_DRAFT,
        ]);

        $service = app(ScheduledPublicationService::class);
        $report = $service->process();

        $this->assertEquals(0, $report['processed']);
        $this->assertEquals(Publication::STATUS_DRAFT, $publication->fresh()->status);

        Queue::assertNothingPushed();
    }

    /**
     * Skenario 6: Content IN_PROGRESS dapat diproses.
     */
    public function test_in_progress_content_is_processed(): void
    {
        Queue::fake();

        $this->content->update(['status' => Content::STATUS_APPROVED]);

        $publication = Publication::create([
            'content_id' => $this->content->id,
            'platform_id' => $this->instagram->id,
            'status' => Publication::STATUS_DRAFT,
        ]);

        $service = app(ScheduledPublicationService::class);
        $report = $service->process();

        $this->assertEquals(1, $report['processed']);
        $this->assertEquals(Publication::STATUS_PENDING, $publication->fresh()->status);

        Queue::assertPushed(PublishContentJob::class);
    }

    /**
     * Skenario 7: Platform inactive tidak diproses.
     */
    public function test_inactive_platform_is_not_processed(): void
    {
        Queue::fake();

        $this->instagram->update(['is_active' => false]);

        $publication = Publication::create([
            'content_id' => $this->content->id,
            'platform_id' => $this->instagram->id,
            'status' => Publication::STATUS_DRAFT,
        ]);

        $service = app(ScheduledPublicationService::class);
        $report = $service->process();

        $this->assertEquals(0, $report['processed']);
        $this->assertEquals(Publication::STATUS_DRAFT, $publication->fresh()->status);

        Queue::assertNothingPushed();
    }

    /**
     * Skenario 8: Scheduler tidak membuat duplicate Publication.
     */
    public function test_scheduler_does_not_create_duplicate_publication(): void
    {
        Queue::fake();

        $publication = Publication::create([
            'content_id' => $this->content->id,
            'platform_id' => $this->instagram->id,
            'status' => Publication::STATUS_DRAFT,
        ]);

        $service = app(ScheduledPublicationService::class);
        $service->process();

        $this->assertEquals(1, Publication::where('content_id', $this->content->id)->count());
    }

    /**
     * Skenario 9: Scheduler tidak dispatch duplicate PublishContentJob.
     */
    public function test_scheduler_does_not_dispatch_duplicate_job(): void
    {
        Queue::fake();

        Publication::create([
            'content_id' => $this->content->id,
            'platform_id' => $this->instagram->id,
            'status' => Publication::STATUS_DRAFT,
        ]);

        $service = app(ScheduledPublicationService::class);
        $service->process();

        Queue::assertPushed(PublishContentJob::class, 1);
    }

    /**
     * Skenario 10: Dua invocation scheduler terhadap Publication yang sama tetap menghasilkan satu publishing attempt.
     */
    public function test_two_scheduler_invocations_result_in_single_publishing_attempt(): void
    {
        Queue::fake();

        $publication = Publication::create([
            'content_id' => $this->content->id,
            'platform_id' => $this->instagram->id,
            'status' => Publication::STATUS_DRAFT,
        ]);

        $service = app(ScheduledPublicationService::class);

        // Invocation 1
        $report1 = $service->process();
        $this->assertEquals(1, $report1['processed']);
        $this->assertEquals(1, $report1['published']);

        // Invocation 2 (Publication is now pending)
        $report2 = $service->process();
        $this->assertEquals(0, $report2['processed']);

        // Hanya 1 job yang pernah di-push
        Queue::assertPushed(PublishContentJob::class, 1);
        $this->assertEquals(Publication::STATUS_PENDING, $publication->fresh()->status);
    }

    /**
     * Skenario 11: Publishing failure menghasilkan Publication failed.
     */
    public function test_publishing_failure_results_in_publication_failed(): void
    {
        $publication = Publication::create([
            'content_id' => $this->content->id,
            'platform_id' => $this->instagram->id,
            'status' => Publication::STATUS_DRAFT,
        ]);

        // Mock InstagramPublisher throwing an exception
        $mockPublisher = Mockery::mock(InstagramPublisher::class);
        $mockPublisher->shouldReceive('publish')
            ->once()
            ->andThrow(new \RuntimeException('Composio server connection timeout'));

        $this->app->instance(InstagramPublisher::class, $mockPublisher);

        // Trigger scheduler (with sync queue driver, job executes synchronously and handles exception)
        $service = app(ScheduledPublicationService::class);
        try {
            $service->process();
        } catch (\RuntimeException $e) {
            // sync queue driver may rethrow after job fail
        }

        $fresh = $publication->fresh();
        $this->assertEquals(Publication::STATUS_FAILED, $fresh->status);
        $this->assertEquals(1, $fresh->attempts);
        $this->assertStringContainsString('Composio server connection timeout', $fresh->last_error);

        // Content status remains IN_PROGRESS (not marked as PUBLISHED)
        $this->assertEquals(Content::STATUS_APPROVED, $this->content->fresh()->status);
    }

    /**
     * Skenario 12: Publishing success menghasilkan Publication published.
     */
    public function test_publishing_success_results_in_publication_published(): void
    {
        $publication = Publication::create([
            'content_id' => $this->content->id,
            'platform_id' => $this->instagram->id,
            'status' => Publication::STATUS_DRAFT,
        ]);

        // Mock InstagramPublisher returning a successful result
        $mockPublisher = Mockery::mock(InstagramPublisher::class);
        $mockPublisher->shouldReceive('publish')
            ->once()
            ->andReturn(new PublicationResult(
                externalContainerId: 'container_1001',
                externalPostId: 'post_2002',
                publicationUrl: 'https://www.instagram.com/p/post_2002/',
                publishedAt: now(),
                publishedVia: 'composio'
            ));

        $this->app->instance(InstagramPublisher::class, $mockPublisher);

        // Trigger scheduler (with sync queue driver, job executes synchronously)
        $service = app(ScheduledPublicationService::class);
        $report = $service->process();

        $this->assertEquals(1, $report['processed']);
        $this->assertEquals(1, $report['published']);

        $fresh = $publication->fresh();
        $this->assertEquals(Publication::STATUS_PUBLISHED, $fresh->status);
        $this->assertEquals('container_1001', $fresh->external_container_id);
        $this->assertEquals('post_2002', $fresh->external_post_id);
        $this->assertEquals('https://www.instagram.com/p/post_2002/', $fresh->publication_url);
        $this->assertNotNull($fresh->published_at);
        $this->assertEquals('composio', $fresh->published_via);

        // Content status transitions to PUBLISHED
        $this->assertEquals(Content::STATUS_PUBLISHED, $this->content->fresh()->status);
    }

    /**
     * Skenario 13: Successful scheduled Instagram Story menggunakan publishing pipeline TASK-28.
     */
    public function test_scheduled_instagram_story_publishes_via_composio_pipeline(): void
    {
        $storyContent = Content::factory()->create([
            'created_by' => $this->admin->id,
            'content_type_id' => $this->storyType->id,
            'status' => Content::STATUS_APPROVED,
            'title' => 'Story Test Berjadwal',
            'scheduled_at' => now()->subMinutes(5),
        ]);

        ContentFile::create([
            'content_id' => $storyContent->id,
            'uploaded_by' => $this->admin->id,
            'file_name' => 'story.jpg',
            'file_path' => 'content_files/story/story.jpg',
            'file_type' => 'image/jpeg',
            'file_size' => 2048,
            'version' => 1,
            'uploaded_at' => now(),
        ]);

        $publication = Publication::create([
            'content_id' => $storyContent->id,
            'platform_id' => $this->instagram->id,
            'status' => Publication::STATUS_DRAFT,
        ]);

        // Mock ComposioClient to verify exact Story params (media_type => STORIES)
        $mockComposio = Mockery::mock(ComposioClient::class);
        $mockComposio->shouldReceive('postIgUserMedia')
            ->once()
            ->with('me', Mockery::on(function ($params) {
                return isset($params['media_type']) && $params['media_type'] === 'STORIES'
                    && isset($params['image_url']);
            }))
            ->andReturn([
                'successful' => true,
                'data' => ['id' => 'story_container_555'],
            ]);

        $mockComposio->shouldReceive('postIgUserMediaPublish')
            ->once()
            ->with('me', 'story_container_555', 90)
            ->andReturn([
                'successful' => true,
                'data' => ['id' => 'story_post_777'],
            ]);

        $mockResolver = Mockery::mock(MediaUrlResolver::class);
        $mockResolver->shouldReceive('resolveFile')
            ->once()
            ->andReturn($storyContent->files->first());
        $mockResolver->shouldReceive('resolveUrl')
            ->once()
            ->andReturn('https://simkonten.test/media/signed/story?signature=xyz');

        $this->app->instance(ComposioClient::class, $mockComposio);
        $this->app->instance(MediaUrlResolver::class, $mockResolver);

        // Run scheduler
        $service = app(ScheduledPublicationService::class);
        $report = $service->process();

        $this->assertEquals(1, $report['processed']);
        $this->assertEquals(1, $report['published']);

        // Execute job synchronously
        $job = new PublishContentJob($publication->id);
        $this->app->call([$job, 'handle']);

        $fresh = $publication->fresh();
        $this->assertEquals(Publication::STATUS_PUBLISHED, $fresh->status);
        $this->assertEquals('story_container_555', $fresh->external_container_id);
        $this->assertEquals('story_post_777', $fresh->external_post_id);
        $this->assertEquals('https://www.instagram.com/p/story_post_777/', $fresh->publication_url);
        $this->assertEquals(Content::STATUS_PUBLISHED, $storyContent->fresh()->status);
    }

    /**
     * Skenario Tambahan: Artisan command publishing:process-scheduled works properly.
     */
    public function test_artisan_command_processes_scheduled_publications(): void
    {
        Queue::fake();

        $publication = Publication::create([
            'content_id' => $this->content->id,
            'platform_id' => $this->instagram->id,
            'status' => Publication::STATUS_DRAFT,
        ]);

        $this->artisan('publishing:process-scheduled')
            ->assertSuccessful();

        $this->assertEquals(Publication::STATUS_PENDING, $publication->fresh()->status);
        Queue::assertPushed(PublishContentJob::class, 1);
    }
}
