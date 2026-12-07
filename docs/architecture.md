# Arsitektur SIMKONTEN

Dokumen ini menetapkan stack, skema 12 tabel domain bersih, policy, layanan, antrean, command, rute, zona waktu, keamanan, dan variabel lingkungan **SIMKONTEN**.

## 1. Stack Teknis

- **Runtime**: PHP 8.4, Laravel 13 (`laravel/framework ^13.17`)
- **Frontend**: Laravel Blade, Tailwind CSS 4 (`@tailwindcss/vite`), `ddfsn/blade-components` (`<x-ui.*>`), Heroicons, Vite 8
- **Pengujian & Gaya Kode**: Pest 5 (`pestphp/pest`), Laravel Pint
- **Integrasi Eksternal**: Composio Platform API (Instagram-only), SMTP Mail, Web Push VAPID (`minishlink/web-push`)

## 2. Skema Basis Data Bersih (12 Tabel Domain)

Seluruh migrasi ditulis bersih dari nol tanpa tabel warisan (`units`, `content_users`, `reviews`, `news_*`).

| # | Tabel | Peran Utama |
| --- | --- | --- |
| 1 | `users` | Akun pengguna dengan `role` (`admin` / `user`) dan `is_active` |
| 2 | `content_types` | 4 tipe konten kanonik (`single_image`, `carousel`, `reels`, `story`) |
| 3 | `platforms` | Master platform publikasi (hanya `instagram` yang aktif) |
| 4 | `contents` | Data konten (`created_by`, `content_type_id`, `title`, `description`, `caption`, `hashtags`, `aspect_ratio`, `status`, `scheduled_at`, `reviewed_by`, `reviewed_at`, `review_notes`) |
| 5 | `content_files` | Riwayat versi berkas media privat per konten |
| 6 | `schedules` | Riwayat jadwal publikasi dan perubahan jadwal |
| 7 | `instagram_accounts` | Multi-akun Instagram terhubung via Composio beserta deduplikasi identitas |
| 8 | `publications` | Catatan publikasi per konten dan akun Instagram dengan idempotensi dan lifecycle |
| 9 | `publication_metrics` | Metrik `views`, `likes`, `comments`, `shares`, dan `recorded_at` |
| 10 | `notifications` | Notifikasi dalam aplikasi per pengguna |
| 11 | `push_subscriptions` | Endpoint dan kunci langganan Web Push per pengguna |
| 12 | `activity_logs` | Jejak audit aksi penting oleh pelaku dan waktu UTC |

(Selain 12 tabel domain di atas, Laravel menyediakan tabel sistem standar `cache`, `jobs`, `sessions`, dan `password_reset_tokens`.)

## 3. Batas Akses dan Policy

- Middleware `role:admin`, `role:user`, dan `role:admin,user` melalui `App\Http\Middleware\RoleMiddleware`.
- Policy utama: `UserPolicy`, `ContentPolicy`, `InstagramAccountPolicy`, `NotificationPolicy`, `PushSubscriptionPolicy`, `ActivityLogPolicy`.
- `ContentPolicy` membatasi role `user` hanya pada konten miliknya (`created_by = auth()->id()`) dan mengunci edit/hapus saat status `SUBMITTED`, `APPROVED`, atau `PUBLISHED`.

## 4. Layanan, Job, dan Command

- `App\Services\TimezoneService`: konversi UTC simpan dan WITA (`Asia/Makassar`) tampil.
- `App\Services\ContentMediaCompatibility`: validasi kecocokan tipe media terhadap 4 tipe konten kanonik.
- `App\Services\ScheduleAutomationService` + `simkonten:process-schedules` (per jam, `withoutOverlapping`): pengingat jadwal dan deteksi terlambat.
- `App\Services\Instagram\*` (`ComposioUserIdResolver`, `InstagramIdentityResolver`, `InstagramAccountService`, `InstagramAccountLifecycleService`): manajemen OAuth, verifikasi, reconnect, disconnect, dan deduplikasi akun Instagram.
- `App\Services\Publishing\*` (`ComposioClient`, `InstagramPublisher`, `InstagramPublishGuard`, `MediaUrlResolver`, `PublishPublicationService`, `ScheduledPublicationService`, `PublicationInsightRefresher`) + `PublishContentJob` + `publishing:process-scheduled` (setiap menit, `withoutOverlapping`).
- `App\Services\NotificationService`, `EmailNotificationService`, `WebPushService`, `MinishlinkPushTransport`: notifikasi multi-kanal dengan isolasi kegagalan Web Push.
- `App\Services\ReportService`: agregasi anti-N+1 untuk 5 output laporan.

## 5. Peta Rute Utama

- Publik/Auth: `GET /`, `GET|POST /login`, `GET /media/signed/{contentFile}` (`signed`).
- Bersama (`auth`, `role:admin,user`): `POST /logout`, `GET /dashboard`, `admin.contents.*`, `admin.contents.files.*`, `admin.contents.schedules.index`, `admin.contents.submit`, `admin.notifications.*`, `admin.push-subscriptions.*`.
- Khusus User (`auth`, `role:user`): `GET /workspace/dashboard`, `GET /workspace/schedules`.
- Khusus Admin (`auth`, `role:admin`): `admin.dashboard`, `admin.calendar`, `admin.review.*`, `admin.users.*`, `admin.contents.schedules.store`, `admin.contents.publications.*`, `admin.contents.publications.metrics.*`, `admin.activity-logs.index`, `admin.reports.*` (`contents`, `media`, `schedules`, `publications`, `performance`, `performance.refresh`), `admin.instagram-accounts.*`.

## 6. Variabel Lingkungan

- Aplikasi & DB: `APP_NAME=SIMKONTEN`, `APP_URL`, `DB_CONNECTION`, `QUEUE_CONNECTION`
- Composio API: `COMPOSIO_API_KEY`, `COMPOSIO_BASE_URL`, `COMPOSIO_AUTH_CONFIG_ID`, `COMPOSIO_CONNECTED_ACCOUNT_ID`, `COMPOSIO_USER_ID`, `COMPOSIO_TOOL_VERSION`, `COMPOSIO_TIMEOUT`
- Web Push VAPID: `WEB_PUSH_VAPID_SUBJECT`, `WEB_PUSH_VAPID_PUBLIC_KEY`, `WEB_PUSH_VAPID_PRIVATE_KEY`
