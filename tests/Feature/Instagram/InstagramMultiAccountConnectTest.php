<?php

namespace Tests\Feature\Instagram;

use App\Models\InstagramAccount;
use App\Models\User;
use App\Services\Instagram\InstagramAccountLifecycleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * FIX-ACC-04 — satu SIMKONTEN user dapat menghubungkan lebih dari satu akun Instagram.
 *
 * Masalah yang diuji (E2E-02): Composio secara default hanya mengizinkan SATU
 * active connection per `user_id` + `auth_config_id`. Menghubungkan akun kedua
 * tanpa `allow_multiple` tidak menghasilkan connected account baru, sehingga
 * database tetap hanya memiliki satu InstagramAccount berstatus connected.
 *
 * Catatan penting soal Http::fake(): pemanggilan berulang MENGGABUNG stub dan
 * stub pertama yang cocok selalu menang, serta `recorded` direset. Karena itu
 * setiap test di sini mendaftarkan SELURUH stub dalam SATU panggilan
 * Http::fake(), memakai Http::sequence() untuk respons berurutan.
 *
 * Seluruh HTTP Composio di-fake; tidak ada test yang menyentuh API live.
 */
class InstagramMultiAccountConnectTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('services.composio.api_key', 'test_key_123');
        Config::set('services.composio.base_url', 'https://backend.composio.dev');
        Config::set('services.composio.connected_account_id', 'ca_global_default');
        Config::set('services.composio.user_id', 'pg-global-should-not-be-used');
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
     * Satu siklus penuh connect → complete untuk seorang user (ACC-05).
     *
     * Sejak ACC-05 §2 `connect()` tidak lagi menulis baris akun; baris lahir saat
     * `completeConnection()` memverifikasi identitas.
     *
     * @return array{account: InstagramAccount, created: bool, reused: bool, adopted_reference: bool, revoked_reference: ?string}
     */
    private function connectAndComplete(User $user): array
    {
        $session = $this->lifecycle()->connect($user);

        return $this->lifecycle()->completeConnection(
            $user,
            $session['connected_account_id']
        );
    }

    /**
     * Daftarkan seluruh stub Composio dalam satu panggilan Http::fake().
     *
     * @param  list<array{reference: string, ig_user_id: string, username: string}>  $accounts
     *                                                                                          Satu entri per siklus connect; urutannya menentukan urutan respons.
     * @param  bool  $withVerify  Sertakan stub detail + identity untuk verify().
     */
    private function fakeComposio(array $accounts, bool $withVerify = true): void
    {
        $linkSequence = Http::sequence();
        $identitySequence = Http::sequence();
        $stubs = [];

        foreach ($accounts as $account) {
            $linkSequence->push([
                'link_token' => "ln_{$account['reference']}",
                'redirect_url' => "https://connect.composio.dev/link/ln_{$account['reference']}",
                'expires_at' => '2026-10-07T10:00:00Z',
                'connected_account_id' => $account['reference'],
            ], 201);

            // Endpoint revoke harus terdaftar SEBELUM pola detail yang lebih
            // umum di bawah, karena stub yang lebih dulu cocok yang menang.
            $stubs["*/api/v3.1/connected_accounts/{$account['reference']}/revoke"] = Http::response([
                'status' => 'REVOKED',
            ], 200);

            // Endpoint detail bersifat per-reference, jadi pola URL-nya unik dan
            // tidak pernah bertabrakan antar akun.
            $stubs["*/api/v3.1/connected_accounts/{$account['reference']}"] = Http::response([
                'id' => $account['reference'],
                'status' => 'ACTIVE',
            ], 200);

            // Identitas diresolusi sekali per akun saat penyelesaian sesi
            // (`completeConnection`). Setelah itu akun sudah CONNECTED, jadi test
            // tidak perlu memanggil verify() lagi.
            $identitySequence->push([
                'successful' => true,
                'data' => [
                    'id' => $account['ig_user_id'],
                    'username' => $account['username'],
                ],
            ], 200);
        }

        $stubs['*/api/v3.1/connected_accounts/link'] = $linkSequence;
        $stubs['*/api/v3.1/tools/execute/INSTAGRAM_GET_USER_INFO'] = $identitySequence;

        Http::fake($stubs);
    }

    /**
     * @return list<array{reference: string, ig_user_id: string, username: string}>
     */
    private function accountFixtures(int $count): array
    {
        $fixtures = [];

        for ($i = 1; $i <= $count; $i++) {
            $fixtures[] = [
                'reference' => "ca_fix_{$i}",
                'ig_user_id' => '1784140000000000'.$i,
                'username' => "fixed.account.{$i}",
            ];
        }

        return $fixtures;
    }

    /**
     * @return list<bool>
     */
    private function sentAllowMultipleValues(): array
    {
        return collect(Http::recorded())
            ->filter(fn (array $pair) => str_contains($pair[0]->url(), '/connected_accounts/link'))
            ->map(fn (array $pair) => $pair[0]->data()['allow_multiple'] ?? false)
            ->values()
            ->all();
    }

    /**
     * @return list<string|null>
     */
    private function sentLinkUserIds(): array
    {
        return collect(Http::recorded())
            ->filter(fn (array $pair) => str_contains($pair[0]->url(), '/connected_accounts/link'))
            ->map(fn (array $pair) => $pair[0]->data()['user_id'] ?? null)
            ->values()
            ->all();
    }

    /*
    |--------------------------------------------------------------------------
    | A. Single-account connect tetap berjalan
    |--------------------------------------------------------------------------
    */

    public function test_single_account_connect_still_works(): void
    {
        $this->fakeComposio($this->accountFixtures(1));

        // Penyelesaian sudah sekaligus memverifikasi koneksi DAN identitas.
        $verified = $this->connectAndComplete($this->admin)['account'];

        $this->assertTrue($verified->isConnected());
        $this->assertSame('ca_fix_1', $verified->connected_account_id);
        $this->assertSame('fixed.account.1', $verified->username);
    }

    /*
    |--------------------------------------------------------------------------
    | B. Link request mengandung allow_multiple = true
    |--------------------------------------------------------------------------
    */

    public function test_connect_sends_allow_multiple_true(): void
    {
        $this->fakeComposio($this->accountFixtures(1));

        $this->lifecycle()->connect($this->admin);

        $this->assertSame([true], $this->sentAllowMultipleValues());
    }

    public function test_reconnect_also_sends_allow_multiple_true(): void
    {
        $this->fakeComposio($this->accountFixtures(1));

        $account = InstagramAccount::factory()->create([
            'user_id' => $this->admin->id,
            'connected_account_id' => 'ca_old',
        ]);

        $this->lifecycle()->reconnect($account, $this->admin);

        $this->assertSame([true], $this->sentAllowMultipleValues());
    }

    /*
    |--------------------------------------------------------------------------
    | C. Dua connection: user_id sama, connected_account_id berbeda
    |--------------------------------------------------------------------------
    */

    public function test_two_connections_share_user_id_but_have_distinct_references(): void
    {
        $this->fakeComposio($this->accountFixtures(2));

        // ACC-05: penyelesaian memakai identitas, jadi tiap akun dibawa sampai
        // selesai agar barisnya benar-benar terbentuk.
        $this->connectAndComplete($this->admin);
        $this->connectAndComplete($this->admin);

        // user_id identik untuk kedua permintaan...
        $this->assertSame(
            [(string) $this->admin->id, (string) $this->admin->id],
            $this->sentLinkUserIds()
        );

        // ...dan setiap permintaan meminta multi-connection.
        $this->assertSame([true, true], $this->sentAllowMultipleValues());

        // ...tetapi reference-nya berbeda.
        $references = InstagramAccount::query()
            ->where('user_id', $this->admin->id)
            ->orderBy('id')
            ->pluck('connected_account_id')
            ->all();

        $this->assertCount(2, $references);
        $this->assertSame(['ca_fix_1', 'ca_fix_2'], $references);
        $this->assertNotSame($references[0], $references[1]);
    }

    /*
    |--------------------------------------------------------------------------
    | D. Dua InstagramAccount dapat coexist dengan status connected
    |--------------------------------------------------------------------------
    */

    public function test_two_accounts_can_coexist_as_connected(): void
    {
        $this->fakeComposio($this->accountFixtures(2));

        $first = $this->connectAndComplete($this->admin)['account'];
        $second = $this->connectAndComplete($this->admin)['account'];

        // Inti E2E-02: DB harus memuat DUA baris connected, bukan satu.
        $connected = InstagramAccount::query()
            ->where('user_id', $this->admin->id)
            ->where('status', InstagramAccount::STATUS_CONNECTED)
            ->orderBy('id')
            ->get();

        $this->assertCount(2, $connected);

        // Masing-masing menyimpan identitas Instagram sendiri.
        $this->assertSame('17841400000000001', $connected[0]->ig_user_id);
        $this->assertSame('fixed.account.1', $connected[0]->username);
        $this->assertSame('17841400000000002', $connected[1]->ig_user_id);
        $this->assertSame('fixed.account.2', $connected[1]->username);

        // Reference dan identitas tidak tercampur antar akun.
        $this->assertNotSame($connected[0]->connected_account_id, $connected[1]->connected_account_id);
        $this->assertNotSame($connected[0]->ig_user_id, $connected[1]->ig_user_id);
    }

    public function test_connecting_second_account_does_not_touch_the_first(): void
    {
        $this->fakeComposio($this->accountFixtures(2));

        $first = $this->connectAndComplete($this->admin)['account'];

        $firstId = $first->id;
        $firstReference = $first->connected_account_id;
        $firstIgUserId = $first->ig_user_id;

        $second = $this->connectAndComplete($this->admin)['account'];

        $firstAfter = InstagramAccount::query()->find($firstId);

        // Akun pertama tidak dihapus, tidak diputus, dan identitasnya utuh.
        $this->assertNotNull($firstAfter);
        $this->assertSame($firstReference, $firstAfter->connected_account_id);
        $this->assertSame($firstIgUserId, $firstAfter->ig_user_id);
        $this->assertTrue($firstAfter->isConnected());
        $this->assertNotSame($firstId, $second->id);
    }

    /*
    |--------------------------------------------------------------------------
    | E. User berbeda tetap memakai Composio user_id berbeda
    |--------------------------------------------------------------------------
    */

    public function test_different_users_use_different_composio_user_ids(): void
    {
        $other = User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);

        $this->fakeComposio($this->accountFixtures(2));

        $this->lifecycle()->connect($this->admin);
        $this->lifecycle()->connect($other);

        $sent = $this->sentLinkUserIds();

        $this->assertSame([(string) $this->admin->id, (string) $other->id], $sent);
        $this->assertNotSame($sent[0], $sent[1]);
    }

    /*
    |--------------------------------------------------------------------------
    | Identitas & idempotensi tetap terjaga
    |--------------------------------------------------------------------------
    */

    public function test_allow_multiple_does_not_alter_user_id_source(): void
    {
        $this->fakeComposio($this->accountFixtures(1));

        $this->lifecycle()->connect($this->admin);

        // FIX-ACC-03 tetap berlaku: user_id dari resolver, bukan config global.
        $this->assertSame([(string) $this->admin->id], $this->sentLinkUserIds());
        $this->assertNotContains('pg-global-should-not-be-used', $this->sentLinkUserIds());
    }

    public function test_same_reference_is_reused_and_does_not_create_duplicate_row(): void
    {
        // Composio mengembalikan reference yang SAMA untuk kedua permintaan
        // (mis. sesi diulang): baris lokal dipakai ulang — allow_multiple tidak
        // memaksa duplikasi.
        $fixture = $this->accountFixtures(1);
        $this->fakeComposio([$fixture[0], $fixture[0]]);

        $first = $this->connectAndComplete($this->admin)['account'];
        $second = $this->connectAndComplete($this->admin)['account'];

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, InstagramAccount::query()->where('user_id', $this->admin->id)->count());
    }
}
