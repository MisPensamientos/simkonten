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
        | 1. MASTER DATA - CONTENT TYPES (4 TIPE KANONIK)
        |--------------------------------------------------------------------------
        */

        $this->call(NewsContentTypeSeeder::class);

        $contentTypes = ContentType::canonical()->get()->keyBy('slug');

        /*
        |--------------------------------------------------------------------------
        | 2. MASTER DATA - PLATFORMS (INSTAGRAM ONLY)
        |--------------------------------------------------------------------------
        */

        $platforms = collect([
            'Instagram' => 'instagram',
        ])->mapWithKeys(function (string $slug, string $name) {
            $platform = Platform::updateOrCreate(
                ['slug' => $slug],
                [
                    'name' => $name,
                    'is_active' => true,
                ],
            );

            return [$name => $platform];
        });

        /*
        |--------------------------------------------------------------------------
        | 3. USERS (SIMKONTEN v2: single-role admin)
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

        $author = User::create([
            'name' => 'Rina Pratama',
            'email' => 'rina@example.com',
            'password' => Hash::make('password'),
            'role' => 'user',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $users = collect([
            [
                'name' => 'Andi',
                'email' => 'andi@example.com',
            ],
            [
                'name' => 'Budi',
                'email' => 'budi@example.com',
            ],
            [
                'name' => 'Citra',
                'email' => 'citra@example.com',
            ],
            [
                'name' => 'Dina',
                'email' => 'dina@example.com',
            ],
        ])->map(function (array $data) {
            return User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => Hash::make('password'),
                'role' => 'admin',
                'is_active' => true,
                'email_verified_at' => now(),
            ]);
        });

        /*
        |--------------------------------------------------------------------------
        | 4. CONTENT (SIMKONTEN v2: DRAFT, IN_PROGRESS, PUBLISHED)
        |--------------------------------------------------------------------------
        */

        $content1 = Content::create([
            'content_type_id' => $contentTypes['single_image']->id,
            'created_by' => $author->id,
            'title' => 'Konten Media Sosial Bulan Juli',
            'description' => 'Konten untuk publikasi media sosial.',
            'status' => 'REVISION',
            'reviewed_by' => $admin->id,
            'reviewed_at' => now(),
            'review_note' => 'Lengkapi sumber data pada caption.',
            'scheduled_at' => now()->addDays(7),
        ]);

        $content2 = Content::create([
            'content_type_id' => $contentTypes['reels']->id,
            'created_by' => $author->id,
            'title' => 'Video Reels Kampanye',
            'description' => 'Video pendek untuk publikasi Reels.',
            'status' => 'SUBMITTED',
            'submitted_at' => now(),
            'scheduled_at' => now()->addDays(5),
        ]);

        $content3 = Content::create([
            'content_type_id' => $contentTypes['carousel']->id,
            'created_by' => $users[3]->id,
            'title' => 'Infografis Informasi Publik',
            'description' => 'Infografis untuk kebutuhan informasi publik.',
            'status' => 'APPROVED',
            'scheduled_at' => now()->addDays(3),
        ]);

        $content4 = Content::create([
            'content_type_id' => $contentTypes['reels']->id,
            'created_by' => $users[2]->id,
            'title' => 'Video Dokumentasi Kegiatan',
            'description' => 'Video dokumentasi kegiatan.',
            'status' => 'PUBLISHED',
            'scheduled_at' => now()->subDays(5),
        ]);

        $content5 = Content::create([
            'content_type_id' => $contentTypes['story']->id,
            'created_by' => $users[0]->id,
            'title' => 'Story Informasi Kegiatan',
            'description' => 'Story untuk informasi kegiatan.',
            'status' => 'APPROVED',
            'scheduled_at' => now()->subDay(),
        ]);

        /*
        |--------------------------------------------------------------------------
        | 5. CONTENT FILES
        |--------------------------------------------------------------------------
        */

        ContentFile::create([
            'content_id' => $content1->id,
            'uploaded_by' => $users[0]->id,
            'file_name' => 'konten-juli-v1.pdf',
            'file_path' => 'contents/konten-juli-v1.pdf',
            'file_type' => 'application/pdf',
            'file_size' => 500000,
            'version' => 1,
            'uploaded_at' => now()->subDays(2),
        ]);

        ContentFile::create([
            'content_id' => $content1->id,
            'uploaded_by' => $users[0]->id,
            'file_name' => 'konten-juli-v2.pdf',
            'file_path' => 'contents/konten-juli-v2.pdf',
            'file_type' => 'application/pdf',
            'file_size' => 650000,
            'version' => 2,
            'uploaded_at' => now()->subDay(),
        ]);

        ContentFile::create([
            'content_id' => $content2->id,
            'uploaded_by' => $users[1]->id,
            'file_name' => 'reels-kampanye.mp4',
            'file_path' => 'contents/reels-kampanye.mp4',
            'file_type' => 'video/mp4',
            'file_size' => 5000000,
            'version' => 1,
            'uploaded_at' => now()->subDays(2),
        ]);

        /*
        |--------------------------------------------------------------------------
        | 6. SCHEDULE HISTORY
        |--------------------------------------------------------------------------
        */

        Schedule::create([
            'content_id' => $content1->id,
            'old_scheduled_at' => now()->addDays(5),
            'new_scheduled_at' => now()->addDays(7),
            'reason' => 'Penyesuaian jadwal publikasi.',
            'created_by' => $admin->id,
            'created_at' => now()->subDay(),
        ]);

        /*
        |--------------------------------------------------------------------------
        | 7. PUBLICATIONS
        |--------------------------------------------------------------------------
        */

        $publication1 = Publication::create([
            'content_id' => $content4->id,
            'platform_id' => $platforms['Instagram']->id,
            'status' => Publication::STATUS_PUBLISHED,
            'published_via' => 'composio',
            'publication_url' => 'https://www.instagram.com/p/simkonten-demo/',
            'published_at' => now()->subDays(5),
        ]);

        /*
        |--------------------------------------------------------------------------
        | 8. PUBLICATION METRICS
        |--------------------------------------------------------------------------
        */

        foreach ([$publication1] as $publication) {

            PublicationMetric::create([
                'publication_id' => $publication->id,
                'views' => fake()->numberBetween(1000, 50000),
                'likes' => fake()->numberBetween(100, 5000),
                'comments' => fake()->numberBetween(10, 500),
                'shares' => fake()->numberBetween(10, 1000),
                'recorded_at' => now()->subDay(),
            ]);

            PublicationMetric::create([
                'publication_id' => $publication->id,
                'views' => fake()->numberBetween(1000, 50000),
                'likes' => fake()->numberBetween(100, 5000),
                'comments' => fake()->numberBetween(10, 500),
                'shares' => fake()->numberBetween(10, 1000),
                'recorded_at' => now(),
            ]);
        }

        /*
        |--------------------------------------------------------------------------
        | 9. NOTIFICATIONS
        |--------------------------------------------------------------------------
        */

        Notification::create([
            'user_id' => $users[0]->id,
            'content_id' => $content1->id,
            'title' => 'Pengingat Deadline',
            'message' => 'Konten akan memasuki jadwal publikasi.',
            'type' => 'deadline_reminder',
            'read_at' => null,
            'created_at' => now(),
        ]);

        Notification::create([
            'user_id' => $users[1]->id,
            'content_id' => $content2->id,
            'title' => 'Pengingat Deadline',
            'message' => 'Konten reels kampanye perlu dipersiapkan.',
            'type' => 'deadline_reminder',
            'read_at' => null,
            'created_at' => now(),
        ]);

        /*
        |--------------------------------------------------------------------------
        | 10. ACTIVITY LOGS
        |--------------------------------------------------------------------------
        */

        ActivityLog::create([
            'user_id' => $users[0]->id,
            'activity' => 'UPLOAD_FILE',
            'description' => 'Mengunggah file konten.',
            'created_at' => now()->subDays(2),
        ]);

        ActivityLog::create([
            'user_id' => $admin->id,
            'activity' => 'CREATE_CONTENT',
            'description' => 'Membuat konten baru.',
            'created_at' => now()->subDay(),
        ]);

        ActivityLog::create([
            'user_id' => $admin->id,
            'activity' => 'UPDATE_CONTENT',
            'description' => 'Memperbarui informasi konten.',
            'created_at' => now(),
        ]);
    }
}
