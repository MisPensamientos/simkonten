<?php

namespace Tests\Feature\Instagram;

use App\Models\InstagramAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ACC-02 §6/§10 — Ownership dan otorisasi dasar.
 *
 * Menggunakan policy pattern yang sudah ada di repository (`is_active` +
 * `isAdmin`), ditambah pemeriksaan kepemilikan karena akun Instagram bersifat
 * milik user, bukan milik bersama seperti konten.
 */
class InstagramAccountAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_view_own_account(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_ADMIN, 'is_active' => true]);
        $account = InstagramAccount::factory()->create(['user_id' => $owner->id]);

        $this->assertTrue($owner->can('view', $account));
    }

    public function test_user_cannot_view_account_owned_by_someone_else(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_ADMIN, 'is_active' => true]);
        $other = User::factory()->create(['role' => User::ROLE_ADMIN, 'is_active' => true]);

        $account = InstagramAccount::factory()->create(['user_id' => $owner->id]);

        $this->assertFalse($other->can('view', $account));
    }

    public function test_user_cannot_update_account_owned_by_someone_else(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_ADMIN, 'is_active' => true]);
        $other = User::factory()->create(['role' => User::ROLE_ADMIN, 'is_active' => true]);

        $account = InstagramAccount::factory()->create(['user_id' => $owner->id]);

        $this->assertFalse($other->can('update', $account));
        $this->assertTrue($owner->can('update', $account));
    }

    public function test_user_cannot_delete_account_owned_by_someone_else(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_ADMIN, 'is_active' => true]);
        $other = User::factory()->create(['role' => User::ROLE_ADMIN, 'is_active' => true]);

        $account = InstagramAccount::factory()->create(['user_id' => $owner->id]);

        $this->assertFalse($other->can('delete', $account));
        $this->assertTrue($owner->can('delete', $account));
    }

    public function test_inactive_owner_cannot_view_own_account(): void
    {
        $owner = User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'is_active' => false,
        ]);

        $account = InstagramAccount::factory()->create(['user_id' => $owner->id]);

        $this->assertFalse($owner->can('view', $account));
    }

    public function test_active_admin_can_create_account(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'is_active' => true]);

        $this->assertTrue($admin->can('create', InstagramAccount::class));
    }

    public function test_inactive_admin_cannot_create_account(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'is_active' => false]);

        $this->assertFalse($admin->can('create', InstagramAccount::class));
    }
}
