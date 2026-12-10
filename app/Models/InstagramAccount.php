<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ACC-02: Domain Instagram Account.
 *
 * Merepresentasikan satu akun Instagram milik seorang user SIMKONTEN, beserta
 * pemetaannya ke connected account di Composio.
 *
 * Batas tanggung jawab:
 * - Model ini TIDAK melakukan pemanggilan Composio. Komunikasi HTTP tetap
 *   hanya lewat `App\Services\Publishing\Composio\ComposioClient`.
 * - Model ini TIDAK menyimpan logika publikasi. Publikasi tetap milik
 *   `Publication` / `InstagramPublisher` dan belum menyentuh akun di ACC-02.
 */
class InstagramAccount extends Model
{
    use HasFactory;

    /*
    |--------------------------------------------------------------------------
    | Status Lokal (SIMKONTEN)
    |--------------------------------------------------------------------------
    |
    | Status akun di sisi SIMKONTEN. Sengaja dipisahkan dari `external_status`
    | karena ACC-02 §5 melarang menganggap status lokal dan status koneksi
    | Composio selalu identik.
    |
    | Hanya tiga status yang diimplementasikan (minimum yang diminta §5).
    | CONNECTING / RECONNECTING TIDAK ditambahkan: lifecycle backend ACC-02
    | belum membutuhkannya (tidak ada callback/OAuth flow di task ini).
    | DECISION REQUIRED untuk ACC-03 bila flow koneksi menambah state transisi.
    */

    public const STATUS_CONNECTED = 'connected';

    public const STATUS_DISCONNECTED = 'disconnected';

    public const STATUS_ERROR = 'error';

    /*
    |--------------------------------------------------------------------------
    | Alasan Superseded (ACC-05)
    |--------------------------------------------------------------------------
    |
    | Nilai `superseded_reason` — mengapa sebuah baris berhenti menjadi akun.
    | Disimpan eksplisit agar riwayat tetap dapat dibaca dan tidak perlu ditebak
    | dari kombinasi kolom.
    */

    /** Identitas Instagram baris ini sudah dipegang baris aktif lain. */
    public const SUPERSEDED_DUPLICATE_IDENTITY = 'duplicate_identity';

    /** Baris sisa percobaan OAuth yang belum pernah punya identitas. */
    public const SUPERSEDED_UNVERIFIED_PENDING_STATE = 'unverified_pending_state';

    /*
    |--------------------------------------------------------------------------
    | Mass Assignment
    |--------------------------------------------------------------------------
    */

    protected $fillable = [
        'user_id',
        'connected_account_id',
        'ig_user_id',
        'username',
        'profile_picture_url',
        'status',
        'external_status',
        'connected_at',
        'last_verified_at',
        'last_error',
        'superseded_at',
        'superseded_reason',
    ];

    /*
    |--------------------------------------------------------------------------
    | Casts
    |--------------------------------------------------------------------------
    */

    protected $casts = [
        'connected_at' => 'datetime',
        'last_verified_at' => 'datetime',
        'superseded_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /*
    |--------------------------------------------------------------------------
    | Status Helper
    |--------------------------------------------------------------------------
    */

    public function isConnected(): bool
    {
        return $this->status === self::STATUS_CONNECTED;
    }

    public function isDisconnected(): bool
    {
        return $this->status === self::STATUS_DISCONNECTED;
    }

    public function isError(): bool
    {
        return $this->status === self::STATUS_ERROR;
    }

    /*
    |--------------------------------------------------------------------------
    | Superseded (ACC-05)
    |--------------------------------------------------------------------------
    |
    | Baris yang identitasnya sudah digantikan baris lain. Baris ini SENGAJA
    | dipertahankan sebagai riwayat koneksi (ACC-05 §6) dan karenanya tidak
    | pernah dihapus — ia hanya dikeluarkan dari daftar akun aktif.
    */

    public function isSuperseded(): bool
    {
        return $this->superseded_at !== null;
    }

    /**
     * Batasi query pada baris yang masih menjadi akun aktif.
     *
     * Satu-satunya definisi "akun" yang dipakai UI: belum digantikan DAN sudah
     * punya identitas terverifikasi (ACC-05 §2, §9). Baris tanpa identitas
     * adalah sisa percobaan OAuth, bukan akun — ia tidak boleh muncul sebagai
     * baris "Akun belum terverifikasi".
     */
    public function scopeActive($query)
    {
        return $query
            ->whereNull('superseded_at')
            ->whereNotNull('ig_user_id')
            ->where('ig_user_id', '<>', '');
    }

    /*
    |--------------------------------------------------------------------------
    | Relationships
    |--------------------------------------------------------------------------
    */

    /**
     * Akun Instagram dimiliki oleh satu user SIMKONTEN.
     *
     * Inilah dasar ownership (ACC-02 §6): akses akun selalu dibatasi lewat
     * `user_id`, sehingga query dapat difilter berdasarkan owner.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
