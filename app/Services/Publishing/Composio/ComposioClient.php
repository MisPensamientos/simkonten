<?php

namespace App\Services\Publishing\Composio;

use App\Exceptions\Publishing\ComposioConnectionException;
use App\Exceptions\Publishing\ComposioExecutionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ComposioClient
{
    private string $apiKey;

    private string $baseUrl;

    private ?string $connectedAccountId;

    private ?string $userId;

    private string $toolVersion;

    private int $timeout;

    public function __construct(
        ?string $apiKey = null,
        ?string $baseUrl = null,
        ?string $connectedAccountId = null,
        ?string $userId = null,
        ?string $toolVersion = null,
        ?int $timeout = null
    ) {
        $this->apiKey = $apiKey ?? (string) config('services.composio.api_key', '');
        $this->baseUrl = rtrim($baseUrl ?? (string) config('services.composio.base_url', 'https://backend.composio.dev'), '/');
        $this->connectedAccountId = $connectedAccountId ?? config('services.composio.connected_account_id');
        $this->userId = $userId ?? config('services.composio.user_id');
        $this->toolVersion = $toolVersion ?? (string) config('services.composio.tool_version', '20260915_00');
        $this->timeout = $timeout ?? (int) config('services.composio.timeout', 120);
    }

    /**
     * Action: INSTAGRAM_GET_IG_MEDIA_INSIGHTS
     * Mengambil metrik performa media Instagram (views, likes, comments, shares) dari Composio.
     *
     * @param  list<string>  $metrics
     * @return array<string, mixed>
     */
    public function getIgMediaInsights(
        string $igMediaId,
        array $metrics,
        string $connectedAccountId,
        string $userId,
    ): array {
        return $this->executeTool(
            'INSTAGRAM_GET_IG_MEDIA_INSIGHTS',
            [
                'ig_media_id' => $igMediaId,
                'metric' => $metrics,
                'period' => 'lifetime',
            ],
            $connectedAccountId,
            $userId,
        );
    }

    /**
     * Action: INSTAGRAM_GET_USER_INFO
     * Mendapatkan info akun bisnis Instagram yang terhubung.
     *
     * @param  string  $igUserId  Default "me"
     * @param  list<string>  $fields
     * @param  string|null  $connectedAccountId  Reference koneksi akun; null = config global
     * @param  string|null  $userId  Composio user ID pemilik koneksi; null = config global
     */
    public function getUserInfo(
        string $igUserId = 'me',
        array $fields = [],
        ?string $connectedAccountId = null,
        ?string $userId = null
    ): array {
        $arguments = [
            'ig_user_id' => $igUserId,
        ];

        if (! empty($fields)) {
            $arguments['fields'] = implode(',', $fields);
        }

        return $this->executeTool('INSTAGRAM_GET_USER_INFO', $arguments, $connectedAccountId, $userId);
    }

    /**
     * Action: INSTAGRAM_GET_USER_MEDIA
     * Mengambil daftar media terbaru akun Instagram (termasuk permalink dan shortcode).
     *
     * @return array<string, mixed>
     */
    public function getUserMedia(
        string $igUserId = 'me',
        int $limit = 10,
        ?string $connectedAccountId = null,
        ?string $userId = null,
    ): array {
        return $this->executeTool(
            'INSTAGRAM_GET_USER_MEDIA',
            [
                'ig_user_id' => $igUserId,
                'limit' => $limit,
            ],
            $connectedAccountId,
            $userId,
        );
    }

    /**
     * Action: INSTAGRAM_POST_IG_USER_MEDIA
     * Membuat media container pada Instagram Business account (Langkah 1).
     *
     * Parameter mediaParams dapat memuat:
     * - image_url: string (URL JPEG publik)
     * - video_url: string (URL MP4 video/Reels)
     * - caption: string
     * - media_type: string ('REELS', 'STORIES', 'CAROUSEL')
     * - cover_url, thumb_offset, audio_name, share_to_feed, dll.
     *
     * @param  string  $igUserId  Default "me" atau numeric ID
     * @param  array<string, mixed>  $mediaParams
     */
    public function postIgUserMedia(
        string $igUserId,
        array $mediaParams,
        ?string $connectedAccountId = null,
        ?string $userId = null
    ): array {
        $arguments = array_merge([
            'ig_user_id' => $igUserId,
        ], $mediaParams);

        return $this->executeTool('INSTAGRAM_POST_IG_USER_MEDIA', $arguments, $connectedAccountId, $userId);
    }

    /**
     * Action: INSTAGRAM_POST_IG_USER_MEDIA_PUBLISH
     * Mempublikasikan container media ke Instagram Business account (Langkah 2).
     *
     * @param  string  $igUserId  Default "me" atau numeric ID
     * @param  string  $creationId  Container ID dari hasil postIgUserMedia (data.id)
     * @param  int  $maxWaitSeconds  Default 60 (maks 300)
     * @param  int|null  $pollIntervalSeconds  Default 3
     */
    public function postIgUserMediaPublish(
        string $igUserId,
        string $creationId,
        int $maxWaitSeconds = 60,
        ?int $pollIntervalSeconds = null,
        ?string $connectedAccountId = null,
        ?string $userId = null
    ): array {
        $arguments = [
            'ig_user_id' => $igUserId,
            'creation_id' => $creationId,
            'max_wait_seconds' => $maxWaitSeconds,
        ];

        if ($pollIntervalSeconds !== null) {
            $arguments['poll_interval_seconds'] = $pollIntervalSeconds;
        }

        return $this->executeTool('INSTAGRAM_POST_IG_USER_MEDIA_PUBLISH', $arguments, $connectedAccountId, $userId);
    }

    /**
     * Eksekusi tool generic via Composio Platform API v3.1.
     * Endpoint terverifikasi: POST /api/v3.1/tools/execute/{tool_slug}
     *
     * ACC-03: `$connectedAccountId` memungkinkan pemanggil menargetkan connected
     * account tertentu (multi-account). Bila null, nilai dari config global
     * `services.composio.connected_account_id` tetap dipakai — sehingga seluruh
     * caller lama (InstagramPublisher) berperilaku persis seperti sebelumnya.
     *
     * FIX-ACC-03: `$userId` memungkinkan pemanggil menyatakan Composio user ID
     * pemilik koneksi. Composio menolak eksekusi tool bila `user_id` berbeda dari
     * user yang membuat connected account ("Connected account user ID does not
     * match the provided user ID"), sehingga operasi per-akun WAJIB meneruskan
     * user ID yang sama dengan yang dipakai saat `createLinkSession()`.
     *
     * Bila null, nilai config global tetap dipakai demi backward compatibility
     * caller lama. `user_id` TIDAK pernah dihilangkan dari payload: belum ada
     * bukti bahwa Composio aman tanpa field ini.
     *
     * @param  array<string, mixed>  $arguments
     * @param  string|null  $connectedAccountId  Connection reference per akun; null = config global
     * @param  string|null  $userId  Composio user ID pemilik koneksi; null = config global
     * @return array{successful: bool, data: array<string, mixed>, log_id: ?string}
     *
     * @throws ComposioExecutionException
     */
    public function executeTool(
        string $toolSlug,
        array $arguments,
        ?string $connectedAccountId = null,
        ?string $userId = null
    ): array {
        if (empty($this->apiKey)) {
            throw new ComposioExecutionException(
                'COMPOSIO_API_KEY belum dikonfigurasi.',
                toolSlug: $toolSlug
            );
        }

        $url = "{$this->baseUrl}/api/v3.1/tools/execute/{$toolSlug}";

        $resolvedUserId = $userId ?? $this->userId;

        $payload = [
            'connected_account_id' => $connectedAccountId ?? $this->connectedAccountId,
            'version' => $this->toolVersion,
            'arguments' => $arguments,
        ];

        if (! empty($resolvedUserId)) {
            $payload['user_id'] = $resolvedUserId;
        }

        try {
            $response = Http::withHeaders([
                'x-api-key' => $this->apiKey,
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ])
                ->timeout($this->timeout)
                ->post($url, $payload);
        } catch (\Throwable $e) {
            $sanitizedMessage = $this->sanitizeMessage($e->getMessage());
            Log::error("Composio HTTP request failed for tool [{$toolSlug}]: {$sanitizedMessage}");

            throw new ComposioExecutionException(
                "Gagal menghubungi layanan Composio: {$sanitizedMessage}",
                toolSlug: $toolSlug,
                previous: $e
            );
        }

        $statusCode = $response->status();
        $body = $response->json();

        if (! $response->successful() || ! is_array($body)) {
            $errorMessage = is_array($body) && isset($body['error'])
                ? (is_array($body['error']) ? ($body['error']['message'] ?? json_encode($body['error'])) : (string) $body['error'])
                : "HTTP {$statusCode}: ".($response->body() ?: 'Empty response');

            $sanitizedError = $this->sanitizeMessage($errorMessage);
            Log::warning("Composio execution returned non-200 [{$toolSlug}]: {$sanitizedError}");

            throw new ComposioExecutionException(
                "Eksekusi Composio tool [{$toolSlug}] gagal: {$sanitizedError}",
                toolSlug: $toolSlug,
                logId: is_array($body) ? ($body['log_id'] ?? null) : null,
                statusCode: $statusCode
            );
        }

        $successful = (bool) ($body['successful'] ?? false);
        if (! $successful) {
            $errorMessage = $body['error'] ?? 'Execution unsuccessful';
            if (is_array($errorMessage)) {
                $errorMessage = $errorMessage['message'] ?? json_encode($errorMessage);
            }

            $sanitizedError = $this->sanitizeMessage((string) $errorMessage);
            Log::warning("Composio tool returned successful=false [{$toolSlug}]: {$sanitizedError}");

            throw new ComposioExecutionException(
                "Composio melaporkan eksekusi tool [{$toolSlug}] gagal: {$sanitizedError}",
                toolSlug: $toolSlug,
                logId: $body['log_id'] ?? null,
                statusCode: $statusCode
            );
        }

        return [
            'successful' => true,
            'data' => (array) ($body['data'] ?? []),
            'log_id' => $body['log_id'] ?? null,
        ];
    }

    /**
     * Mencegah secret (API Key) bocor ke log atau exception message.
     */
    private function sanitizeMessage(string $message): string
    {
        if (! empty($this->apiKey)) {
            $message = str_replace($this->apiKey, '[REDACTED]', $message);
        }

        return $message;
    }

    /*
    |--------------------------------------------------------------------------
    | ACC-03 — Connection Lifecycle (Composio Platform API v3.1)
    |--------------------------------------------------------------------------
    |
    | Seluruh endpoint di bawah mengikuti capability matrix ACC-01. Endpoint
    | deprecated TIDAK dipakai: `POST /connected_accounts/{nanoid}/refresh`
    | (deprecated/legacy) sengaja tidak diimplementasikan.
    |
    | Catatan penting: klien ini TIDAK PERNAH menyimpan credential. Respons
    | dari Composio dapat memuat referensi internal; hanya field yang memang
    | dibutuhkan domain (id, status, slug, redirect_url) yang diteruskan.
    */

    /**
     * GET /api/v3.1/auth_configs — daftar auth config, difilter per toolkit.
     *
     * Dipakai untuk menemukan auth config Composio-managed yang sudah ada
     * sebelum membuat yang baru (ACC-01 flow langkah 1).
     *
     * @return array{items: list<array<string, mixed>>}
     *
     * @throws ComposioConnectionException
     */
    public function listAuthConfigs(?string $toolkitSlug = null): array
    {
        $query = [];
        if ($toolkitSlug !== null && $toolkitSlug !== '') {
            $query['toolkit_slug'] = $toolkitSlug;
        }

        return $this->request('GET', '/api/v3.1/auth_configs', $query);
    }

    /**
     * POST /api/v3.1/auth_configs — buat auth config baru.
     *
     * Body sesuai hasil verifikasi ACC-01: toolkit dinest sebagai
     * `{"toolkit":{"slug":"instagram"}}`, BUKAN `toolkit_slug` flat.
     *
     * @throws ComposioConnectionException
     */
    public function createAuthConfig(string $toolkitSlug, string $name): array
    {
        return $this->request('POST', '/api/v3.1/auth_configs', [], [
            'toolkit' => ['slug' => $toolkitSlug],
            'name' => $name,
        ]);
    }

    /**
     * POST /api/v3.1/connected_accounts/link — mulai sesi koneksi.
     *
     * ACC-01: body wajib `auth_config_id` + `user_id`; respons 201 memuat
     * `link_token`, `redirect_url`, `expires_at`, dan `connected_account_id`.
     *
     * `callback_url` hanya dikirim bila pemanggil memang menyediakannya.
     * Perilaku callback bergantung konfigurasi project di sisi Composio
     * (ACC-01 menandainya `conditional`) — lihat TBD di ACC-03.
     *
     * FIX-ACC-04: `$allowMultiple` meneruskan `allow_multiple` ke Composio.
     * Secara default Composio hanya mengizinkan SATU active connection per
     * `user_id` + `auth_config_id`; permintaan koneksi kedua tanpa flag ini
     * tidak menghasilkan connected account baru. Dokumentasi Composio:
     * "To create another active connection for the same user and auth config,
     * also pass `allow_multiple=True`" (dokumentasi `connectedAccounts.link()`).
     *
     * Flag ini sengaja default `false` dan DIHILANGKAN dari payload saat false,
     * sehingga pemanggil yang tidak memintanya berperilaku persis seperti
     * sebelumnya (payload identik dengan sebelum FIX-ACC-04).
     *
     * @throws ComposioConnectionException
     */
    public function createLinkSession(
        string $authConfigId,
        string $userId,
        ?string $callbackUrl = null,
        ?string $alias = null,
        bool $allowMultiple = false
    ): array {
        $payload = [
            'auth_config_id' => $authConfigId,
            'user_id' => $userId,
        ];

        if ($callbackUrl !== null && $callbackUrl !== '') {
            $payload['callback_url'] = $callbackUrl;
        }

        if ($alias !== null && $alias !== '') {
            $payload['alias'] = $alias;
        }

        if ($allowMultiple) {
            $payload['allow_multiple'] = true;
        }

        return $this->request('POST', '/api/v3.1/connected_accounts/link', [], $payload);
    }

    /**
     * GET /api/v3.1/connected_accounts/{nanoid} — detail satu connected account.
     *
     * Ini adalah verifikasi server-side yang diwajibkan ACC-01: parameter pada
     * callback saja BUKAN bukti kepemilikan, sehingga status koneksi harus
     * selalu dikonfirmasi lewat endpoint ini.
     *
     * @throws ComposioConnectionException
     */
    public function getConnectedAccount(string $connectedAccountId): array
    {
        return $this->request('GET', "/api/v3.1/connected_accounts/{$connectedAccountId}");
    }

    /**
     * DELETE /api/v3.1/connected_accounts/{nanoid} — hapus record koneksi.
     *
     * Konsekuensi: record koneksi hilang dari Composio sehingga
     * `connected_account_id` tidak lagi dapat dipakai maupun diverifikasi
     * ulang. Operasi ini efektif irreversible untuk reference tersebut.
     *
     * `revoke_on_delete=true` (opsional, ACC-01) sekaligus mencabut kredensial
     * upstream. Nilainya sengaja TIDAK di-default true: ACC-01 belum
     * memutuskan DELETE vs REVOKE (lihat TBD), sehingga pemanggil harus memilih
     * secara eksplisit.
     *
     * @throws ComposioConnectionException
     */
    public function deleteConnectedAccount(string $connectedAccountId, bool $revokeOnDelete = false): array
    {
        $query = $revokeOnDelete ? ['revoke_on_delete' => 'true'] : [];

        return $this->request('DELETE', "/api/v3.1/connected_accounts/{$connectedAccountId}", $query);
    }

    /**
     * POST /api/v3.1/connected_accounts/{nanoid}/revoke — cabut grant di provider.
     *
     * Konsekuensi: grant di Meta dicabut (best-effort) sementara record koneksi
     * tetap ada dengan status REVOKED. Berbeda dari delete: reference masih
     * dapat dibaca, tetapi tidak lagi dapat dipakai untuk memanggil tool.
     *
     * @throws ComposioConnectionException
     */
    public function revokeConnectedAccount(string $connectedAccountId): array
    {
        return $this->request('POST', "/api/v3.1/connected_accounts/{$connectedAccountId}/revoke");
    }

    /**
     * Boundary HTTP tunggal untuk seluruh endpoint koneksi Composio v3.1.
     *
     * ACC-03 §9: tidak ada implementasi HTTP Composio kedua di aplikasi ini.
     * Baik eksekusi tool maupun lifecycle koneksi melewati kelas ini.
     *
     * @param  array<string, mixed>  $query
     * @param  array<string, mixed>|null  $payload
     * @return array<string, mixed>
     *
     * @throws ComposioConnectionException
     */
    private function request(string $method, string $path, array $query = [], ?array $payload = null): array
    {
        if (empty($this->apiKey)) {
            throw new ComposioConnectionException(
                'COMPOSIO_API_KEY belum dikonfigurasi.',
                reason: ComposioConnectionException::REASON_INVALID_REQUEST
            );
        }

        $url = "{$this->baseUrl}{$path}";

        if (! empty($query)) {
            $url .= '?'.http_build_query($query);
        }

        try {
            $pending = Http::withHeaders([
                'x-api-key' => $this->apiKey,
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ])->timeout($this->timeout);

            $response = $payload === null
                ? $pending->send($method, $url)
                : $pending->send($method, $url, ['json' => $payload]);
        } catch (\Throwable $e) {
            $sanitizedMessage = $this->sanitizeMessage($e->getMessage());
            Log::error("Composio connection request failed [{$method} {$path}]: {$sanitizedMessage}");

            throw new ComposioConnectionException(
                "Gagal menghubungi layanan Composio: {$sanitizedMessage}",
                reason: ComposioConnectionException::REASON_API_ERROR,
                previous: $e
            );
        }

        $statusCode = $response->status();
        $body = $response->json();

        if ($statusCode === 404) {
            throw new ComposioConnectionException(
                'Connected account tidak ditemukan di Composio.',
                reason: ComposioConnectionException::REASON_NOT_FOUND,
                statusCode: $statusCode
            );
        }

        if (! $response->successful()) {
            $errorMessage = is_array($body) && isset($body['error'])
                ? (is_array($body['error']) ? ($body['error']['message'] ?? json_encode($body['error'])) : (string) $body['error'])
                : "HTTP {$statusCode}: ".($response->body() ?: 'Empty response');

            $sanitizedError = $this->sanitizeMessage($errorMessage);
            Log::warning("Composio connection request returned non-2xx [{$method} {$path}]: {$sanitizedError}");

            throw new ComposioConnectionException(
                "Request Composio [{$method} {$path}] gagal: {$sanitizedError}",
                reason: ComposioConnectionException::REASON_API_ERROR,
                statusCode: $statusCode
            );
        }

        if (! is_array($body)) {
            throw new ComposioConnectionException(
                "Respons Composio [{$method} {$path}] tidak dapat dibaca sebagai JSON.",
                reason: ComposioConnectionException::REASON_API_ERROR,
                statusCode: $statusCode
            );
        }

        return $body;
    }
}
