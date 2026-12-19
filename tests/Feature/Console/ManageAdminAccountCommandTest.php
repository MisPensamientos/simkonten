<?php

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

test('list action displays only admin accounts and excludes regular users', function () {
    $admin = User::factory()->create([
        'name' => 'Admin Utama',
        'email' => 'admin.utama@example.com',
        'role' => User::ROLE_ADMIN,
        'is_active' => true,
    ]);

    User::factory()->create([
        'name' => 'Pengguna Biasa',
        'email' => 'user.biasa@example.com',
        'role' => User::ROLE_USER,
        'is_active' => true,
    ]);

    $this->artisan('admin:manage', ['action' => 'list'])
        ->expectsOutputToContain($admin->email)
        ->doesntExpectOutputToContain('user.biasa@example.com')
        ->assertExitCode(0);
});

test('create action creates an active admin account via CLI options with hashed password', function () {
    $this->artisan('admin:manage', [
        'action' => 'create',
        '--name' => 'Administrator Baru',
        '--email' => 'Admin.Baru@Example.com',
        '--password' => 'rahasia123',
    ])
        ->expectsOutputToContain('Akun admin berhasil dibuat')
        ->assertExitCode(0);

    $created = User::query()->where('email', 'admin.baru@example.com')->first();

    expect($created)->not->toBeNull()
        ->and($created->name)->toBe('Administrator Baru')
        ->and($created->role)->toBe(User::ROLE_ADMIN)
        ->and($created->is_active)->toBeTrue()
        ->and($created->email_verified_at)->not->toBeNull()
        ->and(Hash::check('rahasia123', $created->password))->toBeTrue();
});

test('create action rejects duplicate email and short password', function () {
    User::factory()->create([
        'email' => 'dup@example.com',
        'role' => User::ROLE_ADMIN,
        'is_active' => true,
    ]);

    $this->artisan('admin:manage', [
        'action' => 'create',
        '--name' => 'Admin Duplikat',
        '--email' => 'dup@example.com',
        '--password' => '12345',
    ])
        ->assertExitCode(1);

    expect(User::query()->where('email', 'dup@example.com')->count())->toBe(1);
});

test('interactive menu creates admin account and exits cleanly', function () {
    $this->artisan('admin:manage')
        ->expectsChoice('Pilih aksi pengelolaan akun admin', 'create', [
            'list' => 'Daftar akun admin',
            'create' => 'Buat akun admin baru',
            'update' => 'Ubah akun admin',
            'toggle' => 'Aktifkan / Nonaktifkan akun admin',
            'delete' => 'Hapus akun admin',
            'exit' => 'Keluar',
        ])
        ->expectsQuestion('Nama lengkap admin', 'Admin Prompt')
        ->expectsQuestion('Email admin', 'prompt.admin@example.com')
        ->expectsQuestion('Kata sandi (minimal 8 karakter)', 'promptpass123')
        ->expectsQuestion('Konfirmasi kata sandi', 'promptpass123')
        ->expectsConfirmation('Aktifkan akun admin ini sekarang?', 'yes')
        ->expectsOutputToContain('Akun admin berhasil dibuat')
        ->expectsChoice('Pilih aksi pengelolaan akun admin', 'exit', [
            'list' => 'Daftar akun admin',
            'create' => 'Buat akun admin baru',
            'update' => 'Ubah akun admin',
            'toggle' => 'Aktifkan / Nonaktifkan akun admin',
            'delete' => 'Hapus akun admin',
            'exit' => 'Keluar',
        ])
        ->assertExitCode(0);

    $this->assertDatabaseHas('users', [
        'name' => 'Admin Prompt',
        'email' => 'prompt.admin@example.com',
        'role' => User::ROLE_ADMIN,
        'is_active' => true,
    ]);
});

