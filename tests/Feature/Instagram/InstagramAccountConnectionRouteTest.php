<?php

namespace Tests\Feature\Instagram;

use App\Models\InstagramAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * ACC-03 §Testing 13–14 — Ownership protection pada endpoint lifecycle.
 *
 * Backend-only: tidak ada UI yang diuji. Setiap test memanggil route langsung
 * dan memeriksa otorisasi serta efek sampingnya.
 */
class InstagramAccountConnectionRouteTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('services.composio.api_key', 'test_key_123');
        Config::set('services.composio.base_url', 'https://backend.composio.dev');
        Config::set('services.composio.connected_account_id', 'ca_global_default');
        Config::set('services.composio.auth_config_id', 'ac_instagram_1');

        $this->admin = User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);
    }

    public function test_guest_is_redirected_to_login_for_connect(): void
    {
        $this->post(route('admin.instagram-accounts.connect'))
            ->assertRedirect(route('login'));
    }

    public function test_inactive_admin_cannot_connect(): void
    {
        $inactive = User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'is_active' => false,
        ]);

        $this->actingAs($inactive)
            ->post(route('admin.instagram-accounts.connect'))
            ->assertForbidden();
    }

    public function test_active_admin_can_initiate_connect_and_is_redirected_to_composio(): void
    {
        Http::fake([
            '*/api/v3.1/connected_accounts/link' => Http::response([
                'connected_account_id' => 'ca_route_connect',
                'redirect_url' => 'https://connect.composio.dev/link/ln_route',
            ], 201),
        ]);

        $response = $this->actingAs($this->admin)
            ->post(route('admin.instagram-accounts.connect'));

        $response->assertRedirect('https://connect.composio.dev/link/ln_route');

        // ACC-05 §2: Connect hanya memulai sesi OAuth. Identitas belum
        // terverifikasi, sehingga belum ada baris akun yang boleh dibuat.
        $this->assertDatabaseCount('instagram_accounts', 0);

        // Sesi yang menunggu disimpan pada mekanisme pending state yang sudah ada.
        $response->assertSessionHas('instagram_account.pending_link');
    }

    public function test_connect_failure_returns_validation_error_instead_of_redirecting(): void
    {
        Http::fake([
            '*/api/v3.1/connected_accounts/link' => Http::response(['error' => 'bad'], 400),
        ]);

        $this->actingAs($this->admin)
            ->from(route('admin.dashboard'))
            ->post(route('admin.instagram-accounts.connect'))
            ->assertRedirect(route('admin.dashboard'))
            ->assertSessionHasErrors('instagram_connection');
    }

    /*
    |--------------------------------------------------------------------------
    | Ownership (ACC-03 §Testing #13/#14)
    |--------------------------------------------------------------------------
    */

    public function test_user_cannot_verify_account_owned_by_another_user(): void
    {
        $other = User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);

        $account = InstagramAccount::factory()->create([
            'user_id' => $other->id,
            'connected_account_id' => 'ca_other_verify',
        ]);

        Http::fake(); // tidak boleh ada request Composio sama sekali

        $this->actingAs($this->admin)
            ->post(route('admin.instagram-accounts.verify', $account))
            ->assertForbidden();

        Http::assertNothingSent();
    }

    public function test_user_cannot_reconnect_account_owned_by_another_user(): void
    {
        $other = User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);

        $account = InstagramAccount::factory()->create([
            'user_id' => $other->id,
            'connected_account_id' => 'ca_other_reconnect',
        ]);

        Http::fake();

        $this->actingAs($this->admin)
            ->post(route('admin.instagram-accounts.reconnect', $account))
            ->assertForbidden();

        Http::assertNothingSent();
    }

    public function test_user_cannot_disconnect_account_owned_by_another_user(): void
    {
        $other = User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);

        $account = InstagramAccount::factory()->connected()->create([
            'user_id' => $other->id,
            'connected_account_id' => 'ca_other_disconnect',
        ]);

        Http::fake();

        $this->actingAs($this->admin)
            ->post(route('admin.instagram-accounts.disconnect', $account))
            ->assertForbidden();

        // Status akun milik user lain tidak boleh berubah.
        $this->assertTrue($account->fresh()->isConnected());
        Http::assertNothingSent();
    }

    public function test_owner_can_verify_own_account(): void
    {
        Http::fake([
            '*/api/v3.1/connected_accounts/ca_own_verify' => Http::response([
                'id' => 'ca_own_verify',
                'status' => 'ACTIVE',
            ], 200),
            '*/api/v3.1/tools/execute/INSTAGRAM_GET_USER_INFO' => Http::response([
                'successful' => true,
                'data' => ['id' => '17841400000000001', 'username' => 'simkonten.id'],
            ], 200),
        ]);

        $account = InstagramAccount::factory()->create([
            'user_id' => $this->admin->id,
            'connected_account_id' => 'ca_own_verify',
        ]);

        $this->actingAs($this->admin)
            ->from(route('admin.dashboard'))
            ->post(route('admin.instagram-accounts.verify', $account))
            ->assertRedirect(route('admin.dashboard'))
            ->assertSessionHas('success');

        $this->assertTrue($account->fresh()->isConnected());
    }

    public function test_owner_can_disconnect_own_account_locally(): void
    {
        Http::fake();

        $account = InstagramAccount::factory()->connected()->create([
            'user_id' => $this->admin->id,
            'connected_account_id' => 'ca_own_disconnect',
        ]);

        $this->actingAs($this->admin)
            ->from(route('admin.dashboard'))
            ->post(route('admin.instagram-accounts.disconnect', $account))
            ->assertRedirect(route('admin.dashboard'))
            ->assertSessionHas('success');

        $this->assertTrue($account->fresh()->isDisconnected());

        // Default = local only: tidak ada pemanggilan Composio.
        Http::assertNothingSent();

        // Baris akun tetap ada (reversible).
        $this->assertDatabaseHas('instagram_accounts', ['id' => $account->id]);
    }

    public function test_disconnect_external_option_reaches_composio(): void
    {
        Http::fake([
            '*/api/v3.1/connected_accounts/ca_route_revoke/revoke' => Http::response(['status' => 'REVOKED'], 200),
        ]);

        $account = InstagramAccount::factory()->connected()->create([
            'user_id' => $this->admin->id,
            'connected_account_id' => 'ca_route_revoke',
        ]);

        $this->actingAs($this->admin)
            ->from(route('admin.dashboard'))
            ->post(route('admin.instagram-accounts.disconnect', $account), ['external' => 'revoke'])
            ->assertRedirect(route('admin.dashboard'));

        Http::assertSent(fn ($request) => str_contains($request->url(), '/revoke'));
    }

    public function test_disconnect_rejects_unknown_external_option(): void
    {
        $account = InstagramAccount::factory()->connected()->create([
            'user_id' => $this->admin->id,
            'connected_account_id' => 'ca_bad_option',
        ]);

        $this->actingAs($this->admin)
            ->from(route('admin.dashboard'))
            ->post(route('admin.instagram-accounts.disconnect', $account), ['external' => 'purge'])
            ->assertSessionHasErrors('external');
    }

    /*
    |--------------------------------------------------------------------------
    | Pending link — jalur penyelesaian manual (ACC-05 §2)
    |--------------------------------------------------------------------------
    */

    public function test_account_list_offers_manual_completion_while_a_link_is_pending(): void
    {
        Http::fake([
            '*/api/v3.1/connected_accounts/link' => Http::response([
                'connected_account_id' => 'ca_pending_banner',
                'redirect_url' => 'https://connect.composio.dev/link/ln_pending',
            ], 201),
        ]);

        $this->actingAs($this->admin)->post(route('admin.instagram-accounts.connect'));

        $response = $this->actingAs($this->admin)
            ->get(route('admin.instagram-accounts.index'))
            ->assertOk();

        // Banner muncul sebagai ajakan menyelesaikan verifikasi...
        $response->assertSee('Ada koneksi Instagram yang belum diselesaikan');
        $response->assertSee(route('admin.instagram-accounts.complete'));

        // ...tetapi BUKAN sebagai baris akun: belum ada baris sama sekali.
        $response->assertDontSee('Akun belum terverifikasi');
        $this->assertDatabaseCount('instagram_accounts', 0);
    }

    public function test_account_list_shows_no_pending_banner_without_a_session(): void
    {
        Http::fake();

        $this->actingAs($this->admin)
            ->get(route('admin.instagram-accounts.index'))
            ->assertOk()
            ->assertDontSee('Ada koneksi Instagram yang belum diselesaikan');
    }

    public function test_expired_pending_link_is_not_offered_for_completion(): void
    {
        Http::fake();

        // Sesi menunggu yang sudah melewati TTL tidak boleh ditawarkan lagi.
        $this->actingAs($this->admin)
            ->withSession([
                'instagram_account.pending_link' => [
                    'connected_account_id' => 'ca_expired',
                    'started_at' => now()->subHours(3)->toIso8601String(),
                ],
            ])
            ->get(route('admin.instagram-accounts.index'))
            ->assertOk()
            ->assertDontSee('Ada koneksi Instagram yang belum diselesaikan');
    }

    public function test_completing_an_expired_pending_link_is_rejected(): void
    {
        Http::fake();

        $this->actingAs($this->admin)
            ->withSession([
                'instagram_account.pending_link' => [
                    'connected_account_id' => 'ca_expired',
                    'started_at' => now()->subHours(3)->toIso8601String(),
                ],
            ])
            ->from(route('admin.instagram-accounts.index'))
            ->post(route('admin.instagram-accounts.complete'))
            ->assertRedirect(route('admin.instagram-accounts.index'))
            ->assertSessionHasErrors('instagram_connection');

        // Sesi kedaluwarsa ditolak sebelum menyentuh Composio.
        Http::assertNothingSent();
        $this->assertDatabaseCount('instagram_accounts', 0);
    }

    /*
    |--------------------------------------------------------------------------
    | Callback
    |--------------------------------------------------------------------------
    */

    public function test_callback_without_pending_session_reports_error(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.instagram-accounts.callback'))
            ->assertRedirect(route('admin.instagram-accounts.index'))
            ->assertSessionHasErrors('instagram_connection');
    }

    public function test_callback_verifies_pending_account_server_side(): void
    {
        Http::fake([
            '*/api/v3.1/connected_accounts/link' => Http::response([
                'connected_account_id' => 'ca_callback_flow',
                'redirect_url' => 'https://connect.composio.dev/link/ln_cb',
            ], 201),
            '*/api/v3.1/connected_accounts/ca_callback_flow' => Http::response([
                'id' => 'ca_callback_flow',
                'status' => 'ACTIVE',
            ], 200),
            '*/api/v3.1/tools/execute/INSTAGRAM_GET_USER_INFO' => Http::response([
                'successful' => true,
                'data' => ['id' => '17841400000000001', 'username' => 'simkonten.id'],
            ], 200),
        ]);

        $this->actingAs($this->admin)
            ->post(route('admin.instagram-accounts.connect'));

        // Callback tidak boleh mempercayai parameter; ia memverifikasi sendiri.
        $this->actingAs($this->admin)
            ->get(route('admin.instagram-accounts.callback', [
                'connected_account_id' => 'ca_someone_elses_account',
                'status' => 'success',
            ]))
            ->assertRedirect(route('admin.instagram-accounts.index'))
            ->assertSessionHas('success');

        $account = InstagramAccount::query()->firstOrFail();

        $this->assertTrue($account->isConnected());
        $this->assertSame('ca_callback_flow', $account->connected_account_id);
        $this->assertSame('simkonten.id', $account->username);
    }

    public function test_callback_cannot_verify_account_that_is_not_pending(): void
    {
        $account = InstagramAccount::factory()->disconnected()->unverified()->create([
            'user_id' => $this->admin->id,
            'connected_account_id' => 'ca_not_pending',
        ]);

        Http::fake();

        // Tanpa sesi pending, callback harus menolak dan tidak memanggil Composio.
        $this->actingAs($this->admin)
            ->get(route('admin.instagram-accounts.callback'))
            ->assertRedirect(route('admin.instagram-accounts.index'))
            ->assertSessionHasErrors('instagram_connection');

        Http::assertNothingSent();

        // Akun tidak boleh berubah status, identitas, maupun waktu verifikasinya.
        $fresh = $account->fresh();

        $this->assertTrue($fresh->isDisconnected());
        $this->assertNull($fresh->last_verified_at);
        $this->assertNull($fresh->ig_user_id);
    }
}
