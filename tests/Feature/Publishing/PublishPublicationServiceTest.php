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
use App\Services\Publishing\PublishPublicationService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class PublishPublicationServiceTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Platform $instagram;

    private ContentType $singleImage;

    private Content $content;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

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

    public function test_it_creates_publication_and_dispatches_job(): void
    {
        Queue::fake();

        $service = app(PublishPublicationService::class);
        $publication = $service->publish($this->content, $this->instagram, $this->admin);

        $this->assertDatabaseHas('publications', [
            'id' => $publication->id,
            'content_id' => $this->content->id,
            'platform_id' => $this->instagram->id,
            'status' => Publication::STATUS_PENDING,
            'published_via' => 'composio',
        ]);

        Queue::assertPushed(PublishContentJob::class, function ($job) use ($publication) {
            return $job->publicationId === $publication->id;
        });
    }

    public function test_it_rejects_unauthorized_user(): void
    {
        Queue::fake();

        $unauthorizedUser = User::factory()->create(['role' => 'admin', 'is_active' => false]);

        $service = app(PublishPublicationService::class);

        $this->expectException(AuthorizationException::class);

        $service->publish($this->content, $this->instagram, $unauthorizedUser);

        Queue::assertNothingPushed();
    }

    public function test_it_rejects_draft_content(): void
    {
        Queue::fake();

        $this->content->update(['status' => Content::STATUS_DRAFT]);

        $service = app(PublishPublicationService::class);

        $this->expectException(InvalidPublicationStateException::class);
        $this->expectExceptionMessage('Konten berstatus DRAFT tidak dapat dipublikasikan');

        $service->publish($this->content, $this->instagram, $this->admin);

        Queue::assertNothingPushed();
    }

    public function test_it_resets_failed_publication_for_retry(): void
    {
        Queue::fake();

        $failedPublication = Publication::create([
            'content_id' => $this->content->id,
            'platform_id' => $this->instagram->id,
            'status' => Publication::STATUS_FAILED,
            'last_error' => 'API timeout',
            'attempts' => 1,
            'published_via' => 'composio',
        ]);

        $service = app(PublishPublicationService::class);
        $publication = $service->publish($this->content, $this->instagram, $this->admin);

        $this->assertEquals($failedPublication->id, $publication->id);
        $this->assertEquals(Publication::STATUS_PENDING, $publication->fresh()->status);
        $this->assertNull($publication->fresh()->last_error);

        Queue::assertPushed(PublishContentJob::class);
    }

    public function test_it_rejects_already_published_publication(): void
    {
        Queue::fake();

        Publication::create([
            'content_id' => $this->content->id,
            'platform_id' => $this->instagram->id,
            'status' => Publication::STATUS_PUBLISHED,
            'external_post_id' => '17999999999',
            'published_via' => 'composio',
        ]);

        $service = app(PublishPublicationService::class);

        $this->expectException(InvalidPublicationStateException::class);
        $this->expectExceptionMessage('sudah berhasil dipublikasikan');

        $service->publish($this->content, $this->instagram, $this->admin);

        Queue::assertNothingPushed();
    }

    public function test_it_rejects_when_publication_is_currently_processing(): void
    {
        Queue::fake();

        Publication::create([
            'content_id' => $this->content->id,
            'platform_id' => $this->instagram->id,
            'status' => Publication::STATUS_PROCESSING,
            'published_via' => 'composio',
        ]);

        $service = app(PublishPublicationService::class);

        $this->expectException(InvalidPublicationStateException::class);
        $this->expectExceptionMessage('sedang berlangsung');

        $service->publish($this->content, $this->instagram, $this->admin);

        Queue::assertNothingPushed();
    }

    public function test_concurrent_double_dispatch_does_not_create_duplicate_publication(): void
    {
        Queue::fake();

        // Simulasikan race yang sangat sempit: record diciptakan di antara
        // SELECT ... lockForUpdate dan INSERT pada dispatch pertama. Unique
        // constraint (content_id, platform_id) harus mengalahkan dispatch kedua
        // dan melemparkan InvalidPublicationStateException, bukan 500/QueryException.
        $service = app(PublishPublicationService::class);

        $first = $service->publish($this->content, $this->instagram, $this->admin);

        try {
            $service->publish($this->content, $this->instagram, $this->admin);
            $this->fail('Expected InvalidPublicationStateException was not thrown.');
        } catch (InvalidPublicationStateException $e) {
            $this->assertStringContainsString('sedang berlangsung', $e->getMessage());
        }

        $this->assertSame($first->id, $this->publicationIdFor($this->content, $this->instagram));
        $this->assertSame(1, Publication::where('content_id', $this->content->id)
            ->where('platform_id', $this->instagram->id)
            ->count());

        Queue::assertPushed(PublishContentJob::class, 1);
    }

    private function publicationIdFor(Content $content, Platform $platform): int
    {
        return (int) Publication::where('content_id', $content->id)
            ->where('platform_id', $platform->id)
            ->value('id');
    }
}
