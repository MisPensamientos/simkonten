<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ActivityLogTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $user;

    private User $secondAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $this->admin = $this->createUser('Admin Auditor', 'admin-auditor@example.com', User::ROLE_ADMIN);
        $this->secondAdmin = $this->createUser('Admin Kedua', 'admin-kedua@example.com', User::ROLE_ADMIN);
        $this->user = $this->createUser('User Biasa', 'user-biasa@example.com', User::ROLE_ADMIN);
    }

    public function test_guest_cannot_access_activity_logs(): void
    {
        $this->get(route('admin.activity-logs.index'))
            ->assertRedirect(route('login'));
    }

    public function test_admin_can_view_global_activity_logs_with_actor_action_and_description(): void
    {
        ActivityLog::create([
            'user_id' => $this->user->id,
            'activity' => 'PUBLISH_CONTENT',
            'description' => 'Mempublikasikan konten Audit Trail ke platform Website.',
            'created_at' => now(),
        ]);

        $this->actingAs($this->admin)
            ->get(route('admin.activity-logs.index'))
            ->assertOk()
            ->assertSee('User Biasa')
            ->assertSee('PUBLISH_CONTENT')
            ->assertSee('Mempublikasikan konten Audit Trail ke platform Website.');
    }

    public function test_inactive_user_cannot_access_global_activity_logs(): void
    {
        $inactive = User::factory()->create(['is_active' => false]);

        $this->actingAs($inactive)
            ->get(route('admin.activity-logs.index'))
            ->assertForbidden();
    }

    public function test_logs_are_listed_newest_first(): void
    {
        ActivityLog::create([
            'user_id' => $this->admin->id,
            'activity' => 'CREATE_CONTENT',
            'description' => 'Aktivitas lama unik.',
            'created_at' => now()->subDay(),
        ]);
        ActivityLog::create([
            'user_id' => $this->admin->id,
            'activity' => 'APPROVE_CONTENT',
            'description' => 'Aktivitas terbaru unik.',
            'created_at' => now(),
        ]);

        $this->actingAs($this->admin)
            ->get(route('admin.activity-logs.index'))
            ->assertOk()
            ->assertSeeInOrder(['Aktivitas terbaru unik.', 'Aktivitas lama unik.']);
    }

    public function test_admin_can_filter_logs_by_activity_actor_and_date_range(): void
    {
        ActivityLog::create([
            'user_id' => $this->user->id,
            'activity' => 'SUBMIT_CONTENT',
            'description' => 'Log target filter.',
            'created_at' => now()->subDay(),
        ]);
        ActivityLog::create([
            'user_id' => $this->secondAdmin->id,
            'activity' => 'APPROVE_CONTENT',
            'description' => 'Log bukan target filter.',
            'created_at' => now()->subDays(3),
        ]);

        $this->actingAs($this->admin)
            ->get(route('admin.activity-logs.index', [
                'activity' => 'SUBMIT_CONTENT',
                'user_id' => $this->user->id,
                'date_from' => now()->subDays(2)->toDateString(),
                'date_to' => now()->toDateString(),
            ]))
            ->assertOk()
            ->assertSee('Log target filter.')
            ->assertDontSee('Log bukan target filter.');
    }

    public function test_invalid_activity_log_filter_is_rejected(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.activity-logs.index', [
                'date_from' => now()->toDateString(),
                'date_to' => now()->subDay()->toDateString(),
            ]))
            ->assertSessionHasErrors('date_to');
    }

    public function test_activity_logs_are_paginated(): void
    {
        ActivityLog::factory()->count(16)->create([
            'user_id' => $this->admin->id,
        ]);

        $response = $this->actingAs($this->admin)->get(route('admin.activity-logs.index'));

        $response->assertOk();
        $this->assertSame(15, $response->viewData('activityLogs')->count());
        $this->assertSame(16, $response->viewData('activityLogs')->total());
    }

    public function test_existing_task_activity_actions_remain_queryable(): void
    {
        $activities = [
            'SUBMIT_CONTENT',
            'START_REVIEW',
            'APPROVE_CONTENT',
            'REJECT_CONTENT',
            'RESCHEDULE_CONTENT',
            'PUBLISH_CONTENT',
            'RECORD_PUBLICATION_METRICS',
        ];

        foreach ($activities as $activity) {
            ActivityLog::create([
                'user_id' => $this->admin->id,
                'activity' => $activity,
                'description' => "Riwayat {$activity}.",
                'created_at' => now(),
            ]);
        }

        $response = $this->actingAs($this->admin)->get(route('admin.activity-logs.index'));

        $response->assertOk();
        foreach ($activities as $activity) {
            $response->assertSee($activity);
        }
    }

    public function test_activity_log_has_no_mutating_ui_routes(): void
    {
        $log = ActivityLog::factory()->create(['user_id' => $this->admin->id]);

        $createResponse = $this->actingAs($this->admin)
            ->post('/admin/activity-logs', ['activity' => 'FORGED_ACTIVITY']);
        $updateResponse = $this->actingAs($this->admin)
            ->put("/admin/activity-logs/{$log->id}", ['activity' => 'FORGED_ACTIVITY']);
        $deleteResponse = $this->actingAs($this->admin)
            ->delete("/admin/activity-logs/{$log->id}");

        foreach ([$createResponse, $updateResponse, $deleteResponse] as $response) {
            $this->assertContains($response->getStatusCode(), [404, 405]);
        }

        $this->assertDatabaseHas('activity_logs', ['id' => $log->id, 'activity' => $log->activity]);
    }

    private function createUser(string $name, string $email, string $role): User
    {
        return User::create([
            'name' => $name,
            'email' => $email,
            'password' => bcrypt('password'),
            'role' => $role,
            'is_active' => true,
        ]);
    }
}
