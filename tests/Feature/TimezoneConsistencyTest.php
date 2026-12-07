<?php

namespace Tests\Feature;

use App\Mail\ContentNotificationMail;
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

/**
 * Regresi konsistensi zona waktu SIMKONTEN.
 *
 * Aturan:
 * - Database dan config('app.timezone') tetap UTC.
 * - Semua datetime yang DIISI pengguna (input datetime-local) diperlakukan sebagai WITA
 *   (Asia/Makassar, UTC+8) lalu dikonversi ke UTC sebelum disimpan.
 * - Semua datetime yang DILIHAT pengguna dirender kembali sebagai WITA.
 *
 * CASE 1  input publikasi WITA -> tersimpan UTC -> tampil WITA
 * CASE 2  input metrik WITA    -> tersimpan UTC -> tampil WITA
 * CASE 3  waktu tersimpan UTC  -> tampil WITA (publication, metrics, content detail, log, notifikasi, email)
 * CASE 4  input kosong         -> fallback now() UTC, tidak bergeser 8 jam
 */
class TimezoneConsistencyTest extends TestCase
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
            'name' => 'Admin Zona Waktu',
            'email' => 'admin-zona-waktu@example.com',
            'is_active' => true,
        ]);

        $this->platform = Platform::create(['name' => 'Instagram', 'slug' => 'instagram', 'is_active' => true]);
        $this->contentType = ContentType::create(['name' => 'Sosial Media', 'is_active' => true]);
    }

    private function createContent(string $status = Content::STATUS_APPROVED): Content
    {
        return Content::create([
            'created_by' => $this->admin->id,
            'content_type_id' => $this->contentType->id,
            'title' => 'Konten Uji Zona Waktu',
            'description' => 'Deskripsi uji konsistensi zona waktu',
            'status' => $status,
            'scheduled_at' => Carbon::parse('2026-09-29 16:00:00', 'UTC'),
        ]);
    }

    private function createPublication(Content $content): Publication
    {
        return Publication::create([
            'content_id' => $content->id,
            'platform_id' => $this->platform->id,
            'publication_url' => 'https://instagram.com/p/zona-waktu',
            'published_at' => Carbon::parse('2026-09-29 16:00:00', 'UTC'),
        ]);
    }
    // ---------------------------------------------------------------- CASE 1

    public function test_wita_publication_input_is_stored_as_utc_and_rendered_as_wita(): void
    {
        $content = $this->createContent();

        $this->actingAs($this->admin)
            ->post(route('admin.contents.publications.store', $content), [
                'platform_id' => $this->platform->id,
                'publication_url' => 'https://instagram.com/p/zona-waktu-store',
                'published_at' => '2026-09-30T00:00',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $publication = Publication::query()->where('content_id', $content->id)->firstOrFail();

        // Disimpan sebagai UTC (WITA 00:00 = UTC 16:00 hari sebelumnya), bukan sebagai 00:00 UTC.
        self::assertSame(
            '2026-09-29 16:00:00',
            $publication->published_at->copy()->setTimezone('UTC')->format('Y-m-d H:i:s')
        );

        // Ditampilkan kembali sebagai WITA sesuai input pengguna.
        $this->actingAs($this->admin)
            ->get(route('admin.contents.publications.index', $content))
            ->assertOk()
            ->assertSee('30 Sep 2026, 00:00');
    }

    public function test_publication_activity_log_and_notification_message_use_wita(): void
    {
        $content = $this->createContent();

        $this->actingAs($this->admin)->post(route('admin.contents.publications.store', $content), [
            'platform_id' => $this->platform->id,
            'publication_url' => 'https://instagram.com/p/zona-waktu-log',
            'published_at' => '2026-09-30T00:00',
        ])->assertRedirect();

        $activityLog = ActivityLog::query()->where('activity', 'PUBLISH_CONTENT')->firstOrFail();
        self::assertStringContainsString('30 Sep 2026, 00:00', $activityLog->description);

        $notification = Notification::query()
            ->where('content_id', $content->id)
            ->where('type', 'publication_success')
            ->firstOrFail();
        self::assertStringContainsString('30 Sep 2026, 00:00', $notification->message);
    }

    public function test_datetime_local_default_for_publication_uses_wita_now(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-29 16:00:00', 'UTC'));

        $content = $this->createContent();

        $this->actingAs($this->admin)
            ->get(route('admin.contents.publications.index', $content))
            ->assertOk()
            ->assertSee('2026-09-30T00:00', false)
            ->assertDontSee('2026-09-29T16:00', false);
    }

    // ---------------------------------------------------------------- CASE 2

    public function test_wita_metric_input_is_stored_as_utc_and_rendered_as_wita(): void
    {
        $content = $this->createContent(Content::STATUS_PUBLISHED);
        $publication = $this->createPublication($content);

        $this->actingAs($this->admin)
            ->post(route('admin.contents.publications.metrics.store', [$content, $publication]), [
                'views' => 1200,
                'likes' => 130,
                'recorded_at' => '2026-09-30T10:30',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $metric = PublicationMetric::query()->where('publication_id', $publication->id)->firstOrFail();

        self::assertSame(
            '2026-09-30 02:30:00',
            $metric->recorded_at->copy()->setTimezone('UTC')->format('Y-m-d H:i:s')
        );

        $this->actingAs($this->admin)
            ->get(route('admin.contents.publications.metrics.index', [$content, $publication]))
            ->assertOk()
            ->assertSee('30 Sep 2026, 10:30');
    }

    // ---------------------------------------------------------------- CASE 3

    public function test_stored_utc_times_render_as_wita_on_metrics_and_content_detail(): void
    {
        $content = $this->createContent(Content::STATUS_PUBLISHED);
        $publication = $this->createPublication($content);

        PublicationMetric::create([
            'publication_id' => $publication->id,
            'views' => 900,
            'recorded_at' => Carbon::parse('2026-09-30 02:30:00', 'UTC'),
        ]);

        $this->actingAs($this->admin)
            ->get(route('admin.contents.publications.metrics.index', [$content, $publication]))
            ->assertOk()
            ->assertSee('30 Sep 2026, 00:00')   // published_at WITA
            ->assertSee('30 Sep 2026, 10:30'); // recorded_at WITA

        $this->actingAs($this->admin)
            ->get(route('admin.contents.show', $content))
            ->assertOk()
            ->assertSee('30 Sep 2026, 00:00');
    }

    public function test_datetime_local_defaults_on_content_detail_and_metrics_use_wita_now(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-29 16:00:00', 'UTC'));

        $content = $this->createContent(Content::STATUS_PUBLISHED);
        $publication = $this->createPublication($content);

        $this->actingAs($this->admin)
            ->get(route('admin.contents.show', $content))
            ->assertOk()
            ->assertSee('2026-09-30T00:00', false)
            ->assertDontSee('2026-09-29T16:00', false);

        $this->actingAs($this->admin)
            ->get(route('admin.contents.publications.metrics.index', [$content, $publication]))
            ->assertOk()
            ->assertSee('2026-09-30T00:00', false)
            ->assertDontSee('2026-09-29T16:00', false);
    }

    public function test_activity_log_page_renders_created_at_in_wita(): void
    {
        ActivityLog::create([
            'user_id' => $this->admin->id,
            'activity' => 'TIMEZONE_SMOKE_TEST',
            'description' => 'Uji render waktu log aktivitas.',
            'created_at' => Carbon::parse('2026-09-29 16:00:00', 'UTC'),
        ]);

        $this->actingAs($this->admin)
            ->get(route('admin.activity-logs.index'))
            ->assertOk()
            ->assertSee('30 Sep 2026, 00:00');
    }

    public function test_notification_page_renders_read_at_in_wita(): void
    {
        Notification::create([
            'user_id' => $this->admin->id,
            'title' => 'Notifikasi Uji Waktu',
            'message' => 'Pesan notifikasi uji waktu.',
            'type' => 'publication_success',
            'read_at' => Carbon::parse('2026-09-29 16:00:00', 'UTC'),
            'created_at' => Carbon::parse('2026-09-29 16:00:00', 'UTC'),
        ]);

        $this->actingAs($this->admin)
            ->get(route('admin.notifications.index'))
            ->assertOk()
            ->assertSee('Dibaca 30 Sep 2026, 00:00');
    }

    public function test_notification_email_template_renders_created_at_in_wita(): void
    {
        $notification = Notification::create([
            'user_id' => $this->admin->id,
            'title' => 'Email Notifikasi Uji Waktu',
            'message' => 'Pesan email notifikasi uji waktu.',
            'type' => 'deadline_reminder',
            'created_at' => Carbon::parse('2026-09-29 16:00:00', 'UTC'),
        ]);

        $html = (new ContentNotificationMail($notification))->render();

        self::assertStringContainsString('30 Sep 2026, 00:00', $html);
    }

    // ---------------------------------------------------------------- CASE 4

    public function test_missing_publication_time_falls_back_to_utc_now_without_wita_shift(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-29 16:00:00', 'UTC'));

        $content = $this->createContent();

        $this->actingAs($this->admin)->post(route('admin.contents.publications.store', $content), [
            'platform_id' => $this->platform->id,
            'publication_url' => 'https://instagram.com/p/zona-waktu-fallback',
        ])->assertRedirect();

        $publication = Publication::query()->where('content_id', $content->id)->firstOrFail();

        self::assertSame(
            '2026-09-29 16:00:00',
            $publication->published_at->copy()->setTimezone('UTC')->format('Y-m-d H:i:s')
        );
    }

    public function test_missing_metric_time_falls_back_to_utc_now_without_wita_shift(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-29 16:00:00', 'UTC'));

        $content = $this->createContent(Content::STATUS_PUBLISHED);
        $publication = $this->createPublication($content);

        $this->actingAs($this->admin)
            ->post(route('admin.contents.publications.metrics.store', [$content, $publication]), [
                'views' => 10,
            ])
            ->assertRedirect();

        $metric = PublicationMetric::query()->where('publication_id', $publication->id)->firstOrFail();

        self::assertSame(
            '2026-09-29 16:00:00',
            $metric->recorded_at->copy()->setTimezone('UTC')->format('Y-m-d H:i:s')
        );
    }
}
