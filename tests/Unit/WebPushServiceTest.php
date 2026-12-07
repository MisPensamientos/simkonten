<?php

namespace Tests\Unit;

use App\Contracts\PushTransport;
use App\Models\Notification;
use App\Models\PushSubscription;
use App\Models\User;
use App\Services\NotificationService;
use App\Services\WebPushService;
use App\ValueObjects\PushTransportResult;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WebPushServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('services.web_push.vapid_subject', 'mailto:push@example.test');
        config()->set('services.web_push.vapid_public_key', 'public');
        config()->set('services.web_push.vapid_private_key', 'private');
    }

    public function test_success_and_transient_failure_keep_subscriptions(): void
    {
        [$notification, $subscription] = $this->notificationWithSubscription();
        $this->app->instance(PushTransport::class, new class implements PushTransport
        {
            public function send(PushSubscription $subscription, string $payload): PushTransportResult
            {
                return new PushTransportResult(false, 503);
            }
        });

        app(WebPushService::class)->deliver($notification);

        $this->assertDatabaseHas('push_subscriptions', ['id' => $subscription->id]);
    }

    public function test_successful_delivery_keeps_subscription(): void
    {
        [$notification, $subscription] = $this->notificationWithSubscription();
        $transport = new class implements PushTransport
        {
            public int $calls = 0;

            public function send(PushSubscription $subscription, string $payload): PushTransportResult
            {
                $this->calls++;

                return new PushTransportResult(true, 201);
            }
        };
        $this->app->instance(PushTransport::class, $transport);

        app(WebPushService::class)->deliver($notification);

        $this->assertSame(1, $transport->calls);
        $this->assertDatabaseHas('push_subscriptions', ['id' => $subscription->id]);
    }

    public function test_permanent_failure_removes_invalid_subscription(): void
    {
        [$notification, $subscription] = $this->notificationWithSubscription();
        $this->app->instance(PushTransport::class, new class implements PushTransport
        {
            public function send(PushSubscription $subscription, string $payload): PushTransportResult
            {
                return new PushTransportResult(false, 410);
            }
        });

        app(WebPushService::class)->deliver($notification);

        $this->assertDatabaseMissing('push_subscriptions', ['id' => $subscription->id]);
    }

    public function test_notification_persists_when_push_transport_throws(): void
    {
        $user = User::factory()->create();
        $this->subscriptionFor($user);
        $this->app->instance(PushTransport::class, new class implements PushTransport
        {
            public function send(PushSubscription $subscription, string $payload): PushTransportResult
            {
                throw new \RuntimeException('Push provider unavailable.');
            }
        });

        $notification = app(NotificationService::class)->send(
            user: $user,
            title: 'Tetap tersimpan',
            message: 'Push boleh gagal.',
            type: 'test',
        );

        $this->assertDatabaseHas('notifications', ['id' => $notification->id, 'user_id' => $user->id]);
    }

    public function test_notification_service_resolved_from_container_delivers_web_push(): void
    {
        $user = User::factory()->create();
        $subscription = $this->subscriptionFor($user);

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

        $service = app(NotificationService::class);
        $notification = $service->send(
            user: $user,
            title: 'Notifikasi Baru',
            message: 'Pesan push berhasil terkirim.',
            type: 'publication_success',
        );

        $this->assertDatabaseHas('notifications', ['id' => $notification->id, 'user_id' => $user->id]);
        $this->assertSame(1, $transport->calls);
        $this->assertNotNull($transport->lastPayload);
        $this->assertStringContainsString('Notifikasi Baru', $transport->lastPayload);
    }

    private function notificationWithSubscription(): array
    {
        $user = User::factory()->create();
        $subscription = $this->subscriptionFor($user);
        $notification = Notification::factory()->create(['user_id' => $user->id]);

        return [$notification, $subscription];
    }

    private function subscriptionFor(User $user): PushSubscription
    {
        return PushSubscription::create([
            'user_id' => $user->id,
            'endpoint' => 'https://push.example.test/unit-'.fake()->uuid(),
            'endpoint_hash' => hash('sha256', fake()->uuid()),
            'public_key' => 'B'.str_repeat('a', 64),
            'auth_token' => 'test_auth_token',
            'content_encoding' => 'aes128gcm',
        ]);
    }
}
