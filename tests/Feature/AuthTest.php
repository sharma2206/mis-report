<?php

namespace Tests\Feature;

use App\Models\User;
use App\Repositories\UserRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

/**
 * AuthTest — covers the SPA session-based auth flow.
 *
 * The API uses Sanctum SPA cookie auth (no token returned on login).
 * Tests authenticate via actingAs() for all protected endpoints.
 */
class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_expired_password_cannot_access_protected_application_routes(): void
    {
        $user = User::factory()->create([
            'role' => 'admin',
            'password_changed_at' => now()->subDays(91),
        ]);

        $this->actingAs($user)
            ->getJson('/api/v1/branches')
            ->assertForbidden()
            ->assertJsonPath('code', 'PASSWORD_EXPIRED');
    }

    public function test_password_reset_token_is_single_use(): void
    {
        $user = User::factory()->create(['email' => 'reset@example.test']);
        $token = Password::broker()->createToken($user);
        $payload = [
            'email' => $user->email,
            'token' => $token,
            'password' => 'New-Secure-Password-2026!',
            'password_confirmation' => 'New-Secure-Password-2026!',
        ];

        $this->postJson('/api/v1/auth/reset-password', $payload)->assertOk();
        $this->postJson('/api/v1/auth/reset-password', $payload)->assertUnprocessable();
    }

    public function test_login_returns_user_for_valid_credentials(): void
    {
        $user = User::factory()->create([
            'email' => 'test@mis.local',
            'password' => 'secret123',
            'is_active' => true,
        ]);

        // Send Referer header so Sanctum's EnsureFrontendRequestsAreStateful
        // middleware treats this as a stateful (SPA) request and provides a session.
        $response = $this->withHeaders(['Referer' => config('app.url')])
            ->postJson('/api/v1/auth/login', [
                'email' => 'test@mis.local',
                'password' => 'secret123',
            ]);

        $response->assertOk()
            ->assertJsonStructure(['success', 'user' => ['id', 'name', 'email', 'role']])
            ->assertJsonPath('success', true)
            ->assertJsonPath('user.email', $user->email);
    }

    public function test_stateful_spa_login_persists_for_dashboard_and_logout_invalidates_session(): void
    {
        config()->set('sanctum.stateful', ['127.0.0.1:7000']);
        config()->set('session.driver', 'database');

        $user = User::factory()->create([
            'email' => 'stateful-admin@mis.local',
            'password' => 'secret123',
            'role' => 'admin',
            'is_active' => true,
            'password_changed_at' => now(),
        ]);
        $headers = [
            'Host' => '127.0.0.1:7000',
            'Origin' => 'http://127.0.0.1:7000',
            'Referer' => 'http://127.0.0.1:7000/login',
        ];

        $csrf = $this->withHeaders($headers)->withCredentials()
            ->get('/sanctum/csrf-cookie')
            ->assertNoContent()
            ->assertCookie('XSRF-TOKEN');

        $cookie = config('session.cookie');
        $this->withUnencryptedCookie($cookie, $csrf->getCookie($cookie, false)->getValue());
        $login = $this->withHeader('X-XSRF-TOKEN', $csrf->getCookie('XSRF-TOKEN', false)->getValue())
            ->postJson('/api/v1/auth/login', [
                'email' => $user->email,
                'password' => 'secret123',
            ])
            ->assertOk();

        $sessionId = $login->getCookie($cookie)->getValue();
        $this->assertDatabaseHas('sessions', ['id' => $sessionId, 'user_id' => $user->id]);
        $this->withUnencryptedCookie($cookie, $login->getCookie($cookie, false)->getValue());
        $this->withHeader('X-XSRF-TOKEN', $login->getCookie('XSRF-TOKEN', false)->getValue());
        $freshRequest = function () {
            app('auth')->forgetGuards()->shouldUse('web');
            app('session')->forgetDrivers();
            app()->forgetInstance('session.store');
        };
        $freshRequest();
        $this->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.id', $user->id);
        $freshRequest();
        $this->getJson('/api/v1/kpis')->assertOk();

        // The browser still has its cookie when the server-side session expires.
        $sessions = \Illuminate\Support\Facades\DB::table('sessions')->where('id', $sessionId);
        $snapshot = (array) $sessions->first();
        $sessions->update(['last_activity' => now()->subMinutes(config('session.lifetime') + 1)->timestamp]);
        $freshRequest();
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();

        // Session garbage collection can delete the expired row during the request.
        $snapshot['last_activity'] = now()->timestamp;
        \Illuminate\Support\Facades\DB::table('sessions')->updateOrInsert(['id' => $sessionId], $snapshot);
        $freshRequest();

        $this->withHeaders($headers)
            ->postJson('/api/v1/auth/logout')
            ->assertOk();

        // Start the assertion with a fresh guard, as a real subsequent HTTP
        // request would, rather than the test container's cached guard user.
        $freshRequest();

        $this->withHeaders($headers)
            ->getJson('/api/v1/kpis')
            ->assertUnauthorized();
    }

    public function test_password_history_is_saved_to_the_existing_table(): void
    {
        $user = User::factory()->create();

        app(UserRepository::class)->addPasswordHistory($user->id, 'hashed-password');

        $this->assertDatabaseHas('password_history', [
            'user_id' => $user->id,
            'password_hash' => 'hashed-password',
        ]);
    }

    public function test_login_fails_with_wrong_password(): void
    {
        User::factory()->create(['email' => 'test@mis.local', 'password' => 'correct']);

        $this->postJson('/api/v1/auth/login', ['email' => 'test@mis.local', 'password' => 'wrong'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);
    }

    public function test_login_fails_for_inactive_user(): void
    {
        User::factory()->create([
            'email' => 'inactive@mis.local',
            'password' => 'pass123',
            'is_active' => false,
        ]);

        $this->postJson('/api/v1/auth/login', ['email' => 'inactive@mis.local', 'password' => 'pass123'])
            ->assertUnprocessable();
    }

    public function test_login_locks_account_after_max_failed_attempts(): void
    {
        $user = User::factory()->create([
            'email' => 'brute@mis.local',
            'password' => 'correct_pass',
            'is_active' => true,
            'failed_login_attempts' => 0,
        ]);

        // Exhaust the 5-attempt threshold
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'wrong']);
        }

        $user->refresh();
        $this->assertNotNull($user->locked_at, 'Account should be locked after max failed attempts');
        $this->assertEquals(5, $user->failed_login_attempts);
    }

    public function test_locked_account_cannot_login(): void
    {
        User::factory()->create([
            'email' => 'locked@mis.local',
            'password' => 'secret123',
            'is_active' => true,
            'locked_at' => now(),
        ]);

        $this->postJson('/api/v1/auth/login', ['email' => 'locked@mis.local', 'password' => 'secret123'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);
    }

    public function test_logout_succeeds_for_authenticated_user(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        // Use token-based auth for test isolation (no session store needed).
        $token = $user->createToken('test')->plainTextToken;

        $this->withToken($token)->postJson('/api/v1/auth/logout')
            ->assertOk()
            ->assertJsonPath('success', true);

        // Access token should be revoked.
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_me_returns_authenticated_user(): void
    {
        $user = User::factory()->create(['is_active' => true]);

        $this->actingAs($user)->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.email', $user->email);
    }

    public function test_me_requires_authentication(): void
    {
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_admin_user_has_dashboard_access(): void
    {
        $user = User::factory()->create([
            'email' => 'admin@mis.local',
            'password' => 'secret123',
            'role' => 'admin',
            'is_active' => true,
        ]);

        $this->actingAs($user)->getJson('/api/v1/kpis')
            ->assertOk();
    }

    public function test_user_without_permission_is_forbidden(): void
    {
        $user = User::factory()->create([
            'email' => 'noperm@mis.local',
            'password' => 'secret123',
            'role' => 'custom',
            'is_active' => true,
        ]);

        $this->actingAs($user)->getJson('/api/v1/kpis')
            ->assertForbidden();
    }

    public function test_403_response_does_not_invalidate_authenticated_session(): void
    {
        // A viewer lacks users.view permission → receives 403.
        $user = User::factory()->create(['role' => 'viewer', 'is_active' => true]);

        $this->actingAs($user)->getJson('/api/v1/users')->assertForbidden();

        // The session is still valid — /auth/me should return 200.
        $this->actingAs($user)->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.email', $user->email);
    }

    public function test_admin_factory_assigns_explicit_rbac_permissions_without_wildcard(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->assertTrue($user->roles()->where('slug', 'system_administrator')->exists());
        $this->assertContains('system.admin', $user->getAllPermissions());
        $this->assertNotContains('*', $user->getAllPermissions());
    }

    public function test_legacy_manager_without_rbac_role_gets_manager_permissions(): void
    {
        $user = User::factory()->create(['role' => 'manager', 'is_active' => true]);
        $perms = $user->getAllPermissions();
        $this->assertContains('dashboard.view', $perms);
        $this->assertContains('financial.view', $perms);
        $this->assertNotContains('*', $perms);
    }

    public function test_failed_login_resets_on_successful_login(): void
    {
        $user = User::factory()->create([
            'email' => 'reset@mis.local',
            'password' => 'correct_pass',
            'is_active' => true,
            'failed_login_attempts' => 3,
        ]);

        $this->withHeaders(['Referer' => config('app.url')])
            ->postJson('/api/v1/auth/login', [
                'email' => 'reset@mis.local',
                'password' => 'correct_pass',
            ])
            ->assertOk();

        $this->assertSame(0, $user->fresh()->failed_login_attempts);
    }

    public function test_security_headers_allow_vite_dev_server_and_valid_permissions_policy(): void
    {
        $response = $this->get('/login');

        $csp = $response->headers->get('Content-Security-Policy');
        $this->assertNotNull($csp);
        $this->assertStringContainsString('http://localhost:5173', $csp);
        $this->assertStringContainsString('http://localhost:5174', $csp);

        $permissionsPolicy = $response->headers->get('Permissions-Policy');
        $this->assertNotNull($permissionsPolicy);
        $this->assertStringNotContainsString('interest-cohort', $permissionsPolicy);
    }
}
