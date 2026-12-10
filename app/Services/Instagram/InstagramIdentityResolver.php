<?php

namespace App\Services\Instagram;

use App\Exceptions\Publishing\ComposioConnectionException;
use App\Exceptions\Publishing\ComposioExecutionException;
use App\Models\InstagramAccount;
use App\Models\User;
use App\Services\Publishing\Composio\ComposioClient;
use Illuminate\Support\Facades\Log;

/**
 * ACC-03: Resolusi identitas Instagram dari sebuah connected account.
 *
 * Tujuan pemisahan ini: HTTP success TIDAK sama dengan identity resolved.
 * `INSTAGRAM_GET_USER_INFO` dapat berhasil di level HTTP namun tidak
 * mengembalikan id/username yang dapat dipakai — itu harus diperlakukan
 * sebagai kondisi error eksplisit, bukan sebagai sukses.
 *
 * Sumber identitas:
 * - `ig_user_id` berasal dari field id pada respons tool.
 * - `username` berasal dari field username pada respons tool.
 * - `connected_account_id` TIDAK dipakai sebagai identitas; ia hanya
 *   menentukan koneksi mana yang ditanyakan.
 *
 * Catatan TBD (ACC-01 #3): path nested persis dari `id`/`username` pada
 * respons `INSTAGRAM_GET_USER_INFO` belum terdokumentasi — dokumentasi hanya
 * mendefinisikan envelope `{data, error, successful}` dengan `data` bertipe
 * string tanpa contoh JSON. Karena itu resolver di bawah mencari beberapa
 * bentuk yang plausibel (data.id/data.username maupun data sebagai string id)
 * dan GAGAL secara eksplisit bila tidak ada yang cocok, alih-alih menebak.
 */
class InstagramIdentityResolver
{
    public function __construct(
        private readonly ComposioClient $composioClient,
        private readonly ComposioUserIdResolver $userIdResolver
    ) {}

    /**
     * Ambil identitas Instagram untuk satu akun.
     *
     * FIX-ACC-03: permintaan identitas menyertakan `user_id` milik pemilik akun,
     * bukan config global. Nilainya berasal dari resolver yang sama dengan yang
     * dipakai CONNECT, sehingga Composio tidak lagi menolak dengan
     * "Connected account user ID does not match the provided user ID".
     *
     * @return array{ig_user_id: string, username: ?string}
     *
     * @throws ComposioConnectionException bila identitas tidak dapat diresolusi.
     */
    public function resolve(InstagramAccount $account): array
    {
        $connectedAccountId = (string) $account->connected_account_id;

        if ($connectedAccountId === '') {
            throw new ComposioConnectionException(
                'Akun Instagram belum memiliki connected account reference.',
                reason: ComposioConnectionException::REASON_INVALID_REQUEST
            );
        }

        $ownerUserId = $this->userIdResolver->forAccount($account);

        if ($ownerUserId === null) {
            throw new ComposioConnectionException(
                'Akun Instagram tidak memiliki owner, sehingga Composio user ID tidak dapat diresolusi.',
                reason: ComposioConnectionException::REASON_INVALID_REQUEST
            );
        }

        return $this->resolveForConnection($account->user, $connectedAccountId, $ownerUserId);
    }

