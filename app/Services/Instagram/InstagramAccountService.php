<?php

namespace App\Services\Instagram;

use App\Models\InstagramAccount;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * ACC-02: Service boundary untuk account management.
 *
 * Batas tanggung jawab (ACC-02 §9):
 *
 * - Service ini HANYA mengelola state domain akun Instagram: pemetaan koneksi,
 *   identitas, dan status.
 * - Service ini TIDAK melakukan pemanggilan HTTP ke Composio. Boundary HTTP
 *   tetap `App\Services\Publishing\Composio\ComposioClient`; ACC-02 tidak
 *   membuat implementasi HTTP baru. Data identitas (ig_user_id/username)
 *   diterima sebagai argumen dari pemanggil yang sudah mendapatkannya.
 * - Service ini TIDAK berisi logika publikasi, targeting, maupun UI.
 *
 * Catatan penting soal `connected_account_id`:
 *
 * Kolom ini adalah referensi koneksi di sisi Composio, BUKAN identity permanen
 * akun Instagram (evidence ACC-01: reconnect dapat menghasilkan
 * connected_account_id baru). Karena itu `updateConnection()` sengaja
 * memperbolehkan penggantian nilai `connected_account_id` pada baris yang sama
 * tanpa mengubah identitas Instagram maupun owner.
 */
class InstagramAccountService
{
    /**
     * Membuat pemetaan akun Instagram baru untuk seorang user.
     *
     * Status awal adalah `disconnected`: pembuatan baris pemetaan belum berarti
     * koneksi Composio sudah terverifikasi. Identitas Instagram belum diketahui
     * pada titik ini, sehingga `ig_user_id` dan `username` dibiarkan kosong
     * (diisi lewat `updateIdentity()` setelah verifikasi).
     *
     * CATATAN ACC-05: sejak identitas menjadi syarat sebuah baris dianggap akun,
     * pemanggil lifecycle TIDAK lagi memakai metode ini — ia memakai
     * `createIdentityMapping()` sehingga tidak ada baris tanpa identitas yang
     * lahir dari alur Connect. Metode ini tetap dipertahankan karena masih
     * dipakai sebagai primitif pemetaan koneksi dan masih diuji tersendiri.
     */
    public function createMapping(User $user, string $connectedAccountId): InstagramAccount
    {
        return InstagramAccount::create([
            'user_id' => $user->id,
            'connected_account_id' => $connectedAccountId,
            'status' => InstagramAccount::STATUS_DISCONNECTED,
        ]);
    }

    /**
     * Membuat akun Instagram yang identitasnya SUDAH terverifikasi (ACC-05 §2).
     *
     * Inilah satu-satunya jalur pembuatan baris dari alur Connect: identitas
     * diterima sebagai argumen wajib, sehingga tidak mungkin lahir baris
     * "belum terverifikasi" baru. `last_verified_at` diisi saat ini karena
     * identitas memang baru saja dikonfirmasi dari sumber eksternal.
     */
    public function createIdentityMapping(
        User $user,
        string $connectedAccountId,
        string $igUserId,
        ?string $username,
        ?string $profilePictureUrl = null
    ): InstagramAccount {
        return InstagramAccount::create([
            'user_id' => $user->id,
            'connected_account_id' => $connectedAccountId,
            'ig_user_id' => $igUserId,
            'username' => $username,
            'profile_picture_url' => $profilePictureUrl,
            'status' => InstagramAccount::STATUS_DISCONNECTED,
            'last_verified_at' => now(),
        ]);
    }

    /**
     * Mencari akun berdasarkan connected account ID.
     *
     * Dipakai untuk mencocokkan webhook / rekonstruksi state dari sisi Composio.
     * Mengembalikan null bila belum ada pemetaan lokal — pemanggil yang
     * memutuskan apakah perlu membuat baris baru.
     *
     * CATATAN ACC-05: `connected_account_id` adalah referensi koneksi, BUKAN
     * identitas. Karena itu metode ini tidak dapat dipakai untuk menjawab
     * "apakah identitas Instagram ini sudah punya akun lokal" — untuk itu
     * gunakan `findActiveByIdentity()`.
     */
    public function findByConnectedAccountId(string $connectedAccountId): ?InstagramAccount
    {
        return InstagramAccount::query()
            ->where('connected_account_id', $connectedAccountId)
            ->first();
    }

    /**
     * Mencari akun AKTIF berdasarkan identitas Instagram-nya (ACC-05 §1).
     *
     * Inilah aturan identitas yang baru: satu user hanya boleh punya satu baris
     * aktif per `ig_user_id`. `connected_account_id` sengaja tidak dilibatkan,
     * karena reconnect dapat menghasilkan reference baru untuk identitas yang
     * sama — reference yang berbeda bukan akun yang berbeda.
     *
     * Baris superseded dikecualikan supaya riwayat lama tidak pernah "hidup
     * kembali" dan bertabrakan dengan baris aktifnya.
     */
    public function findActiveByIdentity(User $user, string $igUserId): ?InstagramAccount
    {
        if ($igUserId === '') {
            return null;
        }

        return InstagramAccount::query()
            ->where('user_id', $user->id)
            ->where('ig_user_id', $igUserId)
            ->whereNull('superseded_at')
            ->orderByDesc('id')
            ->first();
    }

    /**
     * Baris yang menempati identitas Instagram tertentu, TERMASUK riwayat.
     *
     * Dipakai reconciliation: sebelum satu baris dijadikan pemilik identitas,
     * baris aktif lain dengan identitas sama harus ditandai superseded lebih
     * dulu — kalau tidak, partial unique index akan menolak penulisan.
     *
     * @return Collection<int, InstagramAccount>
     */
    public function activeRowsForIdentity(User $user, string $igUserId, ?int $exceptId = null): Collection
    {
        return InstagramAccount::query()
            ->where('user_id', $user->id)
            ->where('ig_user_id', $igUserId)
            ->whereNull('superseded_at')
            ->when($exceptId !== null, fn ($query) => $query->where('id', '<>', $exceptId))
            ->orderBy('id')
            ->get();
    }

