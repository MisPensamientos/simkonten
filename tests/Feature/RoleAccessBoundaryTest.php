<?php

use App\Models\Content;
use App\Models\ContentType;
use App\Models\Platform;
use App\Models\Publication;
use App\Models\User;
use Database\Seeders\NewsContentTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('user cannot escalate own content to approved or alter schedule via update', function () {
    $this->seed(NewsContentTypeSeeder::class);

    $user = User::factory()->create(['role' => 'user']);
    $singleImage = ContentType::canonical()->where('slug', 'single_image')->firstOrFail();

    $content = Content::factory()->create([
        'content_type_id' => $singleImage->id,
        'created_by' => $user->id,
        'status' => Content::STATUS_DRAFT,
        'scheduled_at' => null,
    ]);

    $this->actingAs($user)
        ->put(route('admin.contents.update', $content), [
            'content_type_id' => $singleImage->id,
            'title' => 'Coba Eskalasi Status',
            'status' => Content::STATUS_APPROVED,
        ])
        ->assertSessionHasErrors('status');

    expect($content->fresh()->status)->toBe(Content::STATUS_DRAFT);

    $this->actingAs($user)
        ->put(route('admin.contents.update', $content), [
            'content_type_id' => $singleImage->id,
            'title' => 'Edit Konten Sendiri',
            'status' => Content::STATUS_DRAFT,
            'scheduled_at' => now()->addDays(2)->format('Y-m-d\TH:i'),
        ])
        ->assertSessionHasNoErrors();

    expect($content->fresh()->title)->toBe('Edit Konten Sendiri')
        ->and($content->fresh()->scheduled_at)->toBeNull();
});

test('user is forbidden from admin-only panels and does not see admin metric actions', function () {
    $this->seed(NewsContentTypeSeeder::class);

    $user = User::factory()->create(['role' => 'user']);
    $otherUser = User::factory()->create(['role' => 'user']);
    $singleImage = ContentType::canonical()->where('slug', 'single_image')->firstOrFail();
    $instagram = Platform::create(['name' => 'Instagram', 'slug' => 'instagram', 'is_active' => true]);

    $ownPublished = Content::factory()->create([
        'content_type_id' => $singleImage->id,
        'created_by' => $user->id,
        'status' => Content::STATUS_PUBLISHED,
    ]);

    $otherContent = Content::factory()->create([
        'content_type_id' => $singleImage->id,
        'created_by' => $otherUser->id,
        'status' => Content::STATUS_DRAFT,
    ]);

    Publication::create([
        'content_id' => $ownPublished->id,
        'platform_id' => $instagram->id,
        'status' => Publication::STATUS_PUBLISHED,
        'published_at' => now()->subHour(),
        'publication_url' => 'https://www.instagram.com/p/test123/',
    ]);

    $this->actingAs($user)->get(route('admin.dashboard'))->assertForbidden();
    $this->actingAs($user)->get(route('admin.review.index'))->assertForbidden();
    $this->actingAs($user)->get(route('admin.calendar'))->assertForbidden();
    $this->actingAs($user)->get(route('admin.instagram-accounts.index'))->assertForbidden();
    $this->actingAs($user)->get(route('admin.reports.contents'))->assertForbidden();
    $this->actingAs($user)->get(route('admin.reports.performance'))->assertForbidden();
    $this->actingAs($user)->get(route('admin.users.index'))->assertForbidden();
    $this->actingAs($user)->get(route('admin.activity-logs.index'))->assertForbidden();
    $this->actingAs($user)->get(route('admin.contents.show', $otherContent))->assertForbidden();

    $this->actingAs($user)
        ->get(route('admin.contents.show', $ownPublished))
        ->assertOk()
        ->assertDontSee('Tambah Metrik')
        ->assertDontSee('Perbarui Metrik');
});

test('admin dashboard renders line chart and donut chart while keeping performance inside reports', function () {
    $this->seed(NewsContentTypeSeeder::class);

    $admin = User::factory()->create(['role' => 'admin']);
    $singleImage = ContentType::canonical()->where('slug', 'single_image')->firstOrFail();
    $instagram = Platform::create(['name' => 'Instagram', 'slug' => 'instagram', 'is_active' => true]);

    $content = Content::factory()->create([
        'content_type_id' => $singleImage->id,
        'created_by' => $admin->id,
        'status' => Content::STATUS_PUBLISHED,
    ]);

    Publication::create([
        'content_id' => $content->id,
        'platform_id' => $instagram->id,
        'status' => Publication::STATUS_PUBLISHED,
        'published_at' => now()->subDay(),
    ]);

    $this->actingAs($admin)
        ->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSee('Halo, '.$admin->name)
        ->assertSee('data-dashboard-area-chart', false)
        ->assertSee('data-dashboard-donut-chart', false)
        ->assertSee('Komposisi status konten')
        ->assertSee(route('admin.reports.performance'), false);
});

test('workspace dashboard renders greeting, horizontal KPI cards, and user-scoped interactive charts', function () {
    $this->seed(NewsContentTypeSeeder::class);

    $creator = User::factory()->create(['role' => User::ROLE_USER, 'is_active' => true, 'name' => 'Syahrul Ramadhan']);
    $otherCreator = User::factory()->create(['role' => User::ROLE_USER, 'is_active' => true, 'name' => 'Kreator Lain']);
    $type = ContentType::canonical()->where('slug', 'single_image')->firstOrFail();

    Content::factory()->create([
        'content_type_id' => $type->id,
        'created_by' => $creator->id,
        'title' => 'Draf Milik Syahrul',
        'status' => Content::STATUS_DRAFT,
    ]);
    Content::factory()->create([
        'content_type_id' => $type->id,
        'created_by' => $otherCreator->id,
        'title' => 'Draf Rahasia Orang Lain',
        'status' => Content::STATUS_DRAFT,
    ]);

    $response = $this->actingAs($creator)->get(route('workspace.dashboard'));

    $response->assertOk()
        ->assertSee('Halo, Syahrul Ramadhan')
        ->assertSee('sm:grid-cols-4', false)
        ->assertSee('data-dashboard-area-chart', false)
        ->assertSee('data-dashboard-donut-chart', false)
        ->assertSee('Draf Milik Syahrul')
        ->assertDontSee('Draf Rahasia Orang Lain');
});
