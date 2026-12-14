<?php

namespace Tests\Feature\Publishing;

use App\Models\Content;
use App\Models\ContentFile;
use App\Models\ContentType;
use App\Models\Platform;
use App\Models\Publication;
use App\Models\User;
use App\Services\Publishing\Composio\ComposioClient;
use App\Services\Publishing\InstagramPublisher;
use App\Services\Publishing\MediaUrlResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class InstagramPublisherTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Platform $instagram;

    private ContentType $singleImage;

    private ContentType $reels;

    private ContentType $story;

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

        $this->reels = ContentType::firstOrCreate(
            ['slug' => 'reels'],
            ['name' => 'Reels', 'is_active' => true]
        );

        $this->story = ContentType::firstOrCreate(
            ['slug' => 'story'],
            ['name' => 'Story', 'is_active' => true]
        );
    }

    public function test_it_publishes_single_image_successfully(): void
    {
        $content = Content::factory()->create([
            'created_by' => $this->admin->id,
            'content_type_id' => $this->singleImage->id,
            'status' => Content::STATUS_APPROVED,
            'title' => 'Single Image Post',
            'caption' => 'Ini caption single image #berita',
        ]);

        $file = ContentFile::create([
            'content_id' => $content->id,
            'uploaded_by' => $this->admin->id,
            'file_name' => 'photo.jpg',
            'file_path' => 'content_files/1/photo.jpg',
            'file_type' => 'image/jpeg',
            'file_size' => 1024,
            'version' => 1,
            'uploaded_at' => now(),
        ]);

        $publication = Publication::create([
            'content_id' => $content->id,
            'platform_id' => $this->instagram->id,
            'status' => Publication::STATUS_PROCESSING,
            'published_via' => 'composio',
        ]);

        $mockMediaResolver = Mockery::mock(MediaUrlResolver::class);
        $mockMediaResolver->shouldReceive('resolveFile')
            ->once()
            ->andReturn($file);
        $mockMediaResolver->shouldReceive('resolveUrl')
            ->once()
            ->with($file)
            ->andReturn('https://simkonten.test/media/signed/'.$file->id.'?signature=abc');

        $mockComposio = Mockery::mock(ComposioClient::class);
        $mockComposio->shouldReceive('postIgUserMedia')
            ->once()
            ->with('me', Mockery::on(function ($params) use ($file) {
                return $params['image_url'] === 'https://simkonten.test/media/signed/'.$file->id.'?signature=abc'
                    && str_contains($params['caption'], 'Ini caption single image');
            }))
            ->andReturn([
                'successful' => true,
                'data' => ['id' => 'container_img_123'],
            ]);

        $mockComposio->shouldReceive('postIgUserMediaPublish')
            ->once()
            ->with('me', 'container_img_123', 90)
            ->andReturn([
                'successful' => true,
                'data' => ['id' => 'post_img_456'],
            ]);

        $this->app->instance(MediaUrlResolver::class, $mockMediaResolver);
        $this->app->instance(ComposioClient::class, $mockComposio);

        $publisher = $this->app->make(InstagramPublisher::class);
        $result = $publisher->publish($publication);

        $this->assertEquals('container_img_123', $result->externalContainerId);
        $this->assertEquals('post_img_456', $result->externalPostId);
        $this->assertEquals('https://www.instagram.com/p/post_img_456/', $result->publicationUrl);
        $this->assertEquals('composio', $result->publishedVia);
        $this->assertEquals('container_img_123', $publication->fresh()->external_container_id);
    }

    public function test_it_publishes_reels_successfully(): void
    {
        $content = Content::factory()->create([
            'created_by' => $this->admin->id,
            'content_type_id' => $this->reels->id,
            'status' => Content::STATUS_APPROVED,
            'title' => 'Reels Post',
            'caption' => 'Ini caption reels',
        ]);

        $file = ContentFile::create([
            'content_id' => $content->id,
            'uploaded_by' => $this->admin->id,
            'file_name' => 'video.mp4',
            'file_path' => 'content_files/1/video.mp4',
            'file_type' => 'video/mp4',
            'file_size' => 10240,
            'version' => 1,
            'uploaded_at' => now(),
        ]);

        $publication = Publication::create([
            'content_id' => $content->id,
            'platform_id' => $this->instagram->id,
            'status' => Publication::STATUS_PROCESSING,
            'published_via' => 'composio',
        ]);

        $mockMediaResolver = Mockery::mock(MediaUrlResolver::class);
        $mockMediaResolver->shouldReceive('resolveFile')
            ->once()
            ->andReturn($file);
        $mockMediaResolver->shouldReceive('resolveUrl')
            ->once()
            ->with($file)
            ->andReturn('https://simkonten.test/media/signed/'.$file->id.'?signature=abc');

        $mockComposio = Mockery::mock(ComposioClient::class);
        $mockComposio->shouldReceive('postIgUserMedia')
            ->once()
            ->with('me', Mockery::on(function ($params) use ($file) {
                return $params['video_url'] === 'https://simkonten.test/media/signed/'.$file->id.'?signature=abc'
                    && $params['media_type'] === 'REELS'
                    && str_contains($params['caption'], 'Ini caption reels');
            }))
            ->andReturn([
                'successful' => true,
                'data' => ['id' => 'container_reel_123'],
            ]);

        $mockComposio->shouldReceive('postIgUserMediaPublish')
            ->once()
            ->with('me', 'container_reel_123', 180)
            ->andReturn([
                'successful' => true,
                'data' => ['id' => 'post_reel_456'],
            ]);

        $this->app->instance(MediaUrlResolver::class, $mockMediaResolver);
        $this->app->instance(ComposioClient::class, $mockComposio);

        $publisher = $this->app->make(InstagramPublisher::class);
        $result = $publisher->publish($publication);

        $this->assertEquals('container_reel_123', $result->externalContainerId);
        $this->assertEquals('post_reel_456', $result->externalPostId);
        $this->assertEquals('https://www.instagram.com/p/post_reel_456/', $result->publicationUrl);
    }

    public function test_it_publishes_story_successfully(): void
    {
        $content = Content::factory()->create([
            'created_by' => $this->admin->id,
            'content_type_id' => $this->story->id,
            'status' => Content::STATUS_APPROVED,
            'title' => 'Story Post',
        ]);

        $file = ContentFile::create([
            'content_id' => $content->id,
            'uploaded_by' => $this->admin->id,
            'file_name' => 'story.jpg',
            'file_path' => 'content_files/1/story.jpg',
            'file_type' => 'image/jpeg',
            'file_size' => 1024,
            'version' => 1,
            'uploaded_at' => now(),
        ]);

        $publication = Publication::create([
            'content_id' => $content->id,
            'platform_id' => $this->instagram->id,
            'status' => Publication::STATUS_PROCESSING,
            'published_via' => 'composio',
        ]);

        $mockMediaResolver = Mockery::mock(MediaUrlResolver::class);
        $mockMediaResolver->shouldReceive('resolveFile')
            ->once()
            ->andReturn($file);
        $mockMediaResolver->shouldReceive('resolveUrl')
            ->once()
            ->with($file)
            ->andReturn('https://simkonten.test/media/signed/'.$file->id.'?signature=abc');

        $mockComposio = Mockery::mock(ComposioClient::class);
        $mockComposio->shouldReceive('postIgUserMedia')
            ->once()
            ->with('me', Mockery::on(function ($params) use ($file) {
                return $params['image_url'] === 'https://simkonten.test/media/signed/'.$file->id.'?signature=abc'
                    && $params['media_type'] === 'STORIES';
            }))
            ->andReturn([
                'successful' => true,
                'data' => ['id' => 'container_story_123'],
            ]);

        $mockComposio->shouldReceive('postIgUserMediaPublish')
            ->once()
            ->with('me', 'container_story_123', 90)
            ->andReturn([
                'successful' => true,
                'data' => ['id' => 'post_story_456'],
            ]);

        $this->app->instance(MediaUrlResolver::class, $mockMediaResolver);
        $this->app->instance(ComposioClient::class, $mockComposio);

        $publisher = $this->app->make(InstagramPublisher::class);
        $result = $publisher->publish($publication);

        $this->assertEquals('container_story_123', $result->externalContainerId);
        $this->assertEquals('post_story_456', $result->externalPostId);
        $this->assertEquals('https://www.instagram.com/p/post_story_456/', $result->publicationUrl);
    }

    public function test_it_resolves_actual_instagram_permalink_via_get_user_media_when_available(): void
    {
        $content = Content::factory()->create([
            'created_by' => $this->admin->id,
            'content_type_id' => $this->reels->id,
            'status' => Content::STATUS_APPROVED,
            'title' => 'Reels Permalink',
            'caption' => 'Cek permalink',
        ]);

        $file = ContentFile::create([
            'content_id' => $content->id,
            'uploaded_by' => $this->admin->id,
            'file_name' => 'reel.mp4',
            'file_path' => 'contents/'.$content->id.'/reel.mp4',
            'file_type' => 'video/mp4',
            'file_size' => 1024000,
            'version' => 1,
            'uploaded_at' => now(),
        ]);

        $publication = Publication::create([
            'content_id' => $content->id,
            'platform_id' => $this->instagram->id,
            'status' => Publication::STATUS_PROCESSING,
            'published_via' => 'composio',
        ]);

        $mockMediaResolver = Mockery::mock(MediaUrlResolver::class);
        $mockMediaResolver->shouldReceive('resolveFile')->once()->andReturn($file);
        $mockMediaResolver->shouldReceive('resolveUrl')->once()->with($file)->andReturn('https://simkonten.test/media/signed/'.$file->id.'?signature=abc');

        $mockComposio = Mockery::mock(ComposioClient::class);
        $mockComposio->shouldReceive('postIgUserMedia')
            ->once()
            ->andReturn(['successful' => true, 'data' => ['id' => 'container_perm_1']]);
        $mockComposio->shouldReceive('postIgUserMediaPublish')
            ->once()
            ->andReturn(['successful' => true, 'data' => ['id' => '17970229610982160']]);
        $mockComposio->shouldReceive('getUserMedia')
            ->once()
            ->with('me', 10)
            ->andReturn([
                'successful' => true,
                'data' => [
                    'data' => [
                        [
                            'id' => '17970229610982160',
                            'permalink' => 'https://www.instagram.com/reel/Dg6zrnTijvi/',
                        ],
                    ],
                ],
            ]);

        $this->app->instance(MediaUrlResolver::class, $mockMediaResolver);
        $this->app->instance(ComposioClient::class, $mockComposio);

        $publisher = $this->app->make(InstagramPublisher::class);
        $result = $publisher->publish($publication);

        $this->assertEquals('https://www.instagram.com/reel/Dg6zrnTijvi/', $result->publicationUrl);
    }
}
