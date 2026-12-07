<?php

namespace Tests\Unit;

use App\Models\Content;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Ref01ModelSimplificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_factory_creates_admin_without_unit(): void
    {
        $user = User::factory()->create();

        $this->assertEquals(User::ROLE_ADMIN, $user->role);
        $this->assertTrue($user->isAdmin());
        $this->assertArrayNotHasKey('unit_id', $user->getAttributes());
    }

    public function test_user_has_created_contents_relationship(): void
    {
        $user = User::factory()->create();
        $content = Content::factory()->create(['created_by' => $user->id]);

        $this->assertCount(1, $user->createdContents);
        $this->assertTrue($user->createdContents->first()->is($content));
    }

    public function test_content_factory_creates_valid_v2_content(): void
    {
        $content = Content::factory()->create();

        $this->assertNotNull($content->created_by);
        $this->assertInstanceOf(User::class, $content->creator);
        $this->assertContains($content->status, [
            Content::STATUS_DRAFT,
            Content::STATUS_APPROVED,
            Content::STATUS_PUBLISHED,
        ]);
        $this->assertArrayNotHasKey('cancel_deadline', $content->getAttributes());
    }

    public function test_is_overdue_runtime_logic(): void
    {
        $user = User::factory()->create();

        // 1. IN_PROGRESS with past scheduled_at -> OVERDUE
        $overdueContent = Content::factory()->inProgress()->create([
            'created_by' => $user->id,
            'scheduled_at' => now()->subDay(),
        ]);
        $this->assertTrue($overdueContent->isOverdue());

        // 2. IN_PROGRESS with future scheduled_at -> NOT OVERDUE
        $futureContent = Content::factory()->inProgress()->create([
            'created_by' => $user->id,
            'scheduled_at' => now()->addDay(),
        ]);
        $this->assertFalse($futureContent->isOverdue());

        // 3. PUBLISHED with past scheduled_at -> NOT OVERDUE
        $publishedContent = Content::factory()->published()->create([
            'created_by' => $user->id,
            'scheduled_at' => now()->subDay(),
        ]);
        $this->assertFalse($publishedContent->isOverdue());

        // 4. DRAFT with past scheduled_at -> NOT OVERDUE
        $draftContent = Content::factory()->draft()->create([
            'created_by' => $user->id,
            'scheduled_at' => now()->subDay(),
        ]);
        $this->assertFalse($draftContent->isOverdue());

        // 5. IN_PROGRESS with null scheduled_at -> NOT OVERDUE
        $unscheduledContent = Content::factory()->inProgress()->create([
            'created_by' => $user->id,
            'scheduled_at' => null,
        ]);
        $this->assertFalse($unscheduledContent->isOverdue());
    }

    public function test_scope_overdue_queries_only_in_progress_with_past_schedule(): void
    {
        $user = User::factory()->create();

        // Overdue
        Content::factory()->inProgress()->create([
            'created_by' => $user->id,
            'scheduled_at' => now()->subDays(2),
        ]);

        // Not overdue: future
        Content::factory()->inProgress()->create([
            'created_by' => $user->id,
            'scheduled_at' => now()->addDays(2),
        ]);

        // Not overdue: published
        Content::factory()->published()->create([
            'created_by' => $user->id,
            'scheduled_at' => now()->subDays(2),
        ]);

        // Not overdue: draft
        Content::factory()->draft()->create([
            'created_by' => $user->id,
            'scheduled_at' => now()->subDays(2),
        ]);

        $overdueContents = Content::overdue()->get();
        $this->assertCount(1, $overdueContents);
    }

    public function test_database_seeder_runs_successfully(): void
    {
        $this->seed();

        $this->assertDatabaseCount('users', 6);
        $this->assertDatabaseCount('contents', 5);
        $this->assertDatabaseHas('users', ['role' => 'user']);
        $this->assertDatabaseMissing('contents', ['status' => 'OVERDUE']);
        $this->assertDatabaseMissing('contents', ['status' => 'UNDER_REVIEW']);
        $this->assertDatabaseHas('contents', ['status' => 'APPROVED']);
    }
}
