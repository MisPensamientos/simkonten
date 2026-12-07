<?php

namespace Tests\Feature\Publishing;

use App\Exceptions\Publishing\InvalidPublicationStateException;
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
use App\Services\Publishing\PublishPublicationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class PublicationIdempotencyTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Platform $instagram;

    private ContentType $singleImage;

    private Content $content;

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
            'title' => 'Konten Idempoten',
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
    }

    public function test_publish_content_job_does_not_call_publisher_if_already_published(): void
    {
        $publication = Publication::create([
            'content_id' => $this->content->id,
            'platform_id' => $this->instagram->id,
            'status' => Publication::STATUS_PUBLISHED,
            'external_post_id' => 'post_already_published',
            'published_via' => 'composio',
        ]);

        $mockPublisher = Mockery::mock(InstagramPublisher::class);
        $mockPublisher->shouldReceive('publish')->never();

        $this->app->instance(InstagramPublisher::class, $mockPublisher);

        $job = new PublishContentJob($publication->id);
        $this->app->call([$job, 'handle']);

        $this->assertEquals(Publication::STATUS_PUBLISHED, $publication->fresh()->status);
    }

    public function test_instagram_publisher_skips_create_container_when_external_container_id_exists(): void
    {
        $publication = Publication::create([
            'content_id' => $this->content->id,
            'platform_id' => $this->instagram->id,
            'status' => Publication::STATUS_PROCESSING,
            'external_container_id' => 'existing_container_999',
            'published_via' => 'composio',
        ]);

        $mockMediaUrlResolver = Mockery::mock(MediaUrlResolver::class);
        $mockMediaUrlResolver->shouldReceive('resolveFile')
            ->once()
            ->andReturn($this->content->files->first());
        $mockMediaUrlResolver->shouldReceive('resolveUrl')
            ->once()
            ->andReturn('https://simkonten.test/media/signed/1?signature=abc');

        $mockComposio = Mockery::mock(ComposioClient::class);
        // Step 1: postIgUserMedia should NEVER be called because container exists!
        $mockComposio->shouldReceive('postIgUserMedia')->never();
        // Step 2: postIgUserMediaPublish should be called with existing container ID
        $mockComposio->shouldReceive('postIgUserMediaPublish')
            ->once()
            ->with('me', 'existing_container_999', 90)
            ->andReturn([
                'successful' => true,
                'data' => [
                    'id' => 'new_post_id_888',
                ],
            ]);

        $this->app->instance(MediaUrlResolver::class, $mockMediaUrlResolver);
        $this->app->instance(ComposioClient::class, $mockComposio);

        $publisher = $this->app->make(InstagramPublisher::class);
        $result = $publisher->publish($publication);

        $this->assertEquals('existing_container_999', $result->externalContainerId);
        $this->assertEquals('new_post_id_888', $result->externalPostId);
        $this->assertEquals('https://www.instagram.com/p/new_post_id_888/', $result->publicationUrl);
    }

    public function test_publish_service_rejects_publishing_again_when_published(): void
    {
        Publication::create([
            'content_id' => $this->content->id,
            'platform_id' => $this->instagram->id,
            'status' => Publication::STATUS_PUBLISHED,
            'external_post_id' => 'existing_post',
            'published_via' => 'composio',
        ]);

        $service = app(PublishPublicationService::class);

        $this->expectException(InvalidPublicationStateException::class);
        $this->expectExceptionMessage('sudah berhasil dipublikasikan');

        $service->publish($this->content, $this->instagram, $this->admin);
    }
}
