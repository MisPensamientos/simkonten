<?php

namespace Tests\Feature;

use App\Contracts\PushTransport;
use App\Mail\ContentNotificationMail;
use App\Models\Content;
use App\Models\ContentType;
use App\Models\Notification;
use App\Models\PushSubscription;
use App\Models\User;
use App\Services\NotificationService;
use App\Services\ScheduleAutomationService;
use App\ValueObjects\PushTransportResult;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class EmailNotificationTest extends TestCase
{
    use RefreshDatabase;

    private User $adminA;

    private User $adminB;

    private ContentType $contentType;

    private Content $content;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.web_push.vapid_subject', 'mailto:push@example.test');
        config()->set('services.web_push.vapid_public_key', 'public');
        config()->set('services.web_push.vapid_private_key', 'private');

        $this->adminA = User::factory()->create([
            'name' => 'Admin Utama',
            'email' => 'admin.a@example.test',
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);

        $this->adminB = User::factory()->create([
            'name' => 'Admin Pendukung',
            'email' => 'admin.b@example.test',
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);

        $this->contentType = ContentType::create([
            'name' => 'Sosial Media',
            'is_active' => true,
        ]);

        $this->content = Content::create([
            'created_by' => $this->adminA->id,
            'content_type_id' => $this->contentType->id,
            'title' => 'Konten Peluncuran Produk',
            'description' => 'Deskripsi konten peluncuran',
            'status' => Content::STATUS_APPROVED,
            'scheduled_at' => now()->addDay()->setHour(14)->setMinute(0),
        ]);
    }

    public function test_notification_service_sends_email_with_content_details(): void
    {
        Mail::fake();

        $service = app(NotificationService::class);
        $notification = $service->send(
            user: $this->adminA,
            title: 'Pengingat Jadwal Tayang H-1',
            message: "Konten '{$this->content->title}' dijadwalkan tayang besok.",
            type: 'deadline_reminder',
            contentId: $this->content->id,
        );

        $this->assertDatabaseHas('notifications', [
            'id' => $notification->id,
            'user_id' => $this->adminA->id,
            'content_id' => $this->content->id,
            'type' => 'deadline_reminder',
        ]);

        Mail::assertSent(ContentNotificationMail::class, function (ContentNotificationMail $mail) {
            $hasRecipient = $mail->hasTo('admin.a@example.test');
            $hasSubject = $mail->hasSubject('[SIMKONTEN] Pengingat Jadwal Tayang H-1');

            $rendered = $mail->render();

            $containsTitle = str_contains($rendered, 'Konten Peluncuran Produk');
            $containsStatus = str_contains($rendered, 'APPROVED');
            $containsType = str_contains($rendered, 'Pengingat Jadwal Tayang');
            $containsAction = str_contains($rendered, route('admin.contents.show', $this->content->id));

            return $hasRecipient && $hasSubject && $containsTitle && $containsStatus && $containsType && $containsAction;
        });
    }

    public function test_email_delivery_failure_does_not_prevent_database_notification_creation(): void
    {
        // Simulate mail failure
        Mail::shouldReceive('to->send')->andThrow(new \RuntimeException('SMTP Connection Timeout'));

        $service = app(NotificationService::class);
        $notification = $service->send(
            user: $this->adminA,
            title: 'Notifikasi Tetap Tersimpan',
            message: 'Walaupun email gagal terkirim.',
            type: 'overdue',
            contentId: $this->content->id,
        );

        $this->assertInstanceOf(Notification::class, $notification);
        $this->assertDatabaseHas('notifications', [
            'id' => $notification->id,
            'user_id' => $this->adminA->id,
            'title' => 'Notifikasi Tetap Tersimpan',
        ]);
    }

    public function test_both_web_push_and_email_are_triggered_together(): void
    {
        Mail::fake();

        PushSubscription::create([
            'user_id' => $this->adminA->id,
            'endpoint' => 'https://push.example.test/fcm/admin-a',
            'endpoint_hash' => hash('sha256', 'https://push.example.test/fcm/admin-a'),
            'public_key' => 'B'.str_repeat('a', 64),
            'auth_token' => 'auth_token_a',
            'content_encoding' => 'aes128gcm',
        ]);

        $pushTransport = new class implements PushTransport
        {
            public int $calls = 0;

            public function send(PushSubscription $subscription, string $payload): PushTransportResult
            {
                $this->calls++;

                return new PushTransportResult(true, 201);
            }
        };
        $this->app->instance(PushTransport::class, $pushTransport);

        $service = app(NotificationService::class);
        $service->send(
            user: $this->adminA,
            title: 'Notifikasi Multi-Channel',
            message: 'Terkirim ke in-app, Web Push, dan Email.',
            type: 'publication_success',
            contentId: $this->content->id,
        );

        $this->assertSame(1, $pushTransport->calls);
        Mail::assertSent(ContentNotificationMail::class, 1);
        Mail::assertSent(ContentNotificationMail::class, fn ($mail) => $mail->hasTo('admin.a@example.test'));
    }

    public function test_scheduler_automation_sends_email_and_remains_idempotent(): void
    {
        Mail::fake();

        $scheduler = app(ScheduleAutomationService::class);

        // First run: should send to both active admins
        $firstReport = $scheduler->process();
        $this->assertSame(2, $firstReport['notifications']);
        Mail::assertSent(ContentNotificationMail::class, 2);
        Mail::assertSent(ContentNotificationMail::class, fn ($mail) => $mail->hasTo('admin.a@example.test'));
        Mail::assertSent(ContentNotificationMail::class, fn ($mail) => $mail->hasTo('admin.b@example.test'));

        // Second run on same day: idempotent, no duplicate emails or notifications
        $secondReport = $scheduler->process();
        $this->assertSame(0, $secondReport['notifications']);
        Mail::assertSent(ContentNotificationMail::class, 2); // Count remains 2, no new emails sent
    }
}
