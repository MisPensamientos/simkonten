<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Content;
use App\Models\ContentType;
use App\Models\Schedule;
use App\Models\User;
use App\Services\TimezoneService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContentScheduleManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->admin = User::factory()->create(['is_active' => true]);
    }

    /**
     * Mengubah instant UTC menjadi wall-clock WITA (Asia/Makassar) untuk dikirim
     * sebagai input datetime-local, karena form memperlakukan input sebagai WITA.
     */
    private function wita(Carbon $instant): Carbon
    {
        return $instant->copy()->setTimezone(TimezoneService::TIMEZONE_WITA);
    }

    private function createContent(string $status = Content::STATUS_DRAFT, ?Carbon $scheduledAt = null): Content
    {
        $contentType = ContentType::factory()->create();

        return Content::create([
            'created_by' => $this->admin->id,
            'content_type_id' => $contentType->id,
            'title' => 'Konten Uji Jadwal',
            'description' => 'Deskripsi Uji Jadwal',
            'status' => $status,
            'scheduled_at' => $scheduledAt ?? now()->addDays(3),
        ]);
    }

    public function test_guests_are_redirected_to_login(): void
    {
        $content = $this->createContent();

        $this->get(route('admin.contents.schedules.index', $content))->assertRedirect(route('login'));
        $this->post(route('admin.contents.schedules.store', $content), [
            'new_scheduled_at' => now()->addDays(5)->format('Y-m-d H:i'),
            'reason' => 'Pergeseran jadwal uji',
        ])->assertRedirect(route('login'));
    }

    public function test_inactive_user_cannot_access_schedules_or_reschedule(): void
    {
        $inactive = User::factory()->create(['is_active' => false]);
        $content = $this->createContent();

        $this->actingAs($inactive)->get(route('admin.contents.schedules.index', $content))->assertForbidden();
        $this->actingAs($inactive)->post(route('admin.contents.schedules.store', $content), [
            'new_scheduled_at' => now()->addDays(7)->format('Y-m-d H:i'),
            'reason' => 'Tidak berhak melakukan reschedule',
        ])->assertForbidden();
    }

    public function test_admin_can_reschedule_content_atomically(): void
    {
        $oldDate = now()->addDays(3)->startOfMinute();
        $newDate = now()->addDays(7)->startOfMinute();

        $content = $this->createContent(Content::STATUS_DRAFT, $oldDate);

        $response = $this->actingAs($this->admin)->post(route('admin.contents.schedules.store', $content), [
            'new_scheduled_at' => $this->wita($newDate)->format('Y-m-d H:i'),
            'reason' => 'Penyesuaian kebutuhan materi promosi',
        ]);

        $response->assertSessionHas('success');

        // 1. Current scheduled_at updated
        $content->refresh();
        $this->assertEquals($newDate->format('Y-m-d H:i'), $content->scheduled_at->format('Y-m-d H:i'));

        // 2. Schedule history record created
        $this->assertDatabaseHas('schedules', [
            'content_id' => $content->id,
            'created_by' => $this->admin->id,
            'reason' => 'Penyesuaian kebutuhan materi promosi',
        ]);

        $history = $content->schedules()->first();
        $this->assertEquals($oldDate->format('Y-m-d H:i'), $history->old_scheduled_at->format('Y-m-d H:i'));
        $this->assertEquals($newDate->format('Y-m-d H:i'), $history->new_scheduled_at->format('Y-m-d H:i'));

        // 3. ActivityLog recorded
        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $this->admin->id,
            'activity' => 'RESCHEDULE_CONTENT',
        ]);
    }

    public function test_blocked_statuses_are_rejected_from_reschedule(): void
    {
        $content = $this->createContent(Content::STATUS_PUBLISHED, now()->addDays(3));
        $newDate = now()->addDays(8)->startOfMinute();

        $response = $this->actingAs($this->admin)->post(route('admin.contents.schedules.store', $content), [
            'new_scheduled_at' => $newDate->format('Y-m-d H:i'),
            'reason' => 'Mencoba reschedule status terkunci',
        ]);

        $response->assertForbidden();
        $this->assertEquals(0, $content->schedules()->count());
    }

    public function test_append_only_schedule_history_preserves_older_records(): void
    {
        $content = $this->createContent(Content::STATUS_DRAFT, now()->addDays(2));

        $d1 = now()->addDays(4)->startOfMinute();
        $d2 = now()->addDays(6)->startOfMinute();
        $d3 = now()->addDays(8)->startOfMinute();

        // 1st reschedule
        $this->actingAs($this->admin)->post(route('admin.contents.schedules.store', $content), [
            'new_scheduled_at' => $d1->format('Y-m-d H:i'),
            'reason' => 'Perubahan jadwal pertama',
        ]);

        // 2nd reschedule
        $this->actingAs($this->admin)->post(route('admin.contents.schedules.store', $content), [
            'new_scheduled_at' => $d2->format('Y-m-d H:i'),
            'reason' => 'Perubahan jadwal kedua',
        ]);

        // 3rd reschedule
        $this->actingAs($this->admin)->post(route('admin.contents.schedules.store', $content), [
            'new_scheduled_at' => $d3->format('Y-m-d H:i'),
            'reason' => 'Perubahan jadwal ketiga',
        ]);

        $histories = $content->schedules()->orderBy('id')->get();
        $this->assertCount(3, $histories);
        $this->assertEquals('Perubahan jadwal pertama', $histories[0]->reason);
        $this->assertEquals('Perubahan jadwal kedua', $histories[1]->reason);
        $this->assertEquals('Perubahan jadwal ketiga', $histories[2]->reason);
    }

    public function test_new_scheduled_at_must_be_in_the_future(): void
    {
        $content = $this->createContent(Content::STATUS_DRAFT);
        $pastDate = now()->subDays(2)->format('Y-m-d H:i');

        $response = $this->actingAs($this->admin)->post(route('admin.contents.schedules.store', $content), [
            'new_scheduled_at' => $pastDate,
            'reason' => 'Menguji tanggal masa lalu',
        ]);

        $response->assertSessionHasErrors('new_scheduled_at');
    }

    public function test_new_scheduled_at_cannot_be_same_as_current_scheduled_at(): void
    {
        $currentDate = now()->addDays(4)->startOfMinute();
        $content = $this->createContent(Content::STATUS_DRAFT, $currentDate);

        $response = $this->actingAs($this->admin)->post(route('admin.contents.schedules.store', $content), [
            'new_scheduled_at' => $this->wita($currentDate)->format('Y-m-d H:i'),
            'reason' => 'Mencoba memasukkan tanggal yang persis sama',
        ]);

        $response->assertSessionHasErrors('new_scheduled_at');
    }

    public function test_reason_is_required_with_minimum_length(): void
    {
        $content = $this->createContent(Content::STATUS_DRAFT);

        // Missing reason
        $this->actingAs($this->admin)->post(route('admin.contents.schedules.store', $content), [
            'new_scheduled_at' => now()->addDays(5)->format('Y-m-d H:i'),
            'reason' => '',
        ])->assertSessionHasErrors('reason');

        // Too short reason (< 5 chars)
        $this->actingAs($this->admin)->post(route('admin.contents.schedules.store', $content), [
            'new_scheduled_at' => now()->addDays(5)->format('Y-m-d H:i'),
            'reason' => 'Uji',
        ])->assertSessionHasErrors('reason');
    }

    public function test_navigation_buttons_and_history_rendered_on_show_page(): void
    {
        $content = $this->createContent(Content::STATUS_DRAFT);

        // Reschedule once to create history
        $this->actingAs($this->admin)->post(route('admin.contents.schedules.store', $content), [
            'new_scheduled_at' => now()->addDays(6)->format('Y-m-d H:i'),
            'reason' => 'Pergeseran slot acara',
        ]);

        // Admin show page
        $adminShow = $this->actingAs($this->admin)->get(route('admin.contents.show', $content));
        $adminShow->assertOk();
        $adminShow->assertSee(route('admin.contents.schedules.index', $content));
        $adminShow->assertSee('Pergeseran slot acara');
    }
}