test('update action modifies admin name, email, and password but rejects regular users', function () {
    $admin = User::factory()->create([
        'name' => 'Admin Lama',
        'email' => 'lama@example.com',
        'role' => User::ROLE_ADMIN,
        'is_active' => true,
    ]);

    $regularUser = User::factory()->create([
        'email' => 'regular@example.com',
        'role' => User::ROLE_USER,
        'is_active' => true,
    ]);

    $this->artisan('admin:manage', [
        'action' => 'update',
        '--email' => 'lama@example.com',
        '--name' => 'Admin Diperbarui',
        '--new-email' => 'baru@example.com',
        '--password' => 'passwordbaru123',
    ])
        ->expectsOutputToContain('berhasil diperbarui')
        ->assertExitCode(0);

    $admin->refresh();
    expect($admin->name)->toBe('Admin Diperbarui')
        ->and($admin->email)->toBe('baru@example.com')
        ->and(Hash::check('passwordbaru123', $admin->password))->toBeTrue();

    $this->artisan('admin:manage', [
        'action' => 'update',
        '--id' => (string) $regularUser->id,
        '--name' => 'Tidak Boleh',
    ])
        ->expectsOutputToContain('bukan akun admin')
        ->assertExitCode(1);
});

test('toggle action deactivates and activates admin while protecting the last active admin', function () {
    $admin1 = User::factory()->create([
        'email' => 'admin1@example.com',
        'role' => User::ROLE_ADMIN,
        'is_active' => true,
    ]);

    // Hanya 1 admin aktif -> tidak boleh dinonaktifkan
    $this->artisan('admin:manage', [
        'action' => 'toggle',
        '--id' => (string) $admin1->id,
        '--status' => 'inactive',
    ])
        ->expectsOutputToContain('satu-satunya akun admin yang masih aktif')
        ->assertExitCode(1);

    $admin2 = User::factory()->create([
        'email' => 'admin2@example.com',
        'role' => User::ROLE_ADMIN,
        'is_active' => true,
    ]);

    // Sekarang ada 2 admin aktif -> admin2 boleh dinonaktifkan lalu diaktifkan kembali
    $this->artisan('admin:manage', [
        'action' => 'toggle',
        '--id' => (string) $admin2->id,
        '--status' => 'inactive',
    ])->assertExitCode(0);

    expect($admin2->fresh()->is_active)->toBeFalse();

    $this->artisan('admin:manage', [
        'action' => 'toggle',
        '--id' => (string) $admin2->id,
        '--status' => 'active',
    ])->assertExitCode(0);

    expect($admin2->fresh()->is_active)->toBeTrue();
});

test('delete action removes unused admin, protects last active admin, and blocks admins with related records', function () {
    $primaryAdmin = User::factory()->create([
        'email' => 'primary@example.com',
        'role' => User::ROLE_ADMIN,
        'is_active' => true,
    ]);

    // Tidak boleh hapus admin aktif terakhir
    $this->artisan('admin:manage', [
        'action' => 'delete',
        '--id' => (string) $primaryAdmin->id,
        '--force' => true,
    ])
        ->expectsOutputToContain('satu-satunya akun admin yang masih aktif')
        ->assertExitCode(1);

    // Admin dengan relasi activity_logs tidak boleh dihapus permanen
    $adminWithHistory = User::factory()->create([
        'email' => 'history@example.com',
        'role' => User::ROLE_ADMIN,
        'is_active' => true,
    ]);
    ActivityLog::create([
        'user_id' => $adminWithHistory->id,
        'activity' => 'LOGIN',
        'description' => 'Audit log test',
        'created_at' => now(),
    ]);

    $this->artisan('admin:manage', [
        'action' => 'delete',
        '--id' => (string) $adminWithHistory->id,
        '--force' => true,
    ])
        ->expectsOutputToContain('masih memiliki riwayat data/aktivitas terkait')
        ->assertExitCode(1);

    $this->assertDatabaseHas('users', ['id' => $adminWithHistory->id]);

    // Admin tanpa relasi dapat dihapus permanen
    $cleanAdmin = User::factory()->create([
        'email' => 'clean@example.com',
        'role' => User::ROLE_ADMIN,
        'is_active' => true,
    ]);

    $this->artisan('admin:manage', [
        'action' => 'delete',
        '--email' => 'clean@example.com',
        '--force' => true,
    ])
        ->expectsOutputToContain('berhasil dihapus permanen')
        ->assertExitCode(0);

    $this->assertDatabaseMissing('users', ['id' => $cleanAdmin->id]);
});
