<?php

namespace Tests\Feature;

use App\Models\Content;
use App\Models\ContentType;
use App\Models\Notification;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class NotificationTest extends TestCase
{
    use RefreshDatabase;

    private User $adminA;

    private User $adminB;

    private Content $content;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $this->adminA = User::factory()->create([
            'name' => 'Admin User A',
            'email' => 'admin-a@example.com',
            'is_active' => true,
        ]);

        $this->adminB = User::factory()->create([
            'name' => 'Admin User B',
            'email' => 'admin-b@example.com',
            'is_active' => true,
        ]);

        $contentType = ContentType::create([
            'name' => 'Infografis',
            'is_active' => true,
        ]);

        $this->content = Content::create([
            'created_by' => $this->adminA->id,
            'title' => 'Judul Konten Notifikasi',
            'content_type_id' => $contentType->id,
            'status' => Content::STATUS_DRAFT,
            'scheduled_at' => now()->addDays(2),
        ]);
    }

    public function test_guest_cannot_access_notifications_and_is_redirected_to_login(): void
    {
        $notification = Notification::factory()->create([
            'user_id' => $this->adminA->id,
            'content_id' => $this->content->id,
        ]);

        $this->get(route('admin.notifications.index'))
            ->assertRedirect(route('login'));

        $this->patch(route('admin.notifications.read', $notification))
            ->assertRedirect(route('login'));
    }

    public function test_inactive_user_cannot_access_notifications(): void
    {
        $inactive = User::factory()->create(['is_active' => false]);

        $this->actingAs($inactive)
            ->get(route('admin.notifications.index'))
            ->assertForbidden();
    }

    public function test_admin_can_view_their_notifications_list(): void
    {
        Notification::factory()->create([
            'user_id' => $this->adminA->id,
            'content_id' => $this->content->id,
            'title' => 'Pemberitahuan Jadwal Tayang',
            'message' => 'Konten Anda dijadwalkan tayang besok.',
            'type' => 'reminder',
            'read_at' => null,
        ]);

        $response = $this->actingAs($this->adminA)->get(route('admin.notifications.index'));

        $response->assertOk();
        $response->assertSee('Pemberitahuan Jadwal Tayang');
        $response->assertSee('Konten Anda dijadwalkan tayang besok.');
        $response->assertSee('Judul Konten Notifikasi');
    }

    public function test_admin_only_sees_their_own_notifications(): void
    {
        Notification::factory()->create([
            'user_id' => $this->adminA->id,
            'title' => 'Notifikasi Khusus Admin A',
            'message' => 'Pesan rahasia untuk Admin A',
        ]);

        Notification::factory()->create([
            'user_id' => $this->adminB->id,
            'title' => 'Notifikasi Khusus Admin B',
            'message' => 'Pesan rahasia untuk Admin B',
        ]);

        $response = $this->actingAs($this->adminA)->get(route('admin.notifications.index'));

        $response->assertOk();
        $response->assertSee('Notifikasi Khusus Admin A');
        $response->assertDontSee('Notifikasi Khusus Admin B');
    }

    public function test_admin_can_mark_their_notification_as_read(): void
    {
        $notification = Notification::factory()->create([
            'user_id' => $this->adminA->id,
            'read_at' => null,
        ]);

        $this->assertNull($notification->read_at);

        $response = $this->actingAs($this->adminA)
            ->patch(route('admin.notifications.read', $notification));

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $this->assertNotNull($notification->fresh()->read_at);
    }

    public function test_admin_cannot_mark_another_admins_notification_as_read(): void
    {
        $notificationB = Notification::factory()->create([
            'user_id' => $this->adminB->id,
            'read_at' => null,
        ]);

        $response = $this->actingAs($this->adminA)
            ->patch(route('admin.notifications.read', $notificationB));

        $response->assertForbidden();
        $this->assertNull($notificationB->fresh()->read_at);
    }

    public function test_marking_already_read_notification_is_idempotent(): void
    {
        $originalReadAt = now()->subHours(3)->startOfSecond();

        $notification = Notification::factory()->create([
            'user_id' => $this->adminA->id,
            'read_at' => $originalReadAt,
        ]);

        $response = $this->actingAs($this->adminA)
            ->patch(route('admin.notifications.read', $notification));

        $response->assertRedirect();
        $this->assertEquals($originalReadAt->toIso8601String(), $notification->fresh()->read_at->toIso8601String());
    }

    public function test_filtering_notifications_by_unread(): void
    {
        Notification::factory()->create([
            'user_id' => $this->adminA->id,
            'title' => 'Notifikasi Sudah Dibaca',
            'read_at' => now()->subDay(),
        ]);

        Notification::factory()->create([
            'user_id' => $this->adminA->id,
            'title' => 'Notifikasi Belum Dibaca',
            'read_at' => null,
        ]);

        // Filter unread
        $responseUnread = $this->actingAs($this->adminA)
            ->get(route('admin.notifications.index', ['filter' => 'unread']));

        $responseUnread->assertOk();
        $responseUnread->assertSee('Notifikasi Belum Dibaca');
        $responseUnread->assertDontSee('Notifikasi Sudah Dibaca');

        // Filter all
        $responseAll = $this->actingAs($this->adminA)
            ->get(route('admin.notifications.index', ['filter' => 'all']));

        $responseAll->assertOk();
        $responseAll->assertSee('Notifikasi Belum Dibaca');
        $responseAll->assertSee('Notifikasi Sudah Dibaca');
    }

    public function test_notification_service_send_creates_notification_with_content(): void
    {
        $service = app(NotificationService::class);

        $notification = $service->send(
            user: $this->adminA,
            title: 'Pengingat Jadwal',
            message: 'Jadwal tayang besok pukul 12:00.',
            type: 'reminder',
            contentId: $this->content->id
        );

        $this->assertInstanceOf(Notification::class, $notification);
        $this->assertDatabaseHas('notifications', [
            'id' => $notification->id,
            'user_id' => $this->adminA->id,
            'content_id' => $this->content->id,
            'title' => 'Pengingat Jadwal',
            'message' => 'Jadwal tayang besok pukul 12:00.',
            'type' => 'reminder',
            'read_at' => null,
        ]);
    }

    public function test_notification_service_send_creates_notification_without_content(): void
    {
        $service = app(NotificationService::class);

        $notification = $service->send(
            user: $this->adminB->id,
            title: 'Pengumuman Sistem',
            message: 'Pemeliharaan server nanti malam.',
            type: 'system_announcement',
            contentId: null
        );

        $this->assertInstanceOf(Notification::class, $notification);
        $this->assertDatabaseHas('notifications', [
            'id' => $notification->id,
            'user_id' => $this->adminB->id,
            'content_id' => null,
            'title' => 'Pengumuman Sistem',
            'message' => 'Pemeliharaan server nanti malam.',
            'type' => 'system_announcement',
            'read_at' => null,
        ]);
    }

    public function test_notification_service_throws_exception_if_user_does_not_exist(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('User dengan ID 999999 tidak ditemukan.');

        $service = app(NotificationService::class);
        $service->send(
            user: 999999,
            title: 'Test',
            message: 'Test message',
            type: 'test'
        );
    }

    public function test_notification_service_throws_exception_if_content_does_not_exist(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Content dengan ID 999999 tidak ditemukan.');

        $service = app(NotificationService::class);
        $service->send(
            user: $this->adminA,
            title: 'Test',
            message: 'Test message',
            type: 'test',
            contentId: 999999
        );
    }

    public function test_dashboard_displays_correct_unread_notification_count(): void
    {
        Notification::factory()->create([
            'user_id' => $this->adminA->id,
            'read_at' => null,
        ]);

        Notification::factory()->create([
            'user_id' => $this->adminA->id,
            'read_at' => null,
        ]);

        Notification::factory()->create([
            'user_id' => $this->adminA->id,
            'read_at' => now(),
        ]);

        $response = $this->actingAs($this->adminA)->get(route('admin.dashboard'));

        $response->assertOk();
        $response->assertSee('2');
    }
}
