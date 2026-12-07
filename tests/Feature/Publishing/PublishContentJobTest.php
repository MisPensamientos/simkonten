<?php

namespace Tests\Feature\Publishing;

use App\Jobs\Publishing\PublishContentJob;
use App\Models\ActivityLog;
use App\Models\Content;
use App\Models\ContentFile;
use App\Models\ContentType;
use App\Models\Notification;
use App\Models\Platform;
use App\Models\Publication;
use App\Models\User;
use App\Services\Publishing\InstagramPublisher;
use App\Services\Publishing\PublicationResult;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class PublishContentJobTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Platform $instagram;

    private ContentType $singleImage;

    private Content $content;

    private Publication $publication;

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
            ['name' => 'Single Image', 'is_active' => true]
        );

        $this->content = Content::factory()->create([
            'created_by' => $this->admin->id,
            'content_type_id' => $this->singleImage->id,
            'status' => Content::STATUS_APPROVED,
            'title' => 'Judul Berita Test',
        ]);

        ContentFile::create([
            'content_id' => $this->content->id,
            'uploaded_by' => $this->admin->id,
            'file_name' => 'photo.jpg',
            'file_path' => 'content_files/1/photo.jpg',
            'file_type' => 'image/jpeg',
            'file_size' => 1024,
            'version' => 1,
            'uploaded_at' => now(),
        ]);

        $this->publication = Publication::create([
            'content_id' => $this->content->id,
            'platform_id' => $this->instagram->id,
            'status' => Publication::STATUS_PENDING,
            'published_via' => 'composio',
            'attempts' => 0,
        ]);
    }

    public function test_it_successfully_processes_and_publishes_publication(): void
    {
        $mockPublisher = Mockery::mock(InstagramPublisher::class);
        $mockPublisher->shouldReceive('publish')
            ->once()
            ->with(Mockery::on(fn ($pub) => $pub->id === $this->publication->id))
            ->andReturn(new PublicationResult(
                externalContainerId: 'container_12345',
                externalPostId: 'post_67890',
                publicationUrl: 'https://instagram.com/p/post_67890',
                publishedAt: Carbon::parse('2026-09-28 14:00:00'),
                publishedVia: 'composio'
            ));

        $this->app->instance(InstagramPublisher::class, $mockPublisher);

        $job = new PublishContentJob($this->publication->id);
        $this->app->call([$job, 'handle']);

        $refreshedPub = $this->publication->fresh();
        $this->assertEquals(Publication::STATUS_PUBLISHED, $refreshedPub->status);
        $this->assertEquals('container_12345', $refreshedPub->external_container_id);
        $this->assertEquals('post_67890', $refreshedPub->external_post_id);
        $this->assertEquals('https://instagram.com/p/post_67890', $refreshedPub->publication_url);
        $this->assertEquals(1, $refreshedPub->attempts);
        $this->assertNull($refreshedPub->last_error);

        // Content status should transition from IN_PROGRESS to PUBLISHED
        $this->assertEquals(Content::STATUS_PUBLISHED, $this->content->fresh()->status);

        // ActivityLog should be recorded
        $this->assertDatabaseHas('activity_logs', [
            'activity' => 'PUBLISH_CONTENT',
            'user_id' => $this->admin->id,
        ]);

        // Notification sent to admin
        $this->assertDatabaseHas('notifications', [
            'user_id' => $this->admin->id,
            'type' => 'publication_success',
            'content_id' => $this->content->id,
        ]);
    }

    public function test_it_records_failure_and_rethrows_on_publisher_exception(): void
    {
        $mockPublisher = Mockery::mock(InstagramPublisher::class);
        $mockPublisher->shouldReceive('publish')
            ->once()
            ->andThrow(new \RuntimeException('Meta API rate limit exceeded'));

        $this->app->instance(InstagramPublisher::class, $mockPublisher);

        $job = new PublishContentJob($this->publication->id);

        try {
            $this->app->call([$job, 'handle']);
            $this->fail('Expected exception was not thrown.');
        } catch (\RuntimeException $e) {
            $this->assertEquals('Meta API rate limit exceeded', $e->getMessage());
        }

        $refreshedPub = $this->publication->fresh();
        $this->assertEquals(Publication::STATUS_FAILED, $refreshedPub->status);
        $this->assertStringContainsString('Meta API rate limit exceeded', $refreshedPub->last_error);
        $this->assertEquals(1, $refreshedPub->attempts);

        // Content remains IN_PROGRESS on publication failure
        $this->assertEquals(Content::STATUS_APPROVED, $this->content->fresh()->status);
    }
}
