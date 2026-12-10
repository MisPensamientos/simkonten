<?php

namespace Tests\Feature\Instagram;

use App\Exceptions\Publishing\ComposioConnectionException;
use App\Models\InstagramAccount;
use App\Models\User;
use App\Services\Instagram\InstagramAccountLifecycleService;
use App\Services\Instagram\InstagramIdentityResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * FIX-ACC-05B — Instagram OAuth account selection.
 *
 * Masalah yang diuji: menekan "Connect Instagram" terasa selalu menyambungkan
 * akun Instagram yang sudah pernah terhubung, sehingga user tidak dapat memilih
 * akun lain lewat Meta/Facebook Login.
 *
 * Yang dapat dan tidak dapat dilakukan SIMKONTEN:
 *
 * - BISA: selalu membuat sesi Connect Link BARU, dan tidak pernah memakai
 *   `connected_account_id` lokal sebagai target autentikasi.
 * - TIDAK BISA: memaksa Meta menampilkan account picker, atau memilih akun di
 *   sisi server. Pemilihan akun terjadi pada Meta/Facebook Login dan dikendalikan
 *   oleh sesi browser user.
 *
 * Karena itu test di sini mengunci sisi SIMKONTEN-nya saja: OAuth target selalu
 * fresh, sedangkan pencocokan identitas lokal terjadi SETELAH koneksi baru
 * terverifikasi. Test yang mengklaim SIMKONTEN dapat memaksa picker tidak ada di
 * sini, karena memang bukan perilaku yang dijanjikan.
 *
 * Seluruh HTTP Composio di-fake; tidak ada test yang menyentuh API live.
 */
