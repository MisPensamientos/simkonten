<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('admin sidebar renders pill-shaped rail with icons, labels, active pill state, and logout action', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    $this->actingAs($admin)
        ->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSee('sidebar-warm-surface', false)
        ->assertSee('rounded-[28px]', false)
        ->assertSee('sidebar-pill-active', false)
        ->assertSee('aria-current="page"', false)
        ->assertSee('Dashboard')
        ->assertSee('Tinjauan')
        ->assertSee('Konten')
        ->assertSee('Akun Instagram')
        ->assertSee('Kalender')
        ->assertSee('Notifikasi')
        ->assertSee('Pengguna')
        ->assertSee('Log Aktivitas')
        ->assertSee('Keluar');

    $this->actingAs($admin)
        ->get(route('admin.contents.index'))
        ->assertOk()
        ->assertSee('sidebar-pill-active', false)
        ->assertSee('aria-current="page"', false);
});

test('user sidebar renders pill-shaped rail with user labels only and hides admin links', function () {
    $user = User::factory()->create(['role' => 'user']);

    $this->actingAs($user)
        ->get(route('workspace.dashboard'))
        ->assertOk()
        ->assertSee('sidebar-warm-surface', false)
        ->assertSee('rounded-[28px]', false)
        ->assertSee('sidebar-pill-active', false)
        ->assertSee('aria-current="page"', false)
        ->assertSee('Dashboard')
        ->assertSee('Konten Saya')
        ->assertSee('Jadwal')
        ->assertSee('Notifikasi')
        ->assertSee('Keluar')
        ->assertDontSee('Akun Instagram')
        ->assertDontSee('Log Aktivitas')
        ->assertDontSee(route('admin.users.index'), false);
});

test('all active sidebar links render matching solid filled icons without changing shape', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    $routes = [
        'admin.dashboard' => 'home',
        'admin.review.index' => 'clipboard-document-check',
        'admin.contents.index' => 'document-text',
        'admin.instagram-accounts.index' => 'instagram',
        'admin.reports.contents' => 'chart-bar',
        'admin.calendar' => 'calendar',
        'admin.notifications.index' => 'bell',
        'admin.users.index' => 'users',
        'admin.activity-logs.index' => 'clock',
    ];

    foreach ($routes as $routeName => $expectedIcon) {
        $this->actingAs($admin)
            ->get(route($routeName))
            ->assertOk()
            ->assertSee('data-icon-name="'.$expectedIcon.'"', false)
            ->assertSee('data-icon-variant="solid"', false)
            ->assertSee('data-icon-variant="outline"', false);
    }
});
