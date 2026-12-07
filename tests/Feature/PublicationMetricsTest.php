<?php

namespace Tests\Feature;

use App\Models\Content;
use App\Models\ContentType;
use App\Models\Platform;
use App\Models\Publication;
use App\Models\PublicationMetric;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicationMetricsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Platform $platform;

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

        $this->platform = Platform::create(['name' => 'Instagram', 'is_active' => true]);
        $this->contentType = ContentType::create(['name' => 'Sosial Media', 'is_active' => true]);
    }

    private function createPublishedContentWithPublication(): array
    {
        $content = Content::create([
            'created_by' => $this->admin->id,
            'content_type_id' => $this->contentType->id,
            'title' => 'Sample Published Content',
            'description' => 'Test publication metrics',
            'status' => Content::STATUS_PUBLISHED,
            'scheduled_at' => now()->subDay(),
        ]);

        $publication = Publication::create([
            'content_id' => $content->id,
            'platform_id' => $this->platform->id,
            'publication_url' => 'https://instagram.com/p/test-metrics-post',
            'published_at' => now()->subDay(),
        ]);

        return [$content, $publication];
    }

    public function test_guest_is_redirected_to_login(): void
    {
        [$content, $publication] = $this->createPublishedContentWithPublication();

        $this->get(route('admin.contents.publications.metrics.index', [$content, $publication]))
            ->assertRedirect(route('login'));

        $this->post(route('admin.contents.publications.metrics.store', [$content, $publication]), [
            'views' => 100,
        ])->assertRedirect(route('login'));
    }

    public function test_inactive_user_cannot_view_or_store_metrics(): void
    {
        $inactive = User::factory()->create(['is_active' => false]);
        [$content, $publication] = $this->createPublishedContentWithPublication();

        $this->actingAs($inactive)
            ->get(route('admin.contents.publications.metrics.index', [$content, $publication]))
            ->assertForbidden();

        $this->actingAs($inactive)
            ->post(route('admin.contents.publications.metrics.store', [$content, $publication]), [
                'views' => 500,
            ])->assertForbidden();
    }

    public function test_admin_can_view_metrics_list(): void
    {
        [$content, $publication] = $this->createPublishedContentWithPublication();

        PublicationMetric::create([
            'publication_id' => $publication->id,
            'views' => 1500,
            'likes' => 120,
            'recorded_at' => now()->subHours(2),
        ]);

        $this->actingAs($this->admin)
            ->get(route('admin.contents.publications.metrics.index', [$content, $publication]))
            ->assertOk()
            ->assertSee('Sample Published Content')
            ->assertSee('1,500');
    }

    public function test_admin_can_store_publication_metrics_snapshot_and_logs_activity(): void
    {
        [$content, $publication] = $this->createPublishedContentWithPublication();

        $response = $this->actingAs($this->admin)
            ->post(route('admin.contents.publications.metrics.store', [$content, $publication]), [
                'views' => 2500,
                'likes' => 350,
                'comments' => 45,
                'shares' => 12,
                'recorded_at' => now()->format('Y-m-d H:i:s'),
            ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('publication_metrics', [
            'publication_id' => $publication->id,
            'views' => 2500,
            'likes' => 350,
            'comments' => 45,
            'shares' => 12,
        ]);

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $this->admin->id,
            'activity' => 'RECORD_PUBLICATION_METRICS',
        ]);
    }

    public function test_multiple_historical_snapshots_are_stored_without_overwriting(): void
    {
        [$content, $publication] = $this->createPublishedContentWithPublication();

        // Snapshot 1 (H+1)
        $this->actingAs($this->admin)
            ->post(route('admin.contents.publications.metrics.store', [$content, $publication]), [
                'views' => 500,
                'likes' => 50,
                'recorded_at' => now()->subDays(2)->format('Y-m-d H:i:s'),
            ]);

        // Snapshot 2 (H+2)
        $this->actingAs($this->admin)
            ->post(route('admin.contents.publications.metrics.store', [$content, $publication]), [
                'views' => 1200,
                'likes' => 140,
                'recorded_at' => now()->subDay()->format('Y-m-d H:i:s'),
            ]);

        // Snapshot 3 (H+3)
        $this->actingAs($this->admin)
            ->post(route('admin.contents.publications.metrics.store', [$content, $publication]), [
                'views' => 3400,
                'likes' => 380,
                'recorded_at' => now()->format('Y-m-d H:i:s'),
            ]);

        $this->assertCount(3, $publication->fresh()->metrics);

        $this->assertDatabaseHas('publication_metrics', [
            'publication_id' => $publication->id,
            'views' => 500,
            'likes' => 50,
        ]);

        $this->assertDatabaseHas('publication_metrics', [
            'publication_id' => $publication->id,
            'views' => 1200,
            'likes' => 140,
        ]);

        $this->assertDatabaseHas('publication_metrics', [
            'publication_id' => $publication->id,
            'views' => 3400,
            'likes' => 380,
        ]);
    }

    public function test_validation_rejects_negative_or_non_integer_metric_values(): void
    {
        [$content, $publication] = $this->createPublishedContentWithPublication();

        $response = $this->actingAs($this->admin)
            ->post(route('admin.contents.publications.metrics.store', [$content, $publication]), [
                'views' => -10,
                'likes' => 'seratus',
                'recorded_at' => 'not-a-date',
            ]);

        $response->assertSessionHasErrors(['views', 'likes', 'recorded_at']);
        $this->assertCount(0, $publication->fresh()->metrics);
    }

    public function test_all_metric_fields_are_nullable(): void
    {
        [$content, $publication] = $this->createPublishedContentWithPublication();

        $response = $this->actingAs($this->admin)
            ->post(route('admin.contents.publications.metrics.store', [$content, $publication]), [
                'views' => null,
                'likes' => 10,
            ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('publication_metrics', [
            'publication_id' => $publication->id,
            'views' => null,
            'likes' => 10,
        ]);
    }

    public function test_idor_protection_rejects_mismatched_content_and_publication(): void
    {
        [$content1, $publication1] = $this->createPublishedContentWithPublication();
        [$content2, $publication2] = $this->createPublishedContentWithPublication();

        $this->actingAs($this->admin)
            ->get(route('admin.contents.publications.metrics.index', [$content1, $publication2]))
            ->assertNotFound();

        $this->actingAs($this->admin)
            ->post(route('admin.contents.publications.metrics.store', [$content1, $publication2]), [
                'views' => 100,
            ])->assertNotFound();
    }
}
