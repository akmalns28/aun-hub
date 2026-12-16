<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureKeycloakSession;
use App\Models\User;
use App\Services\Identity\Keycloak\KeycloakSessions;
use App\Services\Identity\RolePermissions;
use Database\Seeders\RolePermissionSeeder;
use Firebase\JWT\JWT;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use OpenSSLAsymmetricKey;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\WithEnvironmentVariable;
use RuntimeException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class KeycloakSessionTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const string HOME = 'https://hub.example.test/';

    private const string BASE_URL = 'https://sso.example.test';

    private const string ISSUER = self::BASE_URL.'/realms/aun-hub';

    private const string DISCOVERY = self::ISSUER.'/.well-known/openid-configuration';

    private const string PROTOCOL = self::ISSUER.'/protocol/openid-connect';

    private const string TOKEN = self::PROTOCOL.'/token';

    private const string LOGOUT = self::PROTOCOL.'/logout';

    private const string ID_TOKEN = 'original-id-token-fixture';

    private const string REFRESH_TOKEN = 'original-refresh-token-fixture';

    private const string SUBJECT = 'session-user-subject';

    private static ?OpenSSLAsymmetricKey $signingKey = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->freezeTime();
        config([
            'app.url' => self::HOME,
            'keycloak.base_url' => self::BASE_URL,
            'keycloak.realm' => 'aun-hub',
            'keycloak.issuer' => self::ISSUER,
            'keycloak.discovery_url' => self::DISCOVERY,
            'keycloak.client_id' => 'aun-hub',
            'keycloak.client_secret' => 'test-client-secret',
            'keycloak.redirect_uri' => self::HOME.'auth/keycloak/callback',
            'keycloak.post_logout_redirect_uri' => self::HOME,
            'keycloak.scopes' => ['openid'],
            'keycloak.connect_timeout' => 5,
            'keycloak.timeout' => 10,
            'keycloak.verify_ssl' => true,
            'keycloak.refresh_threshold' => 60,
        ]);
    }

    public function test_valid_session_displays_the_logout_form_without_contacting_keycloak(): void
    {
        $this->signIn();

        $this->get('/')->assertRedirect('/portal');
        $this->get('/portal')->assertOk()->assertSee('method="POST"', escape: false)
            ->assertSee(route('logout'))->assertSee('name="_token"', escape: false)
            ->assertSee('class="navbar-brand gap-2" href="'.route('portal').'"', false)
            ->assertSee('href="'.route('settings').'"', false)
            ->assertSee('Settings')->assertDontSee('Portal publik')
            ->assertDontSee('href="'.route('admin.dashboard').'"', false)
            ->assertDontSee('name="theme"', false)
            ->assertDontSee(self::ID_TOKEN)->assertDontSee(self::REFRESH_TOKEN);
        Http::assertNothingSent();
    }

    #[DataProvider('protectedPages')]
    public function test_guests_must_authenticate_to_open_protected_pages(string $route): void
    {
        $url = route($route);
        $this->getJson($url)->assertUnauthorized();
        $this->get($url)->assertRedirectToRoute('login')->assertSessionHas('url.intended', $url);
        Http::assertNothingSent();
    }

    public static function protectedPages(): array
    {
        return [['portal'], ['settings'], ['admin.dashboard']];
    }

    public function test_an_employee_cannot_open_admin_by_url_and_receives_safe_403_navigation(): void
    {
        $this->signIn();

        $this->get('/admin')->assertForbidden()->assertSeeText('Akses ditolak')
            ->assertSee('href="'.route('portal').'"', false)
            ->assertSee('action="'.route('logout').'"', false)
            ->assertSee('name="_token"', false)
            ->assertSee('aun-hub-theme')->assertDontSee('admin.access');
        $this->getJson('/admin')->assertForbidden()->assertDontSee('admin.access');
        $this->assertAuthenticated('web');
        Http::assertNothingSent();
    }

    #[DataProvider('administratorRoles')]
    public function test_an_administrator_sees_the_dashboard_and_only_implemented_navigation(string $role): void
    {
        [$user] = $this->signIn(role: $role);

        $this->get('/admin')->assertOk()->assertViewIs('admin.dashboard')
            ->assertSeeText($user->name)->assertSeeText($user->email)
            ->assertSee('href="'.route('portal').'"', false)
            ->assertSee('href="'.route('settings').'"', false)
            ->assertSee('href="'.route('admin.dashboard').'"', false)
            ->assertSee('aria-current="page"', false)
            ->assertSeeText('PT Ari Utsaha Nusantara')->assertSee('aun-hub-theme')
            ->assertDontSee('name="theme"', false)
            ->assertDontSeeText('Organization')->assertDontSeeText('Application Management')->assertDontSeeText('Segera');
        Http::assertNothingSent();
    }

    public static function administratorRoles(): array
    {
        return [[RolePermissions::DEPARTMENT_ADMIN], [RolePermissions::SUPER_ADMIN]];
    }

    public function test_admin_permission_alone_does_not_grant_portal_or_settings_access(): void
    {
        [$user] = $this->signIn(role: null);
        $user->givePermissionTo(Permission::create(['name' => 'admin.access']));

        $this->get('/admin')->assertOk()->assertSeeText('Dashboard administrasi')
            ->assertDontSee('href="'.route('portal').'"', false)
            ->assertDontSee('href="'.route('settings').'"', false);
        $this->get('/portal')->assertForbidden()->assertSee('href="'.route('admin.dashboard').'"', false);
        $this->getJson('/settings')->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_a_user_without_grants_reaches_a_403_without_a_redirect_loop_and_can_sign_out(): void
    {
        $this->signIn(role: null);
        $this->fakeProvider(includeLogout: false);

        $this->get('/')->assertRedirect('/portal');
        $this->get('/portal')->assertForbidden()->assertHeaderMissing('Location')
            ->assertSee('action="'.route('logout').'"', false)
            ->assertDontSee('href="'.route('home').'"', false);
        $this->getJson('/settings')->assertForbidden();
        $this->getJson('/admin')->assertForbidden();

        $logout = $this->post('/logout')->assertRedirect('/');
        $this->assertTerminated();
        $this->withCookie(config('session.cookie'), $logout->getCookie(config('session.cookie'))->getValue())
            ->get('/')->assertOk()->assertSeeText('Masuk dengan SSO');
    }

    public function test_revoking_settings_permission_removes_the_link_and_denies_direct_access(): void
    {
        $this->signIn();
        $this->get('/settings')->assertOk();
        Role::findByName(RolePermissions::EMPLOYEE, 'web')->revokePermissionTo('settings.manage');
        Auth::forgetGuards();

        $this->get('/portal')->assertOk()->assertDontSee('href="'.route('settings').'"', false);
        $this->get('/settings')->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_permission_and_role_revocations_apply_to_two_active_sessions(): void
    {
        [$user, $firstSession, $authTime] = $this->signIn(role: RolePermissions::DEPARTMENT_ADMIN);
        $secondSession = $this->openKeycloakSession($user, $authTime, 300, 1800);
        $this->assertNotSame($firstSession, $secondSession);

        foreach ([$firstSession, $secondSession] as $sessionId) {
            Auth::forgetGuards();
            $this->withCookie(config('session.cookie'), $sessionId)->get('/admin')->assertOk();
        }

        Role::findByName(RolePermissions::DEPARTMENT_ADMIN, 'web')->revokePermissionTo('admin.access');
        foreach ([$firstSession, $secondSession] as $sessionId) {
            Auth::forgetGuards();
            $this->withCookie(config('session.cookie'), $sessionId)->getJson('/admin')->assertForbidden();
            $this->get('/portal')->assertOk()->assertDontSee('href="'.route('admin.dashboard').'"', false);
        }

        $user->removeRole(RolePermissions::DEPARTMENT_ADMIN);
        foreach ([$firstSession, $secondSession] as $sessionId) {
            Auth::forgetGuards();
            $this->withCookie(config('session.cookie'), $sessionId)->getJson('/portal')->assertForbidden();
            $this->assertNotNull($this->record($sessionId)->first());
        }
        Http::assertNothingSent();
    }

    public function test_the_super_admin_role_cannot_bypass_missing_permissions_or_the_profile_policy(): void
    {
        [$user] = $this->signIn(role: RolePermissions::SUPER_ADMIN);
        $other = User::factory()->create();
        $this->assertTrue($user->can('viewProfile', $user));
        $this->assertTrue($user->can('user.view'));
        $this->assertFalse($user->can('viewProfile', $other));
        Role::findByName(RolePermissions::SUPER_ADMIN, 'web')->revokePermissionTo('admin.access');
        $this->getJson('/admin')->assertForbidden();
    }

    public function test_admin_permission_cannot_bypass_local_account_deactivation(): void
    {
        [$user] = $this->signIn(role: RolePermissions::SUPER_ADMIN);
        $user->forceFill(['is_active' => false])->save();

        $this->getJson('/admin')->assertUnauthorized();
        $this->assertTerminated();
        Http::assertNothingSent();
    }

    public function test_settings_uses_the_protected_layout_and_renders_all_theme_choices(): void
    {
        [$user] = $this->signIn();

        $this->get('/settings')->assertOk()->assertViewIs('settings')
            ->assertSee('<h1 class="page-title">Settings</h1>', false)
            ->assertSee('Appearance')->assertSee($user->name)
            ->assertSee('type="radio" name="theme" value="light"', false)
            ->assertSee('type="radio" name="theme" value="dark"', false)
            ->assertSee('type="radio" name="theme" value="system"', false)
            ->assertSee('data-theme-preference checked', false)
            ->assertSee('aria-current="page"', false)
            ->assertSee('class="navbar-brand gap-2" href="'.route('portal').'"', false)
            ->assertSee('PT Ari Utsaha Nusantara');
        Http::assertNothingSent();
    }

    public function test_settings_rejects_a_local_login_without_keycloak_session_data(): void
    {
        [, $sessionId] = $this->signIn();
        $this->record($sessionId)->delete();

        $this->getJson('/settings')->assertUnauthorized();
        $this->assertTerminated();
        Http::assertNothingSent();
    }

    #[DataProvider('permissionMiddleware')]
    public function test_permission_middleware_requires_a_valid_session_and_the_requested_grant(string $middleware, bool $grantRole): void
    {
        Route::middleware(['web', EnsureKeycloakSession::class, $middleware])
            ->get('/permission-test', fn () => response()->noContent());

        $this->getJson('/permission-test')->assertUnauthorized();
        [$user] = $this->signIn();
        $this->getJson('/permission-test')->assertForbidden()
            ->assertDontSee('fixture-reviewer')->assertDontSee('fixture.reports.view');

        if ($grantRole) {
            $user->assignRole(Role::create(['name' => 'fixture-reviewer']));
        } else {
            $user->givePermissionTo(Permission::create(['name' => 'fixture.reports.view']));
        }

        Auth::forgetGuards();
        $this->getJson('/permission-test')->assertNoContent();
        Http::assertNothingSent();
    }

    public static function permissionMiddleware(): array
    {
        return [
            'role' => ['role:fixture-reviewer,web', true],
            'permission' => ['permission:fixture.reports.view', false],
            'role or permission via role' => ['role_or_permission:fixture-reviewer|fixture.reports.view', true],
            'role or permission via permission' => ['role_or_permission:fixture-reviewer|fixture.reports.view', false],
        ];
    }

    public function test_a_locally_disabled_user_loses_access_even_with_the_required_role_and_permission(): void
    {
        Route::middleware(['web', EnsureKeycloakSession::class, 'role:fixture-reviewer', 'permission:fixture.reports.view'])
            ->get('/permission-test', fn () => response()->noContent());
        [$user] = $this->signIn();
        $role = Role::create(['name' => 'fixture-reviewer']);
        $role->givePermissionTo(Permission::create(['name' => 'fixture.reports.view']));
        $user->assignRole($role);

        $this->getJson('/permission-test')->assertNoContent();
        $user->forceFill(['is_active' => false])->save();
        Auth::forgetGuards();

        $this->getJson('/permission-test')->assertUnauthorized();
        $this->assertTerminated();
        Http::assertNothingSent();
    }

    public function test_original_authentication_time_limits_the_session_even_with_fresh_tokens(): void
    {
        $this->signIn(authAge: 28_799);
        $this->travel(1)->second();

        $this->get('/')->assertRedirect('/portal');
        $expired = $this->get('/portal')->assertRedirect('/')
            ->assertSessionHas('keycloak.auth_error', 'Sesi Anda berakhir. Silakan masuk kembali.');
        $this->assertTerminated();
        $this->withCookie(config('session.cookie'), $expired->getCookie(config('session.cookie'))->getValue())
            ->get('/')->assertOk()->assertSee('Sesi Anda berakhir. Silakan masuk kembali.')->assertSee('Masuk dengan SSO');
        Http::assertNothingSent();
    }

    #[DataProvider('damagedSessions')]
    public function test_missing_or_invalid_session_data_fails_closed(string $damage): void
    {
        [$user, $sessionId] = $this->signIn();

        match ($damage) {
            'missing' => $this->record($sessionId)->delete(),
            'unreadable' => $this->record($sessionId)->update(['payload' => 'invalid-ciphertext']),
            'different-user' => $this->record($sessionId)->update(['user_id' => User::factory()->create()->id]),
            'deleted-user' => $user->delete(),
        };

        $this->getJson('/portal')->assertUnauthorized();
        $this->assertTerminated();
        Http::assertNothingSent();
    }

    public static function damagedSessions(): array
    {
        return [['missing'], ['unreadable'], ['different-user'], ['deleted-user']];
    }

    public function test_refresh_rotates_tokens_preserves_the_original_deadline_and_avoids_extra_requests(): void
    {
        [$user, $sessionId, $authTime] = $this->signIn(accessLifetime: 45);
        $idToken = $this->signedToken(['auth_time' => $authTime]);
        $sequence = Http::sequence()
            ->push($this->tokenResponse(['id_token' => $idToken, 'refresh_token' => 'rotated-refresh-fixture']))
            ->push($this->tokenResponse());
        $this->fakeProvider([self::TOKEN => $sequence], signingKeys: true);

        $this->get('/portal')->assertOk()->assertDontSee($idToken);
        $record = $this->record($sessionId)->first();
        $state = $this->tokenState($sessionId);
        $this->assertSame($authTime + 28_800, $record->expires_at);
        $this->assertSame($authTime, $state['auth_time']);
        $this->assertSame($idToken, $state['id_token']);
        $this->assertSame('rotated-refresh-fixture', $state['refresh_token']);
        $this->assertArrayNotHasKey('access_token', $state);
        $this->assertStringNotContainsString('rotated-refresh-fixture', $record->payload);

        $this->get('/portal')->assertOk();
        $this->travel(250)->seconds();
        $this->get('/portal')->assertOk();

        $requests = Http::recorded(fn (Request $request): bool => $request->url() === self::TOKEN)->values();
        $this->assertCount(2, $requests);
        $this->assertSame(self::REFRESH_TOKEN, $requests[0][0]['refresh_token']);
        $this->assertSame('rotated-refresh-fixture', $requests[1][0]['refresh_token']);
        $this->assertSame('refresh_token', $requests[1][0]['grant_type']);
        $this->assertArrayNotHasKey('scope', $requests[1][0]->data());
        $this->assertSame('rotated-refresh-fixture', $this->tokenState($sessionId)['refresh_token']);
        $this->assertSame($idToken, $this->tokenState($sessionId)['id_token']);
        $this->assertTrue($user->fresh()->last_login_at->equalTo($user->last_login_at));
    }

    public function test_concurrent_refresh_reuses_valid_access_and_keeps_expired_requests_closed(): void
    {
        [, $sessionId] = $this->signIn(accessLifetime: 45);
        $lock = Cache::store('database')->lock('keycloak.session.refresh.'.hash('sha256', $sessionId), 50);
        $this->assertTrue($lock->get());

        try {
            $this->get('/portal')->assertOk();
            $this->travel(45)->seconds();
            $this->getJson('/portal')->assertServiceUnavailable()->assertHeader('Retry-After', '1');
            $this->assertNotNull($this->record($sessionId)->first());
            $this->assertAuthenticated('web');
            Http::assertNothingSent();
        } finally {
            $lock->release();
        }

        $this->fakeProvider([self::TOKEN => Http::response($this->tokenResponse())]);
        $this->get('/portal')->assertOk();
        $this->assertSame(1, $this->record($sessionId)->value('version'));
    }

    public function test_in_flight_refresh_cannot_recreate_a_deleted_session(): void
    {
        [, $sessionId] = $this->signIn(accessLifetime: 45);
        $this->fakeProvider([self::TOKEN => function () use ($sessionId) {
            $this->record($sessionId)->delete();

            return Http::response($this->tokenResponse(['refresh_token' => 'rotated-refresh-fixture']));
        }]);

        $this->getJson('/portal')->assertUnauthorized();
        $this->assertTerminated();
    }

    public function test_logout_can_finish_while_another_request_holds_the_refresh_lock(): void
    {
        config(['session.driver' => 'database']);
        [, $sessionId] = $this->signIn(accessLifetime: 45);
        $lock = Cache::store('database')->lock('keycloak.session.refresh.'.hash('sha256', $sessionId), 50);
        $this->assertTrue($lock->get());
        $this->fakeProvider(includeLogout: false);

        try {
            $this->post('/logout')->assertRedirect('/');
            $this->assertTerminated();
            $this->assertDatabaseMissing('sessions', ['id' => $sessionId]);
            Http::assertNotSent(fn (Request $request): bool => $request->url() === self::TOKEN);
        } finally {
            $lock->release();
        }
    }

    public function test_refresh_fails_closed_when_the_account_is_disabled_before_the_provider_replies(): void
    {
        [$user] = $this->signIn(accessLifetime: 45);
        $this->fakeProvider([self::TOKEN => function () use ($user) {
            $user->forceFill(['is_active' => false])->save();

            return Http::response($this->tokenResponse(['refresh_token' => 'rotated-refresh-fixture']));
        }]);

        $this->getJson('/portal')->assertUnauthorized();
        $this->assertFalse($user->fresh()->is_active);
        $this->assertTerminated();
    }

    public function test_refresh_cannot_extend_a_session_whose_absolute_deadline_passes_during_the_request(): void
    {
        $this->signIn(accessLifetime: 45, authAge: 28_799);
        $this->fakeProvider([self::TOKEN => function () {
            $this->travel(1)->second();

            return Http::response($this->tokenResponse());
        }]);

        $this->getJson('/portal')->assertUnauthorized();
        $this->assertTerminated();
    }

    public function test_an_authenticated_response_finishing_after_logout_keeps_the_old_session_and_cookies_retired(): void
    {
        [, $sessionId] = $this->signIn();
        $handler = session()->driver()->getHandler();

        Route::middleware(['web', EnsureKeycloakSession::class])->get('/session-finalization-test', function () use ($sessionId, $handler) {
            // The other request has finished invalidating both server-side records.
            $this->record($sessionId)->delete();
            $handler->destroy($sessionId);

            return response()->noContent();
        });

        $this->get('/session-finalization-test')->assertNoContent()
            ->assertCookieMissing(config('session.cookie'))->assertCookieMissing('XSRF-TOKEN');
        $this->assertSame('', $handler->read($sessionId));

        Auth::forgetGuards();
        $this->getJson('/portal')->assertUnauthorized();
        Http::assertNothingSent();
    }

    public function test_an_upstream_refresh_rejection_ends_local_access_without_polling_the_provider(): void
    {
        $this->signIn();
        $this->fakeProvider([self::TOKEN => Http::response(['error' => 'invalid_grant'], 400)]);

        $this->get('/portal')->assertOk();
        Http::assertNothingSent();

        $this->travel(240)->seconds();
        $this->getJson('/portal')->assertUnauthorized();
        $this->assertTerminated();
        Http::assertSent(fn (Request $request): bool => $request->url() === self::TOKEN && $request['grant_type'] === 'refresh_token');
    }

    public function test_refresh_token_expiration_ends_the_session_without_an_upstream_call(): void
    {
        $this->signIn(accessLifetime: 45, refreshLifetime: 1);
        $this->travel(1)->second();

        $this->getJson('/portal')->assertUnauthorized();
        $this->assertTerminated();
        Http::assertNothingSent();
    }

    #[DataProvider('failedRefreshes')]
    public function test_failed_refresh_is_redacted_and_terminates_the_session(string $failure): void
    {
        $this->signIn(accessLifetime: 45);
        $reply = match ($failure) {
            'invalid_grant' => Http::response(['error' => 'invalid_grant', 'error_description' => self::REFRESH_TOKEN], 400),
            'unavailable' => Http::failedConnection(self::REFRESH_TOKEN),
            'invalid-response' => Http::response($this->tokenResponse(['expires_in' => '300'])),
            'bad-id-token' => Http::response($this->tokenResponse(['id_token' => 'malformed-id-token-fixture'])),
            'wrong-subject' => Http::response($this->tokenResponse(['id_token' => $this->signedToken(['sub' => 'unexpected-user'])])),
            'wrong-nonce' => Http::response($this->tokenResponse(['id_token' => $this->signedToken(['nonce' => 'unexpected-nonce'])])),
            'wrong-auth-time' => Http::response($this->tokenResponse(['id_token' => $this->signedToken(['auth_time' => time() - 1])])),
        };
        $this->fakeProvider([self::TOKEN => $reply], signingKeys: str_starts_with($failure, 'wrong-'));

        $this->getJson('/portal')->assertUnauthorized()->assertDontSee(self::REFRESH_TOKEN)->assertDontSee(self::ID_TOKEN);
        $this->assertTerminated();
        $requests = Http::recorded()->count();
        $this->getJson('/portal')->assertUnauthorized();
        $this->assertSame($requests, Http::recorded()->count());
        Exceptions::assertNothingReported();
    }

    public static function failedRefreshes(): array
    {
        return [['invalid_grant'], ['unavailable'], ['invalid-response'], ['bad-id-token'], ['wrong-subject'], ['wrong-nonce'], ['wrong-auth-time']];
    }

    public function test_disabling_a_local_user_ends_the_session_without_an_upstream_call(): void
    {
        [$user] = $this->signIn(accessLifetime: 45);
        $user->forceFill(['is_active' => false])->save();

        $this->get('/portal')->assertRedirect('/')->assertSessionHas('keycloak.auth_error');
        $this->assertTerminated();
        Http::assertNothingSent();
    }

    #[WithEnvironmentVariable('APP_ENV', 'production')]
    public function test_get_logout_and_post_without_csrf_leave_the_session_untouched(): void
    {
        [, $sessionId] = $this->signIn();

        $this->get('/logout')->assertMethodNotAllowed();
        $this->post('/logout')->assertStatus(419);
        $this->assertNotNull($this->record($sessionId)->first());
        $this->get('/portal')->assertOk();
        Http::assertNothingSent();
    }

    #[WithEnvironmentVariable('APP_ENV', 'production')]
    public function test_logout_terminates_the_database_session_and_redirects_to_trusted_keycloak(): void
    {
        config(['session.driver' => 'database']);
        [, $sessionId] = $this->signIn();
        $csrf = session()->token();
        $this->fakeProvider();

        $response = $this->post('/logout', ['_token' => $csrf, 'post_logout_redirect_uri' => 'https://evil.example.test/'])
            ->assertStatus(303)->assertHeader('Referrer-Policy', 'no-referrer')->assertContent('');
        $this->assertTerminated();
        $this->assertDatabaseMissing('sessions', ['id' => $sessionId]);
        $this->assertNotSame($csrf, session()->token());
        $this->assertStringNotContainsString(self::ID_TOKEN, implode(';', $response->headers->all('set-cookie')));
        $this->assertStringNotContainsString(self::REFRESH_TOKEN, serialize(session()->all()));

        $location = $response->headers->get('Location');
        $this->assertStringStartsWith(self::LOGOUT.'?', $location);
        parse_str(parse_url($location, PHP_URL_QUERY), $parameters);
        $this->assertSame(self::ID_TOKEN, $parameters['id_token_hint']);
        $this->assertSame(self::HOME, $parameters['post_logout_redirect_uri']);
        $this->assertStringNotContainsString(self::REFRESH_TOKEN, $location);
        $newSession = $response->getCookie(config('session.cookie'))->getValue();
        $this->assertNotSame($sessionId, $newSession);

        $this->withCookie(config('session.cookie'), $newSession);
        $this->get('/?state=incorrect')->assertRedirect('/')->assertSessionHas('keycloak.logout_state');
        $this->get('/?state='.$parameters['state'])->assertRedirect('/')->assertSessionMissing('keycloak.logout_state');
        $this->assertStringNotContainsString($parameters['state'], serialize(session()->all()));
        $this->get('/')->assertOk()->assertSee('Masuk dengan SSO');
    }

    #[DataProvider('unsafeLogoutTargets')]
    public function test_logout_is_local_with_unavailable_or_unsafe_provider_metadata(string $failure): void
    {
        $this->signIn();

        match ($failure) {
            'untrusted-return' => config(['keycloak.post_logout_redirect_uri' => 'https://evil.example.test/']),
            'untrusted-endpoint' => $this->fakeProvider(metadata: ['end_session_endpoint' => 'https://evil.example.test/logout']),
            'missing-endpoint' => $this->fakeProvider(includeLogout: false),
            'unavailable' => Http::fake([self::DISCOVERY => Http::failedConnection()]),
        };

        $this->post('/logout')->assertRedirect('/')->assertContent('');
        $this->assertTerminated();
        if ($failure === 'untrusted-return') {
            Http::assertNothingSent();
        }
    }

    public static function unsafeLogoutTargets(): array
    {
        return [['untrusted-return'], ['untrusted-endpoint'], ['missing-endpoint'], ['unavailable']];
    }

    public function test_legacy_remember_cookie_cannot_authenticate_and_public_routes_do_not_refresh(): void
    {
        $legacy = User::factory()->create();
        $legacy->forceFill(['remember_token' => 'legacy-remember-token'])->save();

        $this->withCookie(Auth::guard('web')->getRecallerName(), $legacy->id.'|legacy-remember-token|fixture')
            ->get('/')->assertOk()->assertSee('Masuk dengan SSO');
        $this->getJson('/portal')->assertUnauthorized();
        $this->assertGuest('web');

        $this->signIn(accessLifetime: 45);
        $this->get('/')->assertRedirect('/portal');
        Http::assertNothingSent();
    }

    /**
     * @return array{User, string, int}
     */
    private function signIn(int $accessLifetime = 300, int $refreshLifetime = 1800, int $authAge = 60, ?string $role = RolePermissions::EMPLOYEE): array
    {
        $user = User::factory()->create(['keycloak_sub' => self::SUBJECT, 'last_login_at' => now()]);
        if ($role !== null) {
            $this->artisan('db:seed', ['--class' => RolePermissionSeeder::class, '--force' => true])->assertSuccessful();
            $user->assignRole($role);
        }

        $authTime = now()->timestamp - $authAge;
        $sessionId = $this->openKeycloakSession($user, $authTime, $accessLifetime, $refreshLifetime);

        return [$user, $sessionId, $authTime];
    }

    private function openKeycloakSession(User $user, int $authTime, int $accessLifetime, int $refreshLifetime): string
    {
        $session = session()->driver();
        $session->migrate();
        $this->withSession([Auth::guard('web')->getName() => $user->id]);
        $session->save();
        $sessionId = $session->getId();
        $this->withCookie(config('session.cookie'), $sessionId)->withCredentials();
        $now = now()->timestamp;
        app(KeycloakSessions::class)->start($sessionId, $user, [
            'id_token' => self::ID_TOKEN,
            'refresh_token' => self::REFRESH_TOKEN,
            'access_expires_at' => $now + $accessLifetime,
            'refresh_at' => $now + $accessLifetime - 60,
            'refresh_expires_at' => $now + $refreshLifetime,
            'claims' => ['iss' => self::ISSUER, 'sub' => self::SUBJECT, 'nonce' => 'original-nonce', 'auth_time' => $authTime, 'iat' => $now - 1, 'exp' => $now + 300],
        ]);

        return $sessionId;
    }

    private function record(string $sessionId): Builder
    {
        return DB::table('keycloak_sessions')->where('session_key', hash('sha256', $sessionId));
    }

    private function tokenState(string $sessionId): array
    {
        return json_decode(Crypt::decryptString($this->record($sessionId)->value('payload')), true, flags: JSON_THROW_ON_ERROR);
    }

    private function assertTerminated(): void
    {
        $this->assertDatabaseCount('keycloak_sessions', 0);
        $this->assertGuest('web');
    }

    private function fakeProvider(array $fakes = [], array $metadata = [], bool $signingKeys = false, bool $includeLogout = true): void
    {
        $metadata += [
            'issuer' => self::ISSUER,
            'authorization_endpoint' => self::PROTOCOL.'/auth',
            'token_endpoint' => self::TOKEN,
            'userinfo_endpoint' => self::PROTOCOL.'/userinfo',
            'jwks_uri' => self::PROTOCOL.'/certs',
            'response_types_supported' => ['code'],
            'code_challenge_methods_supported' => ['S256'],
        ];
        if ($includeLogout) {
            $metadata += ['end_session_endpoint' => self::LOGOUT];
        }

        if ($signingKeys) {
            $rsa = openssl_pkey_get_details($this->signingKey())['rsa'];
            $fakes[self::PROTOCOL.'/certs'] = Http::response(['keys' => [[
                'kid' => 'session-key', 'kty' => 'RSA', 'alg' => 'RS256',
                'n' => JWT::urlsafeB64Encode($rsa['n']), 'e' => JWT::urlsafeB64Encode($rsa['e']),
            ]]]);
        }

        Http::fake($fakes + [self::DISCOVERY => Http::response($metadata)]);
    }

    private function tokenResponse(array $overrides = []): array
    {
        return $overrides + [
            'access_token' => 'refreshed-access-fixture', 'token_type' => 'Bearer',
            'expires_in' => 300, 'refresh_expires_in' => 1800,
        ];
    }

    private function signedToken(array $claims): string
    {
        return JWT::encode($claims + [
            'iss' => self::ISSUER, 'sub' => self::SUBJECT, 'aud' => 'aun-hub', 'iat' => time(), 'exp' => time() + 300,
        ], $this->signingKey(), 'RS256', 'session-key');
    }

    private function signingKey(): OpenSSLAsymmetricKey
    {
        if (self::$signingKey !== null) {
            return self::$signingKey;
        }

        $config = tempnam(sys_get_temp_dir(), 'aun-session-jwt-');
        if ($config === false) {
            throw new RuntimeException('Could not create an OpenSSL configuration.');
        }

        try {
            file_put_contents($config, "[ req ]\ndistinguished_name = dn\n[ dn ]\n");
            $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA, 'config' => $config]);
        } finally {
            unlink($config);
        }

        return self::$signingKey = $key ?: throw new RuntimeException('Could not generate a test signing key.');
    }
}
