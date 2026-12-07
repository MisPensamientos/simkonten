<?php

namespace Tests\Feature\Instagram;

use App\Models\InstagramAccount;
use App\Models\User;
use App\Services\Instagram\InstagramAccountLifecycleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * ACC-05 — Identity deduplication & connection history.
 *
 * Yang diuji di sini adalah aturan identitas dan perilaku yang terlihat lewat
 * HTTP: satu Instagram identity hanya memiliki satu local account history per
 * SIMKONTEN user, dan history tidak pernah hilang saat akun diputus.
 *
 * Seluruh HTTP Composio di-fake; tidak ada test yang menyentuh API live.
 */
class InstagramAccountIdentityDedupTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('services.composio.api_key', 'test_key_123');
        Config::set('services.composio.base_url', 'https://backend.composio.dev');
        Config::set('services.composio.auth_config_id', 'ac_instagram_1');

        $this->admin = User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);
    }

    /**
     * Daftarkan SELURUH stub Composio dalam SATU panggilan Http::fake().
     *
     * Pemanggilan Http::fake() berikutnya MENGGABUNG stub dan stub yang lebih
     * dulu terdaftar selalu menang. Test yang memakai dua sesi koneksi karena
     * itu tidak boleh memanggil fake() dua kali: pola `/link` yang sama akan
     * dibayangi stub pertama, sehingga sesi kedua diam-diam mengembalikan
     * reference yang pertama dan test berhenti menguji apa yang dimaksudkannya.
     * Pola yang dipakai berulang di sini memakai Http::sequence().
     *
     * @param  list<array{reference: string, ig_user_id?: string, username?: string, status?: string}>  $sessions
     *                                                                                                             Satu entri per siklus connect; urutannya menentukan urutan respons.
     */
    private function fakeSessions(array $sessions): void
    {
        $links = Http::sequence();
        $identities = Http::sequence();
        $stubs = [];

        foreach ($sessions as $session) {
            $reference = $session['reference'];

            $links->push([
                'link_token' => "ln_{$reference}",
                'redirect_url' => "https://connect.composio.dev/link/ln_{$reference}",
                'expires_at' => '2026-10-07T10:00:00Z',
                'connected_account_id' => $reference,
            ], 201);

            // Pola revoke terdaftar SEBELUM pola detail yang lebih umum, karena
            // stub yang lebih dulu cocok yang menang.
            $stubs["*/api/v3.1/connected_accounts/{$reference}/revoke"] = Http::response([
                'status' => 'REVOKED',
            ], 200);

            $stubs["*/api/v3.1/connected_accounts/{$reference}"] = Http::response([
                'id' => $reference,
                'status' => $session['status'] ?? 'ACTIVE',
            ], 200);

            $identities->push([
                'successful' => true,
                'data' => [
                    'id' => $session['ig_user_id'] ?? '38603084786005293',
                    'username' => $session['username'] ?? 'testingsimkonten',
                ],
            ], 200);
        }

        $stubs['*/api/v3.1/connected_accounts/link'] = $links;
        $stubs['*/api/v3.1/tools/execute/INSTAGRAM_GET_USER_INFO'] = $identities;

        Http::fake($stubs);
    }

    /**
     * Satu sesi connect → complete dengan identitas default.
     */
    private function fakeSession(
        string $reference = 'ca_dedup_1',
        string $igUserId = '38603084786005293',
        string $username = 'testingsimkonten'
    ): void {
        $this->fakeSessions([[
            'reference' => $reference,
            'ig_user_id' => $igUserId,
            'username' => $username,
        ]]);
    }

    /*
    |--------------------------------------------------------------------------
    | A. Identitas adalah (user_id, ig_user_id), bukan connected_account_id
    |--------------------------------------------------------------------------
    */

    public function test_schema_treats_user_and_ig_user_id_as_the_unique_identity(): void
    {
        $this->assertTrue(Schema::hasColumn('instagram_accounts', 'superseded_at'));
        $this->assertTrue(Schema::hasColumn('instagram_accounts', 'superseded_reason'));

        $indexes = collect(Schema::getIndexes('instagram_accounts'))->pluck('name')->all();

        $this->assertContains('instagram_accounts_active_identity_unique', $indexes);
    }

    public function test_two_different_references_for_one_identity_do_not_create_two_accounts(): void
    {
        // Dua sesi, dua reference, satu identitas — didaftarkan sekaligus.
        $this->fakeSessions([
            ['reference' => 'ca_ref_one'],
            ['reference' => 'ca_ref_two'],
        ]);

        $this->actingAs($this->admin)->post(route('admin.instagram-accounts.connect'));
        $this->actingAs($this->admin)->post(route('admin.instagram-accounts.complete'));

        $this->actingAs($this->admin)->post(route('admin.instagram-accounts.connect'));
        $this->actingAs($this->admin)->post(route('admin.instagram-accounts.complete'));

        // Satu identitas → satu akun, walaupun dua reference pernah dipakai.
        $this->assertSame(
            1,
            InstagramAccount::query()->where('user_id', $this->admin->id)->active()->count()
        );

        // Dua sesi memang benar-benar berjalan (bukan sesi kedua yang dibayangi).
        $this->assertSame(
            2,
            collect(Http::recorded())
                ->filter(fn (array $pair) => str_contains($pair[0]->url(), '/connected_accounts/link'))
                ->count()
        );
    }

    /*
    |--------------------------------------------------------------------------
    | B. Tidak ada baris permanen sebelum identitas terverifikasi
    |--------------------------------------------------------------------------
    */

    public function test_connect_does_not_persist_an_account_before_identity_is_verified(): void
    {
        $this->fakeSession();

        $this->actingAs($this->admin)
            ->post(route('admin.instagram-accounts.connect'))
            ->assertRedirect('https://connect.composio.dev/link/ln_ca_dedup_1');

        // Inilah akar hilangnya baris "Akun belum terverifikasi".
        $this->assertSame(0, InstagramAccount::query()->count());
    }

    public function test_unverified_connection_never_becomes_an_account_row(): void
    {
        Http::fake([
            '*/api/v3.1/connected_accounts/link' => Http::response([
                'connected_account_id' => 'ca_unverified',
                'redirect_url' => 'https://connect.composio.dev/link/ln_u',
            ], 201),
            '*/api/v3.1/connected_accounts/ca_unverified' => Http::response([
                'id' => 'ca_unverified',
                'status' => 'ACTIVE',
            ], 200),
            '*/api/v3.1/tools/execute/INSTAGRAM_GET_USER_INFO' => Http::response([
                'successful' => true,
                'data' => [],
            ], 200),
        ]);

        $this->actingAs($this->admin)->post(route('admin.instagram-accounts.connect'));

        $this->actingAs($this->admin)
            ->post(route('admin.instagram-accounts.complete'))
            ->assertSessionHasErrors('instagram_connection');

        // Tidak ada baris sama sekali — bukan baris tanpa identitas.
        $this->assertSame(0, InstagramAccount::query()->count());

        $this->actingAs($this->admin)
            ->get(route('admin.instagram-accounts.index'))
            ->assertDontSee('Akun belum terverifikasi');
    }

    /*
    |--------------------------------------------------------------------------
    | C. Penyelesaian sesi membuat akun hanya setelah identitas terbaca
    |--------------------------------------------------------------------------
    */

    public function test_completion_persists_the_account_with_its_verified_identity(): void
    {
        $this->fakeSession();

        $this->actingAs($this->admin)->post(route('admin.instagram-accounts.connect'));

        $this->actingAs($this->admin)
            ->post(route('admin.instagram-accounts.complete'))
            ->assertRedirect(route('admin.instagram-accounts.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('instagram_accounts', [
            'user_id' => $this->admin->id,
            'connected_account_id' => 'ca_dedup_1',
            'ig_user_id' => '38603084786005293',
            'username' => 'testingsimkonten',
            'status' => InstagramAccount::STATUS_CONNECTED,
        ]);
    }

    public function test_completion_without_a_pending_session_is_rejected(): void
    {
        Http::fake();

        $this->actingAs($this->admin)
            ->from(route('admin.instagram-accounts.index'))
            ->post(route('admin.instagram-accounts.complete'))
            ->assertRedirect(route('admin.instagram-accounts.index'))
            ->assertSessionHasErrors('instagram_connection');

        Http::assertNothingSent();
        $this->assertSame(0, InstagramAccount::query()->count());
    }

    /*
    |--------------------------------------------------------------------------
    | D. Duplicate connect: baris lama dipakai ulang, tidak ada baris baru
    |--------------------------------------------------------------------------
    */

    public function test_duplicate_connect_reuses_the_existing_row_and_keeps_its_local_id(): void
    {
        $this->fakeSessions([
            ['reference' => 'ca_first'],
            ['reference' => 'ca_second'],
        ]);

        $this->actingAs($this->admin)->post(route('admin.instagram-accounts.connect'));
        $this->actingAs($this->admin)->post(route('admin.instagram-accounts.complete'));

        $original = InstagramAccount::query()->sole();

        $this->actingAs($this->admin)->post(route('admin.instagram-accounts.connect'));
        $this->actingAs($this->admin)->post(route('admin.instagram-accounts.complete'));

        $after = InstagramAccount::query()->sole();

        $this->assertSame($original->id, $after->id);
        $this->assertTrue($after->isConnected());
        $this->assertSame('38603084786005293', $after->ig_user_id);
    }

    public function test_duplicate_connect_revokes_the_new_connection_without_deleting_it(): void
    {
        $this->fakeSessions([
            ['reference' => 'ca_keep'],
            ['reference' => 'ca_duplicate'],
        ]);

        $this->actingAs($this->admin)->post(route('admin.instagram-accounts.connect'));
        $this->actingAs($this->admin)->post(route('admin.instagram-accounts.complete'));

        $this->actingAs($this->admin)->post(route('admin.instagram-accounts.connect'));
        $this->actingAs($this->admin)->post(route('admin.instagram-accounts.complete'));

        // Sesi kedua benar-benar menghasilkan reference-nya sendiri, dan koneksi
        // duplikatnya dicabut lewat revoke (record Composio dipertahankan, §5).
        Http::assertSent(fn ($request) => $request->method() === 'POST'
            && str_contains($request->url(), '/connected_accounts/ca_duplicate/revoke'));

        // ...dan DELETE tidak dipakai (ACC-05 §5).
        Http::assertNotSent(fn ($request) => $request->method() === 'DELETE');

        // Reference lama yang masih hidup tetap dipakai pada baris yang sama.
        $this->assertSame('ca_keep', InstagramAccount::query()->sole()->connected_account_id);
    }

    /*
    |--------------------------------------------------------------------------
    | E. Reconnect dengan identitas sama: LOCAL ID TETAP
    |--------------------------------------------------------------------------
    */

    public function test_reconnect_with_the_same_identity_updates_the_existing_row(): void
    {
        $this->fakeSessions([
            ['reference' => 'ca_before'],
            ['reference' => 'ca_after'],
        ]);

        $this->actingAs($this->admin)->post(route('admin.instagram-accounts.connect'));
        $this->actingAs($this->admin)->post(route('admin.instagram-accounts.complete'));

        $account = InstagramAccount::query()->sole();

        $this->actingAs($this->admin)
            ->post(route('admin.instagram-accounts.reconnect', $account))
            ->assertRedirect('https://connect.composio.dev/link/ln_ca_after');

        $this->actingAs($this->admin)->post(route('admin.instagram-accounts.complete'));

        $after = InstagramAccount::query()->sole();

        $this->assertSame($account->id, $after->id);
        $this->assertTrue($after->isConnected());
        $this->assertSame('38603084786005293', $after->ig_user_id);
    }

    /*
    |--------------------------------------------------------------------------
    | F. Disconnect mempertahankan history
    |--------------------------------------------------------------------------
    */

    public function test_disconnect_keeps_the_row_and_its_identity(): void
    {
        $this->fakeSession();
        $this->actingAs($this->admin)->post(route('admin.instagram-accounts.connect'));
        $this->actingAs($this->admin)->post(route('admin.instagram-accounts.complete'));

        $account = InstagramAccount::query()->sole();

        $this->actingAs($this->admin)
            ->post(route('admin.instagram-accounts.disconnect', $account))
            ->assertSessionHas('success');

        $after = InstagramAccount::query()->sole();

        // Baris TIDAK dihapus, identitas dan history-nya tetap ada, dan ia tidak
        // berubah menjadi baris "belum terverifikasi".
        $this->assertSame($account->id, $after->id);
        $this->assertSame('38603084786005293', $after->ig_user_id);
        $this->assertSame('testingsimkonten', $after->username);
        $this->assertNotNull($after->last_verified_at);
        $this->assertTrue($after->isDisconnected());
        $this->assertFalse($after->isSuperseded());
    }

    public function test_disconnected_account_is_still_listed_and_counted(): void
    {
        $this->fakeSession();
        $this->actingAs($this->admin)->post(route('admin.instagram-accounts.connect'));
        $this->actingAs($this->admin)->post(route('admin.instagram-accounts.complete'));

        $account = InstagramAccount::query()->sole();
        $this->actingAs($this->admin)->post(route('admin.instagram-accounts.disconnect', $account));

        $response = $this->actingAs($this->admin)->get(route('admin.instagram-accounts.index'));

        $response->assertOk()->assertSee('@testingsimkonten');

        $this->assertSame(1, $response->viewData('accounts')->total());
        $this->assertSame(0, $response->viewData('connectedCount'));
        $this->assertSame(1, $response->viewData('disconnectedCount'));
    }

    /*
    |--------------------------------------------------------------------------
    | G. Account List hanya menampilkan akun terverifikasi
    |--------------------------------------------------------------------------
    */

    public function test_account_list_shows_only_verified_active_accounts(): void
    {
        $this->fakeSession();
        $this->actingAs($this->admin)->post(route('admin.instagram-accounts.connect'));
        $this->actingAs($this->admin)->post(route('admin.instagram-accounts.complete'));

        // Ditambah baris sisa percobaan OAuth dan satu baris history superseded.
        InstagramAccount::factory()->disconnected()->unverified()->create([
            'user_id' => $this->admin->id,
        ]);

        $history = InstagramAccount::factory()->disconnected()->create([
            'user_id' => $this->admin->id,
            'connected_account_id' => 'ca_history_row',
            'ig_user_id' => '17841400000000009',
            'username' => 'akun.lama',
        ]);

        $history->update([
            'superseded_at' => now(),
            'superseded_reason' => InstagramAccount::SUPERSEDED_DUPLICATE_IDENTITY,
        ]);

        $response = $this->actingAs($this->admin)->get(route('admin.instagram-accounts.index'));

        $response->assertOk()
            ->assertSee('@testingsimkonten')
            ->assertDontSee('Akun belum terverifikasi')
            ->assertDontSee('akun.lama');

        $this->assertSame(1, $response->viewData('accounts')->total());
    }

    public function test_summary_counts_ignore_unverified_and_superseded_rows(): void
    {
        $this->fakeSession();
        $this->actingAs($this->admin)->post(route('admin.instagram-accounts.connect'));
        $this->actingAs($this->admin)->post(route('admin.instagram-accounts.complete'));

        // Lima baris sisa percobaan OAuth tidak boleh menambah Total Akun (§10).
        InstagramAccount::factory()->disconnected()->unverified()->count(5)->create([
            'user_id' => $this->admin->id,
        ]);

        $response = $this->actingAs($this->admin)->get(route('admin.instagram-accounts.index'));

        $this->assertSame(1, $response->viewData('accounts')->total());
        $this->assertSame(1, $response->viewData('connectedCount'));
        $this->assertSame(0, $response->viewData('disconnectedCount'));
        $this->assertSame(0, $response->viewData('errorCount'));
    }

    /*
    |--------------------------------------------------------------------------
    | H. Isolasi antar-user tidak berubah
    |--------------------------------------------------------------------------
    */

    public function test_identity_uniqueness_is_per_user_not_global(): void
    {
        $other = User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);

        InstagramAccount::factory()->connected()->create([
            'user_id' => $other->id,
            'connected_account_id' => 'ca_other_owner',
            'ig_user_id' => '38603084786005293',
            'username' => 'testingsimkonten',
        ]);

        // Identitas yang sama boleh dimiliki user berbeda...
        $this->fakeSession();
        $this->actingAs($this->admin)->post(route('admin.instagram-accounts.connect'));
        $this->actingAs($this->admin)->post(route('admin.instagram-accounts.complete'));

        $this->assertSame(2, InstagramAccount::query()
            ->where('ig_user_id', '38603084786005293')->count());

        // ...tetapi Account List tetap hanya menampilkan milik user sendiri.
        $response = $this->actingAs($this->admin)->get(route('admin.instagram-accounts.index'));

        $this->assertSame(1, $response->viewData('accounts')->total());
        $this->assertSame($this->admin->id, $response->viewData('accounts')->first()->user_id);
    }

    public function test_user_cannot_open_detail_of_an_account_owned_by_another_user(): void
    {
        $other = User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);

        $account = InstagramAccount::factory()->connected()->create(['user_id' => $other->id]);

        $this->actingAs($this->admin)
            ->get(route('admin.instagram-accounts.show', $account))
            ->assertForbidden();
    }

    /*
    |--------------------------------------------------------------------------
    | I. Akun kedua dengan identitas berbeda tetap didukung
    |--------------------------------------------------------------------------
    */

    public function test_a_genuinely_different_identity_creates_a_second_account(): void
    {
        $this->fakeSessions([
            ['reference' => 'ca_akun_satu', 'ig_user_id' => '17841400000000001', 'username' => 'akun.satu'],
            ['reference' => 'ca_akun_dua', 'ig_user_id' => '17841400000000002', 'username' => 'akun.dua'],
        ]);

        $this->actingAs($this->admin)->post(route('admin.instagram-accounts.connect'));
        $this->actingAs($this->admin)->post(route('admin.instagram-accounts.complete'));

        $this->actingAs($this->admin)->post(route('admin.instagram-accounts.connect'));
        $this->actingAs($this->admin)->post(route('admin.instagram-accounts.complete'));

        $response = $this->actingAs($this->admin)->get(route('admin.instagram-accounts.index'));

        $response->assertOk()->assertSee('@akun.satu')->assertSee('@akun.dua');

        $this->assertSame(2, $response->viewData('accounts')->total());
        $this->assertSame(2, $response->viewData('connectedCount'));

        // Multi-account publishing TIDAK diperkenalkan: dua akun ini tetap
        // terpisah dan masing-masing memiliki reference sendiri.
        $this->assertSame(
            2,
            InstagramAccount::query()->distinct()->count('connected_account_id')
        );
    }

    /*
    |--------------------------------------------------------------------------
    | J. Akses daftar tetap tunduk pada policy
    |--------------------------------------------------------------------------
    */

    public function test_inactive_admin_cannot_read_or_mutate_accounts(): void
    {
        $inactive = User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'is_active' => false,
        ]);

        Http::fake();

        $this->actingAs($inactive)
            ->get(route('admin.instagram-accounts.index'))
            ->assertForbidden();

        $this->actingAs($inactive)
            ->post(route('admin.instagram-accounts.connect'))
            ->assertForbidden();

        $this->actingAs($inactive)
            ->post(route('admin.instagram-accounts.complete'))
            ->assertForbidden();

        Http::assertNothingSent();
    }

    /*
    |--------------------------------------------------------------------------
    | K. History tidak pernah dihapus oleh dedup
    |--------------------------------------------------------------------------
    */

    public function test_dedup_never_deletes_rows(): void
    {
        $this->fakeSessions([
            ['reference' => 'ca_baseline'],
            ['reference' => 'ca_again'],
        ]);

        $this->actingAs($this->admin)->post(route('admin.instagram-accounts.connect'));
        $this->actingAs($this->admin)->post(route('admin.instagram-accounts.complete'));

        $before = InstagramAccount::query()->count();

        $this->actingAs($this->admin)->post(route('admin.instagram-accounts.connect'));
        $this->actingAs($this->admin)->post(route('admin.instagram-accounts.complete'));

        $this->assertSame($before, InstagramAccount::query()->count());
    }

    public function test_verify_supersedes_a_competing_active_row_instead_of_failing(): void
    {
        // Dua baris dengan identitas sama tidak dapat hidup bersama sebagai akun
        // aktif, tetapi reconcile harus MENANDAI, bukan menghapus.
        $account = InstagramAccount::factory()->connected()->create([
            'user_id' => $this->admin->id,
            'connected_account_id' => 'ca_competing',
            'ig_user_id' => '17841400000000005',
            'username' => 'lama',
        ]);

        InstagramAccount::factory()->connected()->create([
            'user_id' => $this->admin->id,
            'connected_account_id' => 'ca_winner',
            'ig_user_id' => '17841400000000006',
            'username' => 'baru',
        ]);

        $competitor = InstagramAccount::factory()->disconnected()->unverified()->create([
            'user_id' => $this->admin->id,
            'connected_account_id' => 'ca_moves_in',
        ]);

        Http::fake([
            '*/api/v3.1/connected_accounts/ca_moves_in' => Http::response([
                'id' => 'ca_moves_in',
                'status' => 'ACTIVE',
            ], 200),
            '*/api/v3.1/tools/execute/INSTAGRAM_GET_USER_INFO' => Http::response([
                'successful' => true,
                'data' => ['id' => '17841400000000006', 'username' => 'baru'],
            ], 200),
        ]);

        app(InstagramAccountLifecycleService::class)->verify($competitor);

        // Baris yang kalah ditandai superseded — bukan dihapus.
        $this->assertDatabaseHas('instagram_accounts', [
            'connected_account_id' => 'ca_winner',
            'superseded_reason' => InstagramAccount::SUPERSEDED_DUPLICATE_IDENTITY,
        ]);

        // Dan hanya satu baris aktif untuk identitas tersebut.
        $this->assertSame(1, InstagramAccount::query()
            ->where('ig_user_id', '17841400000000006')->active()->count());

        $this->assertTrue($account->fresh()->isConnected());
    }
}
