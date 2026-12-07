<?php

namespace Tests\Feature\Instagram;

use App\Models\InstagramAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * ACC-02 §10 — Status lokal, status eksternal, dan ownership.
 */
class InstagramAccountStatusTest extends TestCase
{
    use RefreshDatabase;

    public function test_account_status_connected(): void
    {
        $account = InstagramAccount::factory()->connected()->create();

        $this->assertTrue($account->isConnected());
        $this->assertFalse($account->isDisconnected());
        $this->assertFalse($account->isError());
    }

    public function test_account_status_disconnected(): void
    {
        $account = InstagramAccount::factory()->disconnected()->create();

        $this->assertTrue($account->isDisconnected());
        $this->assertFalse($account->isConnected());
        $this->assertFalse($account->isError());
    }

    public function test_account_status_error(): void
    {
        $account = InstagramAccount::factory()->errored()->create();

        $this->assertTrue($account->isError());
        $this->assertFalse($account->isConnected());
        $this->assertFalse($account->isDisconnected());
        $this->assertSame('Connection expired', $account->last_error);
    }

    public function test_new_account_defaults_to_disconnected(): void
    {
        $account = InstagramAccount::create([
            'user_id' => User::factory()->create()->id,
            'connected_account_id' => 'ca_default_status',
        ]);

        // `status` tidak diisi; nilai default kolom yang berlaku.
        $this->assertNull($account->status);
        $this->assertSame(InstagramAccount::STATUS_DISCONNECTED, $account->fresh()->status);
    }

    public function test_local_status_and_external_status_are_separate(): void
    {
        // ACC-02 §5: status lokal tidak boleh dianggap selalu identik dengan
        // status koneksi di sisi Composio. Akun bisa saja masih tercatat
        // connected di Composio sementara status lokalnya error.
        $account = InstagramAccount::factory()->create([
            'status' => InstagramAccount::STATUS_ERROR,
            'external_status' => 'ACTIVE',
        ]);

        $this->assertSame(InstagramAccount::STATUS_ERROR, $account->status);
        $this->assertSame('ACTIVE', $account->external_status);
        $this->assertNotSame($account->status, $account->external_status);
    }

    public function test_connected_at_is_cast_to_datetime(): void
    {
        $account = InstagramAccount::factory()->create([
            'connected_at' => '2026-10-01 08:30:00',
        ]);

        $this->assertInstanceOf(Carbon::class, $account->connected_at);
    }

    public function test_last_verified_at_is_cast_to_datetime(): void
    {
        $account = InstagramAccount::factory()->create([
            'last_verified_at' => '2026-10-02 09:00:00',
        ]);

        $this->assertInstanceOf(Carbon::class, $account->last_verified_at);
    }

    public function test_account_cannot_be_accessed_through_another_owner(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();

        $account = InstagramAccount::factory()->create(['user_id' => $owner->id]);

        // Akun milik owner tidak muncul pada relasi user lain...
        $this->assertCount(0, $otherUser->instagramAccounts);

        // ...dan akun tetap menunjuk ke owner aslinya.
        $this->assertSame($owner->id, $account->user_id);
    }
}
