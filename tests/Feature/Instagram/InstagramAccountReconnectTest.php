<?php

namespace Tests\Feature\Instagram;

use App\Models\InstagramAccount;
use App\Models\User;
use App\Services\Instagram\InstagramAccountService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ACC-02 §10 — Reconnect.
 *
 * Evidence ACC-01: reconnect dapat menghasilkan `connected_account_id` baru.
 * Test di kelas ini memastikan model TIDAK memperlakukan `connected_account_id`
 * sebagai identity permanen, dan bahwa identitas Instagram + owner tetap utuh
 * setelah pemetaan koneksi berubah.
 */
class InstagramAccountReconnectTest extends TestCase
{
    use RefreshDatabase;

    private InstagramAccountService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(InstagramAccountService::class);
    }

    public function test_connected_account_id_can_be_replaced(): void
    {
        $account = InstagramAccount::factory()->create([
            'connected_account_id' => 'ca_old_wHj8IJb0KD8W',
        ]);

        $this->service->updateConnection($account, 'ca_new_Zx91KlmQ2pVt');

        $this->assertSame('ca_new_Zx91KlmQ2pVt', $account->fresh()->connected_account_id);
    }

    public function test_reconnect_does_not_change_local_account_identity(): void
    {
        $user = User::factory()->create();

        $account = InstagramAccount::factory()->create([
            'user_id' => $user->id,
            'connected_account_id' => 'ca_old_reference',
            'ig_user_id' => '17841400000000001',
            'username' => 'simkonten.id',
            'status' => InstagramAccount::STATUS_CONNECTED,
        ]);

        $accountId = $account->id;
        $this->service->updateConnection($account, 'ca_new_reference');

        $fresh = $account->fresh();

        // Baris yang sama, bukan baris baru.
        $this->assertSame($accountId, $fresh->id);

        // Identitas Instagram tetap.
        $this->assertSame('17841400000000001', $fresh->ig_user_id);
        $this->assertSame('simkonten.id', $fresh->username);

        // Owner tetap.
        $this->assertSame($user->id, $fresh->user_id);
    }

    public function test_reconnect_sequence_old_to_new_keeps_single_row(): void
    {
        $account = InstagramAccount::factory()->create();

        $this->service->updateConnection($account, 'ca_step_1');
        $this->service->updateConnection($account, 'ca_step_2');
        $this->service->updateConnection($account, 'ca_step_3');

        $this->assertSame(1, InstagramAccount::query()->count());
        $this->assertSame('ca_step_3', $account->fresh()->connected_account_id);
    }

    public function test_old_connected_account_id_is_no_longer_resolvable_after_reconnect(): void
    {
        $account = InstagramAccount::factory()->create([
            'connected_account_id' => 'ca_old_reference',
        ]);

        $this->service->updateConnection($account, 'ca_new_reference');

        // Referensi lama tidak lagi menunjuk ke akun mana pun. Ini berarti
        // pemanggil yang menerima referensi lama HARUS memperlakukannya sebagai
        // belum terpetakan, bukan sebagai identitas akun.
        $this->assertNull($this->service->findByConnectedAccountId('ca_old_reference'));
        $this->assertNotNull($this->service->findByConnectedAccountId('ca_new_reference'));
    }

    public function test_new_connected_account_id_still_cannot_duplicate_another_account(): void
    {
        InstagramAccount::factory()->create(['connected_account_id' => 'ca_taken']);

        $account = InstagramAccount::factory()->create([
            'connected_account_id' => 'ca_mine',
        ]);

        $this->expectException(QueryException::class);

        $this->service->updateConnection($account, 'ca_taken');
    }

    public function test_reconnect_can_move_account_from_error_back_to_connected(): void
    {
        $account = InstagramAccount::factory()->errored()->create([
            'connected_account_id' => 'ca_expired',
        ]);

        $this->service->updateConnection($account, 'ca_reconnected', 'ACTIVE');
        $this->service->markConnected($account, 'ACTIVE');

        $fresh = $account->fresh();

        $this->assertTrue($fresh->isConnected());
        $this->assertSame('ca_reconnected', $fresh->connected_account_id);
        $this->assertSame('ACTIVE', $fresh->external_status);
        $this->assertNull($fresh->last_error);
    }
}
