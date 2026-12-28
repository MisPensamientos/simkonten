<?php

use App\Mail\AdminInvitationMail;
use App\Models\AdminInvitation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;

uses(RefreshDatabase::class);

test('admin dapat mengirim undangan admin via email dan menerima tautan bertanda tangan sekali pakai', function () {
    Mail::fake();

    $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'is_active' => true]);

    $response = $this->actingAs($admin)->post(route('admin.users.invitations.store'), [
        'email' => 'calon.admin@example.com',
    ]);

    $response->assertRedirect();
    $response->assertSessionHas('success');

    $invitation = AdminInvitation::where('email', 'calon.admin@example.com')->first();
    expect($invitation)->not->toBeNull();
    expect($invitation->invited_by)->toBe($admin->id);

    $capturedUrl = null;
    Mail::assertSent(AdminInvitationMail::class, function (AdminInvitationMail $mail) use (&$capturedUrl) {
        $capturedUrl = $mail->acceptUrl;
        $rendered = $mail->render();
        expect($rendered)->toContain('WITA');

        return $mail->hasTo('calon.admin@example.com');
    });

    $this->actingAs($admin)->get(route('admin.users.index'))->assertOk()->assertSee('calon.admin@example.com');

    expect($capturedUrl)->not->toBeNull();

    // Logout admin agar tamu dapat membuka tautan undangan
    auth()->logout();

    $this->get($capturedUrl)->assertOk()->assertSee('calon.admin@example.com');

    $acceptResponse = $this->post($capturedUrl, [
        'username' => 'admin_baru_imigrasi',
        'password' => 'Rahasia#2026!',
        'password_confirmation' => 'Rahasia#2026!',
    ]);

    $acceptResponse->assertRedirect(route('admin.dashboard'));

    $newAdmin = User::where('email', 'calon.admin@example.com')->first();
    expect($newAdmin)->not->toBeNull();
    expect($newAdmin->username)->toBe('admin_baru_imigrasi');
    expect($newAdmin->role)->toBe(User::ROLE_ADMIN);
    expect($newAdmin->is_active)->toBeTrue();
    expect($invitation->fresh()->accepted_at)->not->toBeNull();

    // Tautan bersifat sekali pakai: tidak bisa dipakai ulang
    auth()->logout();
    $this->get($capturedUrl)->assertRedirect(route('login'));
});

test('tautan undangan tanpa signature valid ditolak', function () {
    $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'is_active' => true]);
    $invitation = AdminInvitation::create([
        'email' => 'tamper@example.com',
        'token_hash' => hash('sha256', 'secret-token'),
        'invited_by' => $admin->id,
        'expires_at' => now()->addHours(24),
    ]);

    $this->get("/admin-invitations/{$invitation->id}/secret-token")->assertForbidden();
});

test('undangan yang dibatalkan tidak bisa lagi digunakan', function () {
    $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'is_active' => true]);
    $invitation = AdminInvitation::create([
        'email' => 'batal@example.com',
        'token_hash' => hash('sha256', 'token-batal'),
        'invited_by' => $admin->id,
        'expires_at' => now()->addHours(24),
    ]);

    $signedUrl = URL::temporarySignedRoute('admin-invitations.accept', now()->addHours(24), [
        'invitation' => $invitation->id,
        'token' => 'token-batal',
    ]);

    $this->actingAs($admin)
        ->delete(route('admin.users.invitations.destroy', $invitation))
        ->assertRedirect();

    expect($invitation->fresh()->revoked_at)->not->toBeNull();

    auth()->logout();
    $this->get($signedUrl)->assertRedirect(route('login'));
});

test('role user biasa tidak dapat mengirim undangan admin', function () {
    $user = User::factory()->create(['role' => User::ROLE_USER, 'is_active' => true]);

    $this->actingAs($user)
        ->post(route('admin.users.invitations.store'), ['email' => 'blocked@example.com'])
        ->assertForbidden();
});