    /**
     * Menandai sebuah baris sebagai sudah digantikan.
     *
     * Baris TIDAK dihapus: ia tetap tersimpan sebagai riwayat koneksi
     * (ACC-05 §6) dan tidak pernah lagi muncul sebagai akun (scope `active`).
     */
    public function markSuperseded(InstagramAccount $account, string $reason): InstagramAccount
    {
        $account->superseded_at = now();
        $account->superseded_reason = $reason;
        $account->save();

        return $account;
    }

    /**
     * Menandai setiap baris aktif lain dengan identitas ini sebagai superseded.
     *
     * @return int jumlah baris yang ditandai
     */
    public function supersedeOtherRowsForIdentity(
        User $user,
        string $igUserId,
        int $keepId,
        string $reason
    ): int {
        $superseded = 0;

        foreach ($this->activeRowsForIdentity($user, $igUserId, exceptId: $keepId) as $row) {
            $this->markSuperseded($row, $reason);
            $superseded++;
        }

        return $superseded;
    }

    /**
     * Akun Instagram milik satu user.
     *
     * Implementasi dasar pembatasan berdasarkan owner (ACC-02 §6): query selalu
     * terfilter `user_id`, sehingga akun milik user lain tidak dapat dijangkau
     * lewat jalur ini.
     *
     * @return Collection<int, InstagramAccount>
     */
    public function accountsFor(User $user): Collection
    {
        return InstagramAccount::query()
            ->where('user_id', $user->id)
            ->orderBy('id')
            ->get();
    }

    /**
     * Akun aktif milik satu user — hanya yang punya identitas dan belum digantikan.
     *
     * @return Collection<int, InstagramAccount>
     */
    public function activeAccountsFor(User $user): Collection
    {
        return InstagramAccount::query()
            ->where('user_id', $user->id)
            ->active()
            ->orderBy('id')
            ->get();
    }

    /**
     * Memperbarui pemetaan koneksi.
     *
     * `connected_account_id` boleh berubah. Ini adalah skenario reconnect yang
     * disyaratkan ACC-02 §10: old connected_account_id -> update -> new
     * connected_account_id, tanpa mengubah identitas Instagram maupun owner.
     *
     * `external_status` adalah status koneksi di sisi Composio. Nilainya
     * dipisahkan dari `status` lokal dan tidak dianggap selalu identik; bila
     * tidak diberikan, nilai lama dipertahankan.
     */
    public function updateConnection(
        InstagramAccount $account,
        string $connectedAccountId,
        ?string $externalStatus = null
    ): InstagramAccount {
        $account->connected_account_id = $connectedAccountId;

        if ($externalStatus !== null) {
            $account->external_status = $externalStatus;
        }

        $account->save();

        return $account;
    }

    /**
     * Memperbarui identitas Instagram akun.
     *
     * Nilai berasal dari verifikasi eksternal (mis. hasil
     * `INSTAGRAM_GET_USER_INFO` yang dijalankan pemanggil), bukan dari objek
     * connected account. `last_verified_at` diisi saat ini sebagai jejak kapan
     * identitas terakhir dikonfirmasi.
     */
    public function updateIdentity(
        InstagramAccount $account,
        ?string $igUserId,
        ?string $username,
        ?string $profilePictureUrl = null
    ): InstagramAccount {
        $account->ig_user_id = $igUserId;
        $account->username = $username;
        if ($profilePictureUrl !== null) {
            $account->profile_picture_url = $profilePictureUrl;
        }
        $account->last_verified_at = now();
        $account->save();

        return $account;
    }

    /**
     * Menandai akun sebagai terhubung.
     */
    public function markConnected(
        InstagramAccount $account,
        ?string $externalStatus = null
    ): InstagramAccount {
        $account->status = InstagramAccount::STATUS_CONNECTED;
        $account->connected_at ??= now();
        $account->last_error = null;

        if ($externalStatus !== null) {
            $account->external_status = $externalStatus;
        }

        $account->save();

        return $account;
    }

    /**
     * Menandai akun sebagai terputus secara lokal.
     *
     * Penandaan lokal ini SENGAJA tidak memutus koneksi di sisi Composio.
     * ACC-01 belum memberikan keputusan produk mengenai DELETE vs REVOKE, dan
     * ACC-02 §2 melarang mengunci pilihan tersebut secara sepihak. Karena itu
     * operasi ini hanya mengubah status lokal dan (opsional) mencatat status
     * eksternal apa adanya; pemutusan di sisi Composio adalah
     * DECISION REQUIRED untuk task berikutnya.
     */
    public function markDisconnected(
        InstagramAccount $account,
        ?string $externalStatus = null
    ): InstagramAccount {
        $account->status = InstagramAccount::STATUS_DISCONNECTED;
        $account->last_error = null;

        if ($externalStatus !== null) {
            $account->external_status = $externalStatus;
        }

        $account->save();

        return $account;
    }

    /**
     * Menandai akun dalam kondisi error.
     *
     * Pesan error diharapkan sudah disanitasi oleh pemanggil. Service ini tidak
     * pernah menulis API key atau header ke `last_error`.
     */
    public function markError(
        InstagramAccount $account,
        string $error,
        ?string $externalStatus = null
    ): InstagramAccount {
        $account->status = InstagramAccount::STATUS_ERROR;
        $account->last_error = $error;

        if ($externalStatus !== null) {
            $account->external_status = $externalStatus;
        }

        $account->save();

        return $account;
    }
}
