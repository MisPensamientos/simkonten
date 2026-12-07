<?php

use App\Models\Content;
use App\Models\ContentType;
use App\Models\InstagramAccount;
use App\Models\Platform;
use App\Models\Publication;
use App\Models\User;
use Database\Seeders\NewsContentTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('storing and updating content saves caption and normalized hashtags', function () {
    $this->seed(NewsContentTypeSeeder::class);

    $admin = User::factory()->create(['role' => 'admin']);
    $creator = User::factory()->user()->create();
    $singleImage = ContentType::canonical()->where('slug', 'single_image')->firstOrFail();

    $this->actingAs($creator)
        ->post(route('admin.contents.store'), [
            'content_type_id' => $singleImage->id,
            'title' => 'Kampanye Literasi Digital',
            'description' => 'Konsep visual edukasi.',
            'caption' => 'Mari bijak bermedia sosial setiap hari.',
            'hashtags' => 'simkonten, literasi digital, #simkonten',
        ])
        ->assertRedirect(route('admin.contents.index'));

    $content = Content::query()->where('title', 'Kampanye Literasi Digital')->firstOrFail();

    expect($content->caption)->toBe('Mari bijak bermedia sosial setiap hari.')
        ->and($content->hashtags)->toBe('#simkonten #literasi #digital')
        ->and($content->hashtagList())->toBe(['#simkonten', '#literasi', '#digital']);

    $this->actingAs($admin)
        ->put(route('admin.contents.update', $content), [
            'content_type_id' => $singleImage->id,
            'title' => 'Kampanye Literasi Digital Revisi',
            'description' => 'Konsep visual diperbarui.',
            'caption' => 'Caption revisi terbaru.',
            'hashtags' => '#publikasi, #media',
            'status' => Content::STATUS_DRAFT,
        ])
        ->assertRedirect();

    $content->refresh();

    expect($content->caption)->toBe('Caption revisi terbaru.')
        ->and($content->hashtags)->toBe('#publikasi #media');

    $this->actingAs($admin)
        ->get(route('admin.contents.show', $content))
        ->assertOk()
        ->assertSee('Caption revisi terbaru.')
        ->assertSee('#publikasi')
        ->assertSee('#media');
});

test('recording publication accepts target instagram account, status, and optional publication url', function () {
    $this->seed(NewsContentTypeSeeder::class);

    $admin = User::factory()->create(['role' => 'admin']);
    $singleImage = ContentType::canonical()->where('slug', 'single_image')->firstOrFail();
    $instagram = Platform::create(['name' => 'Instagram', 'slug' => 'instagram', 'is_active' => true]);

    $connectedAccount = InstagramAccount::factory()->create([
        'user_id' => $admin->id,
        'username' => 'simkonten.official',
        'status' => InstagramAccount::STATUS_CONNECTED,
        'superseded_at' => null,
    ]);

    $disconnectedAccount = InstagramAccount::factory()->create([
        'user_id' => $admin->id,
        'username' => 'simkonten.lama',
        'status' => InstagramAccount::STATUS_DISCONNECTED,
        'superseded_at' => null,
    ]);

    $content = Content::factory()->create([
        'content_type_id' => $singleImage->id,
        'created_by' => $admin->id,
        'status' => Content::STATUS_APPROVED,
    ]);

    $this->actingAs($admin)
        ->post(route('admin.contents.publications.store', $content), [
            'platform_id' => $instagram->id,
            'instagram_account_id' => $disconnectedAccount->id,
            'status' => Publication::STATUS_DRAFT,
        ])
        ->assertSessionHasErrors('instagram_account_id');

    $this->actingAs($admin)
        ->post(route('admin.contents.publications.store', $content), [
            'platform_id' => $instagram->id,
            'instagram_account_id' => $connectedAccount->id,
            'status' => Publication::STATUS_DRAFT,
            'publication_url' => null,
        ])
        ->assertSessionHasNoErrors();

    $publication = Publication::query()
        ->where('content_id', $content->id)
        ->where('instagram_account_id', $connectedAccount->id)
        ->firstOrFail();

    expect($publication->status)->toBe(Publication::STATUS_DRAFT)
        ->and($publication->publication_url)->toBeNull()
        ->and($content->fresh()->status)->toBe(Content::STATUS_APPROVED);
});
