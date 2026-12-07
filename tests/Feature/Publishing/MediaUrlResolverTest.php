<?php

namespace Tests\Feature\Publishing;

use App\Exceptions\Publishing\MediaUrlResolutionException;
use App\Models\Content;
use App\Models\ContentFile;
use App\Models\User;
use App\Services\Publishing\MediaUrlResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class MediaUrlResolverTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Content $content;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $this->content = Content::factory()->create(['created_by' => $this->user->id]);
    }

    public function test_it_resolves_latest_version_file(): void
    {
        $fileV1 = ContentFile::create([
            'content_id' => $this->content->id,
            'uploaded_by' => $this->user->id,
            'file_name' => 'image_v1.jpg',
            'file_path' => 'content_files/1/v1.jpg',
            'file_type' => 'image/jpeg',
            'file_size' => 1024,
            'version' => 1,
            'uploaded_at' => now()->subHour(),
        ]);

        $fileV2 = ContentFile::create([
            'content_id' => $this->content->id,
            'uploaded_by' => $this->user->id,
            'file_name' => 'image_v2.jpg',
            'file_path' => 'content_files/1/v2.jpg',
            'file_type' => 'image/jpeg',
            'file_size' => 2048,
            'version' => 2,
            'uploaded_at' => now(),
        ]);

        $resolver = app(MediaUrlResolver::class);
        $resolved = $resolver->resolveFile($this->content);

        $this->assertEquals($fileV2->id, $resolved->id);
        $this->assertEquals(2, $resolved->version);
    }

    public function test_it_throws_when_content_has_no_file(): void
    {
        $resolver = app(MediaUrlResolver::class);

        $this->expectException(MediaUrlResolutionException::class);
        $this->expectExceptionMessage('belum memiliki file materi');

        $resolver->resolveFile($this->content);
    }

    public function test_it_generates_valid_temporary_signed_https_url(): void
    {
        URL::forceScheme('https');
        Config::set('app.url', 'https://simkonten.test');

        $file = ContentFile::create([
            'content_id' => $this->content->id,
            'uploaded_by' => $this->user->id,
            'file_name' => 'poster.jpg',
            'file_path' => 'content_files/1/poster.jpg',
            'file_type' => 'image/jpeg',
            'file_size' => 1024,
            'version' => 1,
            'uploaded_at' => now(),
        ]);

        $resolver = app(MediaUrlResolver::class);
        $url = $resolver->resolveUrl($file, 60);

        $this->assertStringStartsWith('https://', $url);
        $this->assertStringContainsString('/media/signed/'.$file->id, $url);
        $this->assertStringContainsString('signature=', $url);
    }

    public function test_it_throws_when_url_scheme_is_not_https(): void
    {
        URL::forceScheme('http');
        Config::set('app.url', 'http://simkonten.test');

        $file = ContentFile::create([
            'content_id' => $this->content->id,
            'uploaded_by' => $this->user->id,
            'file_name' => 'poster.jpg',
            'file_path' => 'content_files/1/poster.jpg',
            'file_type' => 'image/jpeg',
            'file_size' => 1024,
            'version' => 1,
            'uploaded_at' => now(),
        ]);

        $resolver = app(MediaUrlResolver::class);

        $this->expectException(MediaUrlResolutionException::class);
        $this->expectExceptionMessage('Meta Instagram Graph API mewajibkan URL HTTPS');

        $resolver->resolveUrl($file, 60);
    }
}
