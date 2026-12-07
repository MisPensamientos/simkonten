<?php

namespace Tests\Feature;

use App\Models\Content;
use App\Models\ContentFile;
use App\Models\ContentType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MultiuserReviewTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $author;

    private ContentType $type;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->author = User::factory()->user()->create();
        $this->type = ContentType::factory()->create(['slug' => 'single_image', 'is_active' => true]);
    }

    private function content(User $owner, string $status = Content::STATUS_DRAFT): Content
    {
        return Content::factory()->create([
            'created_by' => $owner->id,
            'content_type_id' => $this->type->id,
            'status' => $status,
            'scheduled_at' => null,
        ]);
    }

    private function withFile(Content $content): Content
    {
        ContentFile::create([
            'content_id' => $content->id,
            'uploaded_by' => $content->created_by,
            'file_name' => 'materi.png',
            'file_path' => "content_files/{$content->id}/materi.png",
            'file_type' => 'image/png',
            'file_size' => 1024,
            'version' => 1,
            'uploaded_at' => now(),
        ]);

        return $content;
    }

    public function test_user_cannot_open_admin_only_pages(): void
    {
        $this->actingAs($this->author)->get(route('admin.dashboard'))->assertForbidden();
        $this->actingAs($this->author)->get(route('admin.review.index'))->assertForbidden();
        $this->actingAs($this->author)->get(route('admin.users.index'))->assertForbidden();
        $this->actingAs($this->author)->get(route('admin.activity-logs.index'))->assertForbidden();
        $this->actingAs($this->author)->get(route('admin.instagram-accounts.index'))->assertForbidden();
    }

    public function test_user_only_sees_own_contents(): void
    {
        $own = $this->content($this->author);
        $other = $this->content(User::factory()->user()->create());

        $response = $this->actingAs($this->author)->get(route('admin.contents.index'));

        $response->assertOk();
        $response->assertSee($own->title);
        $response->assertDontSee($other->title);
        $this->actingAs($this->author)->get(route('admin.contents.show', $other))->assertForbidden();
    }

    public function test_user_can_create_content_but_cannot_publish_or_review(): void
    {
        $response = $this->actingAs($this->author)->post(route('admin.contents.store'), [
            'content_type_id' => $this->type->id,
            'title' => 'Konten Baru User',
            'description' => 'Deskripsi',
        ]);

        $response->assertRedirect(route('admin.contents.index'));
        $content = Content::query()->where('title', 'Konten Baru User')->firstOrFail();
        $this->assertSame($this->author->id, $content->created_by);
        $this->assertSame(Content::STATUS_DRAFT, $content->status);

        $this->actingAs($this->author)->post(route('admin.review.approve', $content))->assertForbidden();
        $this->actingAs($this->author)->post(route('admin.contents.publications.publish', $content))->assertForbidden();
    }

    public function test_user_submits_own_content_and_admins_are_notified(): void
    {
        $content = $this->withFile($this->content($this->author));

        $this->actingAs($this->author)
            ->post(route('admin.contents.submit', $content))
            ->assertSessionHas('success');

        $this->assertSame(Content::STATUS_SUBMITTED, $content->fresh()->status);
        $this->assertNotNull($content->fresh()->submitted_at);
        $this->assertDatabaseHas('activity_logs', ['activity' => 'SUBMIT_CONTENT', 'user_id' => $this->author->id]);
        $this->assertDatabaseHas('notifications', ['user_id' => $this->admin->id, 'type' => 'content_submitted']);
    }

    public function test_submit_requires_a_file(): void
    {
        $content = $this->content($this->author);

        $this->actingAs($this->author)
            ->post(route('admin.contents.submit', $content))
            ->assertSessionHas('error');

        $this->assertSame(Content::STATUS_DRAFT, $content->fresh()->status);
    }

    public function test_admin_approves_submitted_content_and_owner_is_notified(): void
    {
        $content = $this->withFile($this->content($this->author, Content::STATUS_SUBMITTED));

        $this->actingAs($this->admin)
            ->post(route('admin.review.approve', $content))
            ->assertRedirect(route('admin.review.index'));

        $content->refresh();
        $this->assertSame(Content::STATUS_APPROVED, $content->status);
        $this->assertSame($this->admin->id, $content->reviewed_by);
        $this->assertNotNull($content->approved_at);
        $this->assertDatabaseHas('notifications', ['user_id' => $this->author->id, 'type' => 'content_approved']);
    }

    public function test_revision_requires_note_and_notifies_owner(): void
    {
        $content = $this->withFile($this->content($this->author, Content::STATUS_SUBMITTED));

        $this->actingAs($this->admin)
            ->post(route('admin.review.revision', $content), [])
            ->assertSessionHasErrors('review_note');

        $this->assertSame(Content::STATUS_SUBMITTED, $content->fresh()->status);

        $this->actingAs($this->admin)
            ->post(route('admin.review.revision', $content), ['review_note' => 'Perbaiki caption.'])
            ->assertRedirect(route('admin.review.index'));

        $content->refresh();
        $this->assertSame(Content::STATUS_REVISION, $content->status);
        $this->assertSame('Perbaiki caption.', $content->review_note);
        $this->assertDatabaseHas('notifications', ['user_id' => $this->author->id, 'type' => 'content_revision']);
    }

    public function test_submitted_content_is_locked_for_author_and_reviewer(): void
    {
        $content = $this->withFile($this->content($this->author, Content::STATUS_SUBMITTED));

        $this->actingAs($this->author)->get(route('admin.contents.edit', $content))->assertForbidden();
        $this->actingAs($this->admin)->get(route('admin.contents.edit', $content))->assertForbidden();
    }
}
