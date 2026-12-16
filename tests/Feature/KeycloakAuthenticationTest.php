<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Identity\Keycloak\KeycloakOidcClient;
use App\Services\Identity\RolePermissions;
use Database\Seeders\RolePermissionSeeder;
use Firebase\JWT\JWT;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use OpenSSLAsymmetricKey;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class KeycloakAuthenticationTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const string BASE_URL = 'https://sso.example.test';

    private const string ISSUER = self::BASE_URL.'/realms/aun-hub';

    private const string DISCOVERY = self::ISSUER.'/.well-known/openid-configuration';

    private const string AUTHORIZE = self::ISSUER.'/protocol/openid-connect/auth';

    private const string TOKEN = self::ISSUER.'/protocol/openid-connect/token';

    private const string JWKS = self::ISSUER.'/protocol/openid-connect/certs';

    private const string CALLBACK = 'https://hub.example.test/auth/keycloak/callback';

    private const string CLIENT_ID = 'aun-hub';

    private const string CLIENT_SECRET = 'client-secret-fixture-only';

    private const string ACCESS_TOKEN = 'access-token-fixture-only';

    private const string REFRESH_TOKEN = 'refresh-token-fixture-only';

    /** @var array<string, OpenSSLAsymmetricKey> */
    private static array $keys = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed(RolePermissionSeeder::class);
        config([
            'app.url' => 'https://hub.example.test',
            'keycloak' => [
                'base_url' => self::BASE_URL,
                'realm' => 'aun-hub',
                'issuer' => self::ISSUER,
                'discovery_url' => self::DISCOVERY,
                'client_id' => self::CLIENT_ID,
                'client_secret' => self::CLIENT_SECRET,
                'redirect_uri' => self::CALLBACK,
                'post_logout_redirect_uri' => 'https://hub.example.test/',
                'scopes' => ['openid', 'offline_access'],
                'connect_timeout' => 5,
                'timeout' => 10,
                'verify_ssl' => true,
            ],
        ]);
    }

    public function test_guests_see_the_sso_button_and_are_redirected_from_the_portal_to_login(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('Masuk dengan SSO')
            ->assertSee(route('login'))
            ->assertSee('class="navbar-brand gap-2" href="'.route('home').'"', false)
            ->assertDontSee('type="password"', escape: false);

        $this->get('/portal')->assertRedirectToRoute('login');
        Http::assertNothingSent();
    }

    public function test_authenticated_users_are_redirected_from_login_without_contacting_keycloak(): void
    {
        $this->actingAs(User::factory()->create(), 'web')->get('/login')->assertRedirect('/portal');

        Http::assertNothingSent();
    }

    public function test_login_redirects_to_the_trusted_authorization_endpoint_with_fresh_state_nonce_and_pkce(): void
    {
        $this->fakeProvider();

        $first = $this->beginLogin();
        $second = $this->beginLogin();

        foreach ([$first, $second] as $attempt) {
            $this->assertSame('code', $attempt['response_type']);
            $this->assertSame(self::CLIENT_ID, $attempt['client_id']);
            $this->assertSame(self::CALLBACK, $attempt['redirect_uri']);
            $this->assertSame('openid profile email', $attempt['scope']);
            $this->assertSame('28800', $attempt['max_age']);
            $this->assertSame('S256', $attempt['code_challenge_method']);
            $this->assertMatchesRegularExpression('/\A[A-Za-z0-9]{64}\z/', $attempt['state']);
            $this->assertMatchesRegularExpression('/\A[A-Za-z0-9]{64}\z/', $attempt['nonce']);
            $this->assertMatchesRegularExpression('/\A[A-Za-z0-9_-]{43}\z/', $attempt['code_challenge']);
            $this->assertArrayNotHasKey('code_verifier', $attempt);
            $this->assertArrayNotHasKey('client_secret', $attempt);
        }

        $this->assertSame($first['session_id'], $second['session_id']);
        $this->assertNotSame($first['state'], $second['state']);
        $this->assertNotSame($first['nonce'], $second['nonce']);
        $this->assertNotSame($first['code_challenge'], $second['code_challenge']);
    }

    public function test_login_requests_are_rate_limited(): void
    {
        $this->fakeProvider();

        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->get('/login')->assertRedirect();
        }

        $this->get('/login')->assertTooManyRequests();
    }

    public function test_successful_callback_rotates_the_session_and_signs_in_the_synchronized_user(): void
    {
        $superAdmin = Role::findByName(RolePermissions::SUPER_ADMIN, RolePermissions::GUARD);
        $departmentAdmin = Role::findByName(RolePermissions::DEPARTMENT_ADMIN, RolePermissions::GUARD);
        $legacy = User::factory()->create([
            'keycloak_issuer' => null,
            'keycloak_sub' => null,
            'email' => 'employee@example.test',
        ]);
        $this->fakeProvider();
        $attempt = $this->beginLogin();
        $idToken = $this->signedToken($attempt['nonce'], [
            'realm_access' => ['roles' => [$superAdmin->name]],
            'resource_access' => [self::CLIENT_ID => ['roles' => [$departmentAdmin->name]]],
        ]);
        $this->fakeToken($idToken);

        $response = $this->sendCallback($attempt)
            ->assertRedirect('/portal')
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertDontSee($idToken);
        $newSession = $response->getCookie(config('session.cookie'))->getValue();
        $user = User::query()->where('keycloak_sub', 'sso-subject')->sole();

        $this->assertNotSame($attempt['session_id'], $newSession);
        $this->assertAuthenticatedAs($user, 'web');
        $this->assertFalse($user->is($legacy));
        $this->assertNull($legacy->fresh()->keycloak_sub);
        $this->assertNotNull($user->last_login_at);
        $this->assertNotNull($user->last_synced_at);
        $this->assertNotNull($user->email_verified_at);
        $this->assertSame('Team <Example>', $user->name);
        $this->assertDatabaseCount('users', 2);
        $this->assertSame(['employee'], $user->getRoleNames()->all());
        $this->assertNotNull($user->employee_role_initialized_at);
        $this->assertDatabaseCount('model_has_roles', 1);
        $this->assertDatabaseCount('model_has_permissions', 0);

        $record = DB::table('keycloak_sessions')->where('session_key', hash('sha256', $newSession))->first();
        $this->assertSame($user->getKey(), $record->user_id);
        $tokens = json_decode(Crypt::decryptString($record->payload), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame($idToken, $tokens['id_token']);
        $this->assertSame(self::REFRESH_TOKEN, $tokens['refresh_token']);
        $this->assertSame($tokens['auth_time'] + 28_800, $record->expires_at);
        $this->assertArrayNotHasKey('access_token', $tokens);
        $this->assertStringNotContainsString($idToken, serialize(session()->all()));
        $this->assertStringNotContainsString(self::ACCESS_TOKEN, serialize(session()->all()));
        $this->assertStringNotContainsString(self::REFRESH_TOKEN, serialize(session()->all()));
        $this->assertStringNotContainsString('code-fixture-only', serialize(session()->all()));
        $this->assertStringNotContainsString($attempt['state'], serialize(session()->all()));
        $this->assertStringNotContainsString($record->payload, implode(';', $response->headers->all('set-cookie')));

        Http::assertSent(function (Request $request) use ($attempt): bool {
            if ($request->url() !== self::TOKEN) {
                return false;
            }

            $verifier = $request['code_verifier'];
            $this->assertMatchesRegularExpression('/\A[A-Za-z0-9._~-]{43,128}\z/', $verifier);
            $this->assertSame($attempt['code_challenge'], JWT::urlsafeB64Encode(hash('sha256', $verifier, binary: true)));

            return $request->method() === 'POST' && $request['grant_type'] === 'authorization_code'
                && $request['code'] === 'code-fixture-only'
                && $request['redirect_uri'] === self::CALLBACK
                && $request->hasHeader('Authorization', 'Basic '.base64_encode(self::CLIENT_ID.':'.self::CLIENT_SECRET));
        });

        Auth::forgetGuards();
        $this->withCookie(config('session.cookie'), $newSession)->get('/portal')->assertOk()
            ->assertSee('Team <Example>')
            ->assertSee('employee@example.test')
            ->assertDontSee('Team <Example>', escape: false)
            ->assertDontSee('Rani Adikara')
            ->assertDontSee('My Division')
            ->assertDontSee('Administrasi')
            ->assertDontSee($idToken)
            ->assertDontSee($record->payload)
            ->assertDontSee(self::CLIENT_SECRET)
            ->assertDontSee(self::ACCESS_TOKEN)
            ->assertDontSee(self::REFRESH_TOKEN);
    }

    public function test_missing_invalid_or_cross_session_state_is_rejected_before_token_exchange(): void
    {
        $this->fakeProvider();
        $attempt = $this->beginLogin();

        $this->sendCallback($attempt, ['state' => null])->assertRedirect('/');
        $this->sendCallback($attempt, ['state' => str_repeat('X', 64)])->assertRedirect('/');
        $this->withCookie(config('session.cookie'), str_repeat('Y', 40));
        $this->sendCallback($attempt)->assertRedirect('/');

        $this->assertGuest('web');
        $this->assertDatabaseCount('users', 0);
        Http::assertNotSent(fn (Request $request): bool => $request->url() === self::TOKEN);
    }

    public function test_expired_state_is_rejected_before_token_exchange(): void
    {
        $this->fakeProvider();
        $attempt = $this->beginLogin();
        $this->travel(5)->minutes();

        $this->sendCallback($attempt)->assertRedirect('/');

        $this->assertGuest('web');
        Http::assertNotSent(fn (Request $request): bool => $request->url() === self::TOKEN);
    }

    public function test_a_claimed_callback_cannot_be_replayed_even_when_token_exchange_fails(): void
    {
        $this->fakeProvider();
        $attempt = $this->beginLogin();
        Http::fake([self::TOKEN => Http::response(['error' => 'invalid_grant'], 400)]);

        $this->sendCallback($attempt)->assertRedirect('/');
        $this->sendCallback($attempt)->assertRedirect('/');

        $this->assertGuest('web');
        $this->assertDatabaseCount('users', 0);
        $this->assertCount(1, Http::recorded(fn (Request $request): bool => $request->url() === self::TOKEN));
    }

    public function test_parallel_login_attempts_are_independent_and_completion_closes_the_original_session(): void
    {
        $this->fakeProvider();
        $first = $this->beginLogin();
        $second = $this->beginLogin();
        $third = $this->beginLogin();

        $this->sendCallback($first, ['code' => null, 'error' => 'access_denied'])->assertRedirect('/');
        $this->fakeToken($this->signedToken($second['nonce']));
        $this->sendCallback($second)->assertRedirect('/portal');

        session()->flush();
        Auth::forgetGuards();
        $this->withCookie(config('session.cookie'), $third['session_id']);
        $this->sendCallback($third)->assertRedirect('/')
            ->assertCookieMissing(config('session.cookie'))
            ->assertCookieMissing('XSRF-TOKEN');

        $this->assertDatabaseCount('users', 1);
        $this->assertCount(1, Http::recorded(fn (Request $request): bool => $request->url() === self::TOKEN));
    }

    /**
     * @return array<string, array{array<string, mixed>, 1?: string, 2?: string}>
     */
    public static function rejectedTokens(): array
    {
        return [
            'wrong signature' => [[], 'rotated'],
            'wrong issuer' => [['iss' => self::ISSUER.'/other']],
            'wrong audience' => [['aud' => 'unrelated-client']],
            'wrong nonce' => [['nonce' => 'unrelated-nonce']],
            'expired' => [['exp' => 1]],
            'missing expiration' => [['exp' => null]],
            'missing issue time' => [['iat' => null]],
            'missing authentication time' => [['auth_time' => null]],
            'expired authentication time' => [['auth_time' => 1]],
            'authentication after issuance' => [['auth_time' => PHP_INT_MAX]],
            'future issue time with valid not-before' => [['iat' => PHP_INT_MAX - 1, 'exp' => PHP_INT_MAX, 'nbf' => 1]],
            'future not-before' => [['nbf' => PHP_INT_MAX]],
            'explicit null not-before' => [['nbf' => null]],
            'missing subject' => [['sub' => null]],
            'multiple audiences without azp' => [['aud' => [self::CLIENT_ID, 'other-client']]],
            'multiple audiences with wrong azp' => [['aud' => [self::CLIENT_ID, 'other-client'], 'azp' => 'other-client']],
            'untrusted additional audience' => [['aud' => [self::CLIENT_ID, 'other-client'], 'azp' => self::CLIENT_ID]],
            'wrong azp with one audience' => [['azp' => 'other-client']],
            'symmetric algorithm' => [[], 'original', 'HS256'],
            'unsigned token' => [[], 'original', 'none'],
        ];
    }

    #[DataProvider('rejectedTokens')]
    public function test_invalid_id_tokens_cannot_authenticate_or_synchronize_users(array $claims, string $key = 'original', string $algorithm = 'RS256'): void
    {
        $this->fakeProvider();
        $attempt = $this->beginLogin();
        $token = $this->signedToken($attempt['nonce'], $claims, $key, algorithm: $algorithm);
        $this->fakeToken($token);

        $this->sendCallback($attempt)->assertRedirect('/');

        $this->assertGuest('web');
        $this->assertDatabaseCount('users', 0);
        $this->assertNull(session('keycloak.id_token_hint'));
    }

    public function test_unknown_key_id_refreshes_the_jwks_for_signing_key_rotation(): void
    {
        $this->fakeProvider([
            self::JWKS => Http::sequence()
                ->push(['keys' => [$this->jwk('original')]])
                ->push(['keys' => [$this->jwk('rotated')]]),
        ]);
        $attempt = $this->beginLogin();
        Http::fake([self::TOKEN => Http::sequence()
            ->push($this->tokenResponse($this->signedToken('initial-nonce')))
            ->push($this->tokenResponse($this->signedToken($attempt['nonce'], key: 'rotated', kid: 'rotated'))),
        ]);

        app(KeycloakOidcClient::class)->exchange('initial-code', ['nonce' => 'initial-nonce', 'verifier' => 'initial-verifier']);

        $this->sendCallback($attempt)->assertRedirect('/portal');

        $this->assertAuthenticated('web');
        $this->assertCount(2, Http::recorded(fn (Request $request): bool => $request->url() === self::JWKS));
    }

    public function test_published_encryption_keys_are_not_trusted_for_id_token_signing(): void
    {
        $this->fakeProvider([self::JWKS => Http::response(['keys' => [array_replace($this->jwk('original'), ['use' => 'enc'])]])]);
        $attempt = $this->beginLogin();
        $this->fakeToken($this->signedToken($attempt['nonce']));

        $this->sendCallback($attempt)->assertRedirect('/');

        $this->assertGuest('web');
        $this->assertDatabaseCount('users', 0);
    }

    public function test_a_disabled_local_identity_stays_disabled_and_cannot_start_a_session(): void
    {
        $user = User::factory()->create([
            'keycloak_issuer' => self::ISSUER,
            'keycloak_sub' => 'sso-subject',
            'is_active' => false,
        ]);
        $this->fakeProvider();
        $attempt = $this->beginLogin();
        $this->fakeToken($this->signedToken($attempt['nonce']));

        $this->sendCallback($attempt)->assertRedirect('/')
            ->assertSessionHas('keycloak.auth_error', 'Akun Anda tidak aktif. Hubungi administrator.');

        $this->assertGuest('web');
        $this->assertFalse($user->fresh()->is_active);
        $this->assertNull($user->fresh()->last_login_at);
    }

    public function test_a_first_login_fails_closed_when_employee_role_has_not_been_seeded(): void
    {
        Role::findByName(RolePermissions::EMPLOYEE, RolePermissions::GUARD)->delete();
        $this->fakeProvider();
        $attempt = $this->beginLogin();
        $this->fakeToken($this->signedToken($attempt['nonce']));

        $this->sendCallback($attempt)->assertRedirect('/')->assertSessionHas('keycloak.auth_error', 'Masuk dengan SSO gagal. Silakan coba lagi.');

        $this->assertGuest('web');
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('model_has_roles', 0);
        $this->assertDatabaseCount('keycloak_sessions', 0);
    }

    public function test_a_transaction_expiring_during_token_exchange_cannot_establish_a_session(): void
    {
        $this->fakeProvider();
        $attempt = $this->beginLogin();
        $idToken = $this->signedToken($attempt['nonce']);
        Http::fake([self::TOKEN => function () use ($idToken) {
            $this->travel(5)->minutes();

            return Http::response($this->tokenResponse($idToken));
        }]);

        $this->sendCallback($attempt)->assertRedirect('/');

        $this->assertGuest('web');
        $this->assertDatabaseCount('users', 0);
    }

    public function test_an_already_authenticated_user_who_has_been_disabled_cannot_access_the_portal(): void
    {
        $this->actingAs(User::factory()->create(['is_active' => false]), 'web')
            ->get('/portal')->assertRedirect('/')->assertSessionHas('keycloak.auth_error', 'Akun Anda tidak aktif. Hubungi administrator.');

        $this->assertGuest('web');
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function intendedUrls(): array
    {
        return [
            'safe relative' => ['/portal?tab=profile', '/portal?tab=profile'],
            'safe absolute' => ['https://hub.example.test/portal?tab=profile', '/portal?tab=profile'],
            'external' => ['https://evil.example.test/portal', '/portal'],
            'protocol relative' => ['//evil.example.test/portal', '/portal'],
            'encoded slashes' => ['/%2f%2fevil.example.test/portal', '/portal'],
            'encoded backslash' => ['/%5cevil.example.test/portal', '/portal'],
            'external port' => ['https://hub.example.test:444/portal', '/portal'],
            'callback loop' => ['/auth/keycloak/callback?code=old', '/portal'],
        ];
    }

    #[DataProvider('intendedUrls')]
    public function test_only_safe_internal_intended_destinations_are_used(string $intended, string $destination): void
    {
        $this->fakeProvider();
        $this->withSession(['url.intended' => $intended]);
        $attempt = $this->beginLogin();
        $this->fakeToken($this->signedToken($attempt['nonce']));

        $this->sendCallback($attempt)->assertRedirect($destination)
            ->assertSessionMissing('url.intended');
    }

    public function test_discovery_unavailability_displays_a_safe_toast_message(): void
    {
        Http::fake([self::DISCOVERY => Http::failedConnection('private-provider-diagnostic')]);

        $this->get('/login')->assertRedirect('/')->assertDontSee('private-provider-diagnostic');
        $this->get('/')->assertOk()->assertSee('data-auth-error', escape: false)
            ->assertSee('Masuk dengan SSO gagal. Silakan coba lagi.')
            ->assertDontSee('private-provider-diagnostic');

        Exceptions::assertNothingReported();
    }

    public function test_token_errors_and_sensitive_callback_data_are_redacted(): void
    {
        $this->fakeProvider();
        $attempt = $this->beginLogin();
        Http::fake([self::TOKEN => Http::response([
            'error' => 'invalid_grant',
            'error_description' => self::CLIENT_SECRET.' code-fixture-only',
        ], 400)]);

        $this->sendCallback($attempt)->assertRedirect('/')
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertDontSee(self::CLIENT_SECRET)
            ->assertDontSee('code-fixture-only');
        $this->get('/')->assertOk()->assertDontSee(self::CLIENT_SECRET)->assertDontSee('code-fixture-only');
        $this->assertGuest('web');
        Exceptions::assertNothingReported();
    }

    public function test_provider_authorization_errors_consume_state_and_do_not_expose_error_details(): void
    {
        $this->fakeProvider();
        $attempt = $this->beginLogin();

        $this->sendCallback($attempt, ['error' => 'access_denied', 'error_description' => 'private-error-details'])
            ->assertRedirect('/')->assertDontSee('private-error-details');
        $this->sendCallback($attempt)->assertRedirect('/');

        Http::assertNotSent(fn (Request $request): bool => $request->url() === self::TOKEN);
    }

    public function test_cookie_based_sessions_are_rejected_before_discovery(): void
    {
        config(['session.driver' => 'cookie']);

        $this->get('/login')->assertRedirect('/');

        Http::assertNothingSent();
    }

    private function fakeProvider(array $overrides = []): void
    {
        Http::fake($overrides + [
            self::DISCOVERY => Http::response([
                'issuer' => self::ISSUER,
                'authorization_endpoint' => self::AUTHORIZE,
                'token_endpoint' => self::TOKEN,
                'userinfo_endpoint' => self::ISSUER.'/protocol/openid-connect/userinfo',
                'jwks_uri' => self::JWKS,
                'response_types_supported' => ['code'],
                'grant_types_supported' => ['authorization_code'],
                'code_challenge_methods_supported' => ['S256'],
            ]),
            self::JWKS => Http::response(['keys' => [$this->jwk('original')]]),
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function beginLogin(): array
    {
        $response = $this->get('/login')->assertRedirect()->assertHeader('Referrer-Policy', 'no-referrer');
        $location = $response->headers->get('Location');
        $this->assertStringStartsWith(self::AUTHORIZE.'?', $location);
        parse_str(parse_url($location, PHP_URL_QUERY), $parameters);
        $sessionId = $response->getCookie(config('session.cookie'))->getValue();
        $this->withCookie(config('session.cookie'), $sessionId);

        return $parameters + ['session_id' => $sessionId];
    }

    private function sendCallback(array $transaction, array $overrides = []): TestResponse
    {
        $query = http_build_query($overrides + [
            'state' => $transaction['state'],
            'code' => 'code-fixture-only',
            'iss' => self::ISSUER,
        ]);

        return $this->get('/auth/keycloak/callback?'.$query);
    }

    private function fakeToken(string $idToken): void
    {
        Http::fake([self::TOKEN => Http::response($this->tokenResponse($idToken))]);
    }

    /**
     * @return array<string, int|string>
     */
    private function tokenResponse(string $idToken): array
    {
        return [
            'id_token' => $idToken,
            'access_token' => self::ACCESS_TOKEN,
            'refresh_token' => self::REFRESH_TOKEN,
            'token_type' => 'Bearer',
            'expires_in' => 300,
            'refresh_expires_in' => 1800,
        ];
    }

    private function signedToken(string $nonce, array $claims = [], string $key = 'original', string $kid = 'original', string $algorithm = 'RS256'): string
    {
        $payload = $claims + [
            'iss' => self::ISSUER,
            'aud' => self::CLIENT_ID,
            'azp' => self::CLIENT_ID,
            'iat' => time() - 1,
            'auth_time' => time() - 5,
            'exp' => time() + 120,
            'nonce' => $nonce,
            'sub' => 'sso-subject',
            'name' => 'Team <Example>',
            'email' => 'employee@example.test',
            'email_verified' => true,
        ];

        if ($algorithm === 'none') {
            $header = JWT::urlsafeB64Encode(json_encode(['alg' => 'none', 'kid' => $kid], JSON_THROW_ON_ERROR));

            return $header.'.'.JWT::urlsafeB64Encode(json_encode($payload, JSON_THROW_ON_ERROR)).'.';
        }

        $material = $algorithm === 'HS256' ? str_repeat('fake-signing-key-', 3) : $this->privateKey($key);

        return JWT::encode($payload, $material, $algorithm, $kid);
    }

    /**
     * @return array<string, string>
     */
    private function jwk(string $kid): array
    {
        $rsa = openssl_pkey_get_details($this->privateKey($kid))['rsa'];

        return [
            'kid' => $kid,
            'kty' => 'RSA',
            'alg' => 'RS256',
            'use' => 'sig',
            'n' => JWT::urlsafeB64Encode($rsa['n']),
            'e' => JWT::urlsafeB64Encode($rsa['e']),
        ];
    }

    private function privateKey(string $kid): OpenSSLAsymmetricKey
    {
        if (isset(self::$keys[$kid])) {
            return self::$keys[$kid];
        }

        $config = tempnam(sys_get_temp_dir(), 'aun-jwt-test-');
        if ($config === false) {
            throw new RuntimeException('Could not create a temporary OpenSSL configuration.');
        }

        try {
            file_put_contents($config, "[ req ]\ndistinguished_name = dn\n[ dn ]\n");
            $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA, 'config' => $config]);
        } finally {
            unlink($config);
        }

        return self::$keys[$kid] = $key ?: throw new RuntimeException('Could not generate an RSA test key.');
    }
}
