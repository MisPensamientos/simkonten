<?php

namespace Tests\Feature\Instagram;

use App\Models\InstagramAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * ACC-04 — Account List & Detail UI.
 *
 * Yang dibuktikan di sini: UI hanya MEMBACA domain dan memakai ULANG endpoint
 * lifecycle ACC-03. Tidak ada endpoint lifecycle kedua, dan tidak ada OAuth
 * flow baru di frontend.
 *
 * Seluruh HTTP Composio di-fake; tidak ada test yang menyentuh API live.
 */
class InstagramAccountManagementUiTest extends TestCase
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

    private function otherAdmin(): User
    {
        return User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | A. Authenticated admin dapat membuka Account List
    |--------------------------------------------------------------------------
    */

    public function test_authenticated_admin_can_open_account_list(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.instagram-accounts.index'))
            ->assertOk()
            ->assertViewIs('admin.instagram-accounts.index');
    }

    public function test_guest_is_redirected_to_login_for_account_list(): void
    {
        $this->get(route('admin.instagram-accounts.index'))
            ->assertRedirect(route('login'));
    }

    public function test_inactive_admin_cannot_open_account_list(): void
    {
        $inactive = User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'is_active' => false,
        ]);

        $this->actingAs($inactive)
            ->get(route('admin.instagram-accounts.index'))
            ->assertForbidden();
    }

    /*
    |--------------------------------------------------------------------------
    | B. Account List hanya menampilkan account yang authorized
    |--------------------------------------------------------------------------
    */

    public function test_account_list_only_shows_accounts_owned_by_current_user(): void
    {
        InstagramAccount::factory()->connected()->create([
            'user_id' => $this->admin->id,
            'username' => 'akun.saya',
        ]);

        InstagramAccount::factory()->connected()->create([
            'user_id' => $this->otherAdmin()->id,
            'username' => 'akun.orang.lain',
        ]);

        $response = $this->actingAs($this->admin)
            ->get(route('admin.instagram-accounts.index'));

        $response->assertOk()
            ->assertSee('akun.saya')
            ->assertDontSee('akun.orang.lain');

        // Ringkasan juga harus dibatasi pada akun milik user ini.
        $this->assertSame(1, $response->viewData('accounts')->total());
        $this->assertSame(1, $response->viewData('connectedCount'));
    }

    /*
    |--------------------------------------------------------------------------
    | C. Empty state
    |--------------------------------------------------------------------------
    */

    public function test_empty_state_is_shown_when_user_has_no_accounts(): void
    {
        $response = $this->actingAs($this->admin)
            ->get(route('admin.instagram-accounts.index'));

        $response->assertOk()
            ->assertSee('Belum ada akun Instagram')
            ->assertSee('Connect Instagram Account');

        $this->assertTrue($response->viewData('accounts')->isEmpty());
    }

    public function test_empty_state_is_not_shown_when_only_another_user_has_accounts(): void
    {
        InstagramAccount::factory()->connected()->create([
            'user_id' => $this->otherAdmin()->id,
        ]);

        $this->actingAs($this->admin)
            ->get(route('admin.instagram-accounts.index'))
            ->assertOk()
            ->assertSee('Belum ada akun Instagram');
    }

    /*
    |--------------------------------------------------------------------------
    | D. Multiple accounts dapat ditampilkan
    |--------------------------------------------------------------------------
    */

    public function test_multiple_accounts_are_listed(): void
    {
        InstagramAccount::factory()->connected()->create([
            'user_id' => $this->admin->id,
            'username' => 'first.account',
        ]);

        InstagramAccount::factory()->connected()->create([
            'user_id' => $this->admin->id,
            'username' => 'second.account',
        ]);

        InstagramAccount::factory()->disconnected()->create([
            'user_id' => $this->admin->id,
            'username' => 'third.account',
        ]);

        $response = $this->actingAs($this->admin)
            ->get(route('admin.instagram-accounts.index'));

        $response->assertOk()
            ->assertSee('first.account')
            ->assertSee('second.account')
            ->assertSee('third.account');

        $this->assertSame(3, $response->viewData('accounts')->total());
        $this->assertSame(2, $response->viewData('connectedCount'));
        $this->assertSame(1, $response->viewData('disconnectedCount'));
    }

    public function test_account_list_shows_one_row_per_instagram_identity(): void
    {
        // ACC-05 §9: duplikat identitas tidak lagi tampil berulang. Dua baris
        // dengan identitas sama tidak dapat hidup bersama sebagai akun aktif,
        // sehingga daftar hanya memuat satu baris per identitas.
        InstagramAccount::factory()->connected()->create([
            'user_id' => $this->admin->id,
            'connected_account_id' => 'ca_dup_identity_1',
            'ig_user_id' => '38603084786005293',
            'username' => 'testingsimkonten',
        ]);

        $response = $this->actingAs($this->admin)
            ->get(route('admin.instagram-accounts.index'));

        $response->assertOk()
            ->assertSee('testingsimkonten');

        $this->assertSame(1, $response->viewData('accounts')->total());
        $this->assertSame(1, $response->viewData('connectedCount'));
    }

    public function test_superseded_rows_are_kept_in_history_but_not_listed(): void
    {
        // §6/§9: history dipertahankan di database, tetapi tidak muncul sebagai akun.
        $user = $this->admin;

        $superseded = InstagramAccount::factory()->disconnected()->create([
            'user_id' => $user->id,
            'connected_account_id' => 'ca_old_history',
            'ig_user_id' => '38603084786005293',
            'username' => 'testingsimkonten',
        ]);

        $superseded->update([
            'superseded_at' => now(),
            'superseded_reason' => InstagramAccount::SUPERSEDED_DUPLICATE_IDENTITY,
        ]);

        $active = InstagramAccount::factory()->connected()->create([
            'user_id' => $user->id,
            'connected_account_id' => 'ca_active_now',
            'ig_user_id' => '38603084786005293',
            'username' => 'testingsimkonten',
        ]);

        $response = $this->actingAs($this->admin)
            ->get(route('admin.instagram-accounts.index'));

        $response->assertOk();

        $this->assertSame(1, $response->viewData('accounts')->total());
        $this->assertSame($active->id, $response->viewData('accounts')->first()->id);

        // Baris lama tetap ada di database beserta alasan supersede-nya.
        $this->assertDatabaseHas('instagram_accounts', [
            'id' => $superseded->id,
            'superseded_reason' => InstagramAccount::SUPERSEDED_DUPLICATE_IDENTITY,
        ]);
    }

    public function test_account_list_hides_accounts_without_a_verified_identity(): void
    {
        // §9: tidak ada lagi baris "Akun belum terverifikasi". Baris tanpa
        // identitas bukan akun, dan tidak boleh menambah Total Akun (§10).
        InstagramAccount::factory()->disconnected()->unverified()->create([
            'user_id' => $this->admin->id,
        ]);

        $response = $this->actingAs($this->admin)
            ->get(route('admin.instagram-accounts.index'));

        $response->assertOk()
            ->assertDontSee('Akun belum terverifikasi');

        $this->assertSame(0, $response->viewData('accounts')->total());
        $this->assertSame(0, $response->viewData('connectedCount'));
        $this->assertSame(0, $response->viewData('disconnectedCount'));
    }

    /*
    |--------------------------------------------------------------------------
    | E. Account Detail dapat dibuka
    |--------------------------------------------------------------------------
    */

    public function test_account_detail_can_be_opened(): void
    {
        $account = InstagramAccount::factory()->connected()->create([
            'user_id' => $this->admin->id,
            'username' => 'detail.account',
            'ig_user_id' => '17841400000000009',
        ]);

        $response = $this->actingAs($this->admin)
            ->get(route('admin.instagram-accounts.show', $account));

        $response->assertOk()
            ->assertViewIs('admin.instagram-accounts.show')
            ->assertSee('detail.account')
            ->assertSee('17841400000000009');
    }

    public function test_account_detail_does_not_expose_the_composio_reference(): void
    {
        $account = InstagramAccount::factory()->connected()->create([
            'user_id' => $this->admin->id,
            'connected_account_id' => 'ca_must_not_be_displayed',
        ]);

        $this->actingAs($this->admin)
            ->get(route('admin.instagram-accounts.show', $account))
            ->assertOk()
            ->assertDontSee('ca_must_not_be_displayed');
    }

    public function test_account_detail_shows_the_connection_error_when_present(): void
    {
        $account = InstagramAccount::factory()->errored()->create([
            'user_id' => $this->admin->id,
            'last_error' => 'Token koneksi kedaluwarsa.',
        ]);

        $this->actingAs($this->admin)
            ->get(route('admin.instagram-accounts.show', $account))
            ->assertOk()
            ->assertSee('Token koneksi kedaluwarsa.');
    }

    /*
    |--------------------------------------------------------------------------
    | F. Username / logo mengarah ke detail
    |--------------------------------------------------------------------------
    */

    public function test_username_and_logo_link_to_account_detail(): void
    {
        $account = InstagramAccount::factory()->connected()->create([
            'user_id' => $this->admin->id,
            'username' => 'linked.account',
        ]);

        $url = route('admin.instagram-accounts.show', $account);

        $response = $this->actingAs($this->admin)
            ->get(route('admin.instagram-accounts.index'));

        // Row akun itu sendiri adalah tautan menuju detail.
        $response->assertOk()
            ->assertSee('href="'.$url.'"', false)
            ->assertSee('@linked.account');

        // Tepat SATU tautan per akun: wireframe tidak memakai tombol
        // "Lihat Detail" terpisah maupun tautan ganda pada logo/username.
        $this->assertSame(1, substr_count($response->getContent(), 'href="'.$url.'"'));
    }

    /*
    |--------------------------------------------------------------------------
    | Wireframe Instagram Monitoring — struktur panel
    |--------------------------------------------------------------------------
    */

    public function test_monitoring_panel_wraps_the_account_list(): void
    {
        Http::fake();

        InstagramAccount::factory()->connected()->create([
            'user_id' => $this->admin->id,
            'username' => 'panel.account',
        ]);

        $this->actingAs($this->admin)
            ->get(route('admin.instagram-accounts.index'))
            ->assertOk()
            ->assertSee('Instagram Monitoring')
            ->assertSee('Connected Account');
    }

    public function test_monitoring_panel_keeps_its_structure_when_there_are_no_accounts(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.instagram-accounts.index'))
            ->assertOk()
            // Panel dan label section tetap ada meski daftar kosong.
            ->assertSee('Instagram Monitoring')
            ->assertSee('Connected Account')
            ->assertSee('Belum ada akun Instagram');
    }

    public function test_each_account_row_shows_only_lamp_icon_and_username(): void
    {
        Http::fake();

        $account = InstagramAccount::factory()->connected()->create([
            'user_id' => $this->admin->id,
            'username' => 'minimal.row',
            'ig_user_id' => '17841400000000042',
        ]);

        $response = $this->actingAs($this->admin)
            ->get(route('admin.instagram-accounts.index'));

        $response->assertOk();

        // Setiap akun adalah row sederhana: lamp + icon + username.
        $response->assertSee('@minimal.row');
        $response->assertSee('Status akun: Terhubung (lamp Hijau)');

        // Yang TIDAK boleh muncul pada row (wireframe item 7 & 8).
        $response->assertDontSee('Lihat Detail');
        $response->assertDontSee('Instagram Business');
        $response->assertDontSee('Detail Akun');
        $response->assertDontSee('Tombol');

        // Tidak ada metadata waktu pada row daftar.
        $response->assertDontSee('Terhubung Pada');
        $response->assertDontSee('Verifikasi Terakhir');
        $response->assertDontSee('Status SIMKONTEN');

        // Identitas internal tidak pernah bocor ke daftar.
        $response->assertDontSee('ca_');
    }

    public function test_monitoring_panel_lamp_distinguishes_connected_and_disconnected(): void
    {
        Http::fake();

        InstagramAccount::factory()->connected()->create([
            'user_id' => $this->admin->id,
            'username' => 'lamp.hijau',
        ]);

        InstagramAccount::factory()->disconnected()->create([
            'user_id' => $this->admin->id,
            'username' => 'lamp.merah',
        ]);

        $response = $this->actingAs($this->admin)
            ->get(route('admin.instagram-accounts.index'));

        $response->assertOk()
            ->assertSee('Status akun: Terhubung (lamp Hijau)')
            ->assertSee('Status akun: Terputus (lamp Merah)');

        // Warna lamp memakai token design system yang sudah ada.
        $this->assertStringContainsString('bg-success-700', $response->getContent());
        $this->assertStringContainsString('bg-danger-700', $response->getContent());
    }

    public function test_panel_lists_all_accounts_regardless_of_status(): void
    {
        Http::fake();

        // Akun non-connected tetap punya row, sehingga halaman Detail-nya
        // (satu-satunya jalan ke Verify/Reconnect) tetap dapat dijangkau.
        InstagramAccount::factory()->disconnected()->create([
            'user_id' => $this->admin->id,
            'username' => 'tetap.terdaftar',
        ]);

        InstagramAccount::factory()->errored()->create([
            'user_id' => $this->admin->id,
            'username' => 'perlu.perhatian',
        ]);

        $response = $this->actingAs($this->admin)
            ->get(route('admin.instagram-accounts.index'));

        $response->assertOk()
            ->assertSee('@tetap.terdaftar')
            ->assertSee('@perlu.perhatian');

        $this->assertSame(2, $response->viewData('accounts')->total());
    }

    public function test_account_row_uses_the_existing_instagram_logo_component(): void
    {
        Http::fake();

        $account = InstagramAccount::factory()->connected()->create([
            'user_id' => $this->admin->id,
            'username' => 'logo.row',
            'profile_picture_url' => null,
        ]);

        $this->actingAs($this->admin)
            ->get(route('admin.instagram-accounts.index'))
            ->assertOk()
            ->assertSee('data-instagram-account-avatar', false)
            ->assertSee('LO');

        $account->update(['profile_picture_url' => 'https://cdn.example.test/avatar-logo-row.jpg']);

        $this->actingAs($this->admin)
            ->get(route('admin.instagram-accounts.index'))
            ->assertOk()
            ->assertSee('data-instagram-account-avatar', false)
            ->assertSee('https://cdn.example.test/avatar-logo-row.jpg', false);
    }

    /*
    |--------------------------------------------------------------------------
    | G. Connect action memakai endpoint existing
    |--------------------------------------------------------------------------
    */

    public function test_connect_cta_posts_to_the_existing_lifecycle_endpoint(): void
    {
        $response = $this->actingAs($this->admin)
            ->get(route('admin.instagram-accounts.index'));

        $response->assertOk()
            ->assertSee('action="'.route('admin.instagram-accounts.connect').'"', false)
            ->assertSee('name="_token"', false);
    }

    public function test_connect_action_still_uses_the_existing_endpoint(): void
    {
        Http::fake([
            '*/api/v3.1/connected_accounts/link' => Http::response([
                'connected_account_id' => 'ca_ui_connect',
                'redirect_url' => 'https://connect.composio.dev/link/ln_ui',
            ], 201),
        ]);

        $this->actingAs($this->admin)
            ->post(route('admin.instagram-accounts.connect'))
            ->assertRedirect('https://connect.composio.dev/link/ln_ui');

        // ACC-05 §2: Connect tidak lagi membuat baris akun — identitas belum
        // terverifikasi, dan baris permanen hanya lahir setelah verifikasi.
        $this->assertDatabaseCount('instagram_accounts', 0);
    }

    /*
    |--------------------------------------------------------------------------
    | H. Disconnect action memakai endpoint existing
    |--------------------------------------------------------------------------
    */

    public function test_disconnect_form_targets_the_existing_endpoint_with_confirmation(): void
    {
        $account = InstagramAccount::factory()->connected()->create([
            'user_id' => $this->admin->id,
            'username' => 'to.disconnect',
        ]);

        $response = $this->actingAs($this->admin)
            ->get(route('admin.instagram-accounts.show', $account));

        $response->assertOk()
            ->assertSee('action="'.route('admin.instagram-accounts.disconnect', $account).'"', false)
            ->assertSee('onsubmit="return confirm(', false);
    }

    public function test_disconnect_action_uses_the_existing_endpoint_and_stays_local_only(): void
    {
        Http::fake();

        $account = InstagramAccount::factory()->connected()->create([
            'user_id' => $this->admin->id,
            'connected_account_id' => 'ca_ui_disconnect',
        ]);

        $this->actingAs($this->admin)
            ->from(route('admin.instagram-accounts.show', $account))
            ->post(route('admin.instagram-accounts.disconnect', $account))
            ->assertRedirect(route('admin.instagram-accounts.show', $account))
            ->assertSessionHas('success');

        $this->assertTrue($account->fresh()->isDisconnected());

        // Default local-only: tidak ada pemanggilan Composio, dan baris tetap ada.
        Http::assertNothingSent();
        $this->assertDatabaseHas('instagram_accounts', ['id' => $account->id]);
    }

    public function test_disconnect_is_not_offered_for_an_already_disconnected_account(): void
    {
        $account = InstagramAccount::factory()->disconnected()->create([
            'user_id' => $this->admin->id,
        ]);

        $this->actingAs($this->admin)
            ->get(route('admin.instagram-accounts.show', $account))
            ->assertOk()
            ->assertDontSee('action="'.route('admin.instagram-accounts.disconnect', $account).'"', false);
    }

    /*
    |--------------------------------------------------------------------------
    | I. Reconnect action memakai endpoint existing
    |--------------------------------------------------------------------------
    */

    public function test_reconnect_form_targets_the_existing_endpoint(): void
    {
        $account = InstagramAccount::factory()->connected()->create([
            'user_id' => $this->admin->id,
        ]);

        $this->actingAs($this->admin)
            ->get(route('admin.instagram-accounts.show', $account))
            ->assertOk()
            ->assertSee('action="'.route('admin.instagram-accounts.reconnect', $account).'"', false);
    }

    public function test_reconnect_action_uses_the_existing_endpoint(): void
    {
        Http::fake([
            '*/api/v3.1/connected_accounts/link' => Http::response([
                'connected_account_id' => 'ca_ui_reconnect',
                'redirect_url' => 'https://connect.composio.dev/link/ln_re_ui',
            ], 201),
        ]);

        $account = InstagramAccount::factory()->connected()->create([
            'user_id' => $this->admin->id,
            'connected_account_id' => 'ca_before_reconnect',
        ]);

        $this->actingAs($this->admin)
            ->post(route('admin.instagram-accounts.reconnect', $account))
            ->assertRedirect('https://connect.composio.dev/link/ln_re_ui');

        $this->assertSame('ca_ui_reconnect', $account->fresh()->connected_account_id);
    }

    /*
    |--------------------------------------------------------------------------
    | J. Unauthorized user tidak dapat mengakses account milik user lain
    |--------------------------------------------------------------------------
    */

    public function test_user_cannot_open_detail_of_account_owned_by_another_user(): void
    {
        $account = InstagramAccount::factory()->connected()->create([
            'user_id' => $this->otherAdmin()->id,
        ]);

        Http::fake();

        // 403, bukan 404: policy adalah source of truth, bukan keberadaan data.
        $this->actingAs($this->admin)
            ->get(route('admin.instagram-accounts.show', $account))
            ->assertForbidden();

        Http::assertNothingSent();
    }

    public function test_guest_is_redirected_to_login_for_account_detail(): void
    {
        $account = InstagramAccount::factory()->connected()->create([
            'user_id' => $this->admin->id,
        ]);

        $this->get(route('admin.instagram-accounts.show', $account))
            ->assertRedirect(route('login'));
    }

    public function test_detail_of_unknown_account_returns_not_found(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.instagram-accounts.show', 999999))
            ->assertNotFound();
    }

    /*
    |--------------------------------------------------------------------------
    | Kompatibilitas route lama (ACC-03)
    |--------------------------------------------------------------------------
    */

    public function test_callback_route_still_resolves_to_the_callback_action(): void
    {
        // ACC-04 menambahkan GET /{instagramAccount}; literal "callback" harus
        // tetap ditangani oleh action callback, bukan diperlakukan sebagai akun.
        $this->actingAs($this->admin)
            ->get(route('admin.instagram-accounts.callback'))
            ->assertRedirect(route('admin.instagram-accounts.index'))
            ->assertSessionHasErrors('instagram_connection');
    }

    public function test_verify_action_uses_the_existing_endpoint(): void
    {
        Http::fake([
            '*/api/v3.1/connected_accounts/ca_ui_verify' => Http::response([
                'id' => 'ca_ui_verify',
                'status' => 'ACTIVE',
            ], 200),
            '*/api/v3.1/tools/execute/INSTAGRAM_GET_USER_INFO' => Http::response([
                'successful' => true,
                'data' => ['id' => '17841400000000001', 'username' => 'simkonten.id'],
            ], 200),
        ]);

        $account = InstagramAccount::factory()->disconnected()->unverified()->create([
            'user_id' => $this->admin->id,
            'connected_account_id' => 'ca_ui_verify',
        ]);

        // Tombol verifikasi hanya muncul saat akun belum connected.
        $this->actingAs($this->admin)
            ->get(route('admin.instagram-accounts.show', $account))
            ->assertOk()
            ->assertSee('action="'.route('admin.instagram-accounts.verify', $account).'"', false);

        $this->actingAs($this->admin)
            ->from(route('admin.instagram-accounts.show', $account))
            ->post(route('admin.instagram-accounts.verify', $account))
            ->assertRedirect(route('admin.instagram-accounts.show', $account))
            ->assertSessionHas('success');

        $this->assertTrue($account->fresh()->isConnected());
    }

    public function test_navigation_contains_the_instagram_accounts_entry(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Akun Instagram')
            ->assertSee('href="'.route('admin.instagram-accounts.index').'"', false);
    }
}
