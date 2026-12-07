<?php

use App\Models\Content;
use App\Models\ContentType;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\NewsContentTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('canonical scope only returns the four active canonical content types', function () {
    $this->seed(NewsContentTypeSeeder::class);

    ContentType::create([
        'name' => 'Infografis Lama',
        'slug' => null,
        'description' => 'Tipe warisan',
        'is_active' => true,
    ]);

    ContentType::create([
        'name' => 'Video Lama',
        'slug' => 'video_legacy',
        'description' => 'Tipe luar allow-list',
        'is_active' => true,
    ]);

    $slugs = ContentType::canonical()->pluck('slug')->sort()->values()->all();

    expect($slugs)->toBe(['carousel', 'reels', 'single_image', 'story']);
});

test('aspectRatioClass matches each canonical content type', function () {
    $this->seed(NewsContentTypeSeeder::class);

    $types = ContentType::canonical()->get()->keyBy('slug');

    expect($types['single_image']->aspectRatioClass())->toBe('aspect-[4/5]')
        ->and($types['carousel']->aspectRatioClass())->toBe('aspect-[4/5]')
        ->and($types['reels']->aspectRatioClass())->toBe('aspect-[9/16]')
        ->and($types['story']->aspectRatioClass())->toBe('aspect-[9/16]');
});

test('database seeder only creates the four canonical content types', function () {
    $this->seed(DatabaseSeeder::class);

    $slugs = ContentType::query()->where('is_active', true)->pluck('slug')->sort()->values()->all();

    expect($slugs)->toBe(['carousel', 'reels', 'single_image', 'story'])
        ->and(ContentType::query()->whereNull('slug')->count())->toBe(0);
});

test('storing and updating content rejects non-canonical content types', function () {
    $this->seed(NewsContentTypeSeeder::class);

    $admin = User::factory()->create(['role' => 'admin']);
    $creator = User::factory()->user()->create();
    $canonical = ContentType::canonical()->where('slug', 'single_image')->firstOrFail();
    $legacy = ContentType::create([
        'name' => 'Infografis Lama',
        'slug' => null,
        'description' => 'Legacy',
        'is_active' => true,
    ]);

    $this->actingAs($creator)
        ->post(route('admin.contents.store'), [
            'content_type_id' => $legacy->id,
            'title' => 'Konten Legacy',
            'description' => 'Harus ditolak',
        ])
        ->assertSessionHasErrors('content_type_id');

    $content = Content::factory()->create([
        'content_type_id' => $canonical->id,
        'created_by' => $admin->id,
        'status' => Content::STATUS_DRAFT,
    ]);

    $this->actingAs($admin)
        ->put(route('admin.contents.update', $content), [
            'content_type_id' => $legacy->id,
            'title' => 'Konten Diubah',
            'description' => 'Harus ditolak',
            'status' => Content::STATUS_DRAFT,
        ])
        ->assertSessionHasErrors('content_type_id');
});

test('content index, create, and edit pages only expose the four canonical content types', function () {
    $this->seed(NewsContentTypeSeeder::class);

    $admin = User::factory()->create(['role' => 'admin']);
    $canonical = ContentType::canonical()->where('slug', 'reels')->firstOrFail();

    ContentType::create([
        'name' => 'Tipe Warisan Rahasia',
        'slug' => null,
        'description' => 'Tidak boleh tampil',
        'is_active' => true,
    ]);

    $content = Content::factory()->create([
        'content_type_id' => $canonical->id,
        'created_by' => $admin->id,
        'status' => Content::STATUS_DRAFT,
    ]);

    $this->actingAs($admin)
        ->get(route('admin.contents.index'))
        ->assertOk()
        ->assertSee('Single Image')
        ->assertSee('Carousel')
        ->assertSee('Reels')
        ->assertSee('Story')
        ->assertDontSee('Tipe Warisan Rahasia');

    $creator = User::factory()->user()->create();

    $this->actingAs($creator)
        ->get(route('admin.contents.create'))
        ->assertOk()
        ->assertSee('Single Image')
        ->assertSee('Carousel')
        ->assertSee('Reels')
        ->assertSee('Story')
        ->assertDontSee('Tipe Warisan Rahasia');

    $this->actingAs($admin)
        ->get(route('admin.contents.edit', $content))
        ->assertOk()
        ->assertDontSee('Tipe Warisan Rahasia');
});
