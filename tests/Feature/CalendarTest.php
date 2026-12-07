<?php

namespace Tests\Feature;

use App\Models\Content;
use App\Models\ContentType;
use App\Models\Schedule;
use App\Models\User;
use App\Services\TimezoneService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CalendarTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private ContentType $contentType;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $this->admin = User::factory()->create([
            'name' => 'Admin Kalender',
            'email' => 'admin-calendar@example.com',
            'is_active' => true,
        ]);
        $this->contentType = ContentType::create(['name' => 'Artikel Kalender', 'is_active' => true]);
    }

    public function test_guests_cannot_access_calendar_routes(): void
    {
        $this->get(route('admin.calendar'))->assertRedirect(route('login'));
    }

    public function test_inactive_user_cannot_access_calendar(): void
    {
        $inactive = User::factory()->create(['is_active' => false]);
        $this->actingAs($inactive)->get(route('admin.calendar'))->assertForbidden();
    }

    public function test_admin_can_view_shared_calendar(): void
    {
        $content = $this->content('Jadwal Global Admin', $this->wita('2027-05-12 10:30:00'), Content::STATUS_DRAFT);

        $this->actingAs($this->admin)
            ->get(route('admin.calendar', ['year' => 2027, 'month' => 5]))
            ->assertOk()
            ->assertSee('Jadwal Global Admin')
            ->assertSee('10:30');
    }

    public function test_calendar_uses_current_scheduled_at_not_reschedule_history(): void
    {
        $content = $this->content('Jadwal Aktif Setelah Reschedule', $this->wita('2027-07-22 14:15:00'), Content::STATUS_APPROVED);

        Schedule::create([
            'content_id' => $content->id,
            'old_scheduled_at' => $this->wita('2027-06-04 08:00:00'),
            'new_scheduled_at' => $content->scheduled_at,
            'reason' => 'Perubahan jadwal kalender.',
            'created_by' => $this->admin->id,
            'created_at' => now(),
        ]);

        $this->actingAs($this->admin)->get(route('admin.calendar', ['year' => 2027, 'month' => 7]))
            ->assertOk()
            ->assertSee('Jadwal Aktif Setelah Reschedule')
            ->assertSee('14:15');

        $this->actingAs($this->admin)->get(route('admin.calendar', ['year' => 2027, 'month' => 6]))
            ->assertDontSee('Jadwal Aktif Setelah Reschedule');
    }

    public function test_calendar_validates_month_navigation_and_does_not_modify_content(): void
    {
        $content = $this->content('Jadwal Tidak Berubah', $this->wita('2027-08-01 08:00:00'), Content::STATUS_DRAFT);

        $this->actingAs($this->admin)
            ->get(route('admin.calendar', ['year' => 2027, 'month' => 13]))
            ->assertSessionHasErrors('month');

        $this->actingAs($this->admin)
            ->get(route('admin.calendar', ['year' => 2027, 'month' => 8]))
            ->assertOk()
            ->assertSee('Jadwal Tidak Berubah')
            ->assertSee(Content::STATUS_DRAFT);

        $this->assertDatabaseHas('contents', ['id' => $content->id, 'status' => Content::STATUS_DRAFT]);
    }

    public function test_month_boundary_uses_wita_not_utc(): void
    {
        // 2027-05-01 07:00 WITA = 2027-04-30 23:00 UTC.
        $content = $this->content(
            'Jadwal Awal Bulan WITA',
            $this->wita('2027-05-01 07:00:00'),
            Content::STATUS_DRAFT,
        );

        $this->actingAs($this->admin)
            ->get(route('admin.calendar', ['year' => 2027, 'month' => 5]))
            ->assertOk()
            ->assertSee('Jadwal Awal Bulan WITA');

        $this->actingAs($this->admin)
            ->get(route('admin.calendar', ['year' => 2027, 'month' => 4]))
            ->assertOk()
            ->assertDontSee('Jadwal Awal Bulan WITA');

        self::assertNotNull($content->scheduled_at);
    }

    /**
     * Membangun instant UTC dari wall-clock WITA (Asia/Makassar) agar ekspektasi
     * kalender tetap eksplisit: kalender merender waktu dalam WITA.
     */
    private function wita(string $wallClock): Carbon
    {
        $utc = TimezoneService::toUtcFromWita($wallClock);

        self::assertNotNull($utc);

        return $utc;
    }

    private function content(string $title, Carbon $scheduledAt, string $status): Content
    {
        return Content::create([
            'created_by' => $this->admin->id,
            'content_type_id' => $this->contentType->id,
            'title' => $title,
            'description' => 'Content kalender.',
            'status' => $status,
            'scheduled_at' => $scheduledAt,
        ]);
    }
}
