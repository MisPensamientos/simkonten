<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Content;
use App\Models\ContentType;
use App\Models\Notification;
use App\Models\Platform;
use App\Models\Publication;
use App\Models\PublicationMetric;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminDashboardTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $secondAdmin;

    private ContentType $contentType;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $this->admin = $this->createUser('Admin Analytics', 'admin-analytics@example.com', User::ROLE_ADMIN);
        $this->secondAdmin = $this->createUser('Admin Kedua', 'admin-kedua@example.com', User::ROLE_ADMIN);
        $this->contentType = ContentType::create(['name' => 'Artikel Analytics', 'is_active' => true]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_guest_cannot_access_admin_dashboard(): void
    {
        $this->get(route('admin.dashboard'))->assertRedirect(route('login'));
    }

    public function test_inactive_user_cannot_access_admin_dashboard(): void
    {
        $inactive = User::factory()->create(['is_active' => false]);
        $this->actingAs($inactive)->get(route('admin.dashboard'))->assertForbidden();
    }

    public function test_admin_sees_global_content_kpis_and_aggregations(): void
    {
        $draft = $this->content('Content Draft Global', Content::STATUS_DRAFT, now()->addDay());
        $published = $this->content('Content Published Global', Content::STATUS_PUBLISHED, now()->addDays(2));
        $overdue = $this->content('Content Overdue Global', Content::STATUS_APPROVED, now()->subDay());

        $response = $this->actingAs($this->admin)->get(route('admin.dashboard'));

        $response->assertOk()
            ->assertDontSee('Selamat datang,')
            ->assertSee('Halo, '.$this->admin->name)
            ->assertSee('sm:grid-cols-4', false)
            ->assertSee('data-dashboard-area-chart', false)
            ->assertSee('simkontenAreaFill', false)
            ->assertSee('data-area-chart-wrap', false)
            ->assertSee('data-area-tooltip', false)
            ->assertSee('data-dashboard-donut-chart', false)
            ->assertSee('data-donut-segment', false)
            ->assertSee('data-donut-legend', false)
            ->assertSee('data-donut-center-value', false)
            ->assertSee('Content Draft Global')
            ->assertSee('Content Published Global');
        $this->assertSame(3, $response->viewData('kpis')['total_content']);
        $this->assertSame(1, $response->viewData('kpis')['published']);
        $this->assertSame(1, $response->viewData('kpis')['overdue']);
        $this->assertSame(3, $response->viewData('statusCounts')->sum());
        $this->assertSame(1, $response->viewData('statusCounts')->get(Content::STATUS_APPROVED));
        $this->assertSame(3, $response->viewData('contentByType')->first()->total);
    }

    public function test_publication_and_latest_snapshot_metrics_are_aggregated_correctly(): void
    {
        $content = $this->content('Content Dengan Metrics', Content::STATUS_PUBLISHED, now());
        $platform = Platform::create(['name' => 'Platform Analytics', 'is_active' => true]);
        $publication = Publication::create([
            'content_id' => $content->id,
            'platform_id' => $platform->id,
            'publication_url' => 'https://example.test/analytics',
            'published_at' => now(),
        ]);
        PublicationMetric::create(['publication_id' => $publication->id, 'views' => 10, 'likes' => 2, 'comments' => 1, 'shares' => 1, 'recorded_at' => now()->subDay()]);
        PublicationMetric::create(['publication_id' => $publication->id, 'views' => 80, 'likes' => 8, 'comments' => 4, 'shares' => 2, 'recorded_at' => now()]);

        $response = $this->actingAs($this->admin)->get(route('admin.dashboard'));

        $response->assertOk()->assertSee('Content Dengan Metrics')->assertSee('Platform Analytics');
        $this->assertSame(80, (int) $response->viewData('metricSummary')->views);
        $this->assertSame(8, (int) $response->viewData('metricSummary')->likes);
        $this->assertSame(1, $response->viewData('publicationByPlatform')->first()->total);
    }

    public function test_activity_summary_is_global_but_notification_summary_is_private_to_admin(): void
    {
        ActivityLog::create(['user_id' => $this->admin->id, 'activity' => 'CREATE_CONTENT', 'description' => 'Aktivitas admin.', 'created_at' => now()]);
        ActivityLog::create(['user_id' => $this->secondAdmin->id, 'activity' => 'CREATE_CONTENT', 'description' => 'Aktivitas admin kedua.', 'created_at' => now()]);
        Notification::factory()->create(['user_id' => $this->admin->id, 'title' => 'Notifikasi Admin', 'read_at' => null]);
        $otherNotification = Notification::factory()->create(['user_id' => $this->secondAdmin->id, 'title' => 'Notifikasi Admin Lain', 'read_at' => null]);

        $response = $this->actingAs($this->admin)->get(route('admin.dashboard'));

        $response->assertOk()->assertDontSee('Notifikasi Admin Lain');
        $this->assertSame(2, $response->viewData('activityByAction')->first()->total);
        $this->assertNull($otherNotification->fresh()->read_at);
    }

    public function test_dashboard_displays_overdue_and_top_content(): void
    {
        $overdue = $this->content('Konten Terlambat', Content::STATUS_APPROVED, now()->subDay());
        $published = $this->content('Konten Publikasi', Content::STATUS_PUBLISHED, now());

        $platform = Platform::create(['name' => 'Platform Top Content', 'is_active' => true]);
        $publication = Publication::create(['content_id' => $published->id, 'platform_id' => $platform->id, 'published_at' => now()]);
        PublicationMetric::create(['publication_id' => $publication->id, 'views' => 20, 'likes' => 2, 'comments' => 1, 'shares' => 0, 'recorded_at' => now()->subDay()]);
        PublicationMetric::create(['publication_id' => $publication->id, 'views' => 200, 'likes' => 20, 'comments' => 5, 'shares' => 3, 'recorded_at' => now()]);
        Notification::factory()->create(['user_id' => $this->admin->id, 'title' => 'Notifikasi dashboard']);

        $response = $this->actingAs($this->admin)->get(route('admin.dashboard'));

        $response->assertOk()
            ->assertSee('Konten Terlambat')
            ->assertSee('Notifikasi dashboard');
        $this->assertCount(1, $response->viewData('overdueContents'));
        $this->assertSame($publication->id, $response->viewData('topPerformingPublications')->first()->id);
        $this->assertSame(200, $response->viewData('topPerformingPublications')->first()->latestMetric->views);
    }

    public function test_publication_activity_uses_wita_day_boundaries(): void
    {
        // 12:00 WITA = 04:00 UTC.
        Carbon::setTestNow(Carbon::parse('2027-01-10 12:00:00', 'Asia/Makassar'));

        $content = $this->content('Konten Aktivitas WITA', Content::STATUS_PUBLISHED, null);
        $platform = Platform::create(['name' => 'Platform WITA', 'is_active' => true]);

        Publication::create([
            'content_id' => $content->id,
            'platform_id' => $platform->id,
            'publication_url' => 'https://example.test/wita',
            // 01:00 WITA = 17:00 UTC hari sebelumnya.
            'published_at' => Carbon::parse('2027-01-10 01:00:00', 'Asia/Makassar')->utc(),
        ]);

        $response = $this->actingAs($this->admin)->get(route('admin.dashboard'));
        $response->assertOk();

        $trend = $response->viewData('publicationTrend');
        $latest = $trend[array_key_last($trend)];

        self::assertSame('2027-01-10', $latest['date']);
        self::assertSame(1, $latest['count']);
    }

    private function content(string $title, string $status, $scheduledAt): Content
    {
        return Content::create([
            'created_by' => $this->admin->id,
            'content_type_id' => $this->contentType->id,
            'title' => $title,
            'description' => 'Content analytics.',
            'status' => $status,
            'scheduled_at' => $scheduledAt,
        ]);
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
