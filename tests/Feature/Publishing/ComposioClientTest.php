<?php

namespace Tests\Feature\Publishing;

use App\Exceptions\Publishing\ComposioExecutionException;
use App\Services\Publishing\Composio\ComposioClient;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ComposioClientTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Config::set('services.composio.api_key', 'test_key_123');
        Config::set('services.composio.base_url', 'https://backend.composio.dev');
        Config::set('services.composio.connected_account_id', 'test_account_456');
        Config::set('services.composio.user_id', 'test_user_789');
        Config::set('services.composio.tool_version', '20260915_00');
    }

    public function test_it_executes_tool_successfully_with_correct_payload_and_headers(): void
    {
        Http::fake([
            'https://backend.composio.dev/api/v3.1/tools/execute/INSTAGRAM_POST_IG_USER_MEDIA' => Http::response([
                'successful' => true,
                'error' => null,
                'data' => [
                    'id' => '17999999999999999',
                ],
            ], 200),
        ]);

        $client = app(ComposioClient::class);
        $result = $client->executeTool('INSTAGRAM_POST_IG_USER_MEDIA', [
            'ig_user_id' => 'me',
            'image_url' => 'https://example.com/image.jpg',
            'caption' => 'Test caption',
        ]);

        $this->assertTrue($result['successful']);
        $this->assertEquals(['id' => '17999999999999999'], $result['data']);

        Http::assertSent(function ($request) {
            $data = $request->data();

            return $request->url() === 'https://backend.composio.dev/api/v3.1/tools/execute/INSTAGRAM_POST_IG_USER_MEDIA'
                && $request->header('x-api-key')[0] === 'test_key_123'
                && $data['connected_account_id'] === 'test_account_456'
                && $data['user_id'] === 'test_user_789'
                && $data['version'] === '20260915_00'
                && $data['arguments']['caption'] === 'Test caption'
                && $data['arguments']['ig_user_id'] === 'me';
        });
    }

    public function test_it_throws_when_api_key_is_missing(): void
    {
        Config::set('services.composio.api_key', null);

        $client = app(ComposioClient::class);

        $this->expectException(ComposioExecutionException::class);
        $this->expectExceptionMessage('COMPOSIO_API_KEY belum dikonfigurasi');

        $client->executeTool('INSTAGRAM_GET_USER_INFO', []);
    }

    public function test_it_throws_when_response_indicates_failure(): void
    {
        Http::fake([
            'https://backend.composio.dev/api/v3.1/tools/execute/INSTAGRAM_POST_IG_USER_MEDIA' => Http::response([
                'successful' => false,
                'error' => 'Invalid image format',
                'data' => null,
            ], 200),
        ]);

        $client = app(ComposioClient::class);

        $this->expectException(ComposioExecutionException::class);
        $this->expectExceptionMessage('Invalid image format');

        $client->executeTool('INSTAGRAM_POST_IG_USER_MEDIA', ['image_url' => 'https://bad.url']);
    }

    public function test_it_throws_when_http_status_is_error(): void
    {
        Http::fake([
            'https://backend.composio.dev/api/v3.1/tools/execute/INSTAGRAM_POST_IG_USER_MEDIA' => Http::response([
                'error' => 'Unauthorized or bad request',
            ], 400),
        ]);

        $client = app(ComposioClient::class);

        $this->expectException(ComposioExecutionException::class);

        $client->executeTool('INSTAGRAM_POST_IG_USER_MEDIA', []);
    }
}
