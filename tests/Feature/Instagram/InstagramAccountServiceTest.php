<?php

namespace Tests\Feature\Instagram;

use App\Models\InstagramAccount;
use App\Models\User;
use App\Services\Instagram\InstagramAccountService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ACC-02 §9/§10 — Service boundary account management.
 *
 * Service ini TIDAK memanggil Composio; identitas dan status eksternal
 * diberikan sebagai argumen. Karena itu seluruh test berjalan tanpa HTTP fake.
 */
class InstagramAccountServiceTest extends TestCase
{
    use RefreshDatabase;

    private InstagramAccountService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(InstagramAccountService::class);
    }

    public function test_create_mapping_stores_connected_account_id(): void
    {
        $user = User::factory()->create();

        $account = $this->service->createMapping($user, 'ca_wHj8IJb0KD8W');

        $this->assertDatabaseHas('instagram_accounts', [
            'id' => $account->id,
            'user_id' => $user->id,
            'connected_account_id' => 'ca_wHj8IJb0KD8W',
            'status' => InstagramAccount::STATUS_DISCONNECTED,
        ]);
    }

    public function test_create_mapping_starts_without_identity(): void
    {
        $account = $this->service->createMapping(User::factory()->create(), 'ca_fresh');

        $this->assertNull($account->ig_user_id);
        $this->assertNull($account->username);
        $this->assertNull($account->last_verified_at);
    }

    public function test_find_by_connected_account_id(): void
    {
        $account = InstagramAccount::factory()->create([
            'connected_account_id' => 'ca_lookup_me',
        ]);

        $found = $this->service->findByConnectedAccountId('ca_lookup_me');

        $this->assertNotNull($found);
        $this->assertSame($account->id, $found->id);
    }

    public function test_find_by_connected_account_id_returns_null_when_absent(): void
    {
        $this->assertNull($this->service->findByConnectedAccountId('ca_does_not_exist'));
    }

    public function test_update_identity_stores_identity_and_verification_time(): void
    {
        $account = InstagramAccount::factory()->unverified()->create();

        $updated = $this->service->updateIdentity($account, '17841400000000001', 'simkonten.id');

        $this->assertSame('17841400000000001', $updated->ig_user_id);
        $this->assertSame('simkonten.id', $updated->username);
        $this->assertNotNull($updated->last_verified_at);

        $this->assertDatabaseHas('instagram_accounts', [
            'id' => $account->id,
            'ig_user_id' => '17841400000000001',
            'username' => 'simkonten.id',
        ]);
    }

    public function test_update_identity_uses_string_identity_without_losing_precision(): void
    {
        // IG user ID adalah ID numerik panjang. Disimpan sebagai string dan
        // harus kembali utuh, bukan sebagai float/int yang bisa terpotong.
        $account = InstagramAccount::factory()->create();

        $this->service->updateIdentity($account, '17841400000000001', 'simkonten.id');

        $this->assertSame('17841400000000001', $account->fresh()->ig_user_id);
    }

    public function test_update_connection_replaces_connected_account_id(): void
    {
        $account = InstagramAccount::factory()->create([
            'connected_account_id' => 'ca_old_reference',
        ]);

        $updated = $this->service->updateConnection($account, 'ca_new_reference');

        $this->assertSame('ca_new_reference', $updated->connected_account_id);

        $this->assertDatabaseHas('instagram_accounts', [
            'id' => $account->id,
            'connected_account_id' => 'ca_new_reference',
        ]);

        $this->assertDatabaseMissing('instagram_accounts', [
            'connected_account_id' => 'ca_old_reference',
        ]);
    }

    public function test_update_connection_keeps_identity_and_owner(): void
    {
        $user = User::factory()->create();
        $account = InstagramAccount::factory()->create([
            'user_id' => $user->id,
            'connected_account_id' => 'ca_before_reconnect',
            'ig_user_id' => '17841400000000001',
            'username' => 'simkonten.id',
        ]);

        $updated = $this->service->updateConnection($account, 'ca_after_reconnect');

        $this->assertSame($user->id, $updated->user_id);
        $this->assertSame('17841400000000001', $updated->ig_user_id);
        $this->assertSame('simkonten.id', $updated->username);
    }

    public function test_update_connection_can_record_external_status(): void
    {
        $account = InstagramAccount::factory()->create();

        $updated = $this->service->updateConnection($account, 'ca_with_state', 'ACTIVE');

        $this->assertSame('ACTIVE', $updated->external_status);
    }

    public function test_update_connection_without_external_status_keeps_existing_value(): void
    {
        $account = InstagramAccount::factory()->create(['external_status' => 'ACTIVE']);

        $updated = $this->service->updateConnection($account, 'ca_no_external_state');

        $this->assertSame('ACTIVE', $updated->external_status);
    }

    public function test_mark_connected_sets_local_status_and_connected_at(): void
    {
        $user = User::factory()->create();
        $account = $this->service->createMapping($user, 'ca_to_connect');

        $connected = $this->service->markConnected($account);

        $this->assertTrue($connected->isConnected());
        $this->assertNotNull($connected->connected_at);
    }

    public function test_mark_connected_preserves_original_connected_at(): void
    {
        $account = InstagramAccount::factory()->create([
            'connected_at' => '2026-09-01 10:00:00',
        ]);

        $connected = $this->service->markConnected($account);

        $this->assertSame('2026-09-01 10:00:00', $connected->connected_at->format('Y-m-d H:i:s'));
    }

    public function test_mark_disconnected_clears_error(): void
    {
        $account = InstagramAccount::factory()->errored()->create();

        $disconnected = $this->service->markDisconnected($account);

        $this->assertTrue($disconnected->isDisconnected());
        $this->assertNull($disconnected->last_error);
    }

    public function test_mark_disconnected_does_not_delete_account(): void
    {
        // ACC-02 §2: keputusan DELETE vs REVOKE di sisi Composio belum final,
        // sehingga operasi ini hanya mengubah status lokal dan baris tetap ada.
        $account = InstagramAccount::factory()->connected()->create();

        $this->service->markDisconnected($account);

        $this->assertDatabaseHas('instagram_accounts', ['id' => $account->id]);
    }

    public function test_mark_error_stores_error_message(): void
    {
        $account = InstagramAccount::factory()->connected()->create();

        $failed = $this->service->markError($account, 'Access token kedaluwarsa');

        $this->assertTrue($failed->isError());
        $this->assertSame('Access token kedaluwarsa', $failed->last_error);
    }

    public function test_accounts_for_returns_only_owned_accounts(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();

        InstagramAccount::factory()->count(2)->create(['user_id' => $userA->id]);
        InstagramAccount::factory()->create(['user_id' => $userB->id]);

        $accounts = $this->service->accountsFor($userA);

        $this->assertCount(2, $accounts);
        $this->assertTrue($accounts->every(fn ($account) => $account->user_id === $userA->id));
    }

    public function test_accounts_for_returns_empty_collection_when_user_has_no_account(): void
    {
        $accounts = $this->service->accountsFor(User::factory()->create());

        $this->assertTrue($accounts->isEmpty());
    }
}
