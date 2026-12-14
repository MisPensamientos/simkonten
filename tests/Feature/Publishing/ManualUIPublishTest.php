<?php

namespace Tests\Feature\Publishing;

use App\Jobs\Publishing\PublishContentJob;
use App\Models\Content;
use App\Models\ContentFile;
use App\Models\ContentType;
use App\Models\Platform;
use App\Models\Publication;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ManualUIPublishTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Platform $instagram;

    private ContentType $singleImageType;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('local');

        $this->admin = User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);

        $this->instagram = Platform::create([
            'name' => 'Instagram',
            'slug' => 'instagram',
            'is_active' => true,
        ]);

        $this->singleImageType = ContentType::create([
            'name' => 'Instagram Single Image',
            'slug' => 'single_image',
            'is_active' => true,
        ]);
    }

    private function createContentWithMedia(string $status = Content::STATUS_APPROVED): Content
    {
        $content = Content::create([
            'title' => 'Konten Siap Publikasi',
            'description' => 'Deskripsi untuk caption Instagram #simkonten',
            'status' => $status,
            'content_type_id' => $this->singleImageType->id,
            'created_by' => $this->admin->id,
        ]);

        $storedPath = UploadedFile::fake()->image('feed.jpg', 1080, 1080)->store('content_files/'.$content->id, 'local');

        ContentFile::create([
            'content_id' => $content->id,
            'uploaded_by' => $this->admin->id,
            'file_name' => 'feed.jpg',
            'file_path' => $storedPath,
            'file_type' => 'image/jpeg',
            'file_size' => 102400,
            'version' => 1,
            'uploaded_at' => now(),
        ]);

        return $content;
    }

    public function test_content_list_page_renders_publish_modal_and_detail_page_stays_clean(): void
    {
        $content = $this->createContentWithMedia(Content::STATUS_APPROVED);

        $detailResponse = $this->actingAs($this->admin)->get(route('admin.contents.show', $content));
        $detailResponse->assertOk();
        $detailResponse->assertDontSee('Publikasikan ke Instagram');

        $listResponse = $this->actingAs($this->admin)->get(route('admin.contents.index'));
        $listResponse->assertOk();
        $listResponse->assertSee('content-publish-modal', false);
        $listResponse->assertSee('Publikasikan');
    }

    public function test_detail_page_shows_submit_for_review_action_when_draft(): void
    {
        $content = $this->createContentWithMedia(Content::STATUS_DRAFT);

        $response = $this->actingAs($this->admin)->get(route('admin.contents.show', $content));

        $response->assertOk();
        $response->assertSee('Kirim tinjauan');
        $response->assertSee(route('admin.contents.submit', $content));
        $response->assertDontSee('Status konten masih DRAFT');
    }

    public function test_content_card_shows_publication_status_badge_error_and_retry_button(): void
    {
        $content = $this->createContentWithMedia(Content::STATUS_APPROVED);

        Publication::create([
            'content_id' => $content->id,
            'platform_id' => $this->instagram->id,
            'status' => Publication::STATUS_FAILED,
            'last_error' => 'Composio connection timed out during execution.',
            'published_via' => 'composio',
            'attempts' => 1,
        ]);

        $response = $this->actingAs($this->admin)->get(route('admin.contents.index'));

        $response->assertOk();
        $response->assertSee('Gagal tayang');
        $response->assertSee('Composio connection timed out during execution.');
        $response->assertSee('Coba lagi');
        $response->assertSee('data-card-status-slot', false);
    }

    public function test_submitting_publish_route_updates_publication_to_pending_and_dispatches_job(): void
    {
        Queue::fake([PublishContentJob::class]);

        $content = $this->createContentWithMedia(Content::STATUS_APPROVED);

        $response = $this->actingAs($this->admin)->post(route('admin.contents.publications.publish', $content), [
            'platform_id' => $this->instagram->id,
        ]);

        $response->assertSessionHas('success');

        $this->assertDatabaseHas('publications', [
            'content_id' => $content->id,
            'platform_id' => $this->instagram->id,
            'status' => Publication::STATUS_PENDING,
            'published_via' => 'composio',
        ]);

        Queue::assertPushed(PublishContentJob::class);
    }
}
