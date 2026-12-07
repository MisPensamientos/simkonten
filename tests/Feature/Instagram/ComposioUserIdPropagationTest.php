<?php

namespace Tests\Feature\Instagram;

use App\Models\InstagramAccount;
use App\Models\User;
use App\Services\Instagram\ComposioUserIdResolver;
use App\Services\Instagram\InstagramAccountLifecycleService;
use App\Services\Publishing\Composio\ComposioClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * FIX-ACC-03 — propagasi Composio user_id.
 *
 * Bug yang diuji: CONNECT mengirim `user_id` dari `$user->id`, sedangkan
 * VERIFY/eksekusi tool mengambil `user_id` dari config global
 * `services.composio.user_id`. Composio menolak ketidakcocokan itu dengan
 * "Connected account user ID does not match the provided user ID."
 *
 * Seluruh HTTP Composio di-fake; tidak ada test yang menyentuh API live.
 */
class ComposioUserIdPropagationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('services.composio.api_key', 'test_key_123');
        Config::set('services.composio.base_url', 'https://backend.composio.dev');
        Config::set('services.composio.connected_account_id', 'ca_global_default');
        // Nilai global sengaja BERBEDA dari id user mana pun: bila kode masih
        // membaca config ini untuk operasi per-akun, test akan gagal.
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
     * Fake satu siklus connect→verify yang sukses.
     */
    private function fakeConnectAndVerify(string $connectedAccountId = 'ca_fix_account'): void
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
     * user_id yang dikirim ke endpoint tertentu.
     *
     * @return list<string|null>
     */
    private function sentUserIds(string $urlFragment, ?string $method = null): array
    {
        return collect(Http::recorded())
            ->filter(function (array $pair) use ($urlFragment, $method) {
                [$request] = $pair;

                return str_contains($request->url(), $urlFragment)
                    && ($method === null || $request->method() === $method);
            })
            ->map(fn (array $pair) => $pair[0]->data()['user_id'] ?? null)
            ->values()
            ->all();
    }

    /*
    |--------------------------------------------------------------------------
    | A. CONNECT mengirim user_id yang benar
    |--------------------------------------------------------------------------
    */

    public function test_connect_sends_simkonten_user_id_not_global_config(): void
    {
        $this->fakeConnectAndVerify();

        $this->lifecycle()->connect($this->admin);

        $sent = $this->sentUserIds('/api/v3.1/connected_accounts/link');

        $this->assertSame([(string) $this->admin->id], $sent);
        $this->assertNotContains('pg-global-should-not-be-used', $sent);
    }

    public function test_reconnect_uses_the_same_user_id_rule_as_connect(): void
    {
        $this->fakeConnectAndVerify('ca_reconnect_fix');

        $account = InstagramAccount::factory()->create([
            'user_id' => $this->admin->id,
            'connected_account_id' => 'ca_old_reference',
        ]);

        $this->lifecycle()->reconnect($account, $this->admin);

        $this->assertSame(
            [(string) $this->admin->id],
            $this->sentUserIds('/api/v3.1/connected_accounts/link')
        );
    }

    /*
    |--------------------------------------------------------------------------
    | B. VERIFY memakai user_id yang sama dengan CONNECT
    |--------------------------------------------------------------------------
    */

    public function test_verify_uses_the_same_user_id_that_connect_used(): void
    {
        $this->fakeConnectAndVerify();

        // ACC-05 §2: baris akun lahir dari penyelesaian sesi, bukan dari connect().
        $account = $this->lifecycle()
            ->connect($this->admin)['connected_account_id'];
        $account = $this->lifecycle()->completeConnection($this->admin, $account)['account'];

        $this->lifecycle()->verify($account);

        $connectUserId = $this->sentUserIds('/api/v3.1/connected_accounts/link')[0];
        $verifyUserId = $this->sentUserIds('/api/v3.1/tools/execute/INSTAGRAM_GET_USER_INFO')[0];

        // Inti perbaikan: kedua tahap tidak boleh menyimpang.
        $this->assertNotNull($connectUserId);
        $this->assertSame($connectUserId, $verifyUserId);
        $this->assertSame((string) $this->admin->id, $verifyUserId);
    }

    public function test_verify_does_not_fall_back_to_global_config_user_id(): void
    {
        Http::fake([
            '*/api/v3.1/connected_accounts/ca_no_global' => Http::response([
                'id' => 'ca_no_global',
                'status' => 'ACTIVE',
            ], 200),
            '*/api/v3.1/tools/execute/INSTAGRAM_GET_USER_INFO' => Http::response([
                'successful' => true,
                'data' => ['id' => '17841400000000002', 'username' => 'fixed.id'],
            ], 200),
        ]);

        $account = InstagramAccount::factory()->create([
            'user_id' => $this->admin->id,
            'connected_account_id' => 'ca_no_global',
        ]);

        $verified = $this->lifecycle()->verify($account);

        $this->assertTrue($verified->isConnected());
        $this->assertNotContains(
            'pg-global-should-not-be-used',
            $this->sentUserIds('/api/v3.1/tools/execute/INSTAGRAM_GET_USER_INFO')
        );
    }

    /*
    |--------------------------------------------------------------------------
    | C. GET_USER_INFO memakai connected_account_id milik akun yang benar
    |--------------------------------------------------------------------------
    */

    public function test_identity_lookup_targets_the_accounts_own_connected_account(): void
    {
        Http::fake([
            '*/api/v3.1/connected_accounts/ca_identity_target' => Http::response([
                'id' => 'ca_identity_target',
                'status' => 'ACTIVE',
            ], 200),
            '*/api/v3.1/tools/execute/INSTAGRAM_GET_USER_INFO' => Http::response([
                'successful' => true,
                'data' => ['id' => '17841400000000003', 'username' => 'target.id'],
            ], 200),
        ]);

        $account = InstagramAccount::factory()->create([
            'user_id' => $this->admin->id,
            'connected_account_id' => 'ca_identity_target',
        ]);

        $this->lifecycle()->verify($account);

        $references = collect(Http::recorded())
            ->filter(fn (array $pair) => str_contains($pair[0]->url(), '/tools/execute/INSTAGRAM_GET_USER_INFO'))
            ->map(fn (array $pair) => $pair[0]->data()['connected_account_id'] ?? null)
            ->values()
            ->all();

        // Referensi akun ini, bukan config global.
        $this->assertSame(['ca_identity_target'], $references);
    }

    /*
    |--------------------------------------------------------------------------
    | D. Dua akun milik user yang sama: user_id sama, connected_account_id beda
    |--------------------------------------------------------------------------
    */

    public function test_two_accounts_of_same_user_share_user_id_but_keep_distinct_references(): void
    {
        Http::fake([
            '*/api/v3.1/connected_accounts/ca_first' => Http::response(['id' => 'ca_first', 'status' => 'ACTIVE'], 200),
            '*/api/v3.1/connected_accounts/ca_second' => Http::response(['id' => 'ca_second', 'status' => 'ACTIVE'], 200),
            '*/api/v3.1/tools/execute/INSTAGRAM_GET_USER_INFO' => Http::response([
                'successful' => true,
                'data' => ['id' => '17841400000000004', 'username' => 'multi.id'],
            ], 200),
        ]);

        $first = InstagramAccount::factory()->create([
            'user_id' => $this->admin->id,
            'connected_account_id' => 'ca_first',
        ]);

        $second = InstagramAccount::factory()->create([
            'user_id' => $this->admin->id,
            'connected_account_id' => 'ca_second',
        ]);

        $this->lifecycle()->verify($first);
        $this->lifecycle()->verify($second);

        $userId = (string) $this->admin->id;

        // user_id sama untuk kedua akun...
        $this->assertSame(
            [$userId, $userId],
            $this->sentUserIds('/api/v3.1/tools/execute/INSTAGRAM_GET_USER_INFO')
        );

        // ...tetapi setiap akun memakai reference-nya sendiri.
        $references = collect(Http::recorded())
            ->filter(fn (array $pair) => str_contains($pair[0]->url(), '/tools/execute/INSTAGRAM_GET_USER_INFO'))
            ->map(fn (array $pair) => $pair[0]->data()['connected_account_id'] ?? null)
            ->values()
            ->all();

        $this->assertSame(['ca_first', 'ca_second'], $references);
        $this->assertNotSame(
            $first->connected_account_id,
            $second->connected_account_id
        );
    }

    /*
    |--------------------------------------------------------------------------
    | E. Dua user SIMKONTEN tidak saling memakai Composio user_id
    |--------------------------------------------------------------------------
    */

    public function test_two_simkonten_users_never_share_a_composio_user_id(): void
    {
        $other = User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);

        Http::fake([
            '*/api/v3.1/connected_accounts/ca_user_a' => Http::response(['id' => 'ca_user_a', 'status' => 'ACTIVE'], 200),
            '*/api/v3.1/connected_accounts/ca_user_b' => Http::response(['id' => 'ca_user_b', 'status' => 'ACTIVE'], 200),
            '*/api/v3.1/tools/execute/INSTAGRAM_GET_USER_INFO' => Http::response([
                'successful' => true,
                'data' => ['id' => '17841400000000005', 'username' => 'shared.id'],
            ], 200),
        ]);

        $accountA = InstagramAccount::factory()->create([
            'user_id' => $this->admin->id,
            'connected_account_id' => 'ca_user_a',
        ]);

        $accountB = InstagramAccount::factory()->create([
            'user_id' => $other->id,
            'connected_account_id' => 'ca_user_b',
        ]);

        $this->lifecycle()->verify($accountA);
        $this->lifecycle()->verify($accountB);

        $sent = $this->sentUserIds('/api/v3.1/tools/execute/INSTAGRAM_GET_USER_INFO');

        $this->assertSame([(string) $this->admin->id, (string) $other->id], $sent);
        $this->assertNotSame($sent[0], $sent[1]);
    }

    /*
    |--------------------------------------------------------------------------
    | Resolver: satu aturan, deterministik
    |--------------------------------------------------------------------------
    */

    public function test_resolver_is_deterministic_and_ignores_global_config(): void
    {
        $resolver = app(ComposioUserIdResolver::class);

        $this->assertSame((string) $this->admin->id, $resolver->forUser($this->admin));
        $this->assertSame($resolver->forUser($this->admin), $resolver->forUser($this->admin));
        $this->assertNotSame('pg-global-should-not-be-used', $resolver->forUser($this->admin));

        $account = InstagramAccount::factory()->create([
            'user_id' => $this->admin->id,
        ]);

        // Akun mewarisi user ID pemiliknya.
        $this->assertSame((string) $this->admin->id, $resolver->forAccount($account));
    }

    /*
    |--------------------------------------------------------------------------
    | ComposioClient: parameter eksplisit + backward compatibility
    |--------------------------------------------------------------------------
    */

    public function test_execute_tool_uses_explicit_user_id_when_given(): void
    {
        Http::fake([
            '*' => Http::response(['successful' => true, 'data' => []], 200),
        ]);

        app(ComposioClient::class)->executeTool(
            'INSTAGRAM_GET_USER_INFO',
            ['ig_user_id' => 'me'],
            'ca_x',
            'explicit_user_42'
        );

        Http::assertSent(fn ($request) => $request->data()['user_id'] === 'explicit_user_42');
    }

    public function test_get_user_info_forwards_user_id(): void
    {
        Http::fake([
            '*' => Http::response(['successful' => true, 'data' => []], 200),
        ]);

        app(ComposioClient::class)->getUserInfo('me', ['id'], 'ca_x', 'user_99');

        Http::assertSent(fn ($request) => $request->data()['user_id'] === 'user_99');
    }

    public function test_execute_tool_still_falls_back_to_global_user_id_when_absent(): void
    {
        Http::fake([
            '*' => Http::response(['successful' => true, 'data' => []], 200),
        ]);

        // Pemanggilan gaya lama (publishing): tanpa user_id eksplisit.
        app(ComposioClient::class)->executeTool('INSTAGRAM_POST_IG_USER_MEDIA', ['ig_user_id' => 'me']);

        Http::assertSent(
            fn ($request) => $request->data()['user_id'] === 'pg-global-should-not-be-used'
        );
    }
}
