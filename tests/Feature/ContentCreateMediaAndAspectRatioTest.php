<?php

use App\Models\Content;
use App\Models\ContentType;
use App\Models\User;
use Database\Seeders\NewsContentTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

test('creating content saves chosen aspect ratio and uploaded media files directly', function () {
    Storage::fake('local');
    $this->seed(NewsContentTypeSeeder::class);

    $creator = User::factory()->user()->create();
    $singleImage = ContentType::canonical()->where('slug', 'single_image')->firstOrFail();
    $carousel = ContentType::canonical()->where('slug', 'carousel')->firstOrFail();

    $this->actingAs($creator)
        ->post(route('admin.contents.store'), [
            'content_type_id' => $singleImage->id,
            'aspect_ratio' => '1/1',
            'title' => 'Konten Persegi dengan Media',
            'caption' => 'Caption uji',
            'media' => [
                UploadedFile::fake()->image('square.jpg', 1080, 1080),
            ],
        ])
        ->assertRedirect(route('admin.contents.index'));

    $content = Content::query()->where('title', 'Konten Persegi dengan Media')->firstOrFail();

    expect($content->aspect_ratio)->toBe('1/1')
        ->and($content->aspectRatioClass())->toBe('aspect-square')
        ->and($content->files()->count())->toBe(1);

    Storage::disk('local')->assertExists($content->files()->first()->file_path);

    // Detail memakai aspect-square, sedangkan kartu daftar tetap seragam aspect-[4/5]
    $this->actingAs($creator)
        ->get(route('admin.contents.show', $content))
        ->assertOk()
        ->assertSee('aspect-square', false);

    $this->actingAs($creator)
        ->get(route('admin.contents.index'))
        ->assertOk()
        ->assertSee('aspect-[4/5]', false)
        ->assertSee('1:1');

    // Carousel menerima banyak gambar sekaligus
    $this->actingAs($creator)
        ->post(route('admin.contents.store'), [
            'content_type_id' => $carousel->id,
            'aspect_ratio' => '4/5',
            'title' => 'Carousel Dua Gambar',
            'media' => [
                UploadedFile::fake()->image('slide-1.png', 1080, 1350),
                UploadedFile::fake()->image('slide-2.png', 1080, 1350),
            ],
        ])
        ->assertRedirect(route('admin.contents.index'));

    $carouselContent = Content::query()->where('title', 'Carousel Dua Gambar')->firstOrFail();
    expect($carouselContent->files()->count())->toBe(2);
});

test('creating reels rejects non-vertical aspect ratio and incompatible image media', function () {
    Storage::fake('local');
    $this->seed(NewsContentTypeSeeder::class);

    $creator = User::factory()->user()->create();
    $reels = ContentType::canonical()->where('slug', 'reels')->firstOrFail();

    $this->actingAs($creator)
        ->post(route('admin.contents.store'), [
            'content_type_id' => $reels->id,
            'aspect_ratio' => '1/1',
            'title' => 'Reels Rasio Salah',
        ])
        ->assertSessionHasErrors('aspect_ratio');

    $this->actingAs($creator)
        ->post(route('admin.contents.store'), [
            'content_type_id' => $reels->id,
            'aspect_ratio' => '9/16',
            'title' => 'Reels Gambar Salah',
            'media' => [
                UploadedFile::fake()->image('not-a-video.jpg', 1080, 1920),
            ],
        ])
        ->assertSessionHasErrors('media');
});

test('only user role can create content and user can submit for review in one click', function () {
    Storage::fake('local');
    $this->seed(NewsContentTypeSeeder::class);

    $admin = User::factory()->create(['role' => 'admin']);
    $creator = User::factory()->user()->create();
    $singleImage = ContentType::canonical()->where('slug', 'single_image')->firstOrFail();

    // Admin dilarang membuat konten baru (Opsi 1)
    $this->actingAs($admin)->get(route('admin.contents.create'))->assertForbidden();
    $this->actingAs($admin)->post(route('admin.contents.store'), [
        'content_type_id' => $singleImage->id,
        'title' => 'Admin Tidak Boleh Buat',
    ])->assertForbidden();

    // User dapat langsung simpan & kirim tinjauan dalam 1 klik
    $this->actingAs($creator)
        ->post(route('admin.contents.store'), [
            'content_type_id' => $singleImage->id,
            'aspect_ratio' => '4/5',
            'title' => 'Konten Langsung Kirim Tinjauan',
            'submit_action' => 'submit',
            'media' => [
                UploadedFile::fake()->image('direct-submit.jpg', 1080, 1350),
            ],
        ])
        ->assertRedirect(route('admin.contents.index'));

    $submitted = Content::query()->where('title', 'Konten Langsung Kirim Tinjauan')->firstOrFail();
    expect($submitted->status)->toBe(Content::STATUS_SUBMITTED)
        ->and($submitted->submitted_at)->not->toBeNull()
        ->and($submitted->files()->count())->toBe(1);
});