class InstagramOAuthAccountSelectionTest extends TestCase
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
     * Daftarkan seluruh stub dalam SATU Http::fake().
     *
     * Http::fake() berikutnya menggabungkan stub dan stub yang lebih dulu
     * terdaftar menang, jadi sesi berurutan memakai Http::sequence().
     *
     * @param  list<array{reference: string, ig_user_id: string, username: string}>  $sessions
     */
    private function fakeSessions(array $sessions): void
    {
        $links = Http::sequence();
        $identities = Http::sequence();
        $stubs = [];

        foreach ($sessions as $s) {
            $links->push([
                'link_token' => "lk_{$s['reference']}",
                'redirect_url' => "https://connect.composio.dev/link/lk_{$s['reference']}",
                'expires_at' => '2026-10-07T10:00:00Z',
                'connected_account_id' => $s['reference'],
            ], 201);

            $stubs["*/api/v3.1/connected_accounts/{$s['reference']}/revoke"] = Http::response([
                'status' => 'REVOKED',
            ], 200);

            $stubs["*/api/v3.1/connected_accounts/{$s['reference']}"] = Http::response([
                'id' => $s['reference'],
                'status' => 'ACTIVE',
            ], 200);

            $identities->push([
                'successful' => true,
                'data' => ['id' => $s['ig_user_id'], 'username' => $s['username']],
            ], 200);
        }

        $stubs['*/api/v3.1/connected_accounts/link'] = $links;
        $stubs['*/api/v3.1/tools/execute/INSTAGRAM_GET_USER_INFO'] = $identities;

        Http::fake($stubs);
    }

    /**
     * Setiap body permintaan ke /link yang tercatat.
     *
     * @return list<array<string, mixed>>
     */
    private function linkPayloads(): array
    {
        return collect(Http::recorded())
            ->filter(fn (array $pair) => str_contains($pair[0]->url(), '/connected_accounts/link'))
            ->map(fn (array $pair) => $pair[0]->data())
            ->values()
            ->all();
    }

    /*
    |--------------------------------------------------------------------------
    | A. Klik Connect selalu membuat sesi link BARU
    |--------------------------------------------------------------------------
    */

    public function test_every_connect_click_creates_a_new_link_session(): void
    {
        $this->fakeSessions([
            ['reference' => 'ca_A', 'ig_user_id' => '111', 'username' => 'account_a'],
            ['reference' => 'ca_B', 'ig_user_id' => '222', 'username' => 'account_b'],
        ]);

        $first = $this->lifecycle()->connect($this->admin);
        $second = $this->lifecycle()->connect($this->admin);

        // Dua klik → dua permintaan /link, dengan reference berbeda.
        $this->assertCount(2, $this->linkPayloads());
        $this->assertNotSame($first['connected_account_id'], $second['connected_account_id']);
        $this->assertSame('ca_A', $first['connected_account_id']);
        $this->assertSame('ca_B', $second['connected_account_id']);
    }

    public function test_link_request_never_sends_a_connected_account_id(): void
    {
        $this->fakeSessions([
            ['reference' => 'ca_A', 'ig_user_id' => '111', 'username' => 'account_a'],
        ]);

        // Bahkan ketika akun lokal sudah ada dan CONNECTED, connect() tidak boleh
        // memakai reference-nya sebagai target autentikasi (ACC-05B §2/§3).
        InstagramAccount::factory()->connected()->create([
            'user_id' => $this->admin->id,
            'connected_account_id' => 'ca_existing_local',
            'ig_user_id' => '999',
            'username' => 'existing_local',
        ]);

        $this->lifecycle()->connect($this->admin);

        $payloads = $this->linkPayloads();

        $this->assertCount(1, $payloads);

        foreach ($payloads as $payload) {
            // Target autentikasi TIDAK boleh berupa reference mana pun.
            $this->assertArrayNotHasKey('connected_account_id', $payload);
            $this->assertNotContains('ca_existing_local', $payload);
        }

        // Yang boleh dikirim hanyalah konteks sesi.
        $this->assertSame('ac_instagram_1', $payloads[0]['auth_config_id']);
        $this->assertSame((string) $this->admin->id, $payloads[0]['user_id']);
        $this->assertTrue($payloads[0]['allow_multiple']);
    }

    /*
    |--------------------------------------------------------------------------
    | B. Akun lokal TIDAK menyebabkan reuse reference-nya
    |--------------------------------------------------------------------------
    */

    public function test_existing_local_account_does_not_cause_reference_reuse(): void
    {
        $this->fakeSessions([
            ['reference' => 'ca_existing_local', 'ig_user_id' => '999', 'username' => 'existing_local'],
            ['reference' => 'ca_brand_new', 'ig_user_id' => '999', 'username' => 'existing_local'],
        ]);

        $existing = InstagramAccount::factory()->connected()->create([
            'user_id' => $this->admin->id,
            'connected_account_id' => 'ca_existing_local',
            'ig_user_id' => '999',
            'username' => 'existing_local',
        ]);

        // Connect TIDAK menyentuh akun lokal sama sekali: barisnya tetap persis
        // seperti semula, dan reference lamanya tidak dipakai ulang.
        $this->lifecycle()->connect($this->admin);

        $this->assertSame('ca_existing_local', $existing->fresh()->connected_account_id);
        $this->assertSame('999', $existing->fresh()->ig_user_id);
        $this->assertSame(1, InstagramAccount::query()->count());
    }

    /*
    |--------------------------------------------------------------------------
    | C. allow_multiple tetap aktif untuk OAuth tambahan
    |--------------------------------------------------------------------------
    */

    public function test_allow_multiple_stays_enabled_for_additional_oauth(): void
    {
        $this->fakeSessions([
            ['reference' => 'ca_one', 'ig_user_id' => '111', 'username' => 'one'],
            ['reference' => 'ca_two', 'ig_user_id' => '222', 'username' => 'two'],
        ]);

        $this->lifecycle()->connect($this->admin);
        $this->lifecycle()->connect($this->admin);

        $flags = array_column($this->linkPayloads(), 'allow_multiple');

        $this->assertSame([true, true], $flags);
    }

    public function test_callback_url_and_user_id_are_sent_on_every_session(): void
    {
        $this->fakeSessions([
            ['reference' => 'ca_one', 'ig_user_id' => '111', 'username' => 'one'],
            ['reference' => 'ca_two', 'ig_user_id' => '222', 'username' => 'two'],
        ]);

        $this->lifecycle()->connect($this->admin);
        $this->lifecycle()->connect($this->admin);

        foreach ($this->linkPayloads() as $payload) {
            $this->assertSame('ac_instagram_1', $payload['auth_config_id']);
            $this->assertSame((string) $this->admin->id, $payload['user_id']);
            // user_id dari resolver, bukan config global.
            $this->assertNotSame('pg-global-should-not-be-used', $payload['user_id']);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | D. Resolusi identitas terjadi SETELAH koneksi baru aktif
    |--------------------------------------------------------------------------
    */

    public function test_identity_is_resolved_from_the_new_connection(): void
    {
        $this->fakeSessions([
            ['reference' => 'ca_A', 'ig_user_id' => '111', 'username' => 'account_a'],
            ['reference' => 'ca_B', 'ig_user_id' => '222', 'username' => 'account_b'],
        ]);

        $first = $this->lifecycle()->connect($this->admin);
        $a = $this->lifecycle()->completeConnection($this->admin, $first['connected_account_id']);

        $second = $this->lifecycle()->connect($this->admin);
        $b = $this->lifecycle()->completeConnection($this->admin, $second['connected_account_id']);

        // Identitas yang tersimpan berasal dari koneksi BARU masing-masing sesi,
        // bukan diwarisi dari koneksi sebelumnya.
        $this->assertSame('ca_A', $a['account']->connected_account_id);
        $this->assertSame('111', $a['account']->ig_user_id);
        $this->assertSame('account_a', $a['account']->username);

        $this->assertSame('ca_B', $b['account']->connected_account_id);
        $this->assertSame('222', $b['account']->ig_user_id);
        $this->assertSame('account_b', $b['account']->username);

        // Identitas benar-benar berbeda satu sama lain.
        $this->assertNotSame($a['account']->ig_user_id, $b['account']->ig_user_id);
        $this->assertNotSame($a['account']->username, $b['account']->username);
    }

    public function test_identity_lookup_targets_the_new_reference_not_the_old_one(): void
    {
        $this->fakeSessions([
            ['reference' => 'ca_new_session', 'ig_user_id' => '111', 'username' => 'account_a'],
        ]);

        $session = $this->lifecycle()->connect($this->admin);
        $this->lifecycle()->completeConnection($this->admin, $session['connected_account_id']);

        $references = collect(Http::recorded())
            ->filter(fn (array $pair) => str_contains($pair[0]->url(), '/tools/execute/INSTAGRAM_GET_USER_INFO'))
            ->map(fn (array $pair) => $pair[0]->data()['connected_account_id'] ?? null)
            ->values()
            ->all();

        $this->assertSame(['ca_new_session'], $references);
    }

    /*
    |--------------------------------------------------------------------------
    | E. Identitas sama tidak membuat baris lokal kedua
    |--------------------------------------------------------------------------
    */

    public function test_same_identity_from_a_new_connection_does_not_duplicate_local_account(): void
    {
        $this->fakeSessions([
            ['reference' => 'ca_first', 'ig_user_id' => '111', 'username' => 'account_a'],
            ['reference' => 'ca_second', 'ig_user_id' => '111', 'username' => 'account_a'],
        ]);

        $one = $this->lifecycle()->connect($this->admin);
        $first = $this->lifecycle()->completeConnection($this->admin, $one['connected_account_id']);

        $two = $this->lifecycle()->connect($this->admin);
        $second = $this->lifecycle()->completeConnection($this->admin, $two['connected_account_id']);

        // Reference berbeda, tetapi identitasnya sama → satu baris lokal.
        $this->assertNotSame('ca_first', 'ca_second');
        $this->assertSame($first['account']->id, $second['account']->id);
        $this->assertSame(1, InstagramAccount::query()->count());
        $this->assertFalse($second['created']);
        $this->assertTrue($second['reused']);
    }

    /*
    |--------------------------------------------------------------------------
    | F. Identitas berbeda membuat akun lokal baru
    |--------------------------------------------------------------------------
    */

    public function test_different_identity_from_a_new_connection_creates_a_new_local_account(): void
    {
        $this->fakeSessions([
            ['reference' => 'ca_A', 'ig_user_id' => '111', 'username' => 'account_a'],
            ['reference' => 'ca_B', 'ig_user_id' => '222', 'username' => 'account_b'],
        ]);

        $one = $this->lifecycle()->connect($this->admin);
        $first = $this->lifecycle()->completeConnection($this->admin, $one['connected_account_id']);

        $two = $this->lifecycle()->connect($this->admin);
        $second = $this->lifecycle()->completeConnection($this->admin, $two['connected_account_id']);

        $this->assertNotSame($first['account']->id, $second['account']->id);
        $this->assertSame(2, InstagramAccount::query()->count());

        // Percobaan kedua memang membuat akun baru.
        $this->assertTrue($second['created']);
    }

    /*
    |--------------------------------------------------------------------------
    | G. Identitas disconnected diaktifkan kembali
    |--------------------------------------------------------------------------
    */

    public function test_disconnected_identity_is_reactivated_by_a_new_connection(): void
    {
        $this->fakeSessions([
            ['reference' => 'ca_new', 'ig_user_id' => '111', 'username' => 'account_a'],
        ]);

        $existing = InstagramAccount::factory()->disconnected()->create([
            'user_id' => $this->admin->id,
            'connected_account_id' => 'ca_old_dead',
            'ig_user_id' => '111',
            'username' => 'account_a',
            'last_verified_at' => null,
        ]);

        $session = $this->lifecycle()->connect($this->admin);
        $result = $this->lifecycle()->completeConnection($this->admin, $session['connected_account_id']);

        $fresh = $existing->fresh();

        // Baris yang sama diaktifkan kembali — bukan baris kedua...
        $this->assertSame($existing->id, $result['account']->id);
        $this->assertSame(1, InstagramAccount::query()->count());

        // ...status kembali CONNECTED, dan reference mati digantikan yang baru.
        $this->assertTrue($fresh->isConnected());
        $this->assertSame('ca_new', $fresh->connected_account_id);
        $this->assertNotNull($fresh->last_verified_at);

        // Identitas dan owner tidak berubah.
        $this->assertSame('111', $fresh->ig_user_id);
        $this->assertSame('account_a', $fresh->username);
        $this->assertSame($this->admin->id, $fresh->user_id);
    }

    /*
    |--------------------------------------------------------------------------
    | H. Propagasi user_id tetap benar
    |--------------------------------------------------------------------------
    */

    public function test_user_id_propagation_is_consistent_across_connect_and_complete(): void
    {
        $this->fakeSessions([
            ['reference' => 'ca_A', 'ig_user_id' => '111', 'username' => 'account_a'],
        ]);

        $session = $this->lifecycle()->connect($this->admin);
        $this->lifecycle()->completeConnection($this->admin, $session['connected_account_id']);

        $linkUserId = collect($this->linkPayloads())->first()['user_id'];

        $executeUserId = collect(Http::recorded())
            ->first(fn (array $pair) => str_contains($pair[0]->url(), '/tools/execute/INSTAGRAM_GET_USER_INFO'))[0]
            ->data()['user_id'];

        // CONNECT dan penyelesaian identitas memakai user_id yang sama.
        $this->assertSame($linkUserId, $executeUserId);
        $this->assertSame((string) $this->admin->id, $executeUserId);
    }

    public function test_different_users_get_different_composio_user_ids(): void
    {
        $other = User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);

        $this->fakeSessions([
            ['reference' => 'ca_A', 'ig_user_id' => '111', 'username' => 'account_a'],
            ['reference' => 'ca_B', 'ig_user_id' => '222', 'username' => 'account_b'],
        ]);

        $this->lifecycle()->connect($this->admin);
        $this->lifecycle()->connect($other);

        $userIds = array_column($this->linkPayloads(), 'user_id');

        $this->assertSame([(string) $this->admin->id, (string) $other->id], $userIds);
        $this->assertNotSame($userIds[0], $userIds[1]);
    }

    /*
    |--------------------------------------------------------------------------
    | I. Sesi pending terikat pada user yang terautentikasi
    |--------------------------------------------------------------------------
    */

    public function test_callback_without_own_pending_session_sends_nothing(): void
    {
        Http::fake();

        // Tanpa sesi pending miliknya sendiri, callback tidak boleh menyentuh
        // Composio sama sekali.
        $this->actingAs($this->admin)
            ->get(route('admin.instagram-accounts.callback'))
            ->assertRedirect(route('admin.instagram-accounts.index'))
            ->assertSessionHasErrors('instagram_connection');

        Http::assertNothingSent();
        $this->assertDatabaseCount('instagram_accounts', 0);
    }

    public function test_reference_belonging_to_another_composio_user_is_rejected(): void
    {
        // Jaminan yang sebenarnya: reference diverifikasi server-side memakai
        // Composio user_id milik user yang sedang masuk. Reference milik user
        // lain ditolak oleh Composio, sehingga tidak pernah menjadi akun lokal.
        Http::fake([
            '*/api/v3.1/connected_accounts/link' => Http::response([
                'connected_account_id' => 'ca_other_users_reference',
                'redirect_url' => 'https://connect.composio.dev/link/lk_other',
            ], 201),
            '*/api/v3.1/connected_accounts/ca_other_users_reference' => Http::response([
                'id' => 'ca_other_users_reference',
                'status' => 'ACTIVE',
            ], 200),
            // Composio menolak karena user_id tidak cocok dengan pemilik koneksi.
            '*/api/v3.1/tools/execute/INSTAGRAM_GET_USER_INFO' => Http::response([
                'successful' => false,
                'error' => 'Connected account user ID does not match the provided user ID.',
                'data' => [],
            ], 400),
        ]);

        $this->actingAs($this->admin)->post(route('admin.instagram-accounts.connect'));

        $this->actingAs($this->admin)
            ->post(route('admin.instagram-accounts.complete'))
            ->assertSessionHasErrors('instagram_connection');

        // Tidak ada baris yang lahir dari koneksi milik user lain.
        $this->assertDatabaseCount('instagram_accounts', 0);
    }

    public function test_callback_ignores_frontend_supplied_identity_parameters(): void
    {
        $this->fakeSessions([
            ['reference' => 'ca_real', 'ig_user_id' => '111', 'username' => 'real_account'],
        ]);

        $this->actingAs($this->admin)->post(route('admin.instagram-accounts.connect'));

        // Parameter yang dipalsukan dari frontend tidak boleh dipercaya: identitas
        // tetap berasal dari eksekusi tool server-side terhadap reference sesi.
        $this->actingAs($this->admin)
            ->get(route('admin.instagram-accounts.callback', [
                'connected_account_id' => 'ca_attacker_supplied',
                'ig_user_id' => '999999999',
                'username' => 'attacker',
            ]))
            ->assertRedirect(route('admin.instagram-accounts.index'));

        $account = InstagramAccount::query()->sole();

        $this->assertSame('ca_real', $account->connected_account_id);
        $this->assertSame('111', $account->ig_user_id);
        $this->assertSame('real_account', $account->username);
        $this->assertSame($this->admin->id, $account->user_id);
    }

    /*
    |--------------------------------------------------------------------------
    | J. Tidak ada kredensial yang bocor ke frontend
    |--------------------------------------------------------------------------
    */

    public function test_connect_redirects_to_an_external_oauth_url_without_exposing_credentials(): void
    {
        $this->fakeSessions([
            ['reference' => 'ca_A', 'ig_user_id' => '111', 'username' => 'account_a'],
        ]);

        $response = $this->actingAs($this->admin)
            ->post(route('admin.instagram-accounts.connect'));

        // Redirect menuju halaman otorisasi milik provider, bukan halaman internal.
        $response->assertRedirect('https://connect.composio.dev/link/lk_ca_A');

        $target = $response->headers->get('Location');
        $this->assertStringStartsWith('https://', $target);

        // Tidak ada kredensial yang diselipkan ke URL redirect.
        $this->assertStringNotContainsString('test_key_123', $target);
        $this->assertStringNotContainsString('ac_instagram_1', $target);
    }

    public function test_account_list_never_exposes_connected_account_id(): void
    {
        $this->fakeSessions([
            ['reference' => 'ca_must_not_leak', 'ig_user_id' => '111', 'username' => 'account_a'],
        ]);

        $session = $this->lifecycle()->connect($this->admin);
        $this->lifecycle()->completeConnection($this->admin, $session['connected_account_id']);

        $this->actingAs($this->admin)
            ->get(route('admin.instagram-accounts.index'))
            ->assertOk()
            ->assertDontSee('ca_must_not_leak')
            ->assertSee('@account_a');

        $this->actingAs($this->admin)
            ->get(route('admin.instagram-accounts.show', InstagramAccount::query()->sole()))
            ->assertOk()
            ->assertDontSee('ca_must_not_leak');
    }

    /*
    |--------------------------------------------------------------------------
    | UI guidance (§11) — tanpa picker palsu, tanpa kebocoran reference
    |--------------------------------------------------------------------------
    */

    public function test_account_list_guides_the_user_towards_meta_selection(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.instagram-accounts.index'))
            ->assertOk()
            ->assertSee('Anda akan diarahkan ke Meta untuk memilih akun Instagram.')

            // SIMKONTEN tidak menawarkan pemilihan akun sendiri.
            ->assertDontSee('Pilih Akun')
            ->assertDontSee('account picker')
            ->assertDontSee('ca_');
    }

    public function test_account_detail_guides_the_user_towards_meta_selection(): void
    {
        $account = InstagramAccount::factory()->connected()->create([
            'user_id' => $this->admin->id,
            'connected_account_id' => 'ca_detail_guide',
            'ig_user_id' => '111',
            'username' => 'account_a',
        ]);

        $this->actingAs($this->admin)
            ->get(route('admin.instagram-accounts.show', $account))
            ->assertOk()
            ->assertSee('Anda akan diarahkan ke Meta untuk memilih akun Instagram.')
            ->assertDontSee('ca_detail_guide');
    }

    /*
    |--------------------------------------------------------------------------
    | Reconnect juga harus memakai sesi BARU (ACC-05B §2)
    |--------------------------------------------------------------------------
    */

    public function test_reconnect_creates_a_fresh_link_session(): void
    {
        $this->fakeSessions([
            ['reference' => 'ca_fresh_again', 'ig_user_id' => '111', 'username' => 'account_a'],
        ]);

        $account = InstagramAccount::factory()->connected()->create([
            'user_id' => $this->admin->id,
            'connected_account_id' => 'ca_stale_reference',
            'ig_user_id' => '111',
            'username' => 'account_a',
        ]);

        $result = $this->lifecycle()->reconnect($account, $this->admin);

        // Sesi baru, reference baru.
        $this->assertSame('ca_fresh_again', $result['account']->connected_account_id);
        $this->assertTrue($result['reference_changed']);

        // Reference lama tidak pernah dikirim sebagai target autentikasi.
        foreach ($this->linkPayloads() as $payload) {
            $this->assertArrayNotHasKey('connected_account_id', $payload);
        }

        $this->assertCount(1, $this->linkPayloads());
    }

    public function test_reconnect_fails_loudly_when_composio_returns_no_reference(): void
    {
        // FIX-ACC-05B: sebelumnya reference LAMA dipakai sebagai fallback, sehingga
        // akun mempertahankan reference mati dan penyelesaian sesi berikutnya
        // memverifikasi reference yang salah. Sekarang ini kegagalan eksplisit.
        Http::fake([
            '*/api/v3.1/connected_accounts/link' => Http::response([
                'link_token' => 'lk_no_reference',
                'redirect_url' => 'https://connect.composio.dev/link/lk_no_reference',
            ], 201),
        ]);

        $account = InstagramAccount::factory()->connected()->create([
            'user_id' => $this->admin->id,
            'connected_account_id' => 'ca_must_stay_untouched',
            'ig_user_id' => '111',
            'username' => 'account_a',
        ]);

        try {
            $this->lifecycle()->reconnect($account, $this->admin);
            $this->fail('Reconnect seharusnya gagal bila Composio tidak mengembalikan reference.');
        } catch (ComposioConnectionException $e) {
            $this->assertStringContainsString('connected_account_id', $e->getMessage());
        }

        // Reference lama TIDAK ditimpa oleh nilai yang tidak diketahui.
        $this->assertSame('ca_must_stay_untouched', $account->fresh()->connected_account_id);
    }

    public function test_identity_lookup_failure_surfaces_as_a_connection_error(): void
    {
        // FIX-ACC-05B: `ComposioClient` melempar `ComposioExecutionException`,
        // sedangkan controller hanya menangkap `ComposioConnectionException`.
        // Tanpa penerjemahan di resolver, kegagalan identitas yang wajar tampil
        // sebagai 500 alih-alih pesan yang dapat dibaca.
        Http::fake([
            '*/api/v3.1/connected_accounts/link' => Http::response([
                'connected_account_id' => 'ca_identity_fails',
                'redirect_url' => 'https://connect.composio.dev/link/lk_fail',
            ], 201),
            '*/api/v3.1/connected_accounts/ca_identity_fails' => Http::response([
                'id' => 'ca_identity_fails',
                'status' => 'ACTIVE',
            ], 200),
            '*/api/v3.1/tools/execute/INSTAGRAM_GET_USER_INFO' => Http::response([
                'successful' => false,
                'error' => 'Connected account user ID does not match the provided user ID.',
                'data' => [],
            ], 400),
        ]);

        $this->actingAs($this->admin)->post(route('admin.instagram-accounts.connect'));

        $this->actingAs($this->admin)
            ->post(route('admin.instagram-accounts.complete'))
            ->assertSessionHasErrors('instagram_connection');

        $this->assertDatabaseCount('instagram_accounts', 0);
    }

    public function test_resolver_translates_composio_execution_failure(): void
    {
        Http::fake([
            '*/api/v3.1/tools/execute/INSTAGRAM_GET_USER_INFO' => Http::response([
                'successful' => false,
                'error' => 'boom',
                'data' => [],
            ], 400),
        ]);

        $account = InstagramAccount::factory()->create([
            'user_id' => $this->admin->id,
            'connected_account_id' => 'ca_translate',
        ]);

        $this->expectException(ComposioConnectionException::class);

        app(InstagramIdentityResolver::class)->resolve($account);
    }

    public function test_verify_records_error_instead_of_throwing_when_identity_fails(): void
    {
        Http::fake([
            '*/api/v3.1/connected_accounts/ca_verify_fail' => Http::response([
                'id' => 'ca_verify_fail',
                'status' => 'ACTIVE',
            ], 200),
            '*/api/v3.1/tools/execute/INSTAGRAM_GET_USER_INFO' => Http::response([
                'successful' => false,
                'error' => 'identity unavailable',
                'data' => [],
            ], 400),
        ]);

        $account = InstagramAccount::factory()->create([
            'user_id' => $this->admin->id,
            'connected_account_id' => 'ca_verify_fail',
        ]);

        // verify() menangkap ComposioConnectionException dan menandai akun error —
        // bukan membiarkan exception naik ke pemanggil.
        $result = $this->lifecycle()->verify($account);

        $this->assertTrue($result->isError());
        $this->assertNotNull($result->last_error);
    }

    /*
    |--------------------------------------------------------------------------
    | Security — identitas tidak pernah datang dari input pengguna
    |--------------------------------------------------------------------------
    */

    public function test_lifecycle_never_accepts_identity_from_request_input(): void
    {
        $this->fakeSessions([
            ['reference' => 'ca_verified', 'ig_user_id' => '111', 'username' => 'real_account'],
        ]);

        // complete() hanya membaca reference dari session; tidak ada parameter
        // identitas yang dapat disuntikkan.
        $this->actingAs($this->admin)->post(route('admin.instagram-accounts.connect'));

        $this->actingAs($this->admin)->post(route('admin.instagram-accounts.complete'), [
            'ig_user_id' => '999999999',
            'username' => 'attacker',
            'connected_account_id' => 'ca_attacker',
        ]);

        $account = InstagramAccount::query()->sole();

        $this->assertSame('ca_verified', $account->connected_account_id);
        $this->assertSame('111', $account->ig_user_id);
        $this->assertSame('real_account', $account->username);
    }

    public function test_completion_uses_the_session_reference_even_when_another_is_posted(): void
    {
        $this->fakeSessions([
            ['reference' => 'ca_session_ref', 'ig_user_id' => '111', 'username' => 'account_a'],
        ]);

        $this->actingAs($this->admin)->post(route('admin.instagram-accounts.connect'));

        $this->actingAs($this->admin)->post(route('admin.instagram-accounts.complete'), [
            'connected_account_id' => 'ca_other_users_reference',
        ]);

        $this->assertSame(
            0,
            DB::table('instagram_accounts')->where('connected_account_id', 'ca_other_users_reference')->count()
        );

        $this->assertSame('ca_session_ref', InstagramAccount::query()->sole()->connected_account_id);
    }
}
