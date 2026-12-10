<?php

use App\Models\ActivityLog;
use App\Models\Content;
use App\Models\ContentFile;
use App\Models\ContentType;
use App\Models\InstagramAccount;
use App\Models\Platform;
use App\Models\Publication;
use App\Models\PublicationMetric;
use App\Models\User;
use App\Services\Publishing\Composio\ComposioClient;
use Database\Seeders\NewsContentTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

test('non-admin users are forbidden from accessing any report routes', function () {
    $user = User::factory()->create(['role' => 'user']);

    $this->actingAs($user)->get(route('admin.reports.contents'))->assertForbidden();
    $this->actingAs($user)->get(route('admin.reports.activity-logs'))->assertForbidden();
    $this->actingAs($user)->get(route('admin.reports.schedules'))->assertForbidden();
    $this->actingAs($user)->get(route('admin.reports.publications'))->assertForbidden();
    $this->actingAs($user)->get(route('admin.reports.performance'))->assertForbidden();
    $this->actingAs($user)->post(route('admin.reports.performance.refresh'))->assertForbidden();
});

test('admin can view all five specification reports with accurate data', function () {
    Storage::fake('local');
    $this->seed(NewsContentTypeSeeder::class);

    $admin = User::factory()->create(['role' => 'admin', 'name' => 'Admin Laporan']);
    $singleImage = ContentType::canonical()->where('slug', 'single_image')->firstOrFail();
    $instagram = Platform::create(['name' => 'Instagram', 'slug' => 'instagram', 'is_active' => true]);

    $account = InstagramAccount::factory()->create([
        'user_id' => $admin->id,
        'username' => 'humas.simkonten',
        'status' => InstagramAccount::STATUS_CONNECTED,
        'superseded_at' => null,
    ]);

    $content = Content::factory()->create([
        'content_type_id' => $singleImage->id,
        'created_by' => $admin->id,
        'title' => 'Laporan Uji Publikasi',
        'caption' => 'Caption uji laporan konten.',
        'hashtags' => '#simkonten #laporan',
        'status' => Content::STATUS_PUBLISHED,
        'scheduled_at' => now()->subHour(),
    ]);

    $path = "content_files/{$content->id}/poster.jpg";
    Storage::disk('local')->put($path, 'fake-image');
    $file = ContentFile::create([
        'content_id' => $content->id,
        'uploaded_by' => $admin->id,
        'file_name' => 'poster-laporan.jpg',
        'file_path' => $path,
        'file_type' => 'image/jpeg',
        'file_size' => 10240,
        'version' => 1,
        'uploaded_at' => now(),
    ]);

    $publication = Publication::create([
        'content_id' => $content->id,
        'platform_id' => $instagram->id,
        'instagram_account_id' => $account->id,
        'status' => Publication::STATUS_PUBLISHED,
        'external_post_id' => '179999999999',
        'published_via' => 'composio',
        'publication_url' => 'https://www.instagram.com/p/179999999999/',
        'published_at' => now()->subMinutes(90),
    ]);

    PublicationMetric::create([
        'publication_id' => $publication->id,
        'views' => 1500,
        'likes' => 240,
        'comments' => 35,
        'shares' => 18,
        'recorded_at' => now()->subMinutes(10),
    ]);

    // Output 1: Laporan Informasi Konten
    $this->actingAs($admin)
        ->get(route('admin.reports.contents'))
        ->assertOk()
        ->assertSee('Laporan Uji Publikasi')
        ->assertSee('Caption uji laporan konten.')
        ->assertSee('#simkonten')
        ->assertSee('Admin Laporan');

    ActivityLog::create([
        'user_id' => $admin->id,
        'activity' => 'PUBLISH_CONTENT',
        'description' => 'Menerbitkan Laporan Uji Publikasi ke Instagram',
        'created_at' => now()->subMinutes(5),
    ]);

    // Output 2: Laporan Log Aktivitas
    $this->actingAs($admin)
        ->get(route('admin.reports.activity-logs'))
        ->assertOk()
        ->assertSee('PUBLISH_CONTENT')
        ->assertSee('Menerbitkan Laporan Uji Publikasi ke Instagram')
        ->assertSee('Admin Laporan');

    // Output 3: Laporan Informasi Jadwal (published 90m ago <= scheduled 60m ago => Tepat waktu)
    $this->actingAs($admin)
        ->get(route('admin.reports.schedules'))
        ->assertOk()
        ->assertSee('Laporan Uji Publikasi')
        ->assertSee('Tepat waktu');

    // Output 4: Laporan Riwayat Publikasi
    $this->actingAs($admin)
        ->get(route('admin.reports.publications'))
        ->assertOk()
        ->assertSee('@humas.simkonten')
        ->assertSee('https://www.instagram.com/p/179999999999/');

    // Output 5: Laporan Performa Konten
    $this->actingAs($admin)
        ->get(route('admin.reports.performance'))
        ->assertOk()
        ->assertSee('1.500')
        ->assertSee('240')
        ->assertSee('Segarkan Metrik Instagram');
});

test('refresh performance fetches instagram insights via composio api and enforces cooldown', function () {
    Cache::flush();
    $this->seed(NewsContentTypeSeeder::class);

    $admin = User::factory()->create(['role' => 'admin']);
    $singleImage = ContentType::canonical()->where('slug', 'single_image')->firstOrFail();
    $instagram = Platform::create(['name' => 'Instagram', 'slug' => 'instagram', 'is_active' => true]);

    $account = InstagramAccount::factory()->create([
        'user_id' => $admin->id,
        'connected_account_id' => 'ca_live_123',
        'username' => 'simkonten.ig',
        'status' => InstagramAccount::STATUS_CONNECTED,
        'superseded_at' => null,
    ]);

    $content = Content::factory()->create([
        'content_type_id' => $singleImage->id,
        'created_by' => $admin->id,
        'status' => Content::STATUS_PUBLISHED,
    ]);

    $publication = Publication::create([
        'content_id' => $content->id,
        'platform_id' => $instagram->id,
        'instagram_account_id' => $account->id,
        'status' => Publication::STATUS_PUBLISHED,
        'external_post_id' => '178888888888',
        'published_via' => 'composio',
        'published_at' => now()->subHour(),
    ]);

    $mock = Mockery::mock(ComposioClient::class);
    $mock->shouldReceive('getIgMediaInsights')
        ->once()
        ->with('178888888888', ['views', 'likes', 'comments', 'shares'], 'ca_live_123', Mockery::type('string'))
        ->andReturn([
            'successful' => true,
            'data' => [
                'data' => [
                    ['name' => 'views', 'values' => [['value' => 4200]]],
                    ['name' => 'likes', 'values' => [['value' => 310]]],
                    ['name' => 'comments', 'values' => [['value' => 27]]],
                    ['name' => 'shares', 'values' => [['value' => 14]]],
                ],
            ],
        ]);
    app()->instance(ComposioClient::class, $mock);

    $this->actingAs($admin)
        ->post(route('admin.reports.performance.refresh'))
        ->assertRedirect(route('admin.reports.performance'))
        ->assertSessionHas('success');

    $this->assertDatabaseHas('publication_metrics', [
        'publication_id' => $publication->id,
        'views' => 4200,
        'likes' => 310,
        'comments' => 27,
        'shares' => 14,
    ]);

    // Pemanggilan kedua dalam 1 menit terkena cooldown sehingga ComposioClient tidak dipanggil lagi
    $this->actingAs($admin)
        ->post(route('admin.reports.performance.refresh'))
        ->assertRedirect(route('admin.reports.performance'))
        ->assertSessionHas('success');
});
