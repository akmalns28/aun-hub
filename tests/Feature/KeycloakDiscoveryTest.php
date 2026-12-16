<?php

namespace Tests\Feature;

use App\Services\Identity\Keycloak\KeycloakDiscovery;
use App\Services\Identity\Keycloak\KeycloakDiscoveryException;
use Closure;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\WithEnvironmentVariable;
use Psr\Http\Message\RequestInterface;
use Tests\TestCase;

class KeycloakDiscoveryTest extends TestCase
{
    private const string BASE_URL = 'https://sso.example.test/identity';

    private const string ISSUER = self::BASE_URL.'/realms/workforce';

    private const string DISCOVERY_URL = self::ISSUER.'/.well-known/openid-configuration';

    private const string PLACEHOLDER_SECRET = 'test-placeholder-only';

    protected function setUp(): void
    {
        parent::setUp();

        config(['keycloak' => [
            'base_url' => self::BASE_URL,
            'realm' => 'workforce',
            'issuer' => self::ISSUER,
            'discovery_url' => self::DISCOVERY_URL,
            'client_id' => 'aun-hub',
            'client_secret' => self::PLACEHOLDER_SECRET,
            'redirect_uri' => 'https://hub.example.test/auth/callback',
            'post_logout_redirect_uri' => 'https://hub.example.test/',
            'scopes' => ['openid', 'profile', 'email'],
            'connect_timeout' => 5,
            'timeout' => 10,
            'verify_ssl' => true,
        ]]);
    }

    #[WithEnvironmentVariable('KEYCLOAK_BASE_URL', self::BASE_URL.'///')]
    #[WithEnvironmentVariable('KEYCLOAK_REALM', 'workforce')]
    #[WithEnvironmentVariable('KEYCLOAK_SCOPES', 'openid  profile email')]
    #[WithEnvironmentVariable('KEYCLOAK_POST_LOGOUT_REDIRECT_URI', 'https://hub.example.test/')]
    public function test_configuration_normalizes_the_base_url_and_preserves_the_exact_logout_redirect(): void
    {
        $configuration = require config_path('keycloak.php');

        $this->assertSame(self::BASE_URL, $configuration['base_url']);
        $this->assertSame(self::ISSUER, $configuration['issuer']);
        $this->assertSame(self::DISCOVERY_URL, $configuration['discovery_url']);
        $this->assertSame(['openid', 'profile', 'email'], $configuration['scopes']);
        $this->assertSame('https://hub.example.test/', $configuration['post_logout_redirect_uri']);
    }

    public function test_missing_keycloak_configuration_does_not_block_unrelated_routes(): void
    {
        config(['keycloak' => []]);
        Http::fake([self::DISCOVERY_URL => Http::response($this->metadata())]);

        $this->get('/up')->assertOk();

        Http::assertNothingSent();
    }

    public function test_it_returns_only_validated_endpoint_metadata_and_sends_an_anonymous_get(): void
    {
        $metadata = $this->metadata();
        Http::fake([self::DISCOVERY_URL => Http::response($metadata + ['unrecognized_field' => 'ignored'])]);

        $discovered = app(KeycloakDiscovery::class)->discover();

        $this->assertSame([
            'issuer' => self::ISSUER,
            'authorization_endpoint' => $metadata['authorization_endpoint'],
            'token_endpoint' => $metadata['token_endpoint'],
            'userinfo_endpoint' => $metadata['userinfo_endpoint'],
            'jwks_uri' => $metadata['jwks_uri'],
            'end_session_endpoint' => $metadata['end_session_endpoint'],
        ], $discovered);

        Http::assertSent(fn (Request $request): bool => $request->url() === self::DISCOVERY_URL
            && $request->method() === 'GET'
            && $request->hasHeader('Accept', 'application/json')
            && ! $request->hasHeader('Authorization')
            && ! str_contains(json_encode($request->headers(), JSON_THROW_ON_ERROR), self::PLACEHOLDER_SECRET)
            && $request->body() === '');
        Http::assertSentCount(1);
    }

