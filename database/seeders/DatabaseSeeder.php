<?php

namespace Database\Seeders;

use App\Models\ActivityLog;
use App\Models\Content;
use App\Models\ContentFile;
use App\Models\ContentType;
use App\Models\Notification;
use App\Models\Platform;
use App\Models\Publication;
use App\Models\PublicationMetric;
use App\Models\Schedule;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        /*
        |--------------------------------------------------------------------------
        | 1. MASTER DATA - CONTENT TYPES (4 TIPE KANONIK INSTAGRAM)
        |--------------------------------------------------------------------------
        */

        $this->call(NewsContentTypeSeeder::class);

        $contentTypes = ContentType::canonical()->get()->keyBy('slug');

        /*
        |--------------------------------------------------------------------------
        | 2. MASTER DATA - PLATFORMS (INSTAGRAM ONLY)
        |--------------------------------------------------------------------------
        */

        $instagram = Platform::updateOrCreate(
            ['slug' => 'instagram'],
            [
                'name' => 'Instagram',
                'is_active' => true,
            ],
        );

        /*
        |--------------------------------------------------------------------------
        | 3. USERS (ADMIN / EDITOR & KREATOR)
        |--------------------------------------------------------------------------
        */

        $admin = User::create([
            'name' => 'Administrator',
            'email' => 'admin@example.com',
            'password' => Hash::make('password'),
            'role' => 'admin',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $citra = User::create([
            'name' => 'Citra Lestari',
            'email' => 'citra@example.com',
            'password' => Hash::make('password'),
            'role' => 'admin',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $budi = User::create([
            'name' => 'Budi Santoso',
            'email' => 'budi@example.com',
            'password' => Hash::make('password'),
            'role' => 'admin',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $rina = User::create([
            'name' => 'Rina Pratama',
            'email' => 'rina@example.com',
            'password' => Hash::make('password'),
            'role' => 'user',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $andi = User::create([
            'name' => 'Andi Wijaya',
            'email' => 'andi@example.com',
            'password' => Hash::make('password'),
            'role' => 'user',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $dina = User::create([
            'name' => 'Dina Kusuma',
            'email' => 'dina@example.com',
            'password' => Hash::make('password'),
            'role' => 'user',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        /*
        |--------------------------------------------------------------------------
        | 4. KONTEN LENGKAP (12 KONTEN: SINGLE IMAGE, CAROUSEL, REELS, STORY)
        |--------------------------------------------------------------------------
        */

        $videoUrls = [
            'blazes' => 'https://commondatastorage.googleapis.com/gtv-videos-bucket/sample/ForBiggerBlazes.mp4',
            'escapes' => 'https://commondatastorage.googleapis.com/gtv-videos-bucket/sample/ForBiggerEscapes.mp4',
            'fun' => 'https://commondatastorage.googleapis.com/gtv-videos-bucket/sample/ForBiggerFun.mp4',
            'joyrides' => 'https://commondatastorage.googleapis.com/gtv-videos-bucket/sample/ForBiggerJoyrides.mp4',
        ];

        $contentDefs = [
            // 1. Single Image 4:5 (PUBLISHED - 6 hari lalu)
            [
                'key' => 'single_published',
                'type' => 'single_image',
                'aspect_ratio' => '4/5',
                'creator' => $rina,
                'title' => 'Panduan Layanan Publik Digital 2026',
                'description' => 'Poster ringkas alur layanan administrasi terpadu berbasis daring.',
                'caption' => "Kini pengurusan dokumen layanan publik bisa dilakukan langsung dari ponsel Anda dalam 3 langkah mudah.\n\nSimpan unggahan ini sebagai panduan saat membutuhkan layanan cepat.",
                'hashtags' => '#simkonten #layananpublik #transformasidigital',
                'status' => Content::STATUS_PUBLISHED,
                'submitted_at' => now()->subDays(7),
                'reviewed_by' => $admin->id,
                'reviewed_at' => now()->subDays(6)->subHours(3),
                'scheduled_at' => now()->subDays(6),
                'published_at' => now()->subDays(6),
                'files' => [
                    ['name' => 'panduan-layanan-2026.jpg', 'url' => 'https://picsum.photos/id/1015/1080/1350', 'type' => 'image/jpeg', 'size' => 420000],
                ],
            ],

            // 2. Single Image 1:1 (REVISION)
            [
                'key' => 'single_revision',
                'type' => 'single_image',
                'aspect_ratio' => '1/1',
                'creator' => $rina,
                'title' => 'Poster Hari Lingkungan Hidup Sedunia',
                'description' => 'Visual kampanye pengurangan plastik sekali pakai di lingkungan kantor.',
                'caption' => 'Satu botol minum isi ulang setiap hari membantu mengurangi ratusan sampah plastik dalam setahun.',
                'hashtags' => '#harilingkunganhidup #kurangiplastik #simkonten',
                'status' => Content::STATUS_REVISION,
                'submitted_at' => now()->subDays(2),
                'reviewed_by' => $admin->id,
                'reviewed_at' => now()->subDay(),
                'review_note' => 'Lengkapi sumber data pengurangan sampah pada caption dan perbesar teks ajakan.',
                'scheduled_at' => now()->addDays(4),
                'files' => [
                    ['name' => 'poster-lingkungan-v1.jpg', 'url' => 'https://picsum.photos/id/1043/1080/1080', 'type' => 'image/jpeg', 'size' => 385000],
                    ['name' => 'poster-lingkungan-v2.jpg', 'url' => 'https://picsum.photos/id/1018/1080/1080', 'type' => 'image/jpeg', 'size' => 412000],
                ],
            ],

            // 3. Single Image 4:5 (DRAFT)
            [
                'key' => 'single_draft',
                'type' => 'single_image',
                'aspect_ratio' => '4/5',
                'creator' => $andi,
                'title' => 'Jadwal Pelayanan Khusus Akhir Pekan',
                'description' => 'Informasi jam operasional loket layanan hari Sabtu.',
                'caption' => 'Loket layanan akhir pekan buka setiap Sabtu pukul 08.30 hingga 12.00 WITA. Pastikan membawa berkas asli.',
                'hashtags' => '#jadwalpelayanan #infopublik #wita',
                'status' => Content::STATUS_DRAFT,
                'scheduled_at' => now()->addDays(8),
                'files' => [
                    ['name' => 'jadwal-akhir-pekan.jpg', 'url' => 'https://picsum.photos/id/1039/1080/1350', 'type' => 'image/jpeg', 'size' => 390000],
                ],
            ],

            // 4. Carousel Campur Foto + Video 4:5 (SUBMITTED - siap uji di Meja Tinjauan)
            [
                'key' => 'carousel_mixed_submitted',
                'type' => 'carousel',
                'aspect_ratio' => '4/5',
                'creator' => $dina,
                'title' => 'Sorotan Festival Inovasi Daerah 2026',
                'description' => 'Carousel campuran foto pembukaan, cuplikan video pameran, dan dokumentasi booth inovator.',
                'caption' => "Geser untuk melihat keseruan Festival Inovasi Daerah 2026!\n\nSlide 1: Pembukaan resmi\nSlide 2: Cuplikan video pameran karya\nSlide 3: Antusiasme pengunjung di stan layanan digital.",
                'hashtags' => '#festivalinovasi #inovasidaerah #simkonten',
                'status' => Content::STATUS_SUBMITTED,
                'submitted_at' => now()->subHours(5),
                'scheduled_at' => now()->addDays(2),
                'files' => [
                    ['name' => 'festival-slide-1-cover.jpg', 'url' => 'https://picsum.photos/id/1025/1080/1350', 'type' => 'image/jpeg', 'size' => 460000],
                    ['name' => 'festival-slide-2-highlight.mp4', 'url' => $videoUrls['blazes'], 'type' => 'video/mp4', 'size' => 2450000],
                    ['name' => 'festival-slide-3-booth.jpg', 'url' => 'https://picsum.photos/id/1035/1080/1350', 'type' => 'image/jpeg', 'size' => 438000],
                ],
            ],

            // 5. Carousel Campur Foto + Video 4:5 (APPROVED - siap uji <> & play di Daftar/Detail)
            [
                'key' => 'carousel_mixed_approved',
                'type' => 'carousel',
                'aspect_ratio' => '4/5',
                'creator' => $andi,
                'title' => 'Rangkaian Workshop Produksi Konten Kreatif',
                'description' => 'Dokumentasi pelatihan fotografi produk, editing video pendek, dan strategi publikasi Instagram.',
                'caption' => "Tiga hari penuh praktik langsung produksi konten bersama tim kreatif lintas unit.\n\nGeser untuk menonton cuplikan sesi editing video di slide kedua.",
                'hashtags' => '#workshopkreatif #konteninstagram #timmedia',
                'status' => Content::STATUS_APPROVED,
                'submitted_at' => now()->subDays(2),
                'reviewed_by' => $citra->id,
                'reviewed_at' => now()->subDay(),
                'scheduled_at' => now()->addDay(),
                'files' => [
                    ['name' => 'workshop-slide-1-sesi.jpg', 'url' => 'https://picsum.photos/id/1060/1080/1350', 'type' => 'image/jpeg', 'size' => 415000],
                    ['name' => 'workshop-slide-2-clip.mp4', 'url' => $videoUrls['escapes'], 'type' => 'video/mp4', 'size' => 2680000],
                    ['name' => 'workshop-slide-3-diskusi.jpg', 'url' => 'https://picsum.photos/id/1074/1080/1350', 'type' => 'image/jpeg', 'size' => 402000],
                ],
            ],

            // 6. Carousel Gambar 4:5 (APPROVED)
            [
                'key' => 'carousel_images_approved',
                'type' => 'carousel',
                'aspect_ratio' => '4/5',
                'creator' => $dina,
                'title' => '5 Langkah Pengajuan Layanan Online',
                'description' => 'Infografis bertahap cara registrasi akun hingga unduh surat keterangan elektronik.',
                'caption' => 'Tidak perlu antre lagi. Ikuti 5 langkah mudah pengajuan layanan online mulai dari pendaftaran hingga verifikasi berkas.',
                'hashtags' => '#infografis #layananonline #panduan',
                'status' => Content::STATUS_APPROVED,
                'submitted_at' => now()->subDays(3),
                'reviewed_by' => $admin->id,
                'reviewed_at' => now()->subDays(2),
                'scheduled_at' => now()->addDays(3),
                'files' => [
                    ['name' => 'langkah-1-daftar.jpg', 'url' => 'https://picsum.photos/id/1011/1080/1350', 'type' => 'image/jpeg', 'size' => 398000],
                    ['name' => 'langkah-2-unggah.jpg', 'url' => 'https://picsum.photos/id/1019/1080/1350', 'type' => 'image/jpeg', 'size' => 410000],
                    ['name' => 'langkah-3-verifikasi.jpg', 'url' => 'https://picsum.photos/id/1021/1080/1350', 'type' => 'image/jpeg', 'size' => 405000],
                    ['name' => 'langkah-4-selesai.jpg', 'url' => 'https://picsum.photos/id/1022/1080/1350', 'type' => 'image/jpeg', 'size' => 392000],
                ],
            ],

            // 7. Carousel Gambar 1:1 (PUBLISHED - 4 hari lalu)
            [
                'key' => 'carousel_published',
                'type' => 'carousel',
                'aspect_ratio' => '1/1',
                'creator' => $citra,
                'title' => 'Kilas Balik Capaian Triwulan II',
                'description' => 'Rangkuman pencapaian program kerja dan indeks kepuasan masyarakat.',
                'caption' => 'Terima kasih atas dukungan seluruh masyarakat. Berikut ringkasan capaian layanan sepanjang Triwulan II.',
                'hashtags' => '#kilasbalik #capaiankerja #transparansi',
                'status' => Content::STATUS_PUBLISHED,
                'submitted_at' => now()->subDays(5),
                'reviewed_by' => $admin->id,
                'reviewed_at' => now()->subDays(4)->subHours(4),
                'scheduled_at' => now()->subDays(4),
                'published_at' => now()->subDays(4),
                'files' => [
                    ['name' => 'capaian-slide-1.jpg', 'url' => 'https://picsum.photos/id/1040/1080/1080', 'type' => 'image/jpeg', 'size' => 380000],
                    ['name' => 'capaian-slide-2.jpg', 'url' => 'https://picsum.photos/id/1047/1080/1080', 'type' => 'image/jpeg', 'size' => 375000],
                    ['name' => 'capaian-slide-3.jpg', 'url' => 'https://picsum.photos/id/1050/1080/1080', 'type' => 'image/jpeg', 'size' => 390000],
                ],
            ],

            // 8. Reels 9:16 (SUBMITTED - siap uji play di Meja Tinjauan)
            [
                'key' => 'reels_submitted',
                'type' => 'reels',
                'aspect_ratio' => '9/16',
                'creator' => $rina,
                'title' => 'Reels Kampanye Literasi Digital',
                'description' => 'Video pendek edukasi verifikasi berita dan keamanan akun media sosial.',
                'caption' => 'Sebelum membagikan informasi, cek dulu sumber dan tanggal terbitnya. Mari jaga ruang digital tetap sehat.',
                'hashtags' => '#literasidigital #cekfakta #reelsindonesia',
                'status' => Content::STATUS_SUBMITTED,
                'submitted_at' => now()->subHours(2),
                'scheduled_at' => now()->addDays(2)->addHours(4),
                'files' => [
                    ['name' => 'reels-literasi-digital.mp4', 'url' => $videoUrls['fun'], 'type' => 'video/mp4', 'size' => 3150000],
                ],
            ],

            // 9. Reels 9:16 (PUBLISHED - 2 hari lalu)
            [
                'key' => 'reels_published',
                'type' => 'reels',
                'aspect_ratio' => '9/16',
                'creator' => $citra,
                'title' => 'Video Dokumentasi Kunjungan Lapangan',
                'description' => 'Rekap singkat kunjungan monitoring fasilitas pelayanan di wilayah timur.',
                'caption' => 'Melihat langsung kesiapan fasilitas pelayanan di lapangan untuk memastikan akses yang nyaman bagi warga.',
                'hashtags' => '#dokumentasi #kunjunganlapangan #reels',
                'status' => Content::STATUS_PUBLISHED,
                'submitted_at' => now()->subDays(3),
                'reviewed_by' => $budi->id,
                'reviewed_at' => now()->subDays(2)->subHours(5),
                'scheduled_at' => now()->subDays(2),
                'published_at' => now()->subDays(2),
                'files' => [
                    ['name' => 'reels-kunjungan-lapangan.mp4', 'url' => $videoUrls['joyrides'], 'type' => 'video/mp4', 'size' => 3420000],
                ],
            ],

            // 10. Reels 9:16 (DRAFT)
            [
                'key' => 'reels_draft',
                'type' => 'reels',
                'aspect_ratio' => '9/16',
                'creator' => $andi,
                'title' => 'Teaser Program Magang Kreatif',
                'description' => 'Draf video pengumuman pembukaan batch baru magang desain dan videografi.',
                'caption' => 'Siap belajar langsung di ruang produksi konten? Nantikan pendaftaran Program Magang Kreatif bulan depan.',
                'hashtags' => '#magangkreatif #karir #videografi',
                'status' => Content::STATUS_DRAFT,
                'scheduled_at' => now()->addDays(9),
                'files' => [
                    ['name' => 'teaser-magang-kreatif.mp4', 'url' => $videoUrls['blazes'], 'type' => 'video/mp4', 'size' => 2450000],
                ],
            ],

            // 11. Story Gambar 9:16 (APPROVED)
            [
                'key' => 'story_image_approved',
                'type' => 'story',
                'aspect_ratio' => '9/16',
                'creator' => $dina,
                'title' => 'Story Pengingat Webinar Hari Ini',
                'description' => 'Story hitung mundur 1 jam sebelum webinar komunikasi publik dimulai.',
                'caption' => '1 jam lagi! Klik tautan di bio untuk bergabung di Webinar Komunikasi Publik 2026.',
                'hashtags' => '#webinar #komunikasipublik',
                'status' => Content::STATUS_APPROVED,
                'submitted_at' => now()->subDay(),
                'reviewed_by' => $admin->id,
                'reviewed_at' => now()->subHours(12),
                'scheduled_at' => now()->addHours(6),
                'files' => [
                    ['name' => 'story-webinar-reminder.jpg', 'url' => 'https://picsum.photos/id/1059/1080/1920', 'type' => 'image/jpeg', 'size' => 450000],
                ],
            ],

            // 12. Story Video 9:16 (PUBLISHED - hari ini)
            [
                'key' => 'story_video_published',
                'type' => 'story',
                'aspect_ratio' => '9/16',
                'creator' => $budi,
                'title' => 'Story Suasana Pagi di Ruang Redaksi',
                'description' => 'Cuplikan singkat briefing pagi tim produksi konten.',
                'caption' => 'Selamat pagi! Briefing singkat tim redaksi sebelum memulai jadwal produksi hari ini.',
                'hashtags' => '#behindthescenes #timredaksi #simkonten',
                'status' => Content::STATUS_PUBLISHED,
                'submitted_at' => now()->subDay(),
                'reviewed_by' => $admin->id,
                'reviewed_at' => now()->subHours(6),
                'scheduled_at' => now()->subHours(3),
                'published_at' => now()->subHours(3),
                'files' => [
                    ['name' => 'story-briefing-pagi.mp4', 'url' => $videoUrls['escapes'], 'type' => 'video/mp4', 'size' => 2680000],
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
        | 5. SCHEDULE HISTORY
        |--------------------------------------------------------------------------
        */

        $scheduleSeeds = [
            ['key' => 'single_revision', 'old' => now()->addDays(2), 'new' => now()->addDays(4), 'reason' => 'Menunggu perbaikan sumber data pada caption.', 'by' => $admin->id, 'at' => now()->subDay()],
            ['key' => 'carousel_mixed_submitted', 'old' => now()->addDay(), 'new' => now()->addDays(2), 'reason' => 'Menyelaraskan jadwal tayang dengan rilis pers festival.', 'by' => $citra->id, 'at' => now()->subHours(6)],
            ['key' => 'carousel_mixed_approved', 'old' => now()->addDays(3), 'new' => now()->addDay(), 'reason' => 'Dipercepat karena momentum penutupan workshop.', 'by' => $citra->id, 'at' => now()->subDay()],
            ['key' => 'reels_published', 'old' => now()->subDays(3), 'new' => now()->subDays(2), 'reason' => 'Penyesuaian jam tayang prime-time WITA.', 'by' => $budi->id, 'at' => now()->subDays(3)],
            ['key' => 'story_image_approved', 'old' => now()->addHours(8), 'new' => now()->addHours(6), 'reason' => 'Digeser ke 1 jam sebelum acara dimulai.', 'by' => $admin->id, 'at' => now()->subHours(10)],
        ];

        foreach ($scheduleSeeds as $sch) {
            Schedule::create([
                'content_id' => $seededContents[$sch['key']]['content']->id,
                'old_scheduled_at' => $sch['old'],
                'new_scheduled_at' => $sch['new'],
                'reason' => $sch['reason'],
                'created_by' => $sch['by'],
                'created_at' => $sch['at'],
            ]);
        }

        /*
        |--------------------------------------------------------------------------
        | 6. PUBLICATIONS & METRICS (TERSEBAR 7 HARI TERAKHIR UNTUK AREA CHART)
        |--------------------------------------------------------------------------
        */

        $publicationSeeds = [
            ['key' => 'single_published', 'at' => now()->subDays(6), 'slug' => 'simkonten-layanan-2026', 'views' => 14800, 'likes' => 1240, 'comments' => 64, 'shares' => 210],
            ['key' => 'carousel_published', 'at' => now()->subDays(4), 'slug' => 'simkonten-capaian-tw2', 'views' => 22400, 'likes' => 1980, 'comments' => 112, 'shares' => 340],
            ['key' => 'reels_published', 'at' => now()->subDays(2), 'slug' => 'simkonten-kunjungan-lapangan', 'views' => 38600, 'likes' => 3420, 'comments' => 185, 'shares' => 620],
            ['key' => 'story_video_published', 'at' => now()->subHours(3), 'slug' => 'simkonten-briefing-pagi', 'views' => 8450, 'likes' => 690, 'comments' => 28, 'shares' => 74],
        ];

        foreach ($publicationSeeds as $pubSeed) {
            $publication = Publication::create([
                'content_id' => $seededContents[$pubSeed['key']]['content']->id,
                'platform_id' => $instagram->id,
                'status' => Publication::STATUS_PUBLISHED,
                'published_via' => 'composio',
                'publication_url' => 'https://www.instagram.com/p/'.$pubSeed['slug'].'/',
                'published_at' => $pubSeed['at'],
            ]);

            PublicationMetric::create([
                'publication_id' => $publication->id,
                'views' => (int) round($pubSeed['views'] * 0.65),
                'likes' => (int) round($pubSeed['likes'] * 0.68),
                'comments' => (int) round($pubSeed['comments'] * 0.7),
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

        // Publikasi terjadwal / pending untuk konten approved
        Publication::create([
            'content_id' => $seededContents['carousel_mixed_approved']['content']->id,
            'platform_id' => $instagram->id,
            'status' => Publication::STATUS_PENDING,
            'published_via' => 'composio',
            'publication_url' => null,
            'published_at' => null,
        ]);

        /*
        |--------------------------------------------------------------------------
        | 7. NOTIFICATIONS
        |--------------------------------------------------------------------------
        */

        $notificationSeeds = [
            ['user' => $admin, 'key' => 'carousel_mixed_submitted', 'title' => 'Konten baru masuk tinjauan', 'message' => 'Dina Kusuma mengirim "Sorotan Festival Inovasi Daerah 2026" untuk ditinjau.', 'type' => 'review_submitted', 'read_at' => null, 'at' => now()->subHours(5)],
            ['user' => $admin, 'key' => 'reels_submitted', 'title' => 'Reels menunggu persetujuan', 'message' => 'Rina Pratama mengirim "Reels Kampanye Literasi Digital" ke meja tinjauan.', 'type' => 'review_submitted', 'read_at' => null, 'at' => now()->subHours(2)],
            ['user' => $rina, 'key' => 'single_revision', 'title' => 'Catatan revisi tersedia', 'message' => 'Administrator meminta revisi pada "Poster Hari Lingkungan Hidup Sedunia".', 'type' => 'revision_requested', 'read_at' => null, 'at' => now()->subDay()],
            ['user' => $andi, 'key' => 'carousel_mixed_approved', 'title' => 'Konten disetujui', 'message' => 'Citra Lestari menyetujui "Rangkaian Workshop Produksi Konten Kreatif".', 'type' => 'content_approved', 'read_at' => now()->subHours(8), 'at' => now()->subDay()],
            ['user' => $dina, 'key' => 'story_image_approved', 'title' => 'Pengingat jadwal tayang', 'message' => '"Story Pengingat Webinar Hari Ini" dijadwalkan tayang dalam 6 jam.', 'type' => 'deadline_reminder', 'read_at' => null, 'at' => now()->subHours(1)],
            ['user' => $citra, 'key' => 'reels_published', 'title' => 'Publikasi berhasil', 'message' => '"Video Dokumentasi Kunjungan Lapangan" telah terbit di Instagram.', 'type' => 'content_published', 'read_at' => now()->subDay(), 'at' => now()->subDays(2)],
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

        /*
        |--------------------------------------------------------------------------
        | 8. ACTIVITY LOGS
        |--------------------------------------------------------------------------
        */

        $activitySeeds = [
            [$rina, 'CREATE_CONTENT', 'Membuat konten "Panduan Layanan Publik Digital 2026".', now()->subDays(7)],
            [$admin, 'PUBLISH_CONTENT', 'Menerbitkan "Panduan Layanan Publik Digital 2026" ke Instagram.', now()->subDays(6)],
            [$citra, 'CREATE_CONTENT', 'Membuat carousel "Kilas Balik Capaian Triwulan II".', now()->subDays(5)],
            [$admin, 'PUBLISH_CONTENT', 'Menerbitkan "Kilas Balik Capaian Triwulan II" ke Instagram.', now()->subDays(4)],
            [$citra, 'UPLOAD_FILE', 'Mengunggah video reels-kunjungan-lapangan.mp4 untuk "Video Dokumentasi Kunjungan Lapangan".', now()->subDays(3)],
            [$budi, 'PUBLISH_CONTENT', 'Menerbitkan "Video Dokumentasi Kunjungan Lapangan" ke Instagram.', now()->subDays(2)],
            [$admin, 'REQUEST_REVISION', 'Meminta revisi pada "Poster Hari Lingkungan Hidup Sedunia".', now()->subDay()],
            [$citra, 'APPROVE_CONTENT', 'Menyetujui "Rangkaian Workshop Produksi Konten Kreatif" untuk tayang.', now()->subDay()],
            [$dina, 'SUBMIT_REVIEW', 'Mengirim "Sorotan Festival Inovasi Daerah 2026" ke meja tinjauan.', now()->subHours(5)],
            [$admin, 'PUBLISH_CONTENT', 'Menerbitkan "Story Suasana Pagi di Ruang Redaksi" ke Instagram.', now()->subHours(3)],
            [$rina, 'SUBMIT_REVIEW', 'Mengirim "Reels Kampanye Literasi Digital" ke meja tinjauan.', now()->subHours(2)],
        ];

        foreach ($activitySeeds as [$actor, $activity, $description, $timestamp]) {
            ActivityLog::create([
                'user_id' => $actor->id,
                'activity' => $activity,
                'description' => $description,
                'created_at' => $timestamp,
            ]);
        }
    }
}
