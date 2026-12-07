<?php

namespace Tests\Feature\Instagram;

use App\Exceptions\Publishing\ComposioConnectionException;
use App\Models\InstagramAccount;
use App\Models\User;
use App\Services\Instagram\InstagramAccountLifecycleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * ACC-03 §Testing 1–12 — lifecycle koneksi akun Instagram.
 *
 * Seluruh HTTP Composio di-fake. Tidak ada test yang bergantung pada API live.
 */
class InstagramAccountLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('services.composio.api_key', 'test_key_123');
        Config::set('services.composio.base_url', 'https://backend.composio.dev');
        Config::set('services.composio.connected_account_id', 'ca_global_default');
        Config::set('services.composio.user_id', 'pg-test-user');
        Config::set('services.composio.tool_version', '20260915_00');
        Config::set('services.composio.auth_config_id', 'ac_instagram_1');

        $this->admin = User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);
    }

    private function lifecycle(): InstagramAccountLifecycleService
    {
        return app(InstagramAccountLifecycleService::class);
    }

    /**
     * Fake respons Composio untuk satu siklus connect→verify yang sukses.
     */
    private function fakeConnectAndVerify(string $connectedAccountId = 'ca_new_account'): void
    {
        Http::fake([
            '*/api/v3.1/connected_accounts/link' => Http::response([
                'link_token' => 'ln_token',
                'redirect_url' => 'https://connect.composio.dev/link/ln_token',
                'expires_at' => '2026-10-07T10:00:00Z',
                'connected_account_id' => $connectedAccountId,
            ], 201),
            "*/api/v3.1/connected_accounts/{$connectedAccountId}" => Http::response([
                'id' => $connectedAccountId,
                'status' => 'ACTIVE',
            ], 200),
            '*/api/v3.1/tools/execute/INSTAGRAM_GET_USER_INFO' => Http::response([
                'successful' => true,
                'data' => ['id' => '17841400000000001', 'username' => 'simkonten.id'],
            ], 200),
        ]);
    }

    /**
     * Jalankan satu siklus penuh connect → complete (ACC-05).
     *
     * Sejak ACC-05 §2 baris akun TIDAK dibuat oleh `connect()`; ia lahir saat
     * `completeConnection()` berhasil memverifikasi identitas.
     */
    private function connectAndComplete(): array
    {
        $session = $this->lifecycle()->connect($this->admin);

        return $this->lifecycle()->completeConnection(
            $this->admin,
            $session['connected_account_id']
        );
    }

    /*
    |--------------------------------------------------------------------------
    | 1–2. CONNECT success / failure
    |--------------------------------------------------------------------------
    */

    public function test_connect_starts_a_session_without_persisting_an_account(): void
    {
        $this->fakeConnectAndVerify();

        $session = $this->lifecycle()->connect($this->admin);

        // ACC-05 §2: identitas belum diketahui, jadi belum ada akun permanen.
        $this->assertSame('https://connect.composio.dev/link/ln_token', $session['redirect_url']);
        $this->assertSame('ca_new_account', $session['connected_account_id']);
        $this->assertSame(0, InstagramAccount::query()->count());
    }

    public function test_completion_creates_the_local_account_after_identity_is_verified(): void
    {
        $this->fakeConnectAndVerify();

        $result = $this->connectAndComplete();

        $this->assertInstanceOf(InstagramAccount::class, $result['account']);
        $this->assertTrue($result['created']);
        $this->assertSame('ca_new_account', $result['account']->connected_account_id);
        $this->assertSame($this->admin->id, $result['account']->user_id);
        $this->assertSame('17841400000000001', $result['account']->ig_user_id);
    }

    public function test_connect_does_not_mark_account_connected_before_verification(): void
    {
        $this->fakeConnectAndVerify();

        $session = $this->lifecycle()->connect($this->admin);

        // "HTTP success" pada pembuatan sesi bukan bukti koneksi selesai — dan
        // sejak ACC-05 §2 juga bukan alasan membuat baris akun.
        $this->assertSame(0, InstagramAccount::query()->count());
        $this->assertNotNull($session['connected_account_id']);
    }

    public function test_connect_failure_when_composio_errors(): void
    {
        Http::fake([
            '*/api/v3.1/connected_accounts/link' => Http::response(['error' => 'Invalid auth config'], 400),
        ]);

        $this->expectException(ComposioConnectionException::class);

        $this->lifecycle()->connect($this->admin);
    }

    public function test_connect_failure_when_no_connected_account_id_returned(): void
    {
        Http::fake([
            '*/api/v3.1/connected_accounts/link' => Http::response([
                'link_token' => 'ln_token',
                'redirect_url' => 'https://connect.composio.dev/link/ln_token',
            ], 201),
        ]);

        try {
            $this->lifecycle()->connect($this->admin);
            $this->fail('Expected ComposioConnectionException.');
        } catch (ComposioConnectionException $e) {
            $this->assertSame(ComposioConnectionException::REASON_API_ERROR, $e->reason);
        }

        $this->assertSame(0, InstagramAccount::query()->count());
    }

    public function test_completion_rejects_a_connection_that_is_not_active(): void
    {
        Http::fake([
            '*/api/v3.1/connected_accounts/ca_not_active' => Http::response([
                'id' => 'ca_not_active',
                'status' => 'EXPIRED',
            ], 200),
        ]);

        try {
            $this->lifecycle()->completeConnection($this->admin, 'ca_not_active');
            $this->fail('Expected ComposioConnectionException.');
        } catch (ComposioConnectionException $e) {
            $this->assertSame(ComposioConnectionException::REASON_INVALID, $e->reason);
        }

        // Koneksi yang belum aktif tidak boleh menghasilkan akun apa pun.
        $this->assertSame(0, InstagramAccount::query()->count());
    }

    public function test_completion_failure_when_identity_cannot_be_resolved(): void
    {
        Http::fake([
            '*/api/v3.1/connected_accounts/ca_no_identity_yet' => Http::response([
                'id' => 'ca_no_identity_yet',
                'status' => 'ACTIVE',
            ], 200),
            '*/api/v3.1/tools/execute/INSTAGRAM_GET_USER_INFO' => Http::response([
                'successful' => true,
                'data' => [],
            ], 200),
        ]);

        try {
            $this->lifecycle()->completeConnection($this->admin, 'ca_no_identity_yet');
            $this->fail('Expected ComposioConnectionException.');
        } catch (ComposioConnectionException $e) {
            $this->assertSame(ComposioConnectionException::REASON_IDENTITY_UNRESOLVED, $e->reason);
        }

        // ACC-05 §2: identitas tidak terverifikasi → TIDAK ada baris permanen,
        // sehingga tidak ada lagi "Akun belum terverifikasi" di daftar.
        $this->assertSame(0, InstagramAccount::query()->count());
    }

    public function test_connecting_the_same_identity_twice_reuses_the_same_local_account(): void
    {
        // Seluruh stub didaftarkan dalam SATU Http::fake(): pemanggilan fake()
        // berikutnya menggabungkan stub dan stub yang lebih dulu terdaftar
        // menang, sehingga stub kedua tidak akan pernah terpakai.
        Http::fake([
            '*/api/v3.1/connected_accounts/link' => Http::sequence()
                ->push([
                    'connected_account_id' => 'ca_new_account',
                    'redirect_url' => 'https://connect.composio.dev/link/ln_token',
                ], 201)
                // Percobaan Connect kedua: Composio membuat connection BARU
                // untuk identitas yang sama — inilah sumber duplikat sebelumnya.
                ->push([
                    'connected_account_id' => 'ca_second_attempt',
                    'redirect_url' => 'https://connect.composio.dev/link/ln_9',
                ], 201),
            '*/api/v3.1/connected_accounts/ca_new_account' => Http::response([
                'id' => 'ca_new_account',
                'status' => 'ACTIVE',
            ], 200),
            '*/api/v3.1/connected_accounts/ca_second_attempt/revoke' => Http::response([
                'status' => 'REVOKED',
            ], 200),
            '*/api/v3.1/connected_accounts/ca_second_attempt' => Http::response([
                'id' => 'ca_second_attempt',
                'status' => 'ACTIVE',
            ], 200),
            '*/api/v3.1/tools/execute/INSTAGRAM_GET_USER_INFO' => Http::response([
                'successful' => true,
                'data' => ['id' => '17841400000000001', 'username' => 'simkonten.id'],
            ], 200),
        ]);

        $first = $this->connectAndComplete();

        $session = $this->lifecycle()->connect($this->admin);
        $second = $this->lifecycle()->completeConnection(
            $this->admin,
            $session['connected_account_id']
        );

        // LOCAL ID TETAP: tidak ada baris kedua, dan hanya satu akun tersisa.
        $this->assertFalse($second['created']);
        $this->assertTrue($second['reused']);
        $this->assertSame($first['account']->id, $second['account']->id);
        $this->assertSame(1, InstagramAccount::query()->count());

        // Reference lama dipertahankan karena barisnya masih CONNECTED...
        $this->assertSame('ca_new_account', $second['account']->connected_account_id);

        // ...dan connection baru yang terbukti duplikat dicabut lewat revoke
        // (bukan DELETE, sesuai ACC-05 §5).
        $this->assertSame('ca_second_attempt', $second['revoked_reference']);
        Http::assertSent(fn ($request) => $request->method() === 'POST'
            && str_contains($request->url(), '/connected_accounts/ca_second_attempt/revoke'));
        Http::assertNotSent(fn ($request) => $request->method() === 'DELETE');
    }

    public function test_reconnecting_a_disconnected_identity_reactivates_the_existing_row(): void
    {
        $account = InstagramAccount::factory()->disconnected()->create([
            'user_id' => $this->admin->id,
            'connected_account_id' => 'ca_dead_reference',
            'ig_user_id' => '17841400000000001',
            'username' => 'simkonten.id',
        ]);

        $accountId = $account->id;

        Http::fake([
            '*/api/v3.1/connected_accounts/link' => Http::response([
                'connected_account_id' => 'ca_fresh_reference',
                'redirect_url' => 'https://connect.composio.dev/link/ln_10',
            ], 201),
            '*/api/v3.1/connected_accounts/ca_fresh_reference' => Http::response([
                'id' => 'ca_fresh_reference',
                'status' => 'ACTIVE',
            ], 200),
            '*/api/v3.1/tools/execute/INSTAGRAM_GET_USER_INFO' => Http::response([
                'successful' => true,
                'data' => ['id' => '17841400000000001', 'username' => 'simkonten.id'],
            ], 200),
        ]);

        $session = $this->lifecycle()->connect($this->admin);
        $result = $this->lifecycle()->completeConnection(
            $this->admin,
            $session['connected_account_id']
        );

        // §4: baris disconnected diaktifkan kembali, bukan dibuat baris baru.
        $this->assertSame($accountId, $result['account']->id);
        $this->assertTrue($result['account']->isConnected());
        $this->assertSame(1, InstagramAccount::query()->count());

        // Reference lama sudah mati, jadi reference terbaru yang dipakai.
        $this->assertSame('ca_fresh_reference', $result['account']->connected_account_id);
        $this->assertTrue($result['adopted_reference']);
        $this->assertNull($result['revoked_reference']);
    }

    public function test_completion_rejects_a_reference_owned_by_another_user(): void
    {
        $other = User::factory()->create(['role' => User::ROLE_ADMIN, 'is_active' => true]);

        InstagramAccount::factory()->create([
            'user_id' => $other->id,
            'connected_account_id' => 'ca_taken_by_other',
            'ig_user_id' => '17841400000000099',
            'username' => 'milik.orang.lain',
        ]);

        Http::fake([
            '*/api/v3.1/connected_accounts/ca_taken_by_other' => Http::response([
                'id' => 'ca_taken_by_other',
                'status' => 'ACTIVE',
            ], 200),
            '*/api/v3.1/tools/execute/INSTAGRAM_GET_USER_INFO' => Http::response([
                'successful' => true,
                'data' => ['id' => '17841400000000001', 'username' => 'simkonten.id'],
            ], 200),
        ]);

        // Reference milik user lain tidak boleh diambil alih, dan akun user lain
        // tidak boleh tersentuh.
        $this->expectException(ComposioConnectionException::class);

        $this->lifecycle()->completeConnection($this->admin, 'ca_taken_by_other');
    }

    /*
    |--------------------------------------------------------------------------
    | 5–6. Identity resolution
    |--------------------------------------------------------------------------
    */

    public function test_verify_resolves_identity_and_marks_connected(): void
    {
        $this->fakeConnectAndVerify();

        $account = $this->connectAndComplete()['account'];
        $verified = $this->lifecycle()->verify($account);

        $this->assertTrue($verified->isConnected());
        $this->assertSame('17841400000000001', $verified->ig_user_id);
        $this->assertSame('simkonten.id', $verified->username);
        $this->assertNotNull($verified->last_verified_at);
        $this->assertSame('ACTIVE', $verified->external_status);
    }

    public function test_identity_can_be_resolved_from_string_data_shape(): void
    {
        // ACC-01 TBD #3: dokumentasi menyatakan `data` bertipe string dan tanpa
        // contoh JSON. Bentuk string harus tetap dapat diresolusi.
        Http::fake([
            '*/api/v3.1/connected_accounts/ca_string_shape' => Http::response([
                'id' => 'ca_string_shape',
                'status' => 'ACTIVE',
            ], 200),
            '*/api/v3.1/tools/execute/INSTAGRAM_GET_USER_INFO' => Http::response([
                'successful' => true,
                'data' => '17841400000000009',
            ], 200),
        ]);

        $account = InstagramAccount::factory()->create([
            'user_id' => $this->admin->id,
            'connected_account_id' => 'ca_string_shape',
        ]);

        $verified = $this->lifecycle()->verify($account);

        $this->assertTrue($verified->isConnected());
        $this->assertSame('17841400000000009', $verified->ig_user_id);
    }

    public function test_identity_resolution_failure_marks_account_error(): void
    {
        Http::fake([
            '*/api/v3.1/connected_accounts/ca_no_identity' => Http::response([
                'id' => 'ca_no_identity',
                'status' => 'ACTIVE',
            ], 200),
            // HTTP sukses, tetapi tidak memuat identitas apa pun.
            '*/api/v3.1/tools/execute/INSTAGRAM_GET_USER_INFO' => Http::response([
                'successful' => true,
                'data' => [],
            ], 200),
        ]);

        // Akun belum pernah punya identitas, sehingga kegagalan resolusi
        // meninggalkannya tanpa identitas.
        $account = InstagramAccount::factory()->unverified()->create([
            'user_id' => $this->admin->id,
            'connected_account_id' => 'ca_no_identity',
        ]);

        $verified = $this->lifecycle()->verify($account);

        // Connection OK tetapi identity gagal → ERROR eksplisit, bukan CONNECTED.
        $this->assertTrue($verified->isError());
        $this->assertNull($verified->ig_user_id);
        $this->assertNull($verified->last_verified_at);
        $this->assertNotNull($verified->last_error);
    }

    public function test_identity_resolution_failure_does_not_treat_stale_identity_as_verified(): void
    {
        Http::fake([
            '*/api/v3.1/connected_accounts/ca_stale' => Http::response([
                'id' => 'ca_stale',
                'status' => 'ACTIVE',
            ], 200),
            '*/api/v3.1/tools/execute/INSTAGRAM_GET_USER_INFO' => Http::response([
                'successful' => true,
                'data' => [],
            ], 200),
        ]);

        // Akun sudah punya identitas dari verifikasi sebelumnya.
        $account = InstagramAccount::factory()->create([
            'user_id' => $this->admin->id,
            'connected_account_id' => 'ca_stale',
            'ig_user_id' => '17841400000000001',
            'username' => 'simkonten.id',
            'last_verified_at' => now()->subDay(),
        ]);

        $verified = $this->lifecycle()->verify($account);

        // Identitas lama dipertahankan sebagai informasi terakhir yang diketahui,
        // TETAPI akun tidak boleh dianggap terhubung: status lokal menjadi ERROR
        // sehingga identitas lama tidak dapat dipakai untuk operasi apa pun.
        $this->assertTrue($verified->isError());
        $this->assertFalse($verified->isConnected());
        $this->assertSame('17841400000000001', $verified->ig_user_id);
    }

    /*
    |--------------------------------------------------------------------------
    | 4. Verify failure
    |--------------------------------------------------------------------------
    */

    public function test_verify_marks_error_when_connected_account_missing(): void
    {
        Http::fake([
            '*/api/v3.1/connected_accounts/ca_gone' => Http::response(['error' => 'Not found'], 404),
        ]);

        $account = InstagramAccount::factory()->create([
            'user_id' => $this->admin->id,
            'connected_account_id' => 'ca_gone',
        ]);

        $verified = $this->lifecycle()->verify($account);

        $this->assertTrue($verified->isError());
        $this->assertStringContainsString('tidak ditemukan', (string) $verified->last_error);
    }

    public function test_verify_marks_disconnected_when_external_status_not_active(): void
    {
        // ACC-01 TBD #7: enum lengkap status tidak terkonfirmasi. Status non-ACTIVE
        // diperlakukan sebagai belum dapat dipakai, dan status eksternalnya dicatat.
        Http::fake([
            '*/api/v3.1/connected_accounts/ca_expired' => Http::response([
                'id' => 'ca_expired',
                'status' => 'EXPIRED',
            ], 200),
        ]);

        $account = InstagramAccount::factory()->create([
            'user_id' => $this->admin->id,
            'connected_account_id' => 'ca_expired',
        ]);

        $verified = $this->lifecycle()->verify($account);

        $this->assertFalse($verified->isConnected());
        $this->assertTrue($verified->isDisconnected());
        $this->assertSame('EXPIRED', $verified->external_status);
    }

    public function test_verify_failure_sanitizes_api_key_in_last_error(): void
    {
        Http::fake([
            '*/api/v3.1/connected_accounts/ca_leak' => Http::response([
                'error' => 'rejected test_key_123',
            ], 500),
        ]);

        $account = InstagramAccount::factory()->create([
            'user_id' => $this->admin->id,
            'connected_account_id' => 'ca_leak',
        ]);

        $verified = $this->lifecycle()->verify($account);

        $this->assertStringNotContainsString('test_key_123', (string) $verified->last_error);
        $this->assertStringContainsString('[REDACTED]', (string) $verified->last_error);
    }

    /*
    |--------------------------------------------------------------------------
    | 7–10. RECONNECT
    |--------------------------------------------------------------------------
    */

    public function test_reconnect_replaces_connected_account_id(): void
    {
        $account = InstagramAccount::factory()->create([
            'user_id' => $this->admin->id,
            'connected_account_id' => 'ca_before',
            'ig_user_id' => '17841400000000001',
            'username' => 'simkonten.id',
            'status' => InstagramAccount::STATUS_CONNECTED,
        ]);

        Http::fake([
            '*/api/v3.1/connected_accounts/link' => Http::response([
                'connected_account_id' => 'ca_after',
                'redirect_url' => 'https://connect.composio.dev/link/ln_2',
            ], 201),
        ]);

        $result = $this->lifecycle()->reconnect($account, $this->admin);

        $this->assertSame('ca_after', $result['account']->connected_account_id);
        $this->assertTrue($result['reference_changed']);
    }

    public function test_reconnect_keeps_same_local_account_and_owner(): void
    {
        $account = InstagramAccount::factory()->create([
            'user_id' => $this->admin->id,
            'connected_account_id' => 'ca_before',
            'ig_user_id' => '17841400000000001',
            'username' => 'simkonten.id',
        ]);

        $accountId = $account->id;

        Http::fake([
            '*/api/v3.1/connected_accounts/link' => Http::response([
                'connected_account_id' => 'ca_after',
                'redirect_url' => 'https://connect.composio.dev/link/ln_2',
            ], 201),
        ]);

        $result = $this->lifecycle()->reconnect($account, $this->admin);

        // Entity lokal yang sama, bukan baris baru.
        $this->assertSame($accountId, $result['account']->id);
        $this->assertSame($this->admin->id, $result['account']->user_id);
    }

    public function test_reconnect_does_not_create_duplicate_local_account(): void
    {
        $account = InstagramAccount::factory()->create([
            'user_id' => $this->admin->id,
            'connected_account_id' => 'ca_before',
        ]);

        Http::fake([
            '*/api/v3.1/connected_accounts/link' => Http::response([
                'connected_account_id' => 'ca_after',
                'redirect_url' => 'https://connect.composio.dev/link/ln_2',
            ], 201),
        ]);

        $this->lifecycle()->reconnect($account, $this->admin);

        $this->assertSame(1, InstagramAccount::query()->count());
    }

    public function test_reconnect_keeps_identity_but_requires_reverification(): void
    {
        $account = InstagramAccount::factory()->create([
            'user_id' => $this->admin->id,
            'connected_account_id' => 'ca_before',
            'ig_user_id' => '17841400000000001',
            'username' => 'simkonten.id',
        ]);

        Http::fake([
            '*/api/v3.1/connected_accounts/link' => Http::response([
                'connected_account_id' => 'ca_after',
                'redirect_url' => 'https://connect.composio.dev/link/ln_2',
            ], 201),
        ]);

        $result = $this->lifecycle()->reconnect($account, $this->admin);

        // Identitas lama dipertahankan (tidak dihapus)...
        $this->assertSame('17841400000000001', $result['account']->ig_user_id);
        $this->assertSame('simkonten.id', $result['account']->username);

        // ...tetapi verifikasi dianggap kadaluarsa sampai verify() dijalankan.
        $this->assertNull($result['account']->last_verified_at);
    }

    public function test_reconnect_rejects_reference_owned_by_another_account(): void
    {
        $other = User::factory()->create(['role' => User::ROLE_ADMIN, 'is_active' => true]);

        InstagramAccount::factory()->create([
            'user_id' => $other->id,
            'connected_account_id' => 'ca_taken_by_other',
        ]);

        $account = InstagramAccount::factory()->create([
            'user_id' => $this->admin->id,
            'connected_account_id' => 'ca_mine',
        ]);

        Http::fake([
            '*/api/v3.1/connected_accounts/link' => Http::response([
                'connected_account_id' => 'ca_taken_by_other',
                'redirect_url' => 'https://connect.composio.dev/link/ln_3',
            ], 201),
        ]);

        $this->expectException(ComposioConnectionException::class);

        $this->lifecycle()->reconnect($account, $this->admin);
    }

    public function test_reconnect_rejects_account_not_owned_by_user(): void
    {
        $other = User::factory()->create(['role' => User::ROLE_ADMIN, 'is_active' => true]);

        $account = InstagramAccount::factory()->create([
            'user_id' => $other->id,
            'connected_account_id' => 'ca_not_mine',
        ]);

        $this->expectException(ComposioConnectionException::class);

        $this->lifecycle()->reconnect($account, $this->admin);
    }

    public function test_reconnect_failure_when_link_errors(): void
    {
        $account = InstagramAccount::factory()->create([
            'user_id' => $this->admin->id,
            'connected_account_id' => 'ca_before',
        ]);

        Http::fake([
            '*/api/v3.1/connected_accounts/link' => Http::response(['error' => 'boom'], 500),
        ]);

        $this->expectException(ComposioConnectionException::class);

        $this->lifecycle()->reconnect($account, $this->admin);
    }

    /*
    |--------------------------------------------------------------------------
    | 11–12. DISCONNECT
    |--------------------------------------------------------------------------
    */

    public function test_disconnect_only_changes_local_state_by_default(): void
    {
        Http::fake(); // tidak ada request yang diharapkan

        $account = InstagramAccount::factory()->connected()->create([
            'user_id' => $this->admin->id,
            'connected_account_id' => 'ca_still_there',
        ]);

        $result = $this->lifecycle()->disconnect($account);

        $this->assertTrue($result->isDisconnected());

        // Baris tetap ada, dan koneksi Composio tidak disentuh sama sekali.
        $this->assertDatabaseHas('instagram_accounts', [
            'id' => $account->id,
            'connected_account_id' => 'ca_still_there',
        ]);
        Http::assertNothingSent();
    }

    public function test_disconnect_with_revoke_calls_revoke_and_keeps_reference(): void
    {
        Http::fake([
            '*/api/v3.1/connected_accounts/ca_revoke/revoke' => Http::response(['status' => 'REVOKED'], 200),
        ]);

        $account = InstagramAccount::factory()->connected()->create([
            'user_id' => $this->admin->id,
            'connected_account_id' => 'ca_revoke',
        ]);

        $result = $this->lifecycle()->disconnect($account, revoke: true);

        $this->assertTrue($result->isDisconnected());
        $this->assertSame('REVOKED', $result->external_status);

        // Revoke mempertahankan record/reference.
        $this->assertDatabaseHas('instagram_accounts', [
            'id' => $account->id,
            'connected_account_id' => 'ca_revoke',
        ]);
    }

    public function test_disconnect_with_delete_removes_external_record(): void
    {
        Http::fake([
            '*/api/v3.1/connected_accounts/ca_delete' => Http::response([], 200),
        ]);

        $account = InstagramAccount::factory()->connected()->create([
            'user_id' => $this->admin->id,
            'connected_account_id' => 'ca_delete',
        ]);

        $this->lifecycle()->disconnect($account, delete: true);

        Http::assertSent(fn ($request) => $request->method() === 'DELETE'
            && ! str_contains($request->url(), 'revoke_on_delete'));
    }

    public function test_disconnect_external_failure_leaves_local_state_unchanged(): void
    {
        Http::fake([
            '*/api/v3.1/connected_accounts/ca_fail_revoke/revoke' => Http::response(['error' => 'nope'], 500),
        ]);

        $account = InstagramAccount::factory()->connected()->create([
            'user_id' => $this->admin->id,
            'connected_account_id' => 'ca_fail_revoke',
        ]);

        try {
            $this->lifecycle()->disconnect($account, revoke: true);
            $this->fail('Expected ComposioConnectionException.');
        } catch (ComposioConnectionException) {
            // Status lokal TIDAK diubah saat operasi eksternal gagal.
            $this->assertTrue($account->fresh()->isConnected());
        }
    }

    public function test_disconnect_rejects_revoke_and_delete_together(): void
    {
        $account = InstagramAccount::factory()->connected()->create([
            'user_id' => $this->admin->id,
            'connected_account_id' => 'ca_both',
        ]);

        $this->expectException(ComposioConnectionException::class);

        $this->lifecycle()->disconnect($account, revoke: true, delete: true);
    }

    /*
    |--------------------------------------------------------------------------
    | ERROR RECOVERY
    |--------------------------------------------------------------------------
    */

    public function test_recover_moves_account_from_error_to_connected_when_verify_succeeds(): void
    {
        Http::fake([
            '*/api/v3.1/connected_accounts/ca_recover' => Http::response([
                'id' => 'ca_recover',
                'status' => 'ACTIVE',
            ], 200),
            '*/api/v3.1/tools/execute/INSTAGRAM_GET_USER_INFO' => Http::response([
                'successful' => true,
                'data' => ['id' => '17841400000000001', 'username' => 'simkonten.id'],
            ], 200),
        ]);

        $account = InstagramAccount::factory()->errored()->create([
            'user_id' => $this->admin->id,
            'connected_account_id' => 'ca_recover',
        ]);

        $recovered = $this->lifecycle()->recover($account);

        $this->assertTrue($recovered->isConnected());
        $this->assertNull($recovered->last_error);
    }

    /*
    |--------------------------------------------------------------------------
    | Auth config resolution
    |--------------------------------------------------------------------------
    */

    public function test_configured_auth_config_id_is_used_without_lookup(): void
    {
        $this->fakeConnectAndVerify();

        $this->lifecycle()->connect($this->admin);

        // auth_config_id dikonfigurasi → tidak perlu list/create auth config.
        Http::assertNotSent(fn ($request) => str_contains($request->url(), '/api/v3.1/auth_configs'));
    }

    public function test_auth_config_is_discovered_when_not_configured(): void
    {
        Config::set('services.composio.auth_config_id', null);

        Http::fake([
            '*/api/v3.1/auth_configs*' => Http::response(['items' => [['id' => 'ac_discovered']]], 200),
            '*/api/v3.1/connected_accounts/link' => Http::response([
                'connected_account_id' => 'ca_discovered',
                'redirect_url' => 'https://connect.composio.dev/link/ln_4',
            ], 201),
        ]);

        $this->lifecycle()->connect($this->admin);

        Http::assertSent(function ($request) {
            return str_contains($request->url(), '/api/v3.1/connected_accounts/link')
                && $request->data()['auth_config_id'] === 'ac_discovered';
        });
    }

    public function test_auth_config_is_created_when_none_exists(): void
    {
        Config::set('services.composio.auth_config_id', null);

        Http::fake([
            '*/api/v3.1/auth_configs*' => Http::sequence()
                ->push(['items' => []], 200)
                ->push(['auth_config' => ['id' => 'ac_created']], 201),
            '*/api/v3.1/connected_accounts/link' => Http::response([
                'connected_account_id' => 'ca_created',
                'redirect_url' => 'https://connect.composio.dev/link/ln_5',
            ], 201),
        ]);

        $this->lifecycle()->connect($this->admin);

        Http::assertSent(function ($request) {
            return str_contains($request->url(), '/api/v3.1/connected_accounts/link')
                && $request->data()['auth_config_id'] === 'ac_created';
        });
    }
}
