<?php

namespace Tests\Feature\Instagram;

use App\Exceptions\Publishing\ComposioConnectionException;
use App\Exceptions\Publishing\ComposioExecutionException;
use App\Services\Publishing\Composio\ComposioClient;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * ACC-03 §Testing #16/#17 — ComposioClient per-account connected_account_id
 * dan backward compatibility terhadap config global.
 */
class ComposioClientConnectionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Config::set('services.composio.api_key', 'test_key_123');
        Config::set('services.composio.base_url', 'https://backend.composio.dev');
        Config::set('services.composio.connected_account_id', 'ca_global_default');
        Config::set('services.composio.user_id', 'pg-test-user');
        Config::set('services.composio.tool_version', '20260915_00');
    }

    /*
    |--------------------------------------------------------------------------
    | Per-account connected_account_id (ACC-03 §16)
    |--------------------------------------------------------------------------
    */

    public function test_execute_tool_uses_explicit_connected_account_id_when_given(): void
    {
        Http::fake([
            '*' => Http::response(['successful' => true, 'data' => ['id' => '1']], 200),
        ]);

        app(ComposioClient::class)->executeTool(
            'INSTAGRAM_GET_USER_INFO',
            ['ig_user_id' => 'me'],
            'ca_per_account_999'
        );

        Http::assertSent(fn ($request) => $request->data()['connected_account_id'] === 'ca_per_account_999');
    }

    public function test_explicit_connected_account_id_overrides_global_config(): void
    {
        Http::fake([
            '*' => Http::response(['successful' => true, 'data' => []], 200),
        ]);

        app(ComposioClient::class)->executeTool(
            'INSTAGRAM_GET_USER_INFO',
            [],
            'ca_explicit_wins'
        );

        Http::assertSent(function ($request) {
            $data = $request->data();

            return $data['connected_account_id'] === 'ca_explicit_wins'
                && $data['connected_account_id'] !== 'ca_global_default';
        });
    }

    public function test_get_user_info_forwards_connected_account_id(): void
    {
        Http::fake([
            '*' => Http::response(['successful' => true, 'data' => ['id' => '17', 'username' => 'u']], 200),
        ]);

        app(ComposioClient::class)->getUserInfo('me', ['id', 'username'], 'ca_identity_lookup');

        Http::assertSent(fn ($request) => $request->data()['connected_account_id'] === 'ca_identity_lookup');
    }

    /*
    |--------------------------------------------------------------------------
    | Backward compatibility (ACC-03 §17)
    |--------------------------------------------------------------------------
    */

    public function test_execute_tool_falls_back_to_global_config_when_no_account_given(): void
    {
        Http::fake([
            '*' => Http::response(['successful' => true, 'data' => ['id' => '1']], 200),
        ]);

        // Pemanggilan gaya lama: dua argumen, tanpa connected_account_id.
        app(ComposioClient::class)->executeTool('INSTAGRAM_POST_IG_USER_MEDIA', ['ig_user_id' => 'me']);

        Http::assertSent(fn ($request) => $request->data()['connected_account_id'] === 'ca_global_default');
    }

    public function test_post_ig_user_media_falls_back_to_global_config(): void
    {
        Http::fake([
            '*' => Http::response(['successful' => true, 'data' => ['id' => 'container_1']], 200),
        ]);

        app(ComposioClient::class)->postIgUserMedia('me', ['image_url' => 'https://example.com/a.jpg']);

        Http::assertSent(fn ($request) => $request->data()['connected_account_id'] === 'ca_global_default');
    }

    public function test_post_ig_user_media_publish_falls_back_to_global_config(): void
    {
        Http::fake([
            '*' => Http::response(['successful' => true, 'data' => ['id' => 'post_1']], 200),
        ]);

        app(ComposioClient::class)->postIgUserMediaPublish('me', 'container_1', 90);

        Http::assertSent(fn ($request) => $request->data()['connected_account_id'] === 'ca_global_default');
    }

    public function test_post_ig_user_media_accepts_per_account_reference(): void
    {
        Http::fake([
            '*' => Http::response(['successful' => true, 'data' => ['id' => 'container_2']], 200),
        ]);

        app(ComposioClient::class)->postIgUserMedia(
            'me',
            ['image_url' => 'https://example.com/b.jpg'],
            'ca_publish_per_account'
        );

        Http::assertSent(fn ($request) => $request->data()['connected_account_id'] === 'ca_publish_per_account');
    }

    /*
    |--------------------------------------------------------------------------
    | Connection lifecycle endpoints (ACC-01 capability matrix)
    |--------------------------------------------------------------------------
    */

    public function test_list_auth_configs_applies_toolkit_filter(): void
    {
        Http::fake([
            '*' => Http::response(['items' => [['id' => 'ac_1']]], 200),
        ]);

        $result = app(ComposioClient::class)->listAuthConfigs('instagram');

        $this->assertSame([['id' => 'ac_1']], $result['items']);

        Http::assertSent(fn ($request) => $request->method() === 'GET'
            && str_contains($request->url(), '/api/v3.1/auth_configs')
            && str_contains($request->url(), 'toolkit_slug=instagram'));
    }

    public function test_create_auth_config_nests_toolkit_slug(): void
    {
        Http::fake([
            '*' => Http::response(['auth_config' => ['id' => 'ac_new']], 201),
        ]);

        app(ComposioClient::class)->createAuthConfig('instagram', 'SIMKONTEN Instagram');

        // ACC-01: body memakai {"toolkit":{"slug":...}}, bukan toolkit_slug flat.
        Http::assertSent(function ($request) {
            $data = $request->data();

            return $request->method() === 'POST'
                && $data['toolkit'] === ['slug' => 'instagram']
                && ! array_key_exists('toolkit_slug', $data);
        });
    }

    public function test_create_link_session_sends_required_fields(): void
    {
        Http::fake([
            '*' => Http::response([
                'link_token' => 'ln_abc',
                'redirect_url' => 'https://connect.composio.dev/link/ln_abc',
                'expires_at' => '2026-10-07T10:00:00Z',
                'connected_account_id' => 'ca_from_link',
            ], 201),
        ]);

        $result = app(ComposioClient::class)->createLinkSession('ac_1', 'user_7');

        $this->assertSame('ca_from_link', $result['connected_account_id']);
        $this->assertSame('https://connect.composio.dev/link/ln_abc', $result['redirect_url']);

        Http::assertSent(function ($request) {
            $data = $request->data();

            return str_contains($request->url(), '/api/v3.1/connected_accounts/link')
                && $data['auth_config_id'] === 'ac_1'
                && $data['user_id'] === 'user_7'
                // callback_url hanya dikirim bila memang diberikan.
                && ! array_key_exists('callback_url', $data);
        });
    }

    public function test_create_link_session_includes_callback_url_when_provided(): void
    {
        Http::fake([
            '*' => Http::response(['connected_account_id' => 'ca_1'], 201),
        ]);

        app(ComposioClient::class)->createLinkSession('ac_1', 'user_7', 'https://simkonten.test/callback');

        Http::assertSent(fn ($request) => $request->data()['callback_url'] === 'https://simkonten.test/callback');
    }

    /*
    |--------------------------------------------------------------------------
    | FIX-ACC-04 — allow_multiple pada boundary link
    |--------------------------------------------------------------------------
    */

    public function test_create_link_session_omits_allow_multiple_by_default(): void
    {
        Http::fake([
            '*' => Http::response(['connected_account_id' => 'ca_single'], 201),
        ]);

        app(ComposioClient::class)->createLinkSession('ac_1', 'user_7');

        // Default TIDAK berubah: pemanggil yang tidak meminta multi-connection
        // harus mengirim payload identik dengan sebelum FIX-ACC-04.
        Http::assertSent(fn ($request) => ! array_key_exists('allow_multiple', $request->data()));
    }

    public function test_create_link_session_sends_allow_multiple_when_requested(): void
    {
        Http::fake([
            '*' => Http::response(['connected_account_id' => 'ca_multi'], 201),
        ]);

        app(ComposioClient::class)->createLinkSession('ac_1', 'user_7', null, null, true);

        Http::assertSent(function ($request) {
            $data = $request->data();

            return str_contains($request->url(), '/api/v3.1/connected_accounts/link')
                && $data['allow_multiple'] === true
                && $data['auth_config_id'] === 'ac_1'
                && $data['user_id'] === 'user_7';
        });
    }

    public function test_create_link_session_keeps_allow_multiple_with_alias_and_callback(): void
    {
        Http::fake([
            '*' => Http::response(['connected_account_id' => 'ca_combo'], 201),
        ]);

        app(ComposioClient::class)->createLinkSession(
            'ac_1',
            'user_7',
            'https://simkonten.test/callback',
            'my-alias',
            true
        );

        Http::assertSent(function ($request) {
            $data = $request->data();

            return $data['allow_multiple'] === true
                && $data['alias'] === 'my-alias'
                && $data['callback_url'] === 'https://simkonten.test/callback';
        });
    }

    public function test_get_connected_account_hits_detail_endpoint(): void
    {
        Http::fake([
            '*' => Http::response(['id' => 'ca_detail', 'status' => 'ACTIVE'], 200),
        ]);

        $result = app(ComposioClient::class)->getConnectedAccount('ca_detail');

        $this->assertSame('ACTIVE', $result['status']);

        Http::assertSent(fn ($request) => $request->method() === 'GET'
            && str_contains($request->url(), '/api/v3.1/connected_accounts/ca_detail'));
    }

    public function test_get_connected_account_404_raises_not_found_reason(): void
    {
        Http::fake([
            '*' => Http::response(['error' => 'Not found'], 404),
        ]);

        try {
            app(ComposioClient::class)->getConnectedAccount('ca_missing');
            $this->fail('Expected ComposioConnectionException.');
        } catch (ComposioConnectionException $e) {
            $this->assertSame(ComposioConnectionException::REASON_NOT_FOUND, $e->reason);
        }
    }

    public function test_revoke_uses_revoke_endpoint_without_body(): void
    {
        Http::fake([
            '*' => Http::response(['status' => 'REVOKED'], 200),
        ]);

        app(ComposioClient::class)->revokeConnectedAccount('ca_revoke_me');

        Http::assertSent(fn ($request) => $request->method() === 'POST'
            && str_contains($request->url(), '/api/v3.1/connected_accounts/ca_revoke_me/revoke'));
    }

    public function test_delete_connected_account_omits_revoke_flag_by_default(): void
    {
        Http::fake([
            '*' => Http::response([], 200),
        ]);

        app(ComposioClient::class)->deleteConnectedAccount('ca_delete_me');

        // Tanpa revoke_on_delete: keputusan mencabut kredensial upstream tidak
        // boleh diambil implisit (ACC-03 §Disconnect).
        Http::assertSent(fn ($request) => $request->method() === 'DELETE'
            && ! str_contains($request->url(), 'revoke_on_delete'));
    }

    public function test_delete_connected_account_can_request_revoke(): void
    {
        Http::fake([
            '*' => Http::response([], 200),
        ]);

        app(ComposioClient::class)->deleteConnectedAccount('ca_delete_me', revokeOnDelete: true);

        Http::assertSent(fn ($request) => $request->method() === 'DELETE'
            && str_contains($request->url(), 'revoke_on_delete=true'));
    }

    public function test_connection_request_requires_api_key(): void
    {
        Config::set('services.composio.api_key', null);

        $this->expectException(ComposioConnectionException::class);
        $this->expectExceptionMessage('COMPOSIO_API_KEY belum dikonfigurasi');

        app(ComposioClient::class)->getConnectedAccount('ca_x');
    }

    public function test_connection_error_message_redacts_api_key(): void
    {
        Http::fake([
            '*' => Http::response(['error' => 'Bad key test_key_123 rejected'], 400),
        ]);

        try {
            app(ComposioClient::class)->getConnectedAccount('ca_x');
            $this->fail('Expected ComposioConnectionException.');
        } catch (ComposioConnectionException $e) {
            $this->assertStringNotContainsString('test_key_123', $e->getMessage());
            $this->assertStringContainsString('[REDACTED]', $e->getMessage());
        }
    }

    public function test_execution_and_connection_failures_use_distinct_exceptions(): void
    {
        Http::fake([
            '*' => Http::response(['successful' => false, 'error' => 'boom'], 200),
        ]);

        // Kegagalan eksekusi tool tetap ComposioExecutionException — kontrak
        // lama tidak berubah oleh ACC-03.
        $this->expectException(ComposioExecutionException::class);

        app(ComposioClient::class)->executeTool('INSTAGRAM_GET_USER_INFO', []);
    }
}
