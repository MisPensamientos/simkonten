<?php

use App\Mail\ContentNotificationMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

test('login page links to register page and register page renders single panel form', function () {
    $this->get(route('login'))
        ->assertOk()
        ->assertSee(route('register'), false)
        ->assertSee('Daftar akun');

    $this->get(route('register'))
        ->assertOk()
        ->assertSee('data-register-single-panel', false)
        ->assertSee('Daftar akun pengguna')
        ->assertSee('data-password-toggle="password"', false);
});

test('user self-registration creates inactive user role account and sends email notifications', function () {
    Mail::fake();

    $admin = User::factory()->create([
        'role' => User::ROLE_ADMIN,
        'is_active' => true,
        'email' => 'admin@example.test',
    ]);

    $response = $this->post(route('register.store'), [
        'username' => 'sari_melati',
        'email' => 'sari@example.test',
        'password' => 'rahasia123',
        'password_confirmation' => 'rahasia123',
    ]);

    $response->assertRedirect(route('login'))
        ->assertSessionHas('status');

    $this->assertGuest();

    $registered = User::query()->where('email', 'sari@example.test')->firstOrFail();
    expect($registered->username)->toBe('sari_melati');
    expect($registered->role)->toBe(User::ROLE_USER);
    expect($registered->is_active)->toBeFalse();

    Mail::assertSent(ContentNotificationMail::class, fn (ContentNotificationMail $mail) => $mail->hasTo('sari@example.test'));
    Mail::assertSent(ContentNotificationMail::class, fn (ContentNotificationMail $mail) => $mail->hasTo($admin->email));
});

test('pending registered user cannot login until approved by admin and receives activation email upon approval', function () {
    Mail::fake();

    $admin = User::factory()->create([
        'role' => User::ROLE_ADMIN,
        'is_active' => true,
        'email' => 'admin@example.test',
    ]);

    $this->post(route('register.store'), [
        'username' => 'bagus_saputra',
        'email' => 'bagus@example.test',
        'password' => 'rahasia123',
        'password_confirmation' => 'rahasia123',
    ])->assertRedirect(route('login'));

    $pendingUser = User::query()->where('email', 'bagus@example.test')->firstOrFail();

    // Sebelum disetujui: ditolak login dengan pesan menunggu aktivasi
    $this->from(route('login'))
        ->post(route('login.store'), [
            'username' => 'bagus_saputra',
            'password' => 'rahasia123',
        ])
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors('username');

    $this->assertGuest();

    // Admin menyetujui di halaman pengguna
    Mail::fake();

    $this->actingAs($admin)
        ->get(route('admin.users.index'))
        ->assertOk()
        ->assertSee('bagus_saputra')
        ->assertSee('Setujui &amp; aktifkan', false);

    $this->actingAs($admin)
        ->post(route('admin.users.approve', $pendingUser))
        ->assertRedirect()
        ->assertSessionHas('success');

    $pendingUser->refresh();
    expect($pendingUser->is_active)->toBeTrue();
    expect($pendingUser->email_verified_at)->not->toBeNull();

    Mail::assertSent(ContentNotificationMail::class, fn (ContentNotificationMail $mail) => $mail->hasTo('bagus@example.test'));

    // Setelah disetujui: user dapat login ke workspace
    $this->post(route('logout'));

    $this->post(route('login.store'), [
        'username' => 'bagus_saputra',
        'password' => 'rahasia123',
    ])->assertRedirect(route('workspace.dashboard'));

    $this->assertAuthenticatedAs($pendingUser);
});
