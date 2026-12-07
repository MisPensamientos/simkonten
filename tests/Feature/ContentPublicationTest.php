<?php

namespace Tests\Feature;

use App\Contracts\PushTransport;
use App\Models\Content;
use App\Models\ContentType;
use App\Models\InstagramAccount;
use App\Models\Notification;
use App\Models\Platform;
use App\Models\Publication;
use App\Models\PushSubscription;
use App\Models\User;
use App\ValueObjects\PushTransportResult;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContentPublicationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Platform $activePlatform1;

    private Platform $activePlatform2;

    private Platform $inactivePlatform;

    private ContentType $contentType;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $this->admin = User::factory()->create([
            'name' => 'Admin User',
            'email' => 'admin@example.com',
            'is_active' => true,
        ]);

        $this->activePlatform1 = Platform::create(['name' => 'Instagram', 'slug' => 'instagram', 'is_active' => true]);
        $this->activePlatform2 = Platform::create(['name' => 'Facebook', 'slug' => 'facebook', 'is_active' => true]);
        $this->inactivePlatform = Platform::create(['name' => 'TikTok (Nonaktif)', 'slug' => 'tiktok', 'is_active' => false]);

        $this->contentType = ContentType::create(['name' => 'Sosial Media', 'is_active' => true]);
    }

    private function createContent(string $status = Content::STATUS_APPROVED): Content
    {
        return Content::create([
            'created_by' => $this->admin->id,
            'content_type_id' => $this->contentType->id,
            'title' => 'Sample Publication Content',
            'description' => 'Test publication description',
            'status' => $status,
            'scheduled_at' => now()->addDays(2),
        ]);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $content = $this->createContent();

        $this->get(route('admin.contents.publications.index', $content))
            ->assertRedirect(route('login'));

        $this->post(route('admin.contents.publications.store', $content), [
            'platform_id' => $this->activePlatform1->id,
            'publication_url' => 'https://instagram.com/p/test12345',
        ])->assertRedirect(route('login'));
    }

    public function test_inactive_user_cannot_view_or_store_publication(): void
    {
        $inactive = User::factory()->create(['is_active' => false]);
        $content = $this->createContent();

        $this->actingAs($inactive)
            ->get(route('admin.contents.publications.index', $content))
            ->assertForbidden();

        $this->actingAs($inactive)
            ->post(route('admin.contents.publications.store', $content), [
                'platform_id' => $this->activePlatform1->id,
                'publication_url' => 'https://instagram.com/p/test12345',
            ])->assertForbidden();
    }

    public function test_admin_can_store_publication_and_transitions_in_progress_to_published(): void
    {
        $content = $this->createContent(Content::STATUS_APPROVED);

        $response = $this->actingAs($this->admin)
            ->post(route('admin.contents.publications.store', $content), [
                'platform_id' => $this->activePlatform1->id,
                'publication_url' => 'https://instagram.com/p/sample-pic-post',
                'published_at' => now()->format('Y-m-d H:i:s'),
            ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('publications', [
            'content_id' => $content->id,
            'platform_id' => $this->activePlatform1->id,
            'publication_url' => 'https://instagram.com/p/sample-pic-post',
        ]);

        $this->assertEquals(Content::STATUS_PUBLISHED, $content->fresh()->status);

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $this->admin->id,
            'activity' => 'PUBLISH_CONTENT',
        ]);

        $this->assertDatabaseHas('notifications', [
            'user_id' => $this->admin->id,
            'content_id' => $content->id,
            'type' => 'publication_success',
        ]);
    }

    public function test_publication_success_notifies_each_active_admin_once(): void
    {
        $otherAdmin = User::factory()->create(['is_active' => true]);
        $inactiveAdmin = User::factory()->create(['is_active' => false]);
        $content = $this->createContent();

        $this->actingAs($this->admin)->post(route('admin.contents.publications.store', $content), [
            'platform_id' => $this->activePlatform1->id,
            'publication_url' => 'https://instagram.com/p/notification-test',
            'published_at' => now()->format('Y-m-d H:i:s'),
        ])->assertRedirect();

        $this->assertSame(2, Notification::query()
            ->where('content_id', $content->id)
            ->where('type', 'publication_success')
            ->count());
        $this->assertDatabaseMissing('notifications', [
            'user_id' => $inactiveAdmin->id,
            'content_id' => $content->id,
            'type' => 'publication_success',
        ]);
        $this->assertDatabaseHas('notifications', ['user_id' => $otherAdmin->id, 'type' => 'publication_success']);
    }

    public function test_storing_second_publication_on_already_published_content_maintains_published_status(): void
    {
        $content = $this->createContent(Content::STATUS_PUBLISHED);

        // First publication
        Publication::create([
            'content_id' => $content->id,
            'platform_id' => $this->activePlatform1->id,
            'publication_url' => 'https://instagram.com/p/first-post',
            'published_at' => now()->subHour(),
        ]);

        // Second publication on a connected Instagram account
        $instagramAccount = InstagramAccount::factory()->create();

        $response = $this->actingAs($this->admin)
            ->post(route('admin.contents.publications.store', $content), [
                'platform_id' => $this->activePlatform1->id,
                'instagram_account_id' => $instagramAccount->id,
                'publication_url' => 'https://instagram.com/p/second-post',
            ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('publications', [
            'content_id' => $content->id,
            'platform_id' => $this->activePlatform1->id,
            'instagram_account_id' => $instagramAccount->id,
            'publication_url' => 'https://instagram.com/p/second-post',
        ]);

        $this->assertCount(2, $content->fresh()->publications);
        $this->assertEquals(Content::STATUS_PUBLISHED, $content->fresh()->status);
    }

    public function test_publication_rejected_if_platform_is_inactive(): void
    {
        $content = $this->createContent(Content::STATUS_APPROVED);

        $response = $this->actingAs($this->admin)
            ->post(route('admin.contents.publications.store', $content), [
                'platform_id' => $this->inactivePlatform->id,
                'publication_url' => 'https://tiktok.com/@user/video/12345',
            ]);

        $response->assertSessionHasErrors('platform_id');
        $this->assertDatabaseMissing('publications', [
            'content_id' => $content->id,
            'platform_id' => $this->inactivePlatform->id,
        ]);
        $this->assertEquals(Content::STATUS_APPROVED, $content->fresh()->status);
    }

    public function test_duplicate_publication_on_same_platform_is_rejected(): void
    {
        $content = $this->createContent(Content::STATUS_APPROVED);

        Publication::create([
            'content_id' => $content->id,
            'platform_id' => $this->activePlatform1->id,
            'publication_url' => 'https://instagram.com/p/existing-post',
            'published_at' => now()->subDay(),
        ]);

        $response = $this->actingAs($this->admin)
            ->post(route('admin.contents.publications.store', $content), [
                'platform_id' => $this->activePlatform1->id,
                'publication_url' => 'https://instagram.com/p/new-post',
            ]);

        $response->assertSessionHasErrors('platform_id');
        $this->assertCount(1, $content->fresh()->publications);
    }

    public function test_publication_rejected_on_draft_content_status(): void
    {
        $content = $this->createContent(Content::STATUS_DRAFT);

        $this->actingAs($this->admin)
            ->post(route('admin.contents.publications.store', $content), [
                'platform_id' => $this->activePlatform1->id,
                'publication_url' => 'https://instagram.com/p/invalid-status-post',
            ])->assertForbidden();

        $this->assertDatabaseMissing('publications', [
            'content_id' => $content->id,
            'platform_id' => $this->activePlatform1->id,
        ]);
        $this->assertEquals(Content::STATUS_DRAFT, $content->fresh()->status);
    }

    public function test_publication_requires_valid_url(): void
    {
        $content = $this->createContent(Content::STATUS_APPROVED);

        // Empty URL
        $this->actingAs($this->admin)
            ->post(route('admin.contents.publications.store', $content), [
                'platform_id' => $this->activePlatform1->id,
                'publication_url' => '',
            ])->assertSessionHasErrors('publication_url');

        // Not a valid URL
        $this->actingAs($this->admin)
            ->post(route('admin.contents.publications.store', $content), [
                'platform_id' => $this->activePlatform1->id,
                'publication_url' => 'not-a-valid-url',
            ])->assertSessionHasErrors('publication_url');

        $this->assertDatabaseMissing('publications', [
            'content_id' => $content->id,
        ]);
    }

    public function test_admin_publishing_content_triggers_web_push_notification(): void
    {
        config()->set('services.web_push.vapid_subject', 'mailto:push@example.test');
        config()->set('services.web_push.vapid_public_key', 'public');
        config()->set('services.web_push.vapid_private_key', 'private');

        PushSubscription::create([
            'user_id' => $this->admin->id,
            'endpoint' => 'https://push.example.test/fcm/test-sub',
            'endpoint_hash' => hash('sha256', 'https://push.example.test/fcm/test-sub'),
            'public_key' => 'B'.str_repeat('a', 64),
            'auth_token' => 'test_auth_token',
            'content_encoding' => 'aes128gcm',
        ]);

        $transport = new class implements PushTransport
        {
            public int $calls = 0;

            public ?string $lastPayload = null;

            public function send(PushSubscription $subscription, string $payload): PushTransportResult
            {
                $this->calls++;
                $this->lastPayload = $payload;

                return new PushTransportResult(true, 201);
            }
        };
        $this->app->instance(PushTransport::class, $transport);

        $content = $this->createContent(Content::STATUS_APPROVED);

        $response = $this->actingAs($this->admin)
            ->post(route('admin.contents.publications.store', $content), [
                'platform_id' => $this->activePlatform1->id,
                'publication_url' => 'https://instagram.com/p/push-triggered-post',
                'published_at' => now()->format('Y-m-d H:i:s'),
            ]);

        $response->assertRedirect();
        $this->assertSame(1, $transport->calls);
        $this->assertNotNull($transport->lastPayload);
        $this->assertStringContainsString('Konten berhasil dipublikasikan', $transport->lastPayload);
    }
}
