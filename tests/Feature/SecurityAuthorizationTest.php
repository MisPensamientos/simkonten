<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Content;
use App\Models\ContentFile;
use App\Models\ContentType;
use App\Models\Notification;
use App\Models\Platform;
use App\Models\Publication;
use App\Models\Schedule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SecurityAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private ContentType $type;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->type = ContentType::factory()->create();
    }

    public function test_guests_cannot_access_protected_routes(): void
    {
        $this->get(route('admin.dashboard'))->assertRedirect(route('login'));
        $this->get(route('admin.contents.index'))->assertRedirect(route('login'));
        $this->get(route('admin.users.index'))->assertRedirect(route('login'));
    }

    public function test_deactivated_admin_with_an_existing_session_is_denied(): void
    {
        $inactiveAdmin = $this->admin(['is_active' => false]);

        $this->actingAs($inactiveAdmin)->get(route('admin.dashboard'))->assertForbidden();
        $this->actingAs($inactiveAdmin)->get(route('admin.contents.index'))->assertForbidden();
    }

    public function test_inactive_admin_cannot_mutate_content(): void
    {
        $activeAdmin = $this->admin();
        $inactiveAdmin = $this->admin(['is_active' => false]);
        $content = $this->content($activeAdmin);

        $this->actingAs($inactiveAdmin)
            ->put(route('admin.contents.update', $content), $this->contentPayload($content))
            ->assertForbidden();

        $this->actingAs($inactiveAdmin)
            ->post(route('admin.contents.schedules.store', $content), [
                'new_scheduled_at' => now()->addDays(3)->format('Y-m-d H:i'),
                'reason' => 'Tidak memiliki hak ubah jadwal.',
            ])
            ->assertForbidden();
    }

    public function test_inactive_admin_is_denied_by_hardened_policies(): void
    {
        $inactiveAdmin = $this->admin(['is_active' => false]);
        $activeAdmin = $this->admin();
        $content = $this->content($activeAdmin);
        $activity = ActivityLog::create([
            'user_id' => $activeAdmin->id,
            'activity' => 'TEST',
            'description' => 'Policy hardening',
            'created_at' => now(),
        ]);

        $gate = Gate::forUser($inactiveAdmin);

        $this->assertFalse($gate->allows('viewAny', User::class));
        $this->assertFalse($gate->allows('update', $content));
        $this->assertFalse($gate->allows('view', $activity));
    }

    public function test_nested_file_and_publication_idor_are_blocked(): void
    {
        Storage::fake('local');
        $admin = $this->admin();
        $firstContent = $this->content($admin, 'PUBLISHED');
        $secondContent = $this->content($admin, 'PUBLISHED');

        $file = ContentFile::create([
            'content_id' => $secondContent->id,
            'uploaded_by' => $admin->id,
            'file_name' => 'private.pdf',
            'file_path' => 'content_files/'.$secondContent->id.'/private.pdf',
            'file_type' => 'application/pdf',
            'file_size' => 100,
            'version' => 1,
            'uploaded_at' => now(),
        ]);
        Storage::disk('local')->put($file->file_path, 'dummy content');

        $publication = Publication::create([
            'content_id' => $secondContent->id,
            'platform_id' => Platform::factory()->create()->id,
            'publication_url' => 'https://example.test/private',
            'published_at' => now(),
        ]);

        // Attempting to access secondContent's file/publication through firstContent URL must 404
        $this->actingAs($admin)
            ->get(route('admin.contents.files.download', [$firstContent, $file]))
            ->assertNotFound();

        $this->actingAs($admin)
            ->get(route('admin.contents.publications.metrics.index', [$firstContent, $publication]))
            ->assertNotFound();

        $this->actingAs($admin)
            ->post(route('admin.contents.publications.metrics.store', [$firstContent, $publication]), ['views' => 1])
            ->assertNotFound();
    }

    public function test_notification_access_remains_isolated_to_owner(): void
    {
        $owner = $this->admin();
        $other = $this->admin();
        $notification = Notification::create([
            'user_id' => $other->id,
            'title' => 'Private notification',
            'message' => 'Only its owner can mark this read.',
            'type' => 'schedule_reminder',
            'created_at' => now(),
        ]);

        $this->actingAs($owner)->patch(route('admin.notifications.read', $notification))->assertForbidden();
        $this->assertDatabaseHas('notifications', ['id' => $notification->id, 'read_at' => null]);
    }

    public function test_sensitive_actor_and_status_fields_are_server_controlled(): void
    {
        $admin = $this->admin();
        $creator = User::factory()->user()->create();
        $other = $this->admin();

        // 1. created_by is server-controlled during store
        $this->actingAs($creator)->post(route('admin.contents.store'), [
            'content_type_id' => $this->type->id,
            'title' => 'Konten Terkontrol',
            'description' => 'Deskripsi',
            'status' => 'DRAFT',
            'created_by' => $other->id,
        ])->assertRedirect();

        $this->assertDatabaseHas('contents', [
            'title' => 'Konten Terkontrol',
            'created_by' => $creator->id,
        ]);

        // 2. Invalid status value is rejected by validation
        $draft = $this->content($admin, 'DRAFT');
        $payload = $this->contentPayload($draft);
        $payload['status'] = 'UNDER_REVIEW'; // Obsolete status
        $this->actingAs($admin)->put(route('admin.contents.update', $draft), $payload)->assertSessionHasErrors('status');
        $this->assertDatabaseHas('contents', ['id' => $draft->id, 'status' => 'DRAFT']);

        // 3. Status demotion from PUBLISHED is rejected
        $published = $this->content($admin, 'PUBLISHED');
        $payloadPublished = $this->contentPayload($published);
        $payloadPublished['status'] = 'DRAFT';
        $this->actingAs($admin)->put(route('admin.contents.update', $published), $payloadPublished)->assertSessionHasErrors('status');
        $this->assertDatabaseHas('contents', ['id' => $published->id, 'status' => 'PUBLISHED']);
    }

    public function test_upload_and_schedule_actor_metadata_cannot_be_spoofed(): void
    {
        Storage::fake('local');
        $admin = $this->admin();
        $other = $this->admin();
        $content = $this->content($admin, 'DRAFT');

        $this->actingAs($admin)->post(route('admin.contents.files.store', $content), [
            'file' => UploadedFile::fake()->image('materi.png', 1080, 1350),
            'uploaded_by' => $other->id,
            'version' => 999,
        ])->assertSessionHas('success');

        $this->assertDatabaseHas('content_files', [
            'content_id' => $content->id,
            'uploaded_by' => $admin->id,
            'version' => 1,
        ]);

        $this->actingAs($admin)->post(route('admin.contents.schedules.store', $content), [
            'new_scheduled_at' => now()->addDays(10)->format('Y-m-d H:i'),
            'reason' => 'Mengamankan actor histori jadwal.',
            'created_by' => $other->id,
        ])->assertSessionHas('success');

        $this->assertDatabaseHas('schedules', ['content_id' => $content->id, 'created_by' => $admin->id]);
        $this->assertSame(1, Schedule::where('content_id', $content->id)->count());
    }

    public function test_activity_logs_have_no_http_mutation_endpoint(): void
    {
        $admin = $this->admin();
        $log = ActivityLog::create([
            'user_id' => $admin->id,
            'activity' => 'CREATE_CONTENT',
            'description' => 'Read only',
            'created_at' => now(),
        ]);

        $this->actingAs($admin)->put("/admin/activity-logs/{$log->id}", ['activity' => 'FORGED'])->assertStatus(404);
        $this->assertDatabaseHas('activity_logs', ['id' => $log->id, 'activity' => 'CREATE_CONTENT']);
    }

    private function admin(array $attributes = []): User
    {
        return User::factory()->create(array_merge([
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ], $attributes));
    }

    private function content(User $creator, string $status = 'DRAFT'): Content
    {
        return Content::factory()->create([
            'content_type_id' => $this->type->id,
            'status' => $status,
            'scheduled_at' => now()->addWeek(),
            'created_by' => $creator->id,
        ]);
    }

    private function contentPayload(Content $content): array
    {
        return [
            'content_type_id' => $content->content_type_id,
            'title' => $content->title,
            'description' => $content->description,
            'status' => $content->status,
            'scheduled_at' => $content->scheduled_at?->format('Y-m-d H:i:s'),
        ];
    }
}