    public function test_it_accepts_optional_logout_and_grant_types_being_omitted(): void
    {
        $metadata = $this->metadata();
        unset($metadata['end_session_endpoint'], $metadata['grant_types_supported']);
        $metadata['jwks_uri'] = 'https://SSO.example.test:443/identity/realms/workforce/certs';
        Http::fake([self::DISCOVERY_URL => Http::response($metadata)]);

        $discovered = app(KeycloakDiscovery::class)->discover();

        $this->assertNull($discovered['end_session_endpoint']);
        $this->assertSame($metadata['jwks_uri'], $discovered['jwks_uri']);
    }

    #[DataProvider('rejectedMetadata')]
    public function test_it_rejects_invalid_or_untrusted_metadata(array $changes, string $message, array $omitted = []): void
    {
        $metadata = array_diff_key(array_replace($this->metadata(), $changes), array_flip($omitted));
        Http::fake([self::DISCOVERY_URL => Http::response($metadata)]);

        $this->expectException(KeycloakDiscoveryException::class);
        $this->expectExceptionMessage($message);

        app(KeycloakDiscovery::class)->discover();
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string, 2?: list<string>}>
     */
    public static function rejectedMetadata(): array
    {
        return [
            'different issuer' => [['issuer' => self::ISSUER.'/'], 'does not match the configured Keycloak issuer'],
            'missing authorization endpoint' => [[], 'missing a valid authorization_endpoint', ['authorization_endpoint']],
            'missing token endpoint' => [[], 'missing a valid token_endpoint', ['token_endpoint']],
            'missing UserInfo endpoint' => [[], 'missing a valid userinfo_endpoint', ['userinfo_endpoint']],
            'missing JWKS URI' => [[], 'missing a valid jwks_uri', ['jwks_uri']],
            'malformed endpoint' => [['token_endpoint' => ['https://sso.example.test/token']], 'missing a valid token_endpoint'],
            'untrusted authorization hostname' => [['authorization_endpoint' => 'https://sso.example.test.other.test/auth'], 'untrusted authorization_endpoint'],
            'untrusted token port' => [['token_endpoint' => 'https://sso.example.test:8443/token'], 'untrusted token_endpoint'],
            'UserInfo scheme downgrade' => [['userinfo_endpoint' => 'http://sso.example.test/userinfo'], 'untrusted userinfo_endpoint'],
            'credentials in JWKS URI' => [['jwks_uri' => 'https://username@sso.example.test/certs'], 'untrusted jwks_uri'],
            'untrusted logout endpoint' => [['end_session_endpoint' => 'https://other.example.test/logout'], 'untrusted end_session_endpoint'],
            'invalid published logout endpoint' => [['end_session_endpoint' => null], 'missing a valid end_session_endpoint'],
            'fragment in endpoint' => [['token_endpoint' => self::ISSUER.'/token#fragment'], 'untrusted token_endpoint'],
            'relative endpoint' => [['token_endpoint' => '/token'], 'untrusted token_endpoint'],
            'code is not supported' => [['response_types_supported' => ['token']], 'does not advertise Authorization Code Flow'],
            'grant excludes authorization code' => [['grant_types_supported' => ['client_credentials']], 'does not advertise Authorization Code Flow'],
            'plain PKCE only' => [['code_challenge_methods_supported' => ['plain']], 'does not advertise PKCE S256'],
            'missing PKCE capabilities' => [[], 'does not advertise PKCE S256', ['code_challenge_methods_supported']],
            'PKCE capabilities is an object' => [['code_challenge_methods_supported' => (object) ['S256']], 'does not advertise PKCE S256'],
        ];
    }

