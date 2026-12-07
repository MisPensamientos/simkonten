<?php

namespace Tests\Feature\Publishing;

use App\Models\Content;
use App\Models\ContentFile;
use App\Models\ContentType;
use App\Models\Platform;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class PublicationAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Platform $instagram;

    private ContentType $singleImage;

    private Content $content;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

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
            'title' => 'Konten Otorisasi',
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

    public function test_guest_is_redirected_to_login(): void
    {
        $response = $this->post(route('admin.contents.publications.publish', $this->content), [
            'platform_id' => $this->instagram->id,
        ]);

        $response->assertRedirect(route('login'));
    }

    public function test_inactive_admin_cannot_publish(): void
    {
        $inactive = User::factory()->create(['role' => User::ROLE_ADMIN, 'is_active' => false]);

        $response = $this->actingAs($inactive)
            ->post(route('admin.contents.publications.publish', $this->content), [
                'platform_id' => $this->instagram->id,
            ]);

        $response->assertForbidden();
    }

    public function test_active_admin_can_trigger_publish_endpoint(): void
    {
        Queue::fake();

        $response = $this->actingAs($this->admin)
            ->post(route('admin.contents.publications.publish', $this->content), [
                'platform_id' => $this->instagram->id,
            ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('publications', [
            'content_id' => $this->content->id,
            'platform_id' => $this->instagram->id,
            'status' => 'pending',
            'published_via' => 'composio',
        ]);
    }

    public function test_missing_platform_id_returns_validation_error(): void
    {
        $response = $this->actingAs($this->admin)
            ->post(route('admin.contents.publications.publish', $this->content), []);

        $response->assertSessionHasErrors(['platform_id']);
    }

    public function test_publishing_draft_content_via_endpoint_is_blocked(): void
    {
        $this->content->update(['status' => Content::STATUS_DRAFT]);

        $response = $this->actingAs($this->admin)
            ->post(route('admin.contents.publications.publish', $this->content), [
                'platform_id' => $this->instagram->id,
            ]);

        // ContentPolicy blocks 'publish' on DRAFT content -> 403 Forbidden
        $response->assertForbidden();
    }
}
