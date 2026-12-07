<?php

namespace Tests\Feature;

use App\Models\Content;
use App\Models\ContentFile;
use App\Models\ContentType;
use App\Models\Platform;
use App\Models\Publication;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class ContentFileManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('local');
        $this->admin = User::factory()->create(['is_active' => true]);
    }

    private function createContent(string $status = Content::STATUS_DRAFT): Content
    {
        $contentType = ContentType::factory()->create();

        return Content::create([
            'created_by' => $this->admin->id,
            'content_type_id' => $contentType->id,
            'title' => 'Konten Pengujian File',
            'description' => 'Deskripsi Pengujian File',
            'status' => $status,
        ]);
    }

    public function test_guests_are_redirected_to_login(): void
    {
        $content = $this->createContent();
        $file = UploadedFile::fake()->create('draft.pdf', 500, 'application/pdf');

        $this->get(route('admin.contents.files.index', $content))->assertRedirect(route('login'));
        $this->post(route('admin.contents.files.store', $content), ['file' => $file])->assertRedirect(route('login'));
    }

    public function test_inactive_admin_cannot_access_files_or_upload(): void
    {
        $inactive = User::factory()->create(['is_active' => false]);
        $content = $this->createContent();
        $fakeFile = UploadedFile::fake()->create('materi.pdf', 100, 'application/pdf');

        $this->actingAs($inactive)->get(route('admin.contents.files.index', $content))->assertForbidden();
        $this->actingAs($inactive)->post(route('admin.contents.files.store', $content), ['file' => $fakeFile])->assertForbidden();
    }

    public function test_admin_can_view_files_and_upload_first_version(): void
    {
        $content = $this->createContent();
        $fakeFile = UploadedFile::fake()->create('desain_v1.png', 1024, 'image/png');

        $response = $this->actingAs($this->admin)->post(route('admin.contents.files.store', $content), [
            'file' => $fakeFile,
        ]);

        $response->assertSessionHas('success');

        $this->assertDatabaseHas('content_files', [
            'content_id' => $content->id,
            'uploaded_by' => $this->admin->id,
            'file_name' => 'desain_v1.png',
            'version' => 1,
        ]);

        $fileRecord = ContentFile::where('content_id', $content->id)->first();
        $this->assertNotNull($fileRecord);
        Storage::disk('local')->assertExists($fileRecord->file_path);

        $indexResponse = $this->actingAs($this->admin)->get(route('admin.contents.files.index', $content));
        $indexResponse->assertOk();
        $indexResponse->assertSee('desain_v1.png');
        $indexResponse->assertSee('v1');
    }

    public function test_consecutive_versions_increment_correctly(): void
    {
        $content = $this->createContent(Content::STATUS_APPROVED);

        // Version 1
        $file1 = UploadedFile::fake()->image('naskah_v1.png', 1080, 1350);
        $this->actingAs($this->admin)->post(route('admin.contents.files.store', $content), [
            'file' => $file1,
        ])->assertSessionHas('success');

        $this->assertDatabaseHas('content_files', [
            'content_id' => $content->id,
            'uploaded_by' => $this->admin->id,
            'file_name' => 'naskah_v1.png',
            'version' => 1,
        ]);

        // Version 2
        $file2 = UploadedFile::fake()->image('naskah_v2.png', 1080, 1350);
        $this->actingAs($this->admin)->post(route('admin.contents.files.store', $content), [
            'file' => $file2,
        ])->assertSessionHas('success');

        $this->assertDatabaseHas('content_files', [
            'content_id' => $content->id,
            'uploaded_by' => $this->admin->id,
            'file_name' => 'naskah_v2.png',
            'version' => 2,
        ]);

        // Version 3
        $file3 = UploadedFile::fake()->image('naskah_v3.png', 1080, 1350);
        $this->actingAs($this->admin)->post(route('admin.contents.files.store', $content), [
            'file' => $file3,
        ])->assertSessionHas('success');

        $this->assertDatabaseHas('content_files', [
            'content_id' => $content->id,
            'uploaded_by' => $this->admin->id,
            'file_name' => 'naskah_v3.png',
            'version' => 3,
        ]);

        $this->assertEquals(3, $content->files()->count());
        $versions = $content->files()->orderBy('version')->pluck('version')->toArray();
        $this->assertEquals([1, 2, 3], $versions);
    }

    public function test_invalid_file_type_is_rejected_by_validation(): void
    {
        $content = $this->createContent();
        $dangerousFile = UploadedFile::fake()->create('malicious.exe', 500, 'application/x-msdownload');

        $response = $this->actingAs($this->admin)->post(route('admin.contents.files.store', $content), [
            'file' => $dangerousFile,
        ]);

        $response->assertSessionHasErrors('file');
        $this->assertEquals(0, $content->files()->count());
    }

    public function test_upload_is_forbidden_when_content_status_is_published(): void
    {
        $content = $this->createContent(Content::STATUS_PUBLISHED);
        $file = UploadedFile::fake()->create('file_locked.pdf', 200, 'application/pdf');

        $response = $this->actingAs($this->admin)->post(route('admin.contents.files.store', $content), [
            'file' => $file,
        ]);

        $response->assertForbidden();
        $this->assertEquals(0, $content->files()->count());
    }

    public function test_secure_download_allows_authorized_admin(): void
    {
        $peerAdmin = User::factory()->create(['is_active' => true]);
        $content = $this->createContent();

        $uploaded = UploadedFile::fake()->image('panduan.png', 1080, 1350);
        $this->actingAs($this->admin)->post(route('admin.contents.files.store', $content), ['file' => $uploaded]);

        $fileRecord = ContentFile::where('content_id', $content->id)->first();

        // Admin who created can download
        $adminDownload = $this->actingAs($this->admin)->get(route('admin.contents.files.download', [$content, $fileRecord]));
        $adminDownload->assertOk();

        // Peer active admin can download (shared admin model)
        $peerDownload = $this->actingAs($peerAdmin)->get(route('admin.contents.files.download', [$content, $fileRecord]));
        $peerDownload->assertOk();

        // Inactive user is blocked
        $inactive = User::factory()->create(['is_active' => false]);
        $this->actingAs($inactive)->get(route('admin.contents.files.download', [$content, $fileRecord]))
            ->assertForbidden();
    }

    public function test_activity_logs_recorded_for_upload_file_and_upload_new_version(): void
    {
        $content = $this->createContent();

        // Upload version 1
        $file1 = UploadedFile::fake()->create('poster_v1.png', 400, 'image/png');
        $this->actingAs($this->admin)->post(route('admin.contents.files.store', $content), ['file' => $file1]);

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $this->admin->id,
            'activity' => 'UPLOAD_FILE',
        ]);

        // Upload version 2
        $file2 = UploadedFile::fake()->create('poster_v2.png', 450, 'image/png');
        $this->actingAs($this->admin)->post(route('admin.contents.files.store', $content), ['file' => $file2]);

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $this->admin->id,
            'activity' => 'UPLOAD_NEW_VERSION',
        ]);
    }

    public function test_orphan_file_is_cleaned_up_if_database_transaction_fails(): void
    {
        $content = $this->createContent();

        ContentFile::creating(function ($model) {
            if ($model->file_name === 'fail_trigger.pdf') {
                throw new \Exception('Database crash simulation.');
            }
        });

        $file = UploadedFile::fake()->create('fail_trigger.pdf', 300, 'application/pdf');

        try {
            $this->actingAs($this->admin)->post(route('admin.contents.files.store', $content), ['file' => $file]);
        } catch (\Throwable $e) {
            // Expected
        }

        $filesInStorage = Storage::disk('local')->files('content_files/'.$content->id);
        $this->assertCount(0, $filesInStorage, 'Orphan file must be cleaned up when database transaction fails.');
    }

    public function test_navigation_buttons_for_files_displayed_correctly_on_show_page(): void
    {
        $content = $this->createContent();

        $adminShow = $this->actingAs($this->admin)->get(route('admin.contents.show', $content));
        $adminShow->assertOk();
        $adminShow->assertSee(route('admin.contents.files.index', $content));
    }

    public function test_admin_can_delete_file_in_draft_or_in_progress(): void
    {
        $content = $this->createContent(Content::STATUS_APPROVED);
        $file = UploadedFile::fake()->create('poster_v1.png', 400, 'image/png');
        $this->actingAs($this->admin)->post(route('admin.contents.files.store', $content), ['file' => $file]);

        $fileRecord = ContentFile::where('content_id', $content->id)->first();
        $this->assertNotNull($fileRecord);
        Storage::disk('local')->assertExists($fileRecord->file_path);

        $response = $this->actingAs($this->admin)->delete(route('admin.contents.files.destroy', [$content, $fileRecord]));
        $response->assertSessionHas('success');

        $this->assertDatabaseMissing('content_files', ['id' => $fileRecord->id]);
        Storage::disk('local')->assertMissing($fileRecord->file_path);

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $this->admin->id,
            'activity' => 'DELETE_FILE',
        ]);
    }

    public function test_cannot_delete_file_when_content_is_published(): void
    {
        $content = $this->createContent(Content::STATUS_APPROVED);
        $file = UploadedFile::fake()->create('poster_v1.png', 400, 'image/png');
        $this->actingAs($this->admin)->post(route('admin.contents.files.store', $content), ['file' => $file]);

        $fileRecord = ContentFile::where('content_id', $content->id)->first();

        // Change content status to PUBLISHED
        $content->update(['status' => Content::STATUS_PUBLISHED]);

        $response = $this->actingAs($this->admin)->delete(route('admin.contents.files.destroy', [$content, $fileRecord]));
        $response->assertForbidden();

        $this->assertDatabaseHas('content_files', ['id' => $fileRecord->id]);
    }

    public function test_cannot_delete_file_when_content_has_active_publication(): void
    {
        $content = $this->createContent(Content::STATUS_APPROVED);
        $file = UploadedFile::fake()->create('poster_v1.png', 400, 'image/png');
        $this->actingAs($this->admin)->post(route('admin.contents.files.store', $content), ['file' => $file]);

        $fileRecord = ContentFile::where('content_id', $content->id)->first();

        $platform = Platform::create([
            'name' => 'Instagram',
            'slug' => 'instagram',
            'is_active' => true,
        ]);

        Publication::create([
            'content_id' => $content->id,
            'platform_id' => $platform->id,
            'status' => Publication::STATUS_PROCESSING,
        ]);

        $response = $this->actingAs($this->admin)->delete(route('admin.contents.files.destroy', [$content, $fileRecord]));
        $response->assertSessionHas('error');

        $this->assertDatabaseHas('content_files', ['id' => $fileRecord->id]);
        Storage::disk('local')->assertExists($fileRecord->file_path);
    }

    public function test_can_delete_file_when_publication_is_draft_or_failed(): void
    {
        $content = $this->createContent(Content::STATUS_APPROVED);
        $file = UploadedFile::fake()->create('poster_v1.png', 400, 'image/png');
        $this->actingAs($this->admin)->post(route('admin.contents.files.store', $content), ['file' => $file]);

        $fileRecord = ContentFile::where('content_id', $content->id)->first();

        $platform = Platform::create([
            'name' => 'Instagram',
            'slug' => 'instagram',
            'is_active' => true,
        ]);

        Publication::create([
            'content_id' => $content->id,
            'platform_id' => $platform->id,
            'status' => Publication::STATUS_FAILED,
            'last_error' => 'Connection timeout',
        ]);

        $response = $this->actingAs($this->admin)->delete(route('admin.contents.files.destroy', [$content, $fileRecord]));
        $response->assertSessionHas('success');

        $this->assertDatabaseMissing('content_files', ['id' => $fileRecord->id]);
    }

    public function test_cannot_delete_file_belonging_to_another_content(): void
    {
        $content1 = $this->createContent(Content::STATUS_APPROVED);
        $content2 = $this->createContent(Content::STATUS_APPROVED);

        $file = UploadedFile::fake()->create('poster_v1.png', 400, 'image/png');
        $this->actingAs($this->admin)->post(route('admin.contents.files.store', $content1), ['file' => $file]);

        $fileRecord = ContentFile::where('content_id', $content1->id)->first();

        $response = $this->actingAs($this->admin)->delete(route('admin.contents.files.destroy', [$content2, $fileRecord]));
        $response->assertNotFound();

        $this->assertDatabaseHas('content_files', ['id' => $fileRecord->id]);
    }

    public function test_signed_media_with_legacy_html_type_is_forced_to_attachment(): void
    {
        $content = $this->createContent();
        $path = 'content_files/'.$content->id.'/legacy.txt';

        Storage::disk('local')->put($path, '<script>alert(1)</script>');

        $file = ContentFile::create([
            'content_id' => $content->id,
            'uploaded_by' => $this->admin->id,
            'file_name' => 'legacy.txt',
            'file_path' => $path,
            'file_type' => 'text/html',
            'file_size' => 25,
            'version' => 1,
            'uploaded_at' => now(),
        ]);

        $url = URL::temporarySignedRoute('media.temporary-signed', now()->addMinute(), ['contentFile' => $file->id]);

        $response = $this->get($url);

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/octet-stream');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        self::assertStringContainsString('attachment', (string) $response->headers->get('Content-Disposition'));
    }
}
