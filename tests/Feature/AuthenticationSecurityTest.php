<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Tests\TestCase;

class AuthenticationSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        RateLimiter::clear($this->throttleKey('admin_test'));

        parent::tearDown();
    }

    public function test_login_page_renders_single_panel_with_password_toggle(): void
    {
        $response = $this->get(route('login'));

        $response->assertOk()
            ->assertSee('data-login-single-panel', false)
            ->assertSee('Masuk ke SIMKONTEN')
            ->assertSee('data-password-toggle', false)
            ->assertSee('aria-pressed="false"', false)
            ->assertDontSee('lg:grid-cols-2', false)
            ->assertDontSee('Susun Materi');
    }

    public function test_active_admin_can_login_and_session_is_regenerated(): void
    {
        $admin = $this->admin();
        $this->app['session']->start();
        $beforeLoginSessionId = $this->app['session']->getId();

        $this->post(route('login.store'), [
            'username' => $admin->username,
            'password' => 'password',
        ])->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticatedAs($admin);
        $this->assertNotSame($beforeLoginSessionId, $this->app['session']->getId());
    }

    public function test_inactive_admin_cannot_login(): void
    {
        $admin = $this->admin(['is_active' => false]);

        $this->from(route('login'))
            ->post(route('login.store'), ['username' => $admin->username, 'password' => 'password'])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('username');

        $this->assertGuest();
    }

    public function test_logout_invalidates_authenticated_session(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->post(route('logout'))
            ->assertRedirect(route('login'));

        $this->assertGuest();
        $this->get(route('admin.dashboard'))->assertRedirect(route('login'));
    }

    public function test_repeated_failed_login_attempts_are_throttled(): void
    {
        $this->admin();

        foreach (range(1, 5) as $attempt) {
            $this->from(route('login'))
                ->post(route('login.store'), ['username' => 'admin_test', 'password' => 'wrong-password'])
                ->assertRedirect(route('login'))
                ->assertSessionHasErrors('username');
        }

        $this->from(route('login'))
            ->post(route('login.store'), ['username' => 'admin_test', 'password' => 'wrong-password'])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('username');

        $this->assertTrue(RateLimiter::tooManyAttempts($this->throttleKey('admin_test'), 5));
    }

    public function test_successful_login_clears_prior_failed_attempts(): void
    {
        $admin = $this->admin();

        foreach (range(1, 4) as $attempt) {
            $this->post(route('login.store'), ['username' => $admin->username, 'password' => 'wrong-password']);
        }

        $this->post(route('login.store'), ['username' => $admin->username, 'password' => 'password'])
            ->assertRedirect(route('admin.dashboard'));

        $this->assertSame(0, RateLimiter::attempts($this->throttleKey($admin->username)));
    }

    private function admin(array $attributes = []): User
    {
        return User::factory()->create(array_merge([
            'username' => 'admin_test',
            'email' => 'admin@example.test',
            'password' => 'password',
            'is_active' => true,
        ], $attributes));
    }

    private function throttleKey(string $email): string
    {
        return Str::transliterate(Str::lower($email).'|127.0.0.1');
    }
}