    /**
     * Resolusi identitas untuk sebuah koneksi, tanpa memerlukan baris lokal.
     *
     * ACC-05 §2: identitas harus dapat diverifikasi SEBELUM ada InstagramAccount
     * permanen. Karena itu resolusi tidak boleh bergantung pada keberadaan baris
     * lokal — pemanggil menyediakan owner dan reference koneksinya langsung.
     *
     * @return array{ig_user_id: string, username: ?string}
     *
     * @throws ComposioConnectionException bila identitas tidak dapat diresolusi.
     */
    public function resolveForConnection(
        User $user,
        string $connectedAccountId,
        ?string $ownerUserId = null
    ): array {
        if ($connectedAccountId === '') {
            throw new ComposioConnectionException(
                'Connected account reference kosong, sehingga identitas Instagram tidak dapat diresolusi.',
                reason: ComposioConnectionException::REASON_INVALID_REQUEST
            );
        }

        $ownerUserId ??= $this->userIdResolver->forUser($user);

        // ACC-03 §7: dilarang memakai "me" sebagai identity permanen. Karena
        // itu permintaan identitas selalu menyertakan connected_account_id yang
        // eksplisit, sehingga "me" diresolusi relatif terhadap koneksi yang
        // dimaksud dan bukan terhadap koneksi global. FIX-ACC-03 melengkapinya
        // dengan user_id milik owner koneksi tersebut.
        try {
            $response = $this->composioClient->getUserInfo(
                igUserId: 'me',
                fields: ['id', 'username', 'profile_picture_url'],
                connectedAccountId: $connectedAccountId,
                userId: $ownerUserId
            );
        } catch (ComposioExecutionException $e) {
            // FIX-ACC-05B: `ComposioClient` melempar `ComposioExecutionException`
            // saat eksekusi tool gagal (termasuk kasus nyata "Connected account
            // user ID does not match the provided user ID", yaitu koneksi milik
            // user lain). Tanpa penerjemahan ini exception tersebut lolos ke
            // controller, yang hanya menangkap `ComposioConnectionException`,
            // sehingga kegagalan identitas yang wajar tampil sebagai 500 alih-alih
            // pesan yang dapat dibaca. Kontrak resolver sudah menjanjikan
            // `ComposioConnectionException`, jadi di sini ia dipenuhinya.
            Log::warning('Instagram identity lookup failed at Composio', [
                'connected_account_id' => $connectedAccountId,
                'user_id' => $user->id,
                'log_id' => $e->logId,
            ]);

            throw new ComposioConnectionException(
                'Identitas Instagram tidak dapat diverifikasi dari koneksi ini: '.$e->getMessage(),
                reason: ComposioConnectionException::REASON_IDENTITY_UNRESOLVED,
                previous: $e
            );
        }

        $data = $response['data'] ?? [];

        [$igUserId, $username, $profilePictureUrl] = $this->extractIdentity($data);

        if ($igUserId === null || $igUserId === '') {
            Log::warning('Instagram identity resolution returned no usable id', [
                'connected_account_id' => $connectedAccountId,
                'user_id' => $user->id,
            ]);

            throw new ComposioConnectionException(
                'Identitas Instagram tidak dapat diresolusi: respons tidak memuat Instagram user id.',
                reason: ComposioConnectionException::REASON_IDENTITY_UNRESOLVED
            );
        }

        return [
            'ig_user_id' => $igUserId,
            'username' => $username,
            'profile_picture_url' => $profilePictureUrl,
        ];
    }

    /**
     * Ekstrak id dan username dari respons tool dengan bentuk yang toleran.
     *
     * Bentuk yang dicoba (envelope ACC-01, path nested TBD):
     * 1. `{id, username}` — objek identitas langsung
     * 2. `{data: {id, username}}` — satu level tambahan
     * 3. `{data: "<id>"}` — dokumentasi menyatakan `data` bertipe string
     * 4. `["<id>"]` — bentuk (3) setelah melalui cast `(array)` di ComposioClient
     *
     * Tidak ada field yang dikarang: setiap cabang hanya membaca id/username.
     * Bila tidak ada yang cocok, resolver mengembalikan null dan pemanggil
     * memperlakukannya sebagai kegagalan resolusi identitas.
     *
     * @param  array<string, mixed>  $data
     * @return array{0: ?string, 1: ?string}
     */
    private function extractIdentity(array $data): array
    {
        // Bentuk 1: objek identitas dengan key id.
        if (isset($data['id'])) {
            return [
                (string) $data['id'],
                isset($data['username']) ? (string) $data['username'] : null,
                isset($data['profile_picture_url']) && is_string($data['profile_picture_url']) && $data['profile_picture_url'] !== ''
                    ? $data['profile_picture_url']
                    : null,
            ];
        }

        // Bentuk 2: identitas satu level lebih dalam.
        if (isset($data['data']) && is_array($data['data']) && isset($data['data']['id'])) {
            return [
                (string) $data['data']['id'],
                isset($data['data']['username']) ? (string) $data['data']['username'] : null,
                isset($data['data']['profile_picture_url']) && is_string($data['data']['profile_picture_url']) && $data['data']['profile_picture_url'] !== ''
                    ? $data['data']['profile_picture_url']
                    : null,
            ];
        }

        // Bentuk 3: data bertipe string berisi id.
        if (isset($data['data']) && is_string($data['data']) && $data['data'] !== '') {
            return [$data['data'], null, null];
        }

        // Bentuk 4: hasil cast (array) atas data bertipe string → list satu elemen.
        if (count($data) === 1 && isset($data[0]) && is_string($data[0]) && $data[0] !== '') {
            return [$data[0], null, null];
        }

        return [null, null, null];
    }
}
