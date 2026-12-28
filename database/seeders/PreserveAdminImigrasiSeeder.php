<?php

namespace Database\Seeders;

use App\Models\ActivityLog;
use App\Models\Content;
use App\Models\ContentFile;
use App\Models\ContentType;
use App\Models\InstagramAccount;
use App\Models\Notification;
use App\Models\Platform;
use App\Models\Publication;
use App\Models\PublicationMetric;
use App\Models\Schedule;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class PreserveAdminImigrasiSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            /*
            |--------------------------------------------------------------------------
            | 1. PERTAHANKAN AKUN ADMIN & AKUN INSTAGRAM EKSISTING
            |--------------------------------------------------------------------------
            */
            $admin = User::where('role', 'admin')->orderBy('id')->first();

            if (! $admin) {
                throw new \RuntimeException('Tidak ditemukan akun admin eksisting. Reset dibatalkan demi keamanan.');
            }

            $preservedUserIds = User::where('role', 'admin')->pluck('id')
                ->merge(InstagramAccount::pluck('user_id'))
                ->unique()
                ->values();

            $connectedIgAccount = InstagramAccount::where('status', 'connected')
                ->orderBy('id')
                ->first()
                ?? InstagramAccount::orderBy('id')->first();

            /*
            |--------------------------------------------------------------------------
            | 2. RESET DATA TRANSAKSIONAL & USER NON-ADMIN (URUTAN ANAK -> INDUK)
            |--------------------------------------------------------------------------
            */
            DB::table('publication_metrics')->delete();
            DB::table('publications')->delete();
            DB::table('schedules')->delete();
            DB::table('content_files')->delete();
            DB::table('notifications')->delete();
            DB::table('push_subscriptions')->whereNotIn('user_id', $preservedUserIds)->delete();
            DB::table('activity_logs')->delete();
            DB::table('contents')->delete();
            DB::table('users')
                ->where('role', '!=', 'admin')
                ->whereNotIn('id', $preservedUserIds)
                ->delete();

            if (DB::getSchemaBuilder()->hasTable('jobs')) {
                DB::table('jobs')->delete();
            }
            if (DB::getSchemaBuilder()->hasTable('failed_jobs')) {
                DB::table('failed_jobs')->delete();
            }

            /*
            |--------------------------------------------------------------------------
            | 3. MASTER DATA KANONIK (TETAP DIPERTAHANKAN / UPDATE OR CREATE)
            |--------------------------------------------------------------------------
            */
            $this->call(NewsContentTypeSeeder::class);
            $contentTypes = ContentType::canonical()->get()->keyBy('slug');

            $instagram = Platform::updateOrCreate(
                ['slug' => 'instagram'],
                [
                    'name' => 'Instagram',
                    'is_active' => true,
                ],
            );

            /*
            |--------------------------------------------------------------------------
            | 4. DATA AKUN USER BARU (STAF KONTEN KANTOR IMIGRASI TPI I BANJARBARU)
            |--------------------------------------------------------------------------
            */
            $userUtama = User::updateOrCreate(
                ['email' => 'scarxlrd69@gmail.com'],
                [
                    'name' => 'Staf Humas Imigrasi',
                    'username' => 'scarxlrd69',
                    'password' => Hash::make('Simkonten#2026!'),
                    'role' => 'user',
                    'is_active' => true,
                    'email_verified_at' => now(),
                ],
            );

            $userKedua = User::updateOrCreate(
                ['email' => 'humas.tikim@imigrasibanjarbaru.local'],
                [
                    'name' => 'Nadia Rahmawati',
                    'username' => 'humas_tikim',
                    'password' => Hash::make('Simkonten#2026!'),
                    'role' => 'user',
                    'is_active' => true,
                    'email_verified_at' => now(),
                ],
            );

            $userKetiga = User::updateOrCreate(
                ['email' => 'desain.tikim@imigrasibanjarbaru.local'],
                [
                    'name' => 'Fajar Pratama',
                    'username' => 'desain_tikim',
                    'password' => Hash::make('Simkonten#2026!'),
                    'role' => 'user',
                    'is_active' => true,
                    'email_verified_at' => now(),
                ],
            );

            /*
            |--------------------------------------------------------------------------
            | 5. KONTEN TEMA KANTOR IMIGRASI TPI I BANJARBARU (MEDIA OPEN SOURCE)
            |--------------------------------------------------------------------------
            */
            $videoUrls = [
                'blazes' => 'https://commondatastorage.googleapis.com/gtv-videos-bucket/sample/ForBiggerBlazes.mp4',
                'escapes' => 'https://commondatastorage.googleapis.com/gtv-videos-bucket/sample/ForBiggerEscapes.mp4',
                'fun' => 'https://commondatastorage.googleapis.com/gtv-videos-bucket/sample/ForBiggerFun.mp4',
                'joyrides' => 'https://commondatastorage.googleapis.com/gtv-videos-bucket/sample/ForBiggerJoyrides.mp4',
            ];

            $contentDefs = [
                [
                    'key' => 'single_paspor_published',
                    'type' => 'single_image',
                    'aspect_ratio' => '4/5',
                    'creator' => $userUtama,
                    'title' => 'Jadwal Layanan Paspor Simpatik Akhir Pekan',
                    'description' => 'Poster resmi jam operasional layanan Paspor Simpatik Kantor Imigrasi TPI I Banjarbaru.',
                    'caption' => "Layanan Paspor Simpatik Kantor Imigrasi TPI I Banjarbaru hadir setiap Sabtu pukul 08.00 hingga 12.00 WITA.\n\nSiapkan KTP elektronik, Kartu Keluarga, dan Akta Kelahiran asli sebelum datang ke loket.",
                    'hashtags' => '#imigrasibanjarbaru #pasporsimpatik #pelayananpublik #wita',
                    'status' => Content::STATUS_PUBLISHED,
                    'submitted_at' => now()->subDays(7),
                    'reviewed_by' => $admin->id,
                    'reviewed_at' => now()->subDays(6)->subHours(3),
                    'approved_at' => now()->subDays(6)->subHours(3),
                    'scheduled_at' => now()->subDays(6),
                    'files' => [
                        ['name' => 'paspor-simpatik-akhir-pekan.jpg', 'url' => 'https://picsum.photos/id/1015/1080/1350', 'type' => 'image/jpeg', 'size' => 418000],
                    ],
                ],
                [
                    'key' => 'single_mpaspor_revision',
                    'type' => 'single_image',
                    'aspect_ratio' => '1/1',
                    'creator' => $userUtama,
                    'title' => 'Panduan Pendaftaran Antrean Online M-Paspor',
                    'description' => 'Infografis ringkas langkah pendaftaran antrean paspor melalui aplikasi M-Paspor.',
                    'caption' => 'Daftar antrean paspor lebih praktis melalui aplikasi M-Paspor. Pilih lokasi Kantor Imigrasi TPI I Banjarbaru dan jadwal kedatangan yang tersedia.',
                    'hashtags' => '#mpaspor #imigrasibanjarbaru #pasporindonesia',
                    'status' => Content::STATUS_REVISION,
                    'submitted_at' => now()->subDays(2),
                    'reviewed_by' => $admin->id,
                    'reviewed_at' => now()->subDay(),
                    'review_note' => 'Mohon tambahkan keterangan batas waktu pembayaran kode billing maksimal 2 jam setelah pendaftaran.',
                    'scheduled_at' => now()->addDays(4),
                    'files' => [
                        ['name' => 'panduan-mpaspor-v1.jpg', 'url' => 'https://picsum.photos/id/1043/1080/1080', 'type' => 'image/jpeg', 'size' => 380000],
                        ['name' => 'panduan-mpaspor-v2.jpg', 'url' => 'https://picsum.photos/id/1018/1080/1080', 'type' => 'image/jpeg', 'size' => 405000],
                    ],
                ],
                [
                    'key' => 'single_izin_tinggal_draft',
                    'type' => 'single_image',
                    'aspect_ratio' => '4/5',
                    'creator' => $userKedua,
                    'title' => 'Informasi Perpanjangan Izin Tinggal Kunjungan (ITK)',
                    'description' => 'Draf poster syarat dan alur perpanjangan ITK bagi WNA di wilayah kerja Banjarbaru.',
                    'caption' => 'Perpanjangan Izin Tinggal Kunjungan dapat diajukan sebelum masa berlaku izin berakhir melalui loket layanan WNA Kantor Imigrasi TPI I Banjarbaru.',
                    'hashtags' => '#izintinggal #layanankeimigrasian #imigrasibanjarbaru',
                    'status' => Content::STATUS_DRAFT,
                    'scheduled_at' => now()->addDays(7),
                    'files' => [
                        ['name' => 'info-perpanjangan-itk.jpg', 'url' => 'https://picsum.photos/id/1039/1080/1350', 'type' => 'image/jpeg', 'size' => 395000],
                    ],
                ],
                [
                    'key' => 'carousel_epaspor_submitted',
                    'type' => 'carousel',
                    'aspect_ratio' => '4/5',
                    'creator' => $userUtama,
                    'title' => 'Keunggulan E-Paspor dan Persyaratan Pengajuan',
                    'description' => 'Carousel 3 slide campuran gambar dan video edukasi layanan paspor elektronik.',
                    'caption' => "Geser untuk mengetahui keunggulan E-Paspor!\n\nSlide 1: Chip biometrik berstandar internasional\nSlide 2: Cuplikan alur foto & sidik jari\nSlide 3: Dokumen syarat pengajuan di Kanim Banjarbaru.",
                    'hashtags' => '#epaspor #imigrasibanjarbaru #pasporbiometrik',
                    'status' => Content::STATUS_SUBMITTED,
                    'submitted_at' => now()->subHours(5),
                    'scheduled_at' => now()->addDays(2),
                    'files' => [
                        ['name' => 'epaspor-slide-1.jpg', 'url' => 'https://picsum.photos/id/1025/1080/1350', 'type' => 'image/jpeg', 'size' => 452000],
                        ['name' => 'epaspor-slide-2.mp4', 'url' => $videoUrls['blazes'], 'type' => 'video/mp4', 'size' => 2450000],
                        ['name' => 'epaspor-slide-3.jpg', 'url' => 'https://picsum.photos/id/1035/1080/1350', 'type' => 'image/jpeg', 'size' => 430000],
                    ],
                ],
                [
                    'key' => 'carousel_eazy_approved',
                    'type' => 'carousel',
                    'aspect_ratio' => '4/5',
                    'creator' => $userKedua,
                    'title' => 'Layanan Eazy Passport untuk Instansi dan Komunitas',
                    'description' => 'Carousel panduan pengajuan layanan jemput bola Eazy Passport secara kolektif.',
                    'caption' => 'Urus paspor secara kolektif langsung di kantor atau komunitas Anda melalui program Eazy Passport Kantor Imigrasi TPI I Banjarbaru.',
                    'hashtags' => '#eazypassport #imigrasibanjarbaru #layananjempotbola',
                    'status' => Content::STATUS_APPROVED,
                    'submitted_at' => now()->subDays(2),
                    'reviewed_by' => $admin->id,
                    'reviewed_at' => now()->subDay(),
                    'approved_at' => now()->subDay(),
                    'scheduled_at' => now()->addDay(),
                    'files' => [
                        ['name' => 'eazy-passport-1.jpg', 'url' => 'https://picsum.photos/id/1050/1080/1350', 'type' => 'image/jpeg', 'size' => 440000],
                        ['name' => 'eazy-passport-2.jpg', 'url' => 'https://picsum.photos/id/1060/1080/1350', 'type' => 'image/jpeg', 'size' => 425000],
                    ],
                ],
                [
                    'key' => 'carousel_capaian_published',
                    'type' => 'carousel',
                    'aspect_ratio' => '4/5',
                    'creator' => $userKetiga,
                    'title' => 'Rekap Capaian Penerbitan Paspor Triwulan IV',
                    'description' => 'Laporan infografis capaian layanan keimigrasian dan indeks kepuasan masyarakat.',
                    'caption' => 'Terima kasih atas kepercayaan masyarakat Kalimantan Selatan terhadap layanan Kantor Imigrasi TPI I Banjarbaru sepanjang triwulan ini.',
                    'hashtags' => '#capaiankinerja #imigrasibanjarbaru #zonaintegritas',
                    'status' => Content::STATUS_PUBLISHED,
                    'submitted_at' => now()->subDays(5),
                    'reviewed_by' => $admin->id,
                    'reviewed_at' => now()->subDays(4)->subHours(4),
                    'approved_at' => now()->subDays(4)->subHours(4),
                    'scheduled_at' => now()->subDays(4),
                    'files' => [
                        ['name' => 'capaian-tw4-slide-1.jpg', 'url' => 'https://picsum.photos/id/1067/1080/1350', 'type' => 'image/jpeg', 'size' => 465000],
                        ['name' => 'capaian-tw4-slide-2.jpg', 'url' => 'https://picsum.photos/id/1074/1080/1350', 'type' => 'image/jpeg', 'size' => 432000],
                    ],
                ],
                [
                    'key' => 'reels_tppo_published',
                    'type' => 'reels',
                    'aspect_ratio' => '9/16',
                    'creator' => $userUtama,
                    'title' => 'Reels Edukasi Pencegahan TPPO dan Pekerja Migran Nonprosedural',
                    'description' => 'Video singkat sosialisasi bahaya keberangkatan pekerja migran secara nonprosedural.',
                    'caption' => 'Pastikan bekerja ke luar negeri melalui jalur resmi. Waspadai bujukan kerja ilegal yang berisiko Tindak Pidana Perdagangan Orang (TPPO).',
                    'hashtags' => '#cegahtppo #imigrasibanjarbaru #pmiresmi',
                    'status' => Content::STATUS_PUBLISHED,
                    'submitted_at' => now()->subDays(3),
                    'reviewed_by' => $admin->id,
                    'reviewed_at' => now()->subDays(2)->subHours(5),
                    'approved_at' => now()->subDays(2)->subHours(5),
                    'scheduled_at' => now()->subDays(2),
                    'files' => [
                        ['name' => 'reels-edukasi-tppo.mp4', 'url' => $videoUrls['fun'], 'type' => 'video/mp4', 'size' => 3120000],
                    ],
                ],
                [
                    'key' => 'reels_tpi_submitted',
                    'type' => 'reels',
                    'aspect_ratio' => '9/16',
                    'creator' => $userKetiga,
                    'title' => 'Reels Alur Pemeriksaan Keimigrasian di TPI Syamsudin Noor',
                    'description' => 'Video panduan singkat proses pemeriksaan paspor bagi penumpang internasional.',
                    'caption' => 'Simak alur pemeriksaan keimigrasian di Tempat Pemeriksaan Imigrasi agar perjalanan internasional Anda berjalan lancar.',
                    'hashtags' => '#tpisyamsudinnoor #imigrasibanjarbaru #infoperjalanan',
                    'status' => Content::STATUS_SUBMITTED,
                    'submitted_at' => now()->subHours(2),
                    'scheduled_at' => now()->addDays(3),
                    'files' => [
                        ['name' => 'reels-alur-tpi.mp4', 'url' => $videoUrls['joyrides'], 'type' => 'video/mp4', 'size' => 2890000],
                    ],
                ],
                [
                    'key' => 'story_antrean_approved',
                    'type' => 'story',
                    'aspect_ratio' => '9/16',
                    'creator' => $userKedua,
                    'title' => 'Story Pengingat Kuota M-Paspor Dibuka Pukul 09.00 WITA',
                    'description' => 'Pengingat harian pembukaan kuota antrean paspor wilayah Banjarbaru.',
                    'caption' => 'Pengingat! Kuota antrean M-Paspor Kantor Imigrasi TPI I Banjarbaru dibuka hari ini pukul 09.00 WITA.',
                    'hashtags' => '#mpaspor #imigrasibanjarbaru #wita',
                    'status' => Content::STATUS_APPROVED,
                    'submitted_at' => now()->subHours(12),
                    'reviewed_by' => $admin->id,
                    'reviewed_at' => now()->subHours(8),
                    'approved_at' => now()->subHours(8),
                    'scheduled_at' => now()->addHours(6),
                    'files' => [
                        ['name' => 'story-kuota-mpaspor.jpg', 'url' => 'https://picsum.photos/id/1080/1080/1920', 'type' => 'image/jpeg', 'size' => 360000],
                    ],
                ],
                [
                    'key' => 'story_apel_published',
                    'type' => 'story',
                    'aspect_ratio' => '9/16',
                    'creator' => $userUtama,
                    'title' => 'Story Suasana Apel Pagi dan Kesiapan Loket Layanan',
                    'description' => 'Cuplikan video singkat kesiapan petugas loket Kantor Imigrasi TPI I Banjarbaru.',
                    'caption' => 'Selamat pagi! Petugas Kantor Imigrasi TPI I Banjarbaru siap melayani masyarakat dengan sepenuh hati.',
                    'hashtags' => '#imigrasibanjarbaru #pelayananprima #pagihari',
                    'status' => Content::STATUS_PUBLISHED,
                    'submitted_at' => now()->subDay(),
                    'reviewed_by' => $admin->id,
                    'reviewed_at' => now()->subHours(6),
                    'approved_at' => now()->subHours(6),
                    'scheduled_at' => now()->subHours(3),
                    'files' => [
                        ['name' => 'story-kesiapan-loket.mp4', 'url' => $videoUrls['escapes'], 'type' => 'video/mp4', 'size' => 2680000],
                    ],
                ],
            ];

            $seededContents = [];

            foreach ($contentDefs as $def) {
                $content = Content::create([
                    'content_type_id' => $contentTypes[$def['type']]->id,
                    'created_by' => $def['creator']->id,
                    'title' => $def['title'],
                    'description' => $def['description'],
                    'caption' => $def['caption'],
                    'hashtags' => $def['hashtags'],
                    'aspect_ratio' => $def['aspect_ratio'],
                    'status' => $def['status'],
                    'submitted_at' => $def['submitted_at'] ?? null,
                    'reviewed_by' => $def['reviewed_by'] ?? null,
                    'reviewed_at' => $def['reviewed_at'] ?? null,
                    'review_note' => $def['review_note'] ?? null,
                    'approved_at' => $def['approved_at'] ?? null,
                    'scheduled_at' => $def['scheduled_at'] ?? null,
                ]);

                foreach ($def['files'] as $idx => $fileDef) {
                    ContentFile::create([
                        'content_id' => $content->id,
                        'uploaded_by' => $def['creator']->id,
                        'file_name' => $fileDef['name'],
                        'file_path' => $fileDef['url'],
                        'file_type' => $fileDef['type'],
                        'file_size' => $fileDef['size'],
                        'version' => $idx + 1,
                        'uploaded_at' => now()->subDays(max(0, 5 - $idx)),
                    ]);
                }

                $seededContents[$def['key']] = ['content' => $content, 'def' => $def];
            }

            /*
            |--------------------------------------------------------------------------
            | 6. RIWAYAT JADWAL (WITA -> UTC)
            |--------------------------------------------------------------------------
            */
            $scheduleSeeds = [
                ['key' => 'single_mpaspor_revision', 'old' => now()->addDays(2), 'new' => now()->addDays(4), 'reason' => 'Menunggu kelengkapan informasi batas waktu pembayaran billing.', 'at' => now()->subDay()],
                ['key' => 'carousel_eazy_approved', 'old' => now()->addDays(3), 'new' => now()->addDay(), 'reason' => 'Dipercepat menjelang jadwal sosialisasi Eazy Passport.', 'at' => now()->subDay()],
                ['key' => 'reels_tppo_published', 'old' => now()->subDays(3), 'new' => now()->subDays(2), 'reason' => 'Penyesuaian jam tayang prime-time WITA.', 'at' => now()->subDays(3)],
                ['key' => 'story_antrean_approved', 'old' => now()->addHours(8), 'new' => now()->addHours(6), 'reason' => 'Digeser ke 1 jam sebelum kuota M-Paspor dibuka.', 'at' => now()->subHours(10)],
            ];

            foreach ($scheduleSeeds as $sch) {
                Schedule::create([
                    'content_id' => $seededContents[$sch['key']]['content']->id,
                    'old_scheduled_at' => $sch['old'],
                    'new_scheduled_at' => $sch['new'],
                    'reason' => $sch['reason'],
                    'created_by' => $admin->id,
                    'created_at' => $sch['at'],
                ]);
            }

            /*
            |--------------------------------------------------------------------------
            | 7. PUBLIKASI & METRIK PERFORMA INSTAGRAM
            |--------------------------------------------------------------------------
            */
            $publicationSeeds = [
                ['key' => 'single_paspor_published', 'at' => now()->subDays(6), 'slug' => 'imigrasi-banjarbaru-paspor-simpatik', 'views' => 15200, 'likes' => 1310, 'comments' => 72, 'shares' => 235],
                ['key' => 'carousel_capaian_published', 'at' => now()->subDays(4), 'slug' => 'imigrasi-banjarbaru-capaian-tw4', 'views' => 21800, 'likes' => 1890, 'comments' => 98, 'shares' => 315],
                ['key' => 'reels_tppo_published', 'at' => now()->subDays(2), 'slug' => 'imigrasi-banjarbaru-cegah-tppo', 'views' => 41200, 'likes' => 3680, 'comments' => 204, 'shares' => 690],
                ['key' => 'story_apel_published', 'at' => now()->subHours(3), 'slug' => 'imigrasi-banjarbaru-kesiapan-loket', 'views' => 9150, 'likes' => 740, 'comments' => 31, 'shares' => 88],
            ];

            foreach ($publicationSeeds as $pubSeed) {
                $publication = Publication::create([
                    'content_id' => $seededContents[$pubSeed['key']]['content']->id,
                    'platform_id' => $instagram->id,
                    'instagram_account_id' => $connectedIgAccount?->id,
                    'status' => Publication::STATUS_PUBLISHED,
                    'published_via' => 'composio',
                    'publication_url' => 'https://www.instagram.com/p/'.$pubSeed['slug'].'/',
                    'published_at' => $pubSeed['at'],
                ]);

                PublicationMetric::create([
                    'publication_id' => $publication->id,
                    'views' => (int) round($pubSeed['views'] * 0.65),
                    'likes' => (int) round($pubSeed['likes'] * 0.68),
                    'comments' => (int) round($pubSeed['comments'] * 0.70),
                    'shares' => (int) round($pubSeed['shares'] * 0.65),
                    'recorded_at' => (clone $pubSeed['at'])->addHours(2),
                ]);

                PublicationMetric::create([
                    'publication_id' => $publication->id,
                    'views' => $pubSeed['views'],
                    'likes' => $pubSeed['likes'],
                    'comments' => $pubSeed['comments'],
                    'shares' => $pubSeed['shares'],
                    'recorded_at' => now(),
                ]);
            }

            Publication::create([
                'content_id' => $seededContents['carousel_eazy_approved']['content']->id,
                'platform_id' => $instagram->id,
                'instagram_account_id' => $connectedIgAccount?->id,
                'status' => Publication::STATUS_PENDING,
                'published_via' => 'composio',
                'publication_url' => null,
                'published_at' => null,
            ]);

            /*
            |--------------------------------------------------------------------------
            | 8. NOTIFIKASI & LOG AKTIVITAS
            |--------------------------------------------------------------------------
            */
            $notificationSeeds = [
                ['user' => $admin, 'key' => 'carousel_epaspor_submitted', 'title' => 'Konten baru masuk tinjauan', 'message' => 'Staf Humas Imigrasi mengirim "Keunggulan E-Paspor dan Persyaratan Pengajuan" untuk ditinjau.', 'type' => 'review_submitted', 'read_at' => null, 'at' => now()->subHours(5)],
                ['user' => $admin, 'key' => 'reels_tpi_submitted', 'title' => 'Reels menunggu persetujuan', 'message' => 'Fajar Pratama mengirim "Reels Alur Pemeriksaan Keimigrasian di TPI Syamsudin Noor" ke meja tinjauan.', 'type' => 'review_submitted', 'read_at' => null, 'at' => now()->subHours(2)],
                ['user' => $userUtama, 'key' => 'single_mpaspor_revision', 'title' => 'Catatan revisi tersedia', 'message' => 'Admin meminta revisi pada "Panduan Pendaftaran Antrean Online M-Paspor".', 'type' => 'revision_requested', 'read_at' => null, 'at' => now()->subDay()],
                ['user' => $userKedua, 'key' => 'carousel_eazy_approved', 'title' => 'Konten disetujui', 'message' => 'Admin menyetujui "Layanan Eazy Passport untuk Instansi dan Komunitas".', 'type' => 'content_approved', 'read_at' => now()->subHours(8), 'at' => now()->subDay()],
                ['user' => $userKedua, 'key' => 'story_antrean_approved', 'title' => 'Pengingat jadwal tayang', 'message' => '"Story Pengingat Kuota M-Paspor Dibuka Pukul 09.00 WITA" dijadwalkan tayang dalam 6 jam.', 'type' => 'deadline_reminder', 'read_at' => null, 'at' => now()->subHours(1)],
                ['user' => $userUtama, 'key' => 'reels_tppo_published', 'title' => 'Publikasi berhasil', 'message' => '"Reels Edukasi Pencegahan TPPO dan Pekerja Migran Nonprosedural" telah terbit di Instagram.', 'type' => 'content_published', 'read_at' => now()->subDay(), 'at' => now()->subDays(2)],
            ];

            foreach ($notificationSeeds as $notif) {
                Notification::create([
                    'user_id' => $notif['user']->id,
                    'content_id' => $seededContents[$notif['key']]['content']->id,
                    'title' => $notif['title'],
                    'message' => $notif['message'],
                    'type' => $notif['type'],
                    'read_at' => $notif['read_at'],
                    'created_at' => $notif['at'],
                ]);
            }

            $activitySeeds = [
                [$userUtama, 'CREATE_CONTENT', 'Membuat konten "Jadwal Layanan Paspor Simpatik Akhir Pekan".', now()->subDays(7)],
                [$admin, 'PUBLISH_CONTENT', 'Menerbitkan "Jadwal Layanan Paspor Simpatik Akhir Pekan" ke Instagram.', now()->subDays(6)],
                [$userKetiga, 'CREATE_CONTENT', 'Membuat carousel "Rekap Capaian Penerbitan Paspor Triwulan IV".', now()->subDays(5)],
                [$admin, 'PUBLISH_CONTENT', 'Menerbitkan "Rekap Capaian Penerbitan Paspor Triwulan IV" ke Instagram.', now()->subDays(4)],
                [$userUtama, 'UPLOAD_FILE', 'Mengunggah video reels-edukasi-tppo.mp4 untuk "Reels Edukasi Pencegahan TPPO".', now()->subDays(3)],
                [$admin, 'PUBLISH_CONTENT', 'Menerbitkan "Reels Edukasi Pencegahan TPPO" ke Instagram.', now()->subDays(2)],
                [$admin, 'REQUEST_REVISION', 'Meminta revisi pada "Panduan Pendaftaran Antrean Online M-Paspor".', now()->subDay()],
                [$admin, 'APPROVE_CONTENT', 'Menyetujui "Layanan Eazy Passport untuk Instansi dan Komunitas" untuk tayang.', now()->subDay()],
                [$userUtama, 'SUBMIT_REVIEW', 'Mengirim "Keunggulan E-Paspor dan Persyaratan Pengajuan" ke meja tinjauan.', now()->subHours(5)],
                [$admin, 'PUBLISH_CONTENT', 'Menerbitkan "Story Suasana Apel Pagi dan Kesiapan Loket Layanan" ke Instagram.', now()->subHours(3)],
                [$userKetiga, 'SUBMIT_REVIEW', 'Mengirim "Reels Alur Pemeriksaan Keimigrasian di TPI Syamsudin Noor" ke meja tinjauan.', now()->subHours(2)],
            ];

            foreach ($activitySeeds as [$actor, $activity, $description, $timestamp]) {
                ActivityLog::create([
                    'user_id' => $actor->id,
                    'activity' => $activity,
                    'description' => $description,
                    'created_at' => $timestamp,
                ]);
            }
        });
    }
}