    #[DataProvider('unusableBodies')]
    public function test_it_rejects_unusable_response_bodies(string $body, string $message): void
    {
        Http::fake([self::DISCOVERY_URL => Http::response($body)]);

        $this->expectException(KeycloakDiscoveryException::class);
        $this->expectExceptionMessage($message);

        app(KeycloakDiscovery::class)->discover();
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function unusableBodies(): array
    {
        return [
            'invalid JSON' => ['{invalid json', 'must be a JSON object'],
            'JSON array' => ['[]', 'must be a JSON object'],
            'oversized JSON' => [str_repeat(' ', 65_537), 'exceeds the supported size'],
        ];
    }

    public function test_it_sets_transport_limits_and_refuses_to_follow_redirects(): void
    {
        config(['keycloak.connect_timeout' => 3, 'keycloak.timeout' => 7]);
        Http::globalMiddleware(fn (callable $handler): Closure => function (RequestInterface $request, array $options) use ($handler): PromiseInterface {
            $this->assertSame(3, $options['connect_timeout']);
            $this->assertSame(7, $options['timeout']);
            $this->assertTrue($options['verify']);
            $this->assertFalse($options['allow_redirects']);

            return $handler($request, $options);
        });
        Http::fake([
            self::DISCOVERY_URL => Http::response('', 302, ['Location' => 'https://other.example.test/discovery']),
            'https://other.example.test/discovery' => Http::response($this->metadata()),
        ]);

        $this->artisan('keycloak:check')->expectsOutputToContain('FAIL Keycloak discovery returned an unexpected redirect.')->assertExitCode(1);

        Http::assertSentCount(1);
        Http::assertNotSent(fn (Request $request): bool => $request->url() === 'https://other.example.test/discovery');
    }

    public function test_it_reuses_valid_metadata_until_the_five_minute_cache_expires(): void
    {
        $updatedEndpoint = self::ISSUER.'/protocol/openid-connect/updated-certs';
        Http::fake([
            self::DISCOVERY_URL => Http::sequence()
                ->push($this->metadata())
                ->push(array_replace($this->metadata(), ['jwks_uri' => $updatedEndpoint])),
        ]);

        $discovery = app(KeycloakDiscovery::class);
        $first = $discovery->discover();

        $this->travel(4)->minutes();
        $this->assertSame($first, $discovery->discover());
        Http::assertSentCount(1);

        $this->travel(2)->minutes();
        $this->assertSame($updatedEndpoint, $discovery->discover()['jwks_uri']);
        Http::assertSentCount(2);
    }

    public function test_it_retries_discovery_on_the_next_call_after_a_failed_response(): void
    {
        Http::fake([
            self::DISCOVERY_URL => Http::sequence()
                ->push(['error' => 'temporary'], 503)
                ->push($this->metadata()),
        ]);
        $discovery = app(KeycloakDiscovery::class);

        $this->assertThrows(fn () => $discovery->discover(), KeycloakDiscoveryException::class, 'did not return HTTP 200');
        $this->assertSame(self::ISSUER, $discovery->discover()['issuer']);
        Http::assertSentCount(2);
    }

    #[WithEnvironmentVariable('APP_ENV', 'local')]
    public function test_enabling_tls_verification_does_not_reuse_metadata_fetched_without_verification(): void
    {
        $newEndpoint = self::ISSUER.'/verified-certs';
        Http::fake([
            self::DISCOVERY_URL => Http::sequence()
                ->push($this->metadata())
                ->push(array_replace($this->metadata(), ['jwks_uri' => $newEndpoint])),
        ]);
        config(['keycloak.verify_ssl' => false]);
        $discovery = app(KeycloakDiscovery::class);
        $this->assertSame($this->metadata()['jwks_uri'], $discovery->discover()['jwks_uri']);

        config(['keycloak.verify_ssl' => true]);
        $this->assertSame($newEndpoint, $discovery->discover()['jwks_uri']);
        Http::assertSentCount(2);
    }

    #[WithEnvironmentVariable('APP_ENV', 'production')]
    #[DataProvider('invalidConfiguration')]
    public function test_the_command_fails_before_contacting_keycloak_if_configuration_is_invalid(array $settings, string $message): void
    {
        config($settings);
        Http::fake([self::DISCOVERY_URL => Http::response($this->metadata())]);

        $this->artisan('keycloak:check')->expectsOutputToContain('FAIL '.$message)->assertExitCode(1);

        Http::assertNothingSent();
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidConfiguration(): array
    {
        $httpBase = 'http://sso.example.test/identity';
        $httpIssuer = $httpBase.'/realms/workforce';

        return [
            'missing secret' => [['keycloak.client_secret' => null], 'KEYCLOAK_CLIENT_SECRET is required'],
            'missing realm' => [['keycloak.realm' => ''], 'KEYCLOAK_REALM is required'],
            'invalid realm' => [['keycloak.realm' => '..'], 'KEYCLOAK_REALM must be a single valid realm'],
            'arbitrary discovery URL' => [['keycloak.discovery_url' => 'https://other.example.test/discovery'], 'The stored discovery URL and issuer must match'],
            'base URL with a query' => [['keycloak.base_url' => self::BASE_URL.'?value=ignored'], 'KEYCLOAK_BASE_URL must be an absolute'],
            'certificate verification disabled' => [['keycloak.verify_ssl' => false], 'KEYCLOAK_VERIFY_SSL must be true or false'],
            'insecure Keycloak address' => [[
                'keycloak.base_url' => $httpBase,
                'keycloak.issuer' => $httpIssuer,
                'keycloak.discovery_url' => $httpIssuer.'/.well-known/openid-configuration',
            ], 'KEYCLOAK_BASE_URL must use HTTPS'],
            'insecure callback' => [['keycloak.redirect_uri' => 'http://hub.example.test/auth/callback'], 'KEYCLOAK_REDIRECT_URI must use HTTPS'],
            'insecure logout return' => [['keycloak.post_logout_redirect_uri' => 'http://hub.example.test/'], 'KEYCLOAK_POST_LOGOUT_REDIRECT_URI must use HTTPS'],
            'wildcard callback' => [['keycloak.redirect_uri' => 'https://hub.example.test/*'], 'KEYCLOAK_REDIRECT_URI must be an absolute'],
            'invalid timeout' => [['keycloak.timeout' => 0], 'KEYCLOAK_TIMEOUT must be a positive integer'],
            'missing openid scope' => [['keycloak.scopes' => ['profile']], 'KEYCLOAK_SCOPES must include openid'],
        ];
    }

    public function test_the_command_reports_pass_with_a_fresh_discovery_request(): void
    {
        Http::fake([self::DISCOVERY_URL => Http::response($this->metadata())]);

        app(KeycloakDiscovery::class)->discover();

        $this->artisan('keycloak:check')
            ->expectsOutputToContain('PASS Keycloak discovery')
            ->expectsOutputToContain('require separate verification')
            ->doesntExpectOutputToContain(self::PLACEHOLDER_SECRET)
            ->assertExitCode(0);

        Http::assertSentCount(2);
    }

    public function test_the_command_reports_unavailability_even_with_valid_cached_metadata(): void
    {
        Http::fake([
            self::DISCOVERY_URL => Http::sequence()
                ->push($this->metadata())
                ->push(['error' => self::PLACEHOLDER_SECRET], 503),
        ]);
        app(KeycloakDiscovery::class)->discover();

        $this->artisan('keycloak:check')
            ->expectsOutputToContain('FAIL Keycloak discovery did not return HTTP 200.')
            ->doesntExpectOutputToContain(self::PLACEHOLDER_SECRET)
            ->assertExitCode(1);

        Http::assertSentCount(2);
        Exceptions::assertNothingReported();
    }

    public function test_the_command_redacts_connection_timeout_diagnostics(): void
    {
        Http::fake([self::DISCOVERY_URL => Http::failedConnection('Connection timed out. '.self::PLACEHOLDER_SECRET)]);

        $this->artisan('keycloak:check')
            ->expectsOutputToContain('FAIL Could not connect to Keycloak discovery.')
            ->doesntExpectOutputToContain(self::PLACEHOLDER_SECRET)
            ->assertExitCode(1);

        Exceptions::assertNothingReported();
    }

    /**
     * @return array<string, string|list<string>>
     */
    private function metadata(): array
    {
        return [
            'issuer' => self::ISSUER,
            'authorization_endpoint' => self::ISSUER.'/protocol/openid-connect/auth',
            'token_endpoint' => self::ISSUER.'/protocol/openid-connect/token',
            'userinfo_endpoint' => self::ISSUER.'/protocol/openid-connect/userinfo',
            'jwks_uri' => self::ISSUER.'/protocol/openid-connect/certs',
            'end_session_endpoint' => self::ISSUER.'/protocol/openid-connect/logout',
            'response_types_supported' => ['code'],
            'grant_types_supported' => ['authorization_code'],
            'code_challenge_methods_supported' => ['S256'],
        ];
    }
}
