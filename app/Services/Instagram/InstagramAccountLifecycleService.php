<?php

namespace App\Services\Instagram;

use App\Exceptions\Publishing\ComposioConnectionException;
use App\Models\InstagramAccount;
use App\Models\User;
use App\Services\Publishing\Composio\ComposioClient;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * ACC-03: Backend lifecycle koneksi akun Instagram via Composio.
 *
 * Alur yang didukung (evidence ACC-01):
 *
 *   Connect   → auth config → /connected_accounts/link → redirect_url
 *   Authorize → end user menyetujui di sisi Instagram/Meta
 *   Callback  → server-side verification (GET /connected_accounts/{id})
 *   Verify    → status ACTIVE? → identity (INSTAGRAM_GET_USER_INFO)
 *   Persist   → InstagramAccount CONNECTED
 *   Reconnect → /link dipanggil ulang; connected_account_id boleh berubah
 *   Disconnect→ LOCAL state only (lihat catatan DECISION REQUIRED di bawah)
 *
 * Keputusan desain penting:
 *
 * 1. `connected_account_id` adalah referensi koneksi, bukan identitas. Seluruh
 *    operasi per-akun meneruskan reference ini secara eksplisit ke
 *    ComposioClient; tidak ada ketergantungan pada config global untuk
 *    operasi akun yang sudah terpetakan.
 *
 * 2. Connect tidak menandai akun CONNECTED. Setelah /link, koneksi belum
 *    terverifikasi. Akun dibiarkan pada status lokal sebelumnya sampai
 *    `verify()` benar-benar mengonfirmasi koneksi DAN identitas. Ini mencegah
 *    "HTTP success" disamakan dengan "connected".
 *
 * 3. Disconnect hanya mengubah LOCAL state. `markDisconnected()` pada
 *    InstagramAccountService sengaja tidak menghapus/mencabut koneksi di
 *    Composio. Keputusan DELETE vs REVOKE belum final (ACC-01 TBD #10), jadi
 *    operasi eksternal bersifat OPT-IN lewat `disconnect($account, revoke: true,
 *    delete: true)` dan tidak pernah menjadi efek samping implisit.
 *
 * Service ini TIDAK berisi logika publikasi dan TIDAK mengubah InstagramPublisher.
 */
class InstagramAccountLifecycleService
{
    /**
     * Slug toolkit Instagram (ACC-01: auth config memakai toolkit.slug).
     */
    public const TOOLKIT_INSTAGRAM = 'instagram';

    /**
     * Nama auth config yang dibuat SIMKONTEN bila belum ada.
     */
    public const AUTH_CONFIG_NAME = 'SIMKONTEN Instagram';

    /**
     * Status connected account di sisi Composio yang dianggap dapat dipakai.
     *
     * ACC-01 TBD #7: daftar enum lengkap status dipotong oleh dokumentasi, dan
     * nilai mana yang berarti "butuh reconnect" belum terkonfirmasi. Karena itu
     * hanya `ACTIVE` yang diperlakukan sebagai usable; status lain diperlakukan
     * sebagai belum/tidak dapat dipakai.
     */
    public const EXTERNAL_STATUS_ACTIVE = 'ACTIVE';

    public function __construct(
        private readonly ComposioClient $composioClient,
        private readonly InstagramAccountService $accounts,
        private readonly InstagramIdentityResolver $identityResolver,
        private readonly ComposioUserIdResolver $userIdResolver
    ) {}

    /**
     * CONNECT — mulai sesi koneksi untuk seorang user.
     *
     * ACC-05 §2: metode ini TIDAK menulis InstagramAccount apa pun. Identitas
     * Instagram belum diketahui pada titik ini, dan baris permanen hanya boleh
     * dibuat setelah identitas terverifikasi — itulah yang menjadi akar ribuan
     * baris "Akun belum terverifikasi" sebelumnya.
     *
     * Yang dikembalikan hanyalah informasi sesi OAuth (redirect_url dan
     * connected_account_id). Sesi itu disimpan pemanggil pada mekanisme pending
     * state yang sudah ada, lalu diselesaikan lewat `completeConnection()`.
     *
     * @return array{connected_account_id: string, redirect_url: ?string, link_token: ?string, expires_at: ?string}
     *
     * @throws ComposioConnectionException
     */
    public function connect(User $user, ?string $callbackUrl = null): array
    {
        $authConfigId = $this->resolveAuthConfigId();

        // FIX-ACC-03: user_id berasal dari resolver yang sama dengan yang dipakai
        // VERIFY/eksekusi tool. Connected account terikat pada user_id ini, jadi
        // CONNECT dan VERIFY tidak boleh memakai sumber yang berbeda.
        //
        // FIX-ACC-04: `allowMultiple: true` — tanpa flag ini Composio hanya
        // mengizinkan satu active connection per user_id + auth_config, sehingga
        // percobaan menghubungkan akun Instagram kedua tidak menghasilkan
        // connected account baru (E2E-02). Satu SIMKONTEN user memang boleh
        // memiliki banyak InstagramAccount, masing-masing dengan
        // connected_account_id sendiri.
        //
        // ACC-05: `allowMultiple` tetap diperlukan, tetapi connection berlebih
        // yang ternyata identitasnya sudah punya akun lokal kini dicabut kembali
        // pada `completeConnection()` — bukan dibiarkan menjadi baris duplikat.
        $session = $this->composioClient->createLinkSession(
            authConfigId: $authConfigId,
            userId: $this->userIdResolver->forUser($user),
            callbackUrl: $callbackUrl,
            allowMultiple: true
        );

        $connectedAccountId = $this->extractConnectedAccountId($session);

        if ($connectedAccountId === null) {
            throw new ComposioConnectionException(
                'Composio tidak mengembalikan connected_account_id pada sesi link.',
                reason: ComposioConnectionException::REASON_API_ERROR
            );
        }

        return [
            'connected_account_id' => $connectedAccountId,
            'redirect_url' => $session['redirect_url'] ?? null,
            'link_token' => $session['link_token'] ?? null,
            'expires_at' => $session['expires_at'] ?? null,
        ];
    }

    /**
     * COMPLETE CONNECTION — selesaikan sesi koneksi setelah identitas terverifikasi.
     *
     * ACC-05 §3/§4: urutannya adalah
     *
     *   koneksi ACTIVE? → resolusi identitas → cari akun lokal (user_id + ig_user_id)
     *   → pakai ulang bila ada, buat hanya bila benar-benar belum ada → CONNECTED
     *
     * Identitas diverifikasi SEBELUM ada penulisan apa pun, sehingga tidak ada
     * baris permanen yang lahir tanpa identitas.
     *
     * Aturan penggabungan saat identitas sudah punya akun lokal:
     *
     * - Baris lama masih CONNECTED (reference-nya hidup) → reference lama
     *   DIPERTAHANKAN, dan koneksi baru yang terbukti duplikat dicabut
     *   (`POST /connected_accounts/{id}/revoke`, bukan DELETE). Ini keputusan
     *   ACC-05: koneksi baru tidak ditinggalkan tanpa keputusan.
     * - Baris lama DISCONNECTED/ERROR (reference-nya sudah mati) → reference
     *   baru diambil alih, karena mempertahankan reference mati akan
     *   meninggalkan akun yang tidak dapat dipakai.
     *
     * Reference yang sudah menjadi milik akun pengguna LAIN ditolak, mengikuti
     * aturan keamanan ACC-03 yang tidak diubah.
     *
     * @return array{account: InstagramAccount, created: bool, reused: bool, adopted_reference: bool, revoked_reference: ?string}
     *
     * @throws ComposioConnectionException
     */
    public function completeConnection(User $user, string $connectedAccountId): array
    {
        if ($connectedAccountId === '') {
            throw new ComposioConnectionException(
                'Sesi koneksi Instagram tidak memiliki connected account reference.',
                reason: ComposioConnectionException::REASON_INVALID_REQUEST
            );
        }

        // 1. Konfirmasi server-side: parameter callback saja bukan bukti.
        try {
            $detail = $this->composioClient->getConnectedAccount($connectedAccountId);
        } catch (ComposioConnectionException $e) {
            throw new ComposioConnectionException(
                $this->sanitizeError($e->getMessage()),
                reason: $e->reason
            );
        }

        $externalStatus = $this->extractExternalStatus($detail);

        if ($externalStatus !== self::EXTERNAL_STATUS_ACTIVE) {
            throw new ComposioConnectionException(
                "Koneksi Instagram belum berstatus aktif (status: {$externalStatus}).",
                reason: ComposioConnectionException::REASON_INVALID
            );
        }

        // 2. Identitas diverifikasi SEBELUM ada baris lokal apa pun (ACC-05 §2).
        $identity = $this->identityResolver->resolveForConnection($user, $connectedAccountId);

        return DB::transaction(function () use ($user, $connectedAccountId, $identity, $externalStatus) {
            $existing = $this->accounts->findActiveByIdentity($user, $identity['ig_user_id']);

            if ($existing === null) {
                // Belum pernah ada baris apa pun untuk reference ini? Bila ada
                // (mis. baris lama yang sudah superseded), pakai ulang baris itu
                // alih-alih membuat baris baru — unique(connected_account_id)
                // juga melarang reference yang sama dimiliki dua baris.
                $existing = $this->reusableRowForReference($user, $connectedAccountId);
            }

            if ($existing !== null) {
                return $this->mergeIntoExistingRow(
                    $existing,
                    $identity,
                    $connectedAccountId,
                    $externalStatus
                );
            }

            $account = $this->accounts->createIdentityMapping(
                $user,
                $connectedAccountId,
                $identity['ig_user_id'],
                $identity['username'],
                $identity['profile_picture_url'] ?? null
            );

            $account = $this->accounts->markConnected($account, externalStatus: $externalStatus);

            return [
                'account' => $account->fresh(),
                'created' => true,
                'reused' => false,
                'adopted_reference' => true,
                'revoked_reference' => null,
            ];
        });
    }

    /**
     * Baris milik user ini yang sudah memakai reference tersebut.
     *
     * Baris superseded tetap dapat dipakai ulang: ia sudah ada untuk reference
     * itu, dan unique(connected_account_id) membuat pembuatan baris baru justru
     * mustahil. Reference milik user LAIN tidak pernah dikembalikan di sini.
     */
    private function reusableRowForReference(User $user, string $connectedAccountId): ?InstagramAccount
    {
        $byReference = $this->accounts->findByConnectedAccountId($connectedAccountId);

        if ($byReference === null) {
            return null;
        }

        if ($byReference->user_id !== $user->id) {
            // ACC-03 §Security: reference milik akun lain tidak boleh dipakai
            // untuk mengambil alih account tersebut.
            Log::warning('Rejected connect attempt using a connected account owned by another user', [
                'requesting_user_id' => $user->id,
                'instagram_account_id' => $byReference->id,
            ]);

            throw new ComposioConnectionException(
                'Connected account ini sudah terhubung ke akun pengguna lain.',
                reason: ComposioConnectionException::REASON_INVALID_REQUEST
            );
        }

        return $byReference;
    }

    /**
     * Gabungkan sesi koneksi baru ke baris lokal yang sudah ada.
     *
     * LOCAL ID TETAP: baris yang sama dipakai ulang, tidak ada baris baru
     * (ACC-05 §4, §7). Yang diperbarui hanyalah reference koneksi (bila perlu),
     * identitas terverifikasi, dan status.
     *
     * @param  array{ig_user_id: string, username: ?string}  $identity
     * @return array{account: InstagramAccount, created: bool, reused: bool, adopted_reference: bool, revoked_reference: ?string}
     */
    private function mergeIntoExistingRow(
        InstagramAccount $account,
        array $identity,
        string $connectedAccountId,
        ?string $externalStatus
    ): array {
        $currentReference = (string) $account->connected_account_id;
        $referenceChanged = $currentReference !== $connectedAccountId;

        // Reference lama yang sudah mati tidak layak dipertahankan.
        $adoptNewReference = $referenceChanged && ! $account->isConnected();

        $revokedReference = null;

        if ($adoptNewReference) {
            $this->accounts->updateConnection(
                $account,
                $connectedAccountId,
                externalStatus: $externalStatus
            );
        } elseif ($referenceChanged) {
            // Baris lama masih CONNECTED → reference lama dipertahankan, dan
            // koneksi baru yang terbukti duplikat dicabut. Kegagalan revoke
            // TIDAK menggagalkan penggabungan: keadaan lokal sudah benar, dan
            // koneksi eksternal yang tersisa dilaporkan sebagai limitation.
            if ($this->revokeDuplicateConnection($connectedAccountId)) {
                $revokedReference = $connectedAccountId;
            }
        }

        // Baris lain yang menempati identitas ini harus ditandai lebih dulu,
        // agar partial unique index tidak menolak penulisan identitas di bawah.
        if ($account->user !== null) {
            $this->accounts->supersedeOtherRowsForIdentity(
                $account->user,
                $identity['ig_user_id'],
                $account->id,
                InstagramAccount::SUPERSEDED_DUPLICATE_IDENTITY
            );
        }

        // Baris superseded yang dipakai ulang harus diaktifkan kembali.
        if ($account->isSuperseded()) {
            $account->superseded_at = null;
            $account->superseded_reason = null;
            $account->save();
        }

        $this->accounts->updateIdentity(
            $account,
            $identity['ig_user_id'],
            $identity['username'],
            $identity['profile_picture_url'] ?? null
        );
        $account = $this->accounts->markConnected($account, externalStatus: $externalStatus);

        return [
            'account' => $account->fresh(),
            'created' => false,
            'reused' => true,
            'adopted_reference' => $adoptNewReference,
            'revoked_reference' => $revokedReference,
        ];
    }

    /**
     * Cabut connection Composio yang terbukti duplikat.
     *
     * ACC-05 §5: memakai mekanisme revoke yang SUDAH ada
     * (`POST /connected_accounts/{id}/revoke`) dan SENGAJA bukan DELETE —
     * record koneksi di Composio tetap tersimpan, hanya grant-nya dicabut.
     *
     * Kegagalan tidak fatal: keputusan lokal (identitas sudah punya akun) tetap
     * benar walaupun pencabutan eksternal gagal, sehingga penggabungan tetap
     * dilanjutkan dan kegagalan dicatat untuk dilaporkan.
     */
    private function revokeDuplicateConnection(string $connectedAccountId): bool
    {
        try {
            $this->composioClient->revokeConnectedAccount($connectedAccountId);

            return true;
        } catch (ComposioConnectionException $e) {
            Log::warning('Failed to revoke duplicate Composio connection after identity dedup', [
                'connected_account_id' => $connectedAccountId,
                'error' => $this->sanitizeError($e->getMessage()),
            ]);

            return false;
        }
    }

    /**
     * VERIFY — konfirmasi koneksi secara server-side lalu resolusi identitas.
     *
     * Urutan ini disengaja dan mencerminkan ACC-01:
     * 1. `GET /connected_accounts/{id}` membuktikan koneksi benar-benar ada dan
     *    berstatus dapat dipakai. Parameter pada callback saja bukan bukti.
     * 2. Identitas Instagram diambil dari `INSTAGRAM_GET_USER_INFO`, bukan dari
     *    objek connected account (objek itu tidak memuat identitas Instagram).
     *
     * HTTP success tidak disamakan dengan identity resolved: kegagalan
     * resolusi identitas menandai akun sebagai ERROR.
     */
    public function verify(InstagramAccount $account): InstagramAccount
    {
        $connectedAccountId = (string) $account->connected_account_id;

        try {
            $detail = $this->composioClient->getConnectedAccount($connectedAccountId);
        } catch (ComposioConnectionException $e) {
            return $this->accounts->markError(
                $account,
                $this->sanitizeError($e->getMessage())
            );
        }

        $externalStatus = $this->extractExternalStatus($detail);

        if ($externalStatus !== self::EXTERNAL_STATUS_ACTIVE) {
            // Koneksi ada tetapi belum/tidak dapat dipakai. Ini bukan sukses,
            // dan bukan pula error keras: status lokal dipertahankan sebagai
            // belum terhubung sambil mencatat status eksternal apa adanya.
            return $this->accounts->markDisconnected(
                $account,
                externalStatus: $externalStatus
            );
        }

        try {
            $identity = $this->identityResolver->resolve($account);
        } catch (ComposioConnectionException $e) {
            return $this->accounts->markError(
                $account,
                $this->sanitizeError($e->getMessage()),
                externalStatus: $externalStatus
            );
        }

        return DB::transaction(function () use ($account, $identity, $externalStatus) {
            // ACC-05: identitas yang baru terverifikasi adalah identitas unik
            // milik user ini. Bila baris LAIN sudah memegangnya, baris itu harus
            // ditandai superseded lebih dulu — kalau tidak, baris ini akan
            // melanggar aturan "satu identitas = satu akun aktif" dan partial
            // unique index menolak penulisannya.
            if ($account->user !== null) {
                $this->accounts->supersedeOtherRowsForIdentity(
                    $account->user,
                    $identity['ig_user_id'],
                    $account->id,
                    InstagramAccount::SUPERSEDED_DUPLICATE_IDENTITY
                );
            }

            $this->accounts->updateIdentity(
                $account,
                $identity['ig_user_id'],
                $identity['username'],
                $identity['profile_picture_url'] ?? null
            );

            return $this->accounts->markConnected($account, externalStatus: $externalStatus);
        });
    }

    /**
     * RECONNECT — jalankan ulang alur /link untuk akun yang sudah ada.
     *
     * ACC-01: tidak ada endpoint reconnect khusus; `POST /connected_accounts/{nanoid}/refresh`
     * deprecated dan TIDAK dipakai. Jalur yang didukung evidence adalah
     * memanggil /link kembali.
     *
     * `$account` dipertahankan sebagai entity lokal yang SAMA. Bila Composio
     * mengembalikan connected_account_id baru (ACC-01 TBD #8), reference lama
     * diganti pada baris yang sama — `user_id` dan identitas Instagram tidak
     * hilang. Bila reference yang dikembalikan sudah dipakai akun LAIN, operasi
     * ditolak alih-alih menimpa.
     *
     * @return array{account: InstagramAccount, redirect_url: ?string, link_token: ?string, expires_at: ?string, reference_changed: bool}
     *
     * @throws ComposioConnectionException
     */
    public function reconnect(InstagramAccount $account, User $user, ?string $callbackUrl = null): array
    {
        if ($account->user_id !== $user->id) {
            throw new ComposioConnectionException(
                'Akun Instagram ini bukan milik pengguna yang sedang masuk.',
                reason: ComposioConnectionException::REASON_INVALID_REQUEST
            );
        }

        $authConfigId = $this->resolveAuthConfigId();
        $oldConnectedAccountId = (string) $account->connected_account_id;

        // FIX-ACC-04: reconnect juga memakai `allowMultiple: true`.
        //
        // Alasannya: reconnect harus menghasilkan koneksi BARU. Bila user sudah
        // memiliki connection aktif lain (kasus multi-akun), permintaan tanpa
        // flag ini tidak dapat membuat connection baru — Composio akan
        // mengembalikan koneksi yang sudah ada, dan pengecekan owner di bawah
        // akan menolaknya sebagai "milik akun lain" alih-alih menyambung ulang.
        //
        // Efek sampingnya: perilaku /link saat reconnect menjadi eksplisit
        // (selalu membuat connection baru) — menutup ACC-01 TBD #8 secara
        // perilaku, dan sesuai dengan desain reconnect yang sudah menangani
        // `reference_changed`.
        $session = $this->composioClient->createLinkSession(
            authConfigId: $authConfigId,
            userId: $this->userIdResolver->forUser($user),
            callbackUrl: $callbackUrl,
            allowMultiple: true
        );

        // FIX-ACC-05B: reference HASIL sesi baru wajib ada.
        //
        // Sebelumnya baris ini jatuh kembali ke `$oldConnectedAccountId` bila
        // Composio tidak mengembalikan reference. Itu bertentangan dengan aturan
        // OAuth target (ACC-05B §2: existing `connected_account_id` tidak boleh
        // dipakai sebagai target autentikasi) sekaligus menyesatkan: akun akan
        // mempertahankan reference LAMA yang mungkin sudah EXPIRED, sementara
        // user diarahkan ke sesi OAuth yang reference-nya tidak kita ketahui —
        // sehingga `completeConnection()` nanti memverifikasi reference yang
        // salah dan gagal dengan pesan yang tidak menjelaskan sebabnya.
        $newConnectedAccountId = $this->extractConnectedAccountId($session);

        if ($newConnectedAccountId === null) {
            throw new ComposioConnectionException(
                'Composio tidak mengembalikan connected_account_id untuk sesi reconnect.',
                reason: ComposioConnectionException::REASON_API_ERROR
            );
        }

        // Tolak penimpaan reference yang sudah menjadi milik akun lain.
        $owner = $this->accounts->findByConnectedAccountId($newConnectedAccountId);

        if ($owner !== null && $owner->id !== $account->id) {
            throw new ComposioConnectionException(
                'Connected account baru sudah terhubung ke akun Instagram lain.',
                reason: ComposioConnectionException::REASON_INVALID_REQUEST
            );
        }

        $this->accounts->updateConnection(
            $account,
            $newConnectedAccountId,
            externalStatus: null
        );

        // Reconnect membatalkan verifikasi sebelumnya: identitas harus
        // diverifikasi ulang lewat verify() sebelum dianggap valid.
        $account->last_verified_at = null;
        $account->save();

        return [
            'account' => $account->fresh(),
            'redirect_url' => $session['redirect_url'] ?? null,
            'link_token' => $session['link_token'] ?? null,
            'expires_at' => $session['expires_at'] ?? null,
            'reference_changed' => $newConnectedAccountId !== $oldConnectedAccountId,
        ];
    }

    /**
     * DISCONNECT — putuskan akun dari sisi SIMKONTEN.
     *
     * Perilaku default bersifat LOCAL ONLY dan reversible: status lokal menjadi
     * DISCONNECTED, baris `instagram_accounts` TETAP ADA, dan koneksi di
     * Composio tidak disentuh. Ini disengaja — ACC-01 belum memutuskan DELETE vs
     * REVOKE, dan ACC-03 §Disconnect melarang mengunci perilaku irreversible
     * secara diam-diam.
     *
     * Operasi eksternal harus diminta eksplisit:
     * - `$revoke = true` → `POST /connected_accounts/{id}/revoke` (record tetap ada)
     * - `$delete = true` → `DELETE /connected_accounts/{id}` (reference hilang)
     *
     * Bila operasi eksternal diminta tetapi gagal, status lokal TIDAK diubah
     * dan kegagalan dilaporkan lewat exception (ACC-03 §Error handling:
     * "disconnect/revoke gagal").
     *
     * @param  bool  $revoke  Cabut grant di provider (record Composio dipertahankan)
     * @param  bool  $delete  Hapus record koneksi di Composio
     *
     * @throws ComposioConnectionException
     */
    public function disconnect(
        InstagramAccount $account,
        bool $revoke = false,
        bool $delete = false
    ): InstagramAccount {
        $connectedAccountId = (string) $account->connected_account_id;

        if (($revoke || $delete) && $connectedAccountId === '') {
            throw new ComposioConnectionException(
                'Tidak dapat memutus koneksi eksternal: akun belum memiliki connected account reference.',
                reason: ComposioConnectionException::REASON_INVALID_REQUEST
            );
        }

        if ($revoke && $delete) {
            throw new ComposioConnectionException(
                'Pilih salah satu: revoke (mempertahankan record) atau delete (menghapus record).',
                reason: ComposioConnectionException::REASON_INVALID_REQUEST
            );
        }

        if ($revoke) {
            $this->composioClient->revokeConnectedAccount($connectedAccountId);
        }

        if ($delete) {
            // revoke_on_delete sengaja tidak diaktifkan implisit; pemanggil yang
            // memutuskan kebijakan pencabutan kredensial upstream.
            $this->composioClient->deleteConnectedAccount($connectedAccountId);
        }

        return $this->accounts->markDisconnected(
            $account,
            externalStatus: $revoke ? 'REVOKED' : null
        );
    }

    /**
     * ERROR RECOVERY — perbaiki akun yang berstatus ERROR dengan verifikasi ulang.
     *
     * Tidak ada jalur pemulihan khusus: satu-satunya cara keluar dari ERROR
     * adalah memverifikasi ulang koneksi. Bila koneksi benar-benar sudah tidak
     * valid, `reconnect()` adalah langkah berikutnya (diputuskan pemanggil).
     */
    public function recover(InstagramAccount $account): InstagramAccount
    {
        return $this->verify($account);
    }

    /**
     * Auth config ID yang dipakai untuk membuat sesi link.
     *
     * ACC-01 TBD #1: apakah auth config Composio-managed untuk Instagram sudah
     * tersedia otomatis belum terkonfirmasi. Karena itu urutannya: pakai yang
     * sudah ada bila ditemukan, dan hanya buat baru bila tidak ada.
     *
     * Konfigurasi eksplisit `services.composio.auth_config_id` (bila diisi)
     * selalu menang, sehingga operator tidak bergantung pada auto-discovery.
     *
     * @throws ComposioConnectionException
     */
    private function resolveAuthConfigId(): string
    {
        $configured = config('services.composio.auth_config_id');

        if (is_string($configured) && $configured !== '') {
            return $configured;
        }

        $existing = $this->composioClient->listAuthConfigs(self::TOOLKIT_INSTAGRAM);

        $configId = $this->extractFirstAuthConfigId($existing);

        if ($configId !== null) {
            return $configId;
        }

        $created = $this->composioClient->createAuthConfig(
            self::TOOLKIT_INSTAGRAM,
            self::AUTH_CONFIG_NAME
        );

        $configId = $this->extractAuthConfigIdFromCreate($created);

        if ($configId === null) {
            throw new ComposioConnectionException(
                'Composio tidak mengembalikan auth config id untuk toolkit Instagram.',
                reason: ComposioConnectionException::REASON_API_ERROR
            );
        }

        return $configId;
    }

    /**
     * Ambil connected_account_id dari respons sesi /link.
     *
     * ACC-01 mengonfirmasi respons 201 memuat `connected_account_id`. Bentuk
     * nested (mis. di dalam objek `connection`) tidak dikonfirmasi, sehingga
     * nilai dicari pada beberapa lokasi yang plausibel.
     *
     * @param  array<string, mixed>  $session
     */
    private function extractConnectedAccountId(array $session): ?string
    {
        foreach (['connected_account_id', 'connectedAccountId'] as $key) {
            if (isset($session[$key]) && is_string($session[$key]) && $session[$key] !== '') {
                return $session[$key];
            }
        }

        if (isset($session['connection']) && is_array($session['connection'])) {
            foreach (['connected_account_id', 'id'] as $key) {
                if (isset($session['connection'][$key]) && is_string($session['connection'][$key])) {
                    return $session['connection'][$key];
                }
            }
        }

        return null;
    }

    /**
     * Ambil status eksternal dari detail connected account.
     *
     * @param  array<string, mixed>  $detail
     */
    private function extractExternalStatus(array $detail): ?string
    {
        if (isset($detail['status']) && is_string($detail['status'])) {
            return $detail['status'];
        }

        return null;
    }

    /**
     * Ambil auth config id pertama dari respons list.
     *
     * @param  array<string, mixed>  $response
     */
    private function extractFirstAuthConfigId(array $response): ?string
    {
        $items = $response['items'] ?? $response['data'] ?? null;

        if (! is_array($items)) {
            return null;
        }

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            if (isset($item['id']) && is_string($item['id']) && $item['id'] !== '') {
                return $item['id'];
            }

            if (isset($item['auth_config']['id']) && is_string($item['auth_config']['id'])) {
                return $item['auth_config']['id'];
            }
        }

        return null;
    }

    /**
     * Ambil auth config id dari respons create.
     *
     * ACC-01: 201 mengembalikan `auth_config.id` (nested).
     *
     * @param  array<string, mixed>  $response
     */
    private function extractAuthConfigIdFromCreate(array $response): ?string
    {
        if (isset($response['auth_config']['id']) && is_string($response['auth_config']['id'])) {
            return $response['auth_config']['id'];
        }

        if (isset($response['id']) && is_string($response['id']) && $response['id'] !== '') {
            return $response['id'];
        }

        return null;
    }

    /**
     * Pastikan credential/secret tidak pernah tersimpan ke `last_error`.
     */
    private function sanitizeError(string $message): string
    {
        $apiKey = config('services.composio.api_key');

        if (! empty($apiKey) && is_string($apiKey)) {
            $message = str_replace($apiKey, '[REDACTED]', $message);
        }

        return mb_substr($message, 0, 2000);
    }
}
