<?php

namespace Tests\Feature;

use App\Models\PushSubscription;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PushSubscriptionTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $otherAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['is_active' => true]);
        $this->otherAdmin = User::factory()->create(['is_active' => true]);
    }

    public function test_guest_and_inactive_admin_cannot_register_subscription(): void
    {
        $payload = $this->payload();

        $this->postJson(route('admin.push-subscriptions.store'), $payload)->assertUnauthorized();

        $inactive = User::factory()->create(['is_active' => false]);
        $this->actingAs($inactive)->postJson(route('admin.push-subscriptions.store'), $payload)->assertForbidden();
    }

    public function test_active_admin_can_register_and_update_same_endpoint(): void
    {
        $payload = $this->payload();

        $this->actingAs($this->admin)->postJson(route('admin.push-subscriptions.store'), $payload)
            ->assertCreated()
            ->assertJsonPath('message', 'Subscription browser berhasil disimpan.');

        $this->actingAs($this->admin)->postJson(route('admin.push-subscriptions.store'), array_replace_recursive($payload, ['keys' => ['auth' => 'changed-auth-token']]))
            ->assertOk();

        $this->assertDatabaseCount('push_subscriptions', 1);
        $this->assertDatabaseHas('push_subscriptions', [
            'user_id' => $this->admin->id,
            'endpoint_hash' => hash('sha256', $payload['endpoint']),
            'auth_token' => 'changed-auth-token',
        ]);
    }

    public function test_invalid_subscription_request_is_rejected(): void
    {
        $this->actingAs($this->admin)->postJson(route('admin.push-subscriptions.store'), [
            'endpoint' => 'http://insecure.example.test/subscription',
            'keys' => ['p256dh' => 'invalid key', 'auth' => 'invalid key'],
            'content_encoding' => 'unsupported',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['endpoint', 'keys.p256dh', 'keys.auth', 'content_encoding']);
    }

    public function test_endpoint_cannot_be_transferred_between_admins(): void
    {
        $payload = $this->payload();
        $this->actingAs($this->admin)->postJson(route('admin.push-subscriptions.store'), $payload)->assertCreated();

        $this->actingAs($this->otherAdmin)->postJson(route('admin.push-subscriptions.store'), $payload)->assertConflict();

        $this->assertDatabaseHas('push_subscriptions', ['user_id' => $this->admin->id]);
    }

    public function test_unique_constraint_race_reuses_the_same_admin_subscription_safely(): void
    {
        $payload = $this->payload();
        $endpointHash = hash('sha256', $payload['endpoint']);

        PushSubscription::creating(function () use ($payload, $endpointHash) {
            DB::table('push_subscriptions')->insert([
                'user_id' => $this->admin->id,
                'endpoint' => $payload['endpoint'],
                'endpoint_hash' => $endpointHash,
                'public_key' => $payload['keys']['p256dh'],
                'auth_token' => 'race-auth-token',
                'content_encoding' => 'aes128gcm',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            throw new QueryException(
                'sqlite',
                'insert into push_subscriptions',
                [],
                new \PDOException('UNIQUE constraint failed: push_subscriptions.endpoint_hash'),
            );
        });

        $this->actingAs($this->admin)->postJson(route('admin.push-subscriptions.store'), $payload)
            ->assertOk();

        $this->assertDatabaseCount('push_subscriptions', 1);
        $this->assertDatabaseHas('push_subscriptions', [
            'user_id' => $this->admin->id,
            'endpoint_hash' => $endpointHash,
            'auth_token' => $payload['keys']['auth'],
        ]);
    }

    public function test_only_owner_can_delete_subscription(): void
    {
        $subscription = $this->subscription($this->admin);

        $this->actingAs($this->otherAdmin)
            ->deleteJson(route('admin.push-subscriptions.destroy', $subscription))
            ->assertForbidden();

        $this->actingAs($this->admin)
            ->deleteJson(route('admin.push-subscriptions.destroy', $subscription))
            ->assertNoContent();

        $this->assertDatabaseMissing('push_subscriptions', ['id' => $subscription->id]);
    }

    private function subscription(User $user): PushSubscription
    {
        $payload = $this->payload();

        return PushSubscription::create([
            'user_id' => $user->id,
            'endpoint' => $payload['endpoint'],
            'endpoint_hash' => hash('sha256', $payload['endpoint']),
            'public_key' => $payload['keys']['p256dh'],
            'auth_token' => $payload['keys']['auth'],
            'content_encoding' => 'aes128gcm',
        ]);
    }

    private function payload(): array
    {
        return [
            'endpoint' => 'https://push.example.test/subscription-'.fake()->uuid(),
            'keys' => [
                'p256dh' => 'B'.str_repeat('a', 64),
                'auth' => 'test_auth_token',
            ],
            'content_encoding' => 'aes128gcm',
        ];
    }
}
