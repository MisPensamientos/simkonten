<?php

namespace Tests\Feature;

use App\Models\Content;
use App\Models\ContentFile;
use App\Models\ContentType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContentManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->admin = User::factory()->create(['is_active' => true]);
    }

    public function test_guests_are_redirected_to_login(): void
    {
        $content = Content::factory()->create();

        $this->get(route('admin.contents.index'))->assertRedirect(route('login'));
        $this->get(route('admin.contents.create'))->assertRedirect(route('login'));
        $this->post(route('admin.contents.store'), ['title' => 'Test'])->assertRedirect(route('login'));
        $this->get(route('admin.contents.show', $content))->assertRedirect(route('login'));
        $this->get(route('admin.contents.edit', $content))->assertRedirect(route('login'));
        $this->put(route('admin.contents.update', $content), ['title' => 'Test'])->assertRedirect(route('login'));
        $this->delete(route('admin.contents.destroy', $content))->assertRedirect(route('login'));
    }

    public function test_admin_can_view_contents_index_with_statistics(): void
    {
        Content::factory()->create(['title' => 'Konten Kebangsaan', 'created_by' => $this->admin->id]);

        $response = $this->actingAs($this->admin)->get(route('admin.contents.index'));

        $response->assertOk();
        $response->assertSee('Konten Kebangsaan');
        $response->assertSee('Manajemen Konten');
        $response->assertSee('Total Konten');
    }

    public function test_admin_can_create_content(): void
    {
        $creator = User::factory()->user()->create();
        $contentType = ContentType::factory()->create(['is_active' => true]);

        $payload = [
            'content_type_id' => $contentType->id,
            'title' => 'Infografis Pencegahan Bencana',
            'description' => 'Materi edukasi publik',
        ];

        $response = $this->actingAs($creator)->post(route('admin.contents.store'), $payload);

        $response->assertRedirect(route('admin.contents.index'));
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('contents', [
            'title' => 'Infografis Pencegahan Bencana',
            'content_type_id' => $contentType->id,
            'created_by' => $creator->id,
            'status' => Content::STATUS_DRAFT,
        ]);

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $creator->id,
            'activity' => 'CREATE_CONTENT',
        ]);
    }

    public function test_shared_admin_can_view_any_content_detail(): void
    {
        $peerAdmin = User::factory()->create(['is_active' => true]);
        $content = Content::factory()->create(['title' => 'Detail Konten Bersama', 'created_by' => $peerAdmin->id]);

        $response = $this->actingAs($this->admin)->get(route('admin.contents.show', $content));

        $response->assertOk();
        $response->assertSee('Detail Konten Bersama');
    }

    public function test_inactive_user_cannot_access_contents(): void
    {
        $inactive = User::factory()->create(['is_active' => false]);
        $content = Content::factory()->create();

        $this->actingAs($inactive)->get(route('admin.contents.index'))->assertForbidden();
        $this->actingAs($inactive)->get(route('admin.contents.show', $content))->assertForbidden();
    }

    public function test_admin_can_update_content_metadata_and_status(): void
    {
        $content = Content::factory()->create([
            'title' => 'Judul Awal',
            'status' => Content::STATUS_DRAFT,
            'created_by' => $this->admin->id,
        ]);

        $payload = [
            'content_type_id' => $content->content_type_id,
            'title' => 'Judul Telah Direvisi',
            'description' => 'Deskripsi diperbarui',
            'status' => Content::STATUS_APPROVED,
        ];

        $response = $this->actingAs($this->admin)->put(route('admin.contents.update', $content), $payload);

        $response->assertRedirect(route('admin.contents.index'));
        $response->assertSessionHas('success');

        $content->refresh();
        $this->assertEquals('Judul Telah Direvisi', $content->title);
        $this->assertEquals(Content::STATUS_APPROVED, $content->status);

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $this->admin->id,
            'activity' => 'UPDATE_CONTENT',
        ]);
    }

    public function test_published_content_cannot_downgrade_status(): void
    {
        $content = Content::factory()->create([
            'title' => 'Judul Dilindungi',
            'status' => Content::STATUS_PUBLISHED,
            'created_by' => $this->admin->id,
        ]);

        $payload = [
            'content_type_id' => $content->content_type_id,
            'title' => 'Percobaan Downgrade',
            'status' => Content::STATUS_DRAFT,
        ];

        $response = $this->actingAs($this->admin)->put(route('admin.contents.update', $content), $payload);

        $response->assertSessionHasErrors('status');
        $this->assertEquals(Content::STATUS_PUBLISHED, $content->fresh()->status);
    }

    public function test_admin_can_delete_clean_draft_content(): void
    {
        $content = Content::factory()->create([
            'title' => 'Konten Draft Kosong',
            'status' => Content::STATUS_DRAFT,
            'created_by' => $this->admin->id,
        ]);

        $response = $this->actingAs($this->admin)->delete(route('admin.contents.destroy', $content));

        $response->assertRedirect(route('admin.contents.index'));
        $response->assertSessionHas('success');

        $this->assertDatabaseMissing('contents', ['id' => $content->id]);

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $this->admin->id,
            'activity' => 'DELETE_CONTENT',
        ]);
    }

    public function test_admin_can_delete_content_with_files_or_approved_status(): void
    {
        $contentWithFile = Content::factory()->create([
            'status' => Content::STATUS_DRAFT,
            'created_by' => $this->admin->id,
        ]);

        ContentFile::factory()->create([
            'content_id' => $contentWithFile->id,
            'uploaded_by' => $this->admin->id,
        ]);

        $approvedContent = Content::factory()->create([
            'status' => Content::STATUS_APPROVED,
            'created_by' => $this->admin->id,
        ]);

        $this->actingAs($this->admin)
            ->delete(route('admin.contents.destroy', $contentWithFile))
            ->assertRedirect(route('admin.contents.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('contents', ['id' => $contentWithFile->id]);

        $this->actingAs($this->admin)
            ->delete(route('admin.contents.destroy', $approvedContent))
            ->assertRedirect(route('admin.contents.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('contents', ['id' => $approvedContent->id]);
    }

    public function test_admin_can_bulk_delete_selected_contents(): void
    {
        $c1 = Content::factory()->create(['status' => Content::STATUS_APPROVED, 'created_by' => $this->admin->id]);
        $c2 = Content::factory()->create(['status' => Content::STATUS_DRAFT, 'created_by' => $this->admin->id]);
        $c3 = Content::factory()->create(['status' => Content::STATUS_DRAFT, 'created_by' => $this->admin->id]);

        $response = $this->actingAs($this->admin)->delete(route('admin.contents.bulk-destroy'), [
            'content_ids' => [$c1->id, $c2->id],
        ]);

        $response->assertRedirect(route('admin.contents.index'));
        $response->assertSessionHas('success');

        $this->assertDatabaseMissing('contents', ['id' => $c1->id]);
        $this->assertDatabaseMissing('contents', ['id' => $c2->id]);
        $this->assertDatabaseHas('contents', ['id' => $c3->id]);
    }

    public function test_user_cannot_bulk_delete_approved_or_other_users_contents(): void
    {
        $user = User::factory()->user()->create();
        $approved = Content::factory()->create(['status' => Content::STATUS_APPROVED, 'created_by' => $user->id]);

        $this->actingAs($user)
            ->delete(route('admin.contents.bulk-destroy'), ['content_ids' => [$approved->id]])
            ->assertForbidden();

        $this->assertDatabaseHas('contents', ['id' => $approved->id]);
    }
}
