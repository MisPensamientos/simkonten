<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function createAdmin(array $attributes = []): User
    {
        return User::factory()->create(array_merge([
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ], $attributes));
    }

    private function createInactiveAdmin(array $attributes = []): User
    {
        return User::factory()->create(array_merge([
            'role' => User::ROLE_ADMIN,
            'is_active' => false,
        ], $attributes));
    }

    public function test_guests_are_redirected_to_login(): void
    {
        $user = User::factory()->create();

        $this->get(route('admin.users.index'))->assertRedirect(route('login'));
        $this->get(route('admin.users.create'))->assertRedirect(route('login'));
        $this->post(route('admin.users.store'), ['name' => 'Budi'])->assertRedirect(route('login'));
        $this->get(route('admin.users.show', $user))->assertRedirect(route('login'));
        $this->get(route('admin.users.edit', $user))->assertRedirect(route('login'));
        $this->put(route('admin.users.update', $user), ['name' => 'Budi'])->assertRedirect(route('login'));
        $this->delete(route('admin.users.destroy', $user))->assertRedirect(route('login'));
    }

    public function test_inactive_users_are_forbidden_from_user_management(): void
    {
        $inactiveUser = $this->createInactiveAdmin();
        $targetUser = User::factory()->create();

        $this->actingAs($inactiveUser)->get(route('admin.users.index'))->assertForbidden();
        $this->actingAs($inactiveUser)->get(route('admin.users.create'))->assertForbidden();
        $this->actingAs($inactiveUser)->post(route('admin.users.store'), ['name' => 'Baru'])->assertForbidden();
        $this->actingAs($inactiveUser)->get(route('admin.users.show', $targetUser))->assertForbidden();
        $this->actingAs($inactiveUser)->get(route('admin.users.edit', $targetUser))->assertForbidden();
        $this->actingAs($inactiveUser)->put(route('admin.users.update', $targetUser), ['name' => 'Update'])->assertForbidden();
        $this->actingAs($inactiveUser)->delete(route('admin.users.destroy', $targetUser))->assertForbidden();
    }

    public function test_admin_can_view_users_index(): void
    {
        $admin = $this->createAdmin(['name' => 'Admin Utama']);
        $userB = $this->createAdmin(['name' => 'Fulan bin Fulan']);

        $response = $this->actingAs($admin)->get(route('admin.users.index'));

        $response->assertOk();
        $response->assertSee('Admin Utama');
        $response->assertSee('Fulan bin Fulan');
        $response->assertSee('Manajemen Pengguna');
    }

    public function test_admin_can_search_and_filter_users(): void
    {
        $admin = $this->createAdmin();

        $userSpecialist = User::factory()->create([
            'name' => 'Media Specialist',
            'email' => 'specialist@example.com',
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);

        $userInactive = User::factory()->create([
            'name' => 'Akun Pasif',
            'email' => 'pasif@example.com',
            'role' => User::ROLE_ADMIN,
            'is_active' => false,
        ]);

        // Search by name
        $searchResponse = $this->actingAs($admin)->get(route('admin.users.index', ['search' => 'Specialist']));
        $searchResponse->assertOk();
        $searchResponse->assertSee('Media Specialist');
        $searchResponse->assertDontSee('Akun Pasif');

        // Filter by status (inactive)
        $statusFilterResponse = $this->actingAs($admin)->get(route('admin.users.index', ['is_active' => '0']));
        $statusFilterResponse->assertOk();
        $statusFilterResponse->assertSee('Akun Pasif');
        $statusFilterResponse->assertDontSee('Media Specialist');

        // Filter by status (active)
        $activeFilterResponse = $this->actingAs($admin)->get(route('admin.users.index', ['is_active' => '1']));
        $activeFilterResponse->assertOk();
        $activeFilterResponse->assertSee('Media Specialist');
        $activeFilterResponse->assertDontSee('Akun Pasif');
    }

    public function test_admin_can_view_create_user_page(): void
    {
        $admin = $this->createAdmin();

        $response = $this->actingAs($admin)->get(route('admin.users.create'));

        $response->assertOk();
        $response->assertSee('Form Tambah Pengguna');
    }

    public function test_admin_can_store_valid_user(): void
    {
        $admin = $this->createAdmin();

        $payload = [
            'name' => 'Pengguna Baru',
            'email' => 'baru@SIMKONTEN.id',
            'password' => 'secret1234',
            'password_confirmation' => 'secret1234',
            'role' => 'admin',
            'is_active' => '1',
        ];

        $response = $this->actingAs($admin)->post(route('admin.users.store'), $payload);

        $response->assertRedirect(route('admin.users.index'));
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('users', [
            'name' => 'Pengguna Baru',
            'email' => 'baru@SIMKONTEN.id',
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);

        $createdUser = User::where('email', 'baru@SIMKONTEN.id')->first();
        $this->assertNotNull($createdUser);
        $this->assertTrue(Hash::check('secret1234', $createdUser->password));

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $admin->id,
            'activity' => 'CREATE_USER',
        ]);
    }

    public function test_admin_can_create_user_role_and_views_offer_it(): void
    {
        $admin = $this->createAdmin();

        $this->actingAs($admin)->post(route('admin.users.store'), [
            'name' => 'Pengunggah Baru',
            'email' => 'pengunggah@example.test',
            'password' => 'secret1234',
            'password_confirmation' => 'secret1234',
            'role' => 'user',
            'is_active' => '1',
        ])->assertRedirect(route('admin.users.index'));

        $created = User::query()->where('email', 'pengunggah@example.test')->firstOrFail();
        $this->assertSame(User::ROLE_USER, $created->role);

        $this->actingAs($admin)->get(route('admin.users.create'))->assertSee('value="user"', false);
        $this->actingAs($admin)->get(route('admin.users.edit', $created))->assertSee('value="user"', false);
    }

    public function test_store_user_validation_fails_on_invalid_data(): void
    {
        $admin = $this->createAdmin();
        $existing = User::factory()->create(['email' => 'duplikat@SIMKONTEN.id']);

        // Test duplicate email, mismatched password, short password, missing name
        $response = $this->actingAs($admin)->post(route('admin.users.store'), [
            'name' => '',
            'email' => 'duplikat@SIMKONTEN.id',
            'password' => 'short',
            'password_confirmation' => 'mismatch',
        ]);

        $response->assertSessionHasErrors(['name', 'email', 'password']);
    }

    public function test_admin_can_view_user_detail(): void
    {
        $admin = $this->createAdmin();
        $user = User::factory()->create([
            'name' => 'Siti Nurhaliza',
            'email' => 'siti@SIMKONTEN.id',
        ]);

        $response = $this->actingAs($admin)->get(route('admin.users.show', $user));

        $response->assertOk();
        $response->assertSee('Siti Nurhaliza');
        $response->assertSee('siti@SIMKONTEN.id');
    }

    public function test_admin_can_view_edit_user_page(): void
    {
        $admin = $this->createAdmin();
        $user = User::factory()->create(['name' => 'Target Edit']);

        $response = $this->actingAs($admin)->get(route('admin.users.edit', $user));

        $response->assertOk();
        $response->assertSee('Form Edit Pengguna');
        $response->assertSee('Target Edit');
    }

    public function test_admin_can_update_user_without_changing_password(): void
    {
        $admin = $this->createAdmin();

        $originalPassword = Hash::make('old_password_123');
        $user = User::factory()->create([
            'name' => 'Nama Sebelum',
            'password' => $originalPassword,
            'is_active' => true,
        ]);

        $payload = [
            'name' => 'Nama Sesudah',
            'email' => $user->email,
            'password' => '',
            'password_confirmation' => '',
            'role' => 'admin',
            'is_active' => '0',
        ];

        $response = $this->actingAs($admin)->put(route('admin.users.update', $user), $payload);

        $response->assertRedirect(route('admin.users.index'));
        $response->assertSessionHas('success');

        $user->refresh();
        $this->assertEquals('Nama Sesudah', $user->name);
        $this->assertEquals(User::ROLE_ADMIN, $user->role);
        $this->assertFalse($user->is_active);
        $this->assertTrue(Hash::check('old_password_123', $user->password));

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $admin->id,
            'activity' => 'UPDATE_USER',
        ]);
    }

    public function test_admin_can_update_user_with_new_password(): void
    {
        $admin = $this->createAdmin();
        $user = User::factory()->create([
            'password' => Hash::make('old_pass_123'),
        ]);

        $payload = [
            'name' => $user->name,
            'email' => $user->email,
            'password' => 'new_secret_password',
            'password_confirmation' => 'new_secret_password',
            'role' => 'admin',
            'is_active' => '1',
        ];

        $response = $this->actingAs($admin)->put(route('admin.users.update', $user), $payload);

        $response->assertRedirect(route('admin.users.index'));
        $response->assertSessionHas('success');

        $user->refresh();
        $this->assertTrue(Hash::check('new_secret_password', $user->password));
    }

    public function test_admin_cannot_delete_themselves(): void
    {
        $admin = $this->createAdmin();

        $response = $this->actingAs($admin)->delete(route('admin.users.destroy', $admin));

        // Authorization policy returns false for deleting self (403)
        $response->assertForbidden();
        $this->assertDatabaseHas('users', ['id' => $admin->id]);
    }

    public function test_admin_can_delete_user_without_related_data(): void
    {
        $admin = $this->createAdmin();
        $targetUser = User::factory()->create(['name' => 'User Polosan']);

        $response = $this->actingAs($admin)->delete(route('admin.users.destroy', $targetUser));

        $response->assertRedirect(route('admin.users.index'));
        $response->assertSessionHas('success');

        $this->assertDatabaseMissing('users', ['id' => $targetUser->id]);

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $admin->id,
            'activity' => 'DELETE_USER',
        ]);
    }

    public function test_admin_cannot_delete_user_with_associated_records(): void
    {
        $admin = $this->createAdmin();
        $targetUser = User::factory()->create();

        // Create an activity log for target user
        ActivityLog::create([
            'user_id' => $targetUser->id,
            'activity' => 'LOGIN',
            'description' => 'User logged in',
            'created_at' => now(),
        ]);

        $response = $this->actingAs($admin)->delete(route('admin.users.destroy', $targetUser));

        $response->assertSessionHas('error');
        $this->assertDatabaseHas('users', ['id' => $targetUser->id]);
    }

    public function test_admin_cannot_deactivate_themselves(): void
    {
        $admin = $this->createAdmin(['is_active' => true]);

        $response = $this->actingAs($admin)->put(route('admin.users.update', $admin), [
            'name' => $admin->name,
            'email' => $admin->email,
            'is_active' => '0',
        ]);

        $response->assertSessionHasErrors(['is_active']);
        $admin->refresh();
        $this->assertTrue($admin->is_active);
    }
}
