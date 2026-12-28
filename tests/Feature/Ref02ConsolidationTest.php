<?php

namespace Tests\Feature;

use App\Models\Content;
use App\Models\ContentType;
use App\Models\Platform;
use App\Models\User;
use App\Services\ScheduleAutomationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Ref02ConsolidationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_redirects_unconditionally_to_admin_dashboard(): void
    {
        $user = User::factory()->create([
            'username' => 'admin_consolidation',
            'email' => 'admin@example.com',
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);

        $response = $this->post(route('login.store'), [
            'username' => 'admin_consolidation',
            'password' => 'password',
        ]);

        $response->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_unauthenticated_user_cannot_access_admin_routes(): void
    {
        $response = $this->get(route('admin.dashboard'));
        $response->assertRedirect(route('login'));
    }

    public function test_user_routes_do_not_exist(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/user/dashboard');
        $response->assertNotFound();

        $response = $this->actingAs($user)->get('/user/contents');
        $response->assertNotFound();
    }

    public function test_admin_can_create_content_with_created_by_and_draft_status(): void
    {
        $creator = User::factory()->user()->create();
        $type = ContentType::factory()->create();

        $response = $this->actingAs($creator)->post(route('admin.contents.store'), [
            'title' => 'Konten Baru V2',
            'content_type_id' => $type->id,
            'description' => 'Deskripsi konten v2',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('contents', [
            'title' => 'Konten Baru V2',
            'content_type_id' => $type->id,
            'created_by' => $creator->id,
            'status' => Content::STATUS_DRAFT,
        ]);
    }

    public function test_admin_can_update_content_between_draft_and_in_progress(): void
    {
        $admin = User::factory()->create();
        $type = ContentType::factory()->create();
        $content = Content::factory()->create([
            'created_by' => $admin->id,
            'content_type_id' => $type->id,
            'status' => Content::STATUS_DRAFT,
        ]);

        // Transition DRAFT -> IN_PROGRESS
        $response = $this->actingAs($admin)->put(route('admin.contents.update', $content), [
            'title' => 'Konten Update In Progress',
            'content_type_id' => $type->id,
            'status' => Content::STATUS_APPROVED,
        ]);

        $response->assertRedirect();
        $content->refresh();
        $this->assertEquals(Content::STATUS_APPROVED, $content->status);

        // Transition IN_PROGRESS -> DRAFT
        $response = $this->actingAs($admin)->put(route('admin.contents.update', $content), [
            'title' => 'Konten Kembali Draft',
            'content_type_id' => $type->id,
            'status' => Content::STATUS_DRAFT,
        ]);

        $response->assertRedirect();
        $content->refresh();
        $this->assertEquals(Content::STATUS_DRAFT, $content->status);
    }

    public function test_published_content_cannot_be_downgraded_to_draft_or_in_progress(): void
    {
        $admin = User::factory()->create();
        $type = ContentType::factory()->create();
        $content = Content::factory()->create([
            'created_by' => $admin->id,
            'content_type_id' => $type->id,
            'status' => Content::STATUS_PUBLISHED,
        ]);

        // Attempt downgrade to DRAFT
        $response = $this->actingAs($admin)->put(route('admin.contents.update', $content), [
            'title' => 'Judul Baru',
            'content_type_id' => $type->id,
            'status' => Content::STATUS_DRAFT,
        ]);

        $response->assertSessionHasErrors('status');
        $content->refresh();
        $this->assertEquals(Content::STATUS_PUBLISHED, $content->status);

        // Metadata update with PUBLISHED status is allowed
        $response = $this->actingAs($admin)->put(route('admin.contents.update', $content), [
            'title' => 'Judul Berhasil Diupdate',
            'content_type_id' => $type->id,
            'status' => Content::STATUS_PUBLISHED,
        ]);

        $response->assertRedirect();
        $content->refresh();
        $this->assertEquals('Judul Berhasil Diupdate', $content->title);
    }

    public function test_content_publication_transitions_in_progress_to_published(): void
    {
        $admin = User::factory()->create();
        $type = ContentType::factory()->create();
        $platform = Platform::factory()->create(['name' => 'Instagram', 'slug' => 'instagram', 'is_active' => true]);

        $content = Content::factory()->create([
            'created_by' => $admin->id,
            'content_type_id' => $type->id,
            'status' => Content::STATUS_APPROVED,
        ]);

        $response = $this->actingAs($admin)->post(route('admin.contents.publications.store', $content), [
            'platform_id' => $platform->id,
            'publication_url' => 'https://instagram.com/p/test-v2',
            'published_at' => now()->format('Y-m-d H:i:s'),
        ]);

        $response->assertRedirect();
        $content->refresh();
        $this->assertEquals(Content::STATUS_PUBLISHED, $content->status);
        $this->assertDatabaseHas('publications', [
            'content_id' => $content->id,
            'platform_id' => $platform->id,
            'publication_url' => 'https://instagram.com/p/test-v2',
        ]);
    }

    public function test_schedule_automation_service_notifies_active_admins_and_keeps_runtime_overdue(): void
    {
        $admin1 = User::factory()->create(['is_active' => true]);
        $admin2 = User::factory()->create(['is_active' => true]);
        $inactiveAdmin = User::factory()->create(['is_active' => false]);

        $content = Content::factory()->create([
            'created_by' => $admin1->id,
            'status' => Content::STATUS_APPROVED,
            'scheduled_at' => now()->subHours(2),
        ]);

        $service = app(ScheduleAutomationService::class);
        $result = $service->process();

        // Runtime overdue content status remains IN_PROGRESS in DB
        $content->refresh();
        $this->assertEquals(Content::STATUS_APPROVED, $content->status);
        $this->assertTrue($content->isOverdue());

        // Notifications sent to active admins, but not inactive
        $this->assertDatabaseHas('notifications', [
            'content_id' => $content->id,
            'user_id' => $admin1->id,
            'type' => 'overdue',
        ]);
        $this->assertDatabaseHas('notifications', [
            'content_id' => $content->id,
            'user_id' => $admin2->id,
            'type' => 'overdue',
        ]);
        $this->assertDatabaseMissing('notifications', [
            'content_id' => $content->id,
            'user_id' => $inactiveAdmin->id,
            'type' => 'overdue',
        ]);
    }

    public function test_shared_content_access_between_admins(): void
    {
        $creator = User::factory()->create();
        $peerAdmin = User::factory()->create();
        $type = ContentType::factory()->create();

        $content = Content::factory()->create([
            'created_by' => $creator->id,
            'content_type_id' => $type->id,
            'status' => Content::STATUS_DRAFT,
        ]);

        // Peer admin can view
        $response = $this->actingAs($peerAdmin)->get(route('admin.contents.show', $content));
        $response->assertOk();

        // Peer admin can edit
        $response = $this->actingAs($peerAdmin)->put(route('admin.contents.update', $content), [
            'title' => 'Diedit oleh peer admin',
            'content_type_id' => $type->id,
            'status' => Content::STATUS_APPROVED,
        ]);
        $response->assertRedirect();
        $content->refresh();
        $this->assertEquals('Diedit oleh peer admin', $content->title);
    }
}
