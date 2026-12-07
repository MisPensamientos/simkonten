<?php

namespace App\Exceptions\Publishing;

use RuntimeException;

/**
 * ACC-03: Kegagalan pada lifecycle koneksi akun Instagram via Composio.
 *
 * Dipisahkan dari `ComposioExecutionException` karena lifecycle koneksi dan
 * eksekusi tool adalah dua hal berbeda: kegagalan koneksi TIDAK berarti
 * kegagalan publikasi, dan sebaliknya. `reason` memungkinkan pemanggil
 * membedakan jenis kegagalan tanpa harus mencocokkan string pesan.
 */
class ComposioConnectionException extends RuntimeException
{
    /** Koneksi yang diminta tidak ditemukan di sisi Composio. */
    public const REASON_NOT_FOUND = 'not_found';

    /** Koneksi ada tetapi tidak dapat dipakai (expired/invalid/status non-ACTIVE). */
    public const REASON_INVALID = 'invalid';

    /** Authorization dibatalkan atau gagal di sisi provider. */
    public const REASON_AUTHORIZATION_FAILED = 'authorization_failed';

    /** Identity Instagram tidak dapat diresolusi. */
    public const REASON_IDENTITY_UNRESOLVED = 'identity_unresolved';

    /** Composio API mengembalikan error HTTP / transport error. */
    public const REASON_API_ERROR = 'api_error';

    /** Kegagalan operasi revoke/delete di sisi Composio. */
    public const REASON_DISCONNECT_FAILED = 'disconnect_failed';

    /** Konfigurasi/argumen lokal tidak valid sebelum request dikirim. */
    public const REASON_INVALID_REQUEST = 'invalid_request';

    public function __construct(
        string $message,
        public readonly string $reason = self::REASON_API_ERROR,
        public readonly int $statusCode = 0,
        ?\Throwable $previous = null
    ) {
        parent::__construct($message, $statusCode, $previous);
    }
}
