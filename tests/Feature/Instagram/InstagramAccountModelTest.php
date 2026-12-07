<?php

namespace Tests\Feature\Instagram;

use App\Models\InstagramAccount;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ACC-02 §10 — Model InstagramAccount.
 */
class InstagramAccountModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_instagram_account_can_be_created(): void
    {
        $account = InstagramAccount::create([
            'user_id' => User::factory()->create()->id,
            'connected_account_id' => 'ca_wHj8IJb0KD8W',
            'status' => InstagramAccount::STATUS_DISCONNECTED,
        ]);

        $this->assertDatabaseHas('instagram_accounts', [
            'id' => $account->id,
            'connected_account_id' => 'ca_wHj8IJb0KD8W',
            'status' => 'disconnected',
        ]);

        $this->assertNotNull($account->created_at);
        $this->assertNotNull($account->updated_at);
    }

    public function test_instagram_account_has_an_owner(): void
    {
        $user = User::factory()->create();

        $account = InstagramAccount::factory()->create(['user_id' => $user->id]);

        $this->assertInstanceOf(User::class, $account->user);
        $this->assertSame($user->id, $account->user->id);
    }

    public function test_one_user_can_own_multiple_instagram_accounts(): void
    {
        $user = User::factory()->create();

        InstagramAccount::factory()->count(3)->create(['user_id' => $user->id]);

        $this->assertCount(3, $user->instagramAccounts);
    }

    public function test_instagram_accounts_of_different_users_are_not_mixed(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();

        InstagramAccount::factory()->count(2)->create(['user_id' => $userA->id]);
        InstagramAccount::factory()->create(['user_id' => $userB->id]);

        $this->assertCount(2, $userA->instagramAccounts);
        $this->assertCount(1, $userB->instagramAccounts);
    }

    public function test_connected_account_id_must_be_unique(): void
    {
        InstagramAccount::factory()->create(['connected_account_id' => 'ca_duplicate']);

        $this->expectException(QueryException::class);

        InstagramAccount::factory()->create(['connected_account_id' => 'ca_duplicate']);
    }

    public function test_same_ig_user_id_cannot_appear_twice_as_an_active_account(): void
    {
        // ACC-05 §1: `user_id` + `ig_user_id` adalah identitas unik. Baris kedua
        // dengan identitas yang sama untuk user yang SAMA ditolak selagi baris
        // pertama masih aktif.
        $user = User::factory()->create();

        InstagramAccount::factory()->create([
            'user_id' => $user->id,
            'ig_user_id' => '17841400000000001',
        ]);

        $this->expectException(QueryException::class);

        InstagramAccount::factory()->create([
            'user_id' => $user->id,
            'ig_user_id' => '17841400000000001',
        ]);
    }

    public function test_same_ig_user_id_may_repeat_once_the_earlier_row_is_superseded(): void
    {
        // Riwayat tetap boleh ada: baris yang sudah digantikan tidak menempati
        // identitas aktif, sehingga akun baru untuk identitas itu tetap dapat
        // dibuat (ACC-05 §6 — Disconnect/supersede mempertahankan history).
        $user = User::factory()->create();

        $old = InstagramAccount::factory()->disconnected()->create([
            'user_id' => $user->id,
            'ig_user_id' => '17841400000000001',
        ]);

        $old->update([
            'superseded_at' => now(),
            'superseded_reason' => InstagramAccount::SUPERSEDED_DUPLICATE_IDENTITY,
        ]);

        $new = InstagramAccount::factory()->create([
            'user_id' => $user->id,
            'ig_user_id' => '17841400000000001',
        ]);

        $this->assertSame(
            2,
            InstagramAccount::query()->where('ig_user_id', '17841400000000001')->count()
        );

        // Hanya satu yang dianggap akun aktif.
        $this->assertSame(
            1,
            InstagramAccount::query()->where('ig_user_id', '17841400000000001')->active()->count()
        );

        // Baris lama masih ada — tidak ada data yang hilang.
        $this->assertTrue($old->fresh()->isSuperseded());
        $this->assertFalse($new->fresh()->isSuperseded());
    }

    public function test_different_users_may_each_own_the_same_ig_user_id(): void
    {
        // Identitas unik berlaku PER USER, bukan global: isolasi antar-user
        // (ACC-03/ACC-04) tidak diubah oleh ACC-05.
        $first = User::factory()->create();
        $second = User::factory()->create();

        InstagramAccount::factory()->connected()->create([
            'user_id' => $first->id,
            'ig_user_id' => '38603084786005293',
        ]);

        InstagramAccount::factory()->connected()->create([
            'user_id' => $second->id,
            'ig_user_id' => '38603084786005293',
        ]);

        $this->assertSame(
            2,
            InstagramAccount::query()->where('ig_user_id', '38603084786005293')->count()
        );
    }

    public function test_active_scope_excludes_rows_without_identity(): void
    {
        // Baris tanpa identitas adalah sisa percobaan OAuth, bukan akun
        // (ACC-05 §2 dan §9) — ia tidak boleh muncul di daftar.
        $user = User::factory()->create();

        InstagramAccount::factory()->disconnected()->unverified()->create(['user_id' => $user->id]);
        InstagramAccount::factory()->connected()->create([
            'user_id' => $user->id,
            'ig_user_id' => '17841400000000077',
        ]);

        $active = InstagramAccount::query()->where('user_id', $user->id)->active()->get();

        $this->assertCount(1, $active);
        $this->assertSame('17841400000000077', $active->first()->ig_user_id);
    }

    public function test_owner_is_required(): void
    {
        $this->expectException(QueryException::class);

        InstagramAccount::create([
            'connected_account_id' => 'ca_without_owner',
            'status' => InstagramAccount::STATUS_DISCONNECTED,
        ]);
    }

    public function test_deleting_owner_is_restricted_while_account_exists(): void
    {
        $user = User::factory()->create();
        InstagramAccount::factory()->create(['user_id' => $user->id]);

        $this->expectException(QueryException::class);

        $user->delete();
    }
}
