<?php

namespace Tests\Feature;

use App\Models\Content;
use App\Models\ContentType;
use App\Models\Notification;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SchedulerAutomationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin1;

    private User $admin2;

    private User $inactiveAdmin;

    private ContentType $contentType;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::create(2027, 1, 10, 9, 0, 0, config('app.timezone')));
        config()->set('services.web_push.vapid_subject', null);
        config()->set('services.web_push.vapid_public_key', null);
        config()->set('services.web_push.vapid_private_key', null);

        $this->admin1 = User::factory()->create([
            'name' => 'Admin 1',
            'email' => 'admin1@example.com',
            'is_active' => true,
        ]);
        $this->admin2 = User::factory()->create([
            'name' => 'Admin 2',
            'email' => 'admin2@example.com',
            'is_active' => true,
        ]);
        $this->inactiveAdmin = User::factory()->create([
            'name' => 'Inactive Admin',
            'email' => 'inactive@example.com',
            'is_active' => false,
        ]);

        $this->contentType = ContentType::create(['name' => 'Artikel Scheduler', 'is_active' => true]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_command_processes_overdue_content_and_notifies_all_active_admins_once(): void
    {
        $content = $this->content('Konten Lewat Jadwal', now()->subHour(), Content::STATUS_APPROVED);

        $this->artisan('simkonten:process-schedules')->assertSuccessful();

        // Runtime overdue: status in database remains IN_PROGRESS (NOT OVERDUE)
        $this->assertDatabaseHas('contents', ['id' => $content->id, 'status' => Content::STATUS_APPROVED]);
        // Notifications sent to active admins (2 active admins)
        $this->assertSame(2, Notification::query()->where('content_id', $content->id)->where('type', 'overdue')->count());

        // Idempotent: running again does not duplicate notifications
        $this->artisan('simkonten:process-schedules')->assertSuccessful();
        $this->assertSame(2, Notification::query()->where('content_id', $content->id)->where('type', 'overdue')->count());
    }

    public function test_draft_content_with_a_past_schedule_never_receives_an_overdue_notification(): void
    {
        $content = $this->content('Draft Lewat Jadwal', now()->subHour(), Content::STATUS_DRAFT);

        $this->artisan('simkonten:process-schedules')->assertSuccessful();

        $this->assertDatabaseHas('contents', ['id' => $content->id, 'status' => Content::STATUS_DRAFT]);
        $this->assertSame(0, Notification::query()->where('content_id', $content->id)->where('type', 'overdue')->count());
    }

    public function test_published_status_or_content_without_schedule_are_not_processed(): void
    {
        $published = $this->content('Konten Published', now()->subHour(), Content::STATUS_PUBLISHED);
        $withoutSchedule = Content::create([
            'created_by' => $this->admin1->id,
            'content_type_id' => $this->contentType->id,
            'title' => 'Konten Tanpa Jadwal',
            'description' => 'Tidak boleh diproses.',
            'status' => Content::STATUS_DRAFT,
            'scheduled_at' => null,
        ]);

        $this->artisan('simkonten:process-schedules')->assertSuccessful();

        $this->assertDatabaseHas('contents', ['id' => $published->id, 'status' => Content::STATUS_PUBLISHED]);
        $this->assertDatabaseHas('contents', ['id' => $withoutSchedule->id, 'status' => Content::STATUS_DRAFT]);
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_deadline_day_notification_is_created_once_per_active_admin_and_is_idempotent(): void
    {
        $content = $this->content(
            'Konten Hari Ini',
            now()->setTimezone('Asia/Makassar')->setTime(16, 0)->utc(),
            Content::STATUS_APPROVED,
        );

        // NotificationService persists the in-app event first; Web Push remains
        // safely skipped in this test because no VAPID credentials are configured.
        $this->artisan('simkonten:process-schedules')->assertSuccessful();

        $this->assertSame(1, Notification::query()
            ->where('content_id', $content->id)
            ->where('user_id', $this->admin1->id)
            ->where('type', 'deadline_day')
            ->count());
        $this->assertSame(1, Notification::query()
            ->where('content_id', $content->id)
            ->where('user_id', $this->admin2->id)
            ->where('type', 'deadline_day')
            ->count());
        $this->assertSame(0, Notification::query()
            ->where('content_id', $content->id)
            ->where('user_id', $this->inactiveAdmin->id)
            ->where('type', 'deadline_day')
            ->count());

        $this->artisan('simkonten:process-schedules')->assertSuccessful();
        $this->assertSame(2, Notification::query()->where('content_id', $content->id)->where('type', 'deadline_day')->count());
    }

    public function test_h7_h3_and_h1_reminders_are_created_once_per_day_for_active_admins(): void
    {
        foreach ([7, 3, 1] as $days) {
            $this->content(
                "Pengingat H-{$days}",
                now()->setTimezone('Asia/Makassar')->addDays($days)->setTime(16, 0)->utc(),
                Content::STATUS_DRAFT,
            );
        }

        // 3 contents * 2 active admins = 6 notifications
        $this->artisan('simkonten:process-schedules')->assertSuccessful();
        $this->assertSame(6, Notification::query()->where('type', 'deadline_reminder')->count());

        // Idempotent on second run
        $this->artisan('simkonten:process-schedules')->assertSuccessful();
        $this->assertSame(6, Notification::query()->where('type', 'deadline_reminder')->count());
    }

    public function test_dry_run_and_no_data_condition_do_not_mutate_database(): void
    {
        $content = $this->content('Konten Dry Run', now()->subMinute(), Content::STATUS_DRAFT);

        $this->artisan('simkonten:process-schedules', ['--dry-run' => true])->assertSuccessful();

        $this->assertDatabaseHas('contents', ['id' => $content->id, 'status' => Content::STATUS_DRAFT]);
        $this->assertDatabaseCount('notifications', 0);

        Content::query()->delete();
        $this->artisan('simkonten:process-schedules')->assertSuccessful();
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_reminders_use_wita_day_boundaries_for_early_morning_schedules(): void
    {
        // 09:00 WITA. Jadwal 07:00 WITA berada pada 23:00 UTC hari sebelumnya.
        Carbon::setTestNow(Carbon::parse('2027-01-10 01:00:00', 'UTC'));

        $h1 = $this->content(
            'Pengingat H-1 Dini Hari WITA',
            Carbon::parse('2027-01-11 07:00:00', 'Asia/Makassar')->utc(),
            Content::STATUS_DRAFT,
        );
        $today = $this->content(
            'Jadwal Hari Ini Dini Hari WITA',
            Carbon::parse('2027-01-10 07:00:00', 'Asia/Makassar')->utc(),
            Content::STATUS_DRAFT,
        );

        $this->artisan('simkonten:process-schedules')->assertSuccessful();

        self::assertSame(2, Notification::query()
            ->where('content_id', $h1->id)
            ->where('type', 'deadline_reminder')
            ->count());
        self::assertSame(2, Notification::query()
            ->where('content_id', $today->id)
            ->where('type', 'deadline_day')
            ->count());
    }

    private function content(string $title, Carbon $scheduledAt, string $status): Content
    {
        return Content::create([
            'created_by' => $this->admin1->id,
            'content_type_id' => $this->contentType->id,
            'title' => $title,
            'description' => 'Content scheduler.',
            'status' => $status,
            'scheduled_at' => $scheduledAt,
        ]);
    }
}
