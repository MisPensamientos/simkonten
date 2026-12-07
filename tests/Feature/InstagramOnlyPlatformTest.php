<?php

use App\Models\Content;
use App\Models\ContentType;
use App\Models\Platform;
use App\Models\Publication;
use App\Models\User;
use App\Services\Publishing\ScheduledPublicationService;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\NewsContentTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('database seeder only activates instagram platform', function () {
    $this->seed(DatabaseSeeder::class);

    $activeSlugs = Platform::query()->where('is_active', true)->pluck('slug')->all();

    expect($activeSlugs)->toBe(['instagram'])
        ->and(Platform::instagramOnly()->count())->toBe(1);
});

test('recording publication rejects non-instagram platforms and scheduler skips them', function () {
    $this->seed(NewsContentTypeSeeder::class);

    $admin = User::factory()->create(['role' => 'admin']);
    $singleImage = ContentType::canonical()->where('slug', 'single_image')->firstOrFail();

    Platform::create(['name' => 'Instagram', 'slug' => 'instagram', 'is_active' => true]);
    $facebook = Platform::create(['name' => 'Facebook', 'slug' => 'facebook', 'is_active' => true]);

    $content = Content::factory()->create([
        'content_type_id' => $singleImage->id,
        'created_by' => $admin->id,
        'status' => Content::STATUS_APPROVED,
        'scheduled_at' => now()->subMinutes(5),
    ]);

    $this->actingAs($admin)
        ->post(route('admin.contents.publications.store', $content), [
            'platform_id' => $facebook->id,
            'publication_url' => 'https://facebook.com/post/1',
        ])
        ->assertSessionHasErrors('platform_id');

    Publication::create([
        'content_id' => $content->id,
        'platform_id' => $facebook->id,
        'status' => Publication::STATUS_DRAFT,
    ]);

    $report = app(ScheduledPublicationService::class)->process();
    expect($report['published'])->toBe(0);
});
