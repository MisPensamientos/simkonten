<?php

namespace Tests\Feature\Instagram;

use App\Models\InstagramAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * ACC-02 §7/§12 — Verifikasi skema migration.
 *
 * Memastikan tabel dapat digunakan, constraint bekerja sesuai alasan yang
 * didokumentasikan, dan tidak ada constraint yang mencegah satu user memiliki
 * beberapa akun Instagram.
 */
class InstagramAccountSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_instagram_accounts_table_exists_with_expected_columns(): void
    {
        $this->assertTrue(Schema::hasTable('instagram_accounts'));

        foreach ([
            'id',
            'user_id',
            'connected_account_id',
            'ig_user_id',
            'username',
            'status',
            'external_status',
            'connected_at',
            'last_verified_at',
            'last_error',
            'created_at',
            'updated_at',
        ] as $column) {
            $this->assertTrue(
                Schema::hasColumn('instagram_accounts', $column),
                "Kolom '{$column}' tidak ditemukan pada tabel instagram_accounts."
            );
        }
    }

    public function test_no_display_name_column_is_added(): void
    {
        // ACC-01 hanya memverifikasi `data.id` dan `data.username` tersedia dari
        // INSTAGRAM_GET_USER_INFO. `display_name` sengaja tidak dibuat karena
        // belum ada evidence yang mendukungnya.
        $this->assertFalse(Schema::hasColumn('instagram_accounts', 'display_name'));
    }

    public function test_ig_user_id_is_nullable(): void
    {
        $account = InstagramAccount::create([
            'user_id' => User::factory()->create()->id,
            'connected_account_id' => 'ca_nullable_ig_user',
            'ig_user_id' => null,
            'username' => null,
        ]);

        $this->assertNull($account->fresh()->ig_user_id);
    }

    public function test_identity_can_be_stored_as_returned_by_composio(): void
    {
        // Contract ACC-01: `data.id` (numerik, ID Instagram) dan `data.username`.
        $account = InstagramAccount::factory()->unverified()->create();

        $account->update([
            'ig_user_id' => '17841400000000001',
            'username' => 'simkonten.id',
            'last_verified_at' => now(),
        ]);

        $fresh = $account->fresh();

        $this->assertSame('17841400000000001', $fresh->ig_user_id);
        $this->assertSame('simkonten.id', $fresh->username);
    }

    public function test_no_unique_constraint_on_user_id(): void
    {
        // Constraint seperti unique(user_id) akan mencegah satu user memiliki
        // beberapa Instagram account — dilarang tegas oleh ACC-02 §7.
        $user = User::factory()->create();

        InstagramAccount::factory()->count(5)->create(['user_id' => $user->id]);

        $this->assertSame(
            5,
            InstagramAccount::query()->where('user_id', $user->id)->count()
        );
    }

    public function test_superseded_columns_exist_for_connection_history(): void
    {
        // ACC-05 §8: baris yang identitasnya digantikan tidak dihapus, tetapi
        // ditandai — sehingga riwayat koneksi tetap tersimpan.
        $this->assertTrue(Schema::hasColumn('instagram_accounts', 'superseded_at'));
        $this->assertTrue(Schema::hasColumn('instagram_accounts', 'superseded_reason'));
    }

    public function test_active_identity_unique_index_exists(): void
    {
        // Aturan identitas ACC-05 §1 ditegakkan di level data: satu user hanya
        // boleh punya satu baris AKTIF per `ig_user_id`.
        $indexes = collect(Schema::getIndexes('instagram_accounts'))
            ->pluck('name')
            ->all();

        $this->assertContains('instagram_accounts_active_identity_unique', $indexes);
    }

    public function test_indexes_and_constraints_do_not_block_multiple_accounts_per_user(): void
    {
        $user = User::factory()->create();

        $first = InstagramAccount::factory()->create([
            'user_id' => $user->id,
            'ig_user_id' => '17841400000000001',
            'username' => 'akun.satu',
        ]);

        $second = InstagramAccount::factory()->create([
            'user_id' => $user->id,
            'ig_user_id' => '17841400000000002',
            'username' => 'akun.dua',
        ]);

        $this->assertNotSame($first->id, $second->id);
        $this->assertSame(2, $user->instagramAccounts()->count());
    }

    public function test_status_column_defaults_to_disconnected(): void
    {
        $account = InstagramAccount::create([
            'user_id' => User::factory()->create()->id,
            'connected_account_id' => 'ca_default_check',
        ]);

        $this->assertSame('disconnected', $account->fresh()->status);
    }

    public function test_external_status_is_separate_column_from_status(): void
    {
        $account = InstagramAccount::factory()->create([
            'status' => InstagramAccount::STATUS_DISCONNECTED,
            'external_status' => 'EXPIRED',
        ]);

        $fresh = $account->fresh();

        $this->assertSame('disconnected', $fresh->status);
        $this->assertSame('EXPIRED', $fresh->external_status);
    }
}
