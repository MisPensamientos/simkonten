<?php

namespace App\Services\Instagram;

use App\Models\InstagramAccount;
use App\Models\User;

/**
 * FIX-ACC-03: Satu-satunya sumber kebenaran pemetaan SIMKONTEN user → Composio user ID.
 *
 * Masalah yang diperbaiki: sebelumnya CONNECT mengirim `user_id` dari
 * `$user->id` (lewat `createLinkSession()`), sementara VERIFY/eksekusi tool
 * mengambil `user_id` dari config global `services.composio.user_id`. Composio
 * menolak ketidakcocokan itu:
 *
 *   "Connected account user ID does not match the provided user ID."
 *
 * Karena connected account terikat pada `user_id` yang membuatnya, identitas ini
 * harus STABIL dan IDENTIK di seluruh siklus hidup akun. Menaruh aturannya di
 * satu kelas mencegah CONNECT dan VERIFY menyimpang lagi.
 *
 * Aturan pemetaan: satu user SIMKONTEN → satu Composio user ID, yaitu
 * `(string) $user->id`. Beberapa `InstagramAccount` milik user yang sama berbagi
 * Composio user ID yang sama, tetapi tetap memiliki `connected_account_id`
 * masing-masing.
 *
 * `COMPOSIO_USER_ID` global SENGAJA tidak dipakai di sini: ia bukan identitas
 * seluruh user aplikasi (lihat §WAJIB 3). Config itu tetap dipertahankan hanya
 * sebagai fallback untuk caller publishing lama yang belum per-akun.
 */
class ComposioUserIdResolver
{
    /**
     * Composio user ID untuk seorang user SIMKONTEN.
     *
     * Deterministik dan idempoten: pemanggilan berulang untuk user yang sama
     * selalu menghasilkan nilai yang sama, sehingga aman dipakai di CONNECT,
     * RECONNECT, maupun VERIFY.
     */
    public function forUser(User $user): string
    {
        return (string) $user->id;
    }

    /**
     * Composio user ID untuk pemilik sebuah akun Instagram.
     *
     * Akun tanpa owner tidak dapat diresolusi — pemanggil harus memperlakukannya
     * sebagai kondisi error, bukan menebak identitas global.
     */
    public function forAccount(InstagramAccount $account): ?string
    {
        $owner = $account->user;

        if ($owner === null) {
            return null;
        }

        return $this->forUser($owner);
    }
}
