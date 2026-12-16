<?php

namespace App\Services\Identity\Keycloak;

use DomainException;
use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use JsonException;
use SensitiveParameter;
use stdClass;
use UnexpectedValueException;

class KeycloakOidcClient
{
    private const string SIGNING_ALGORITHM = 'RS256';

    private const int JWKS_TTL_SECONDS = 300;

    private const int JWKS_REFRESH_INTERVAL_SECONDS = 10;

    private const int MAX_RESPONSE_BYTES = 65_536;

    public function __construct(private KeycloakDiscovery $discovery) {}

    /**
     * @param  array{state: string, nonce: string, challenge: string}  $transaction
     */
    public function authorizationUrl(#[SensitiveParameter] array $transaction): string
    {
        $endpoint = $this->discovery->discover()['authorization_endpoint'];

        if (str_contains($endpoint, '?')) {
            throw new KeycloakAuthenticationException;
        }

        $scopes = array_diff(config('keycloak.scopes'), ['offline_access']);

        return $endpoint.'?'.Arr::query([
            'response_type' => 'code',
            'client_id' => config('keycloak.client_id'),
            'redirect_uri' => config('keycloak.redirect_uri'),
            'scope' => implode(' ', array_unique(['openid', 'profile', 'email', ...$scopes])),
            'max_age' => KeycloakSessions::MAX_AGE_SECONDS,
            'state' => $transaction['state'],
            'nonce' => $transaction['nonce'],
            'code_challenge' => $transaction['challenge'],
            'code_challenge_method' => 'S256',
        ]);
    }

    /**
     * @param  array{nonce: string, verifier: string}  $transaction
     * @return array{id_token: string, refresh_token: string, refresh_expires_at: ?int, access_expires_at: int, refresh_at: int, claims: array<string, mixed>}
     */
    public function exchange(#[SensitiveParameter] string $code, #[SensitiveParameter] array $transaction): array
    {
        $discovery = $this->discovery->discover();
        $tokens = $this->requestTokens($discovery['token_endpoint'], [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => config('keycloak.redirect_uri'),
            'code_verifier' => $transaction['verifier'],
        ]);

        if ($tokens['id_token'] === null || $tokens['refresh_token'] === null) {
            throw new KeycloakAuthenticationException;
        }

        $claims = $this->validateIdToken($tokens['id_token'], $discovery['issuer'], $discovery['jwks_uri']);
        if (! is_string($claims['nonce'] ?? null) || ! hash_equals($transaction['nonce'], $claims['nonce'])
            || ! is_int($claims['auth_time'] ?? null) || $claims['auth_time'] < 1 || $claims['auth_time'] > $claims['iat']
            || now()->timestamp >= $claims['auth_time'] + KeycloakSessions::MAX_AGE_SECONDS) {
            throw new KeycloakAuthenticationException;
        }

        return [...$tokens, 'claims' => $claims];
    }

    /**
     * @param  array{refresh_token: string, issuer: string, subject: string, nonce: string, auth_time: int, id_token_issued_at: int, id_token_expires_at: int}  $identity
     * @return array{id_token: ?string, refresh_token: ?string, refresh_expires_at: ?int, access_expires_at: int, refresh_at: int, id_token_issued_at: int, id_token_expires_at: int}
     */
    public function refresh(#[SensitiveParameter] array $identity): array
    {
        $discovery = $this->discovery->discover();
        if ($discovery['issuer'] !== $identity['issuer']) {
            throw new KeycloakAuthenticationException;
        }

        $tokens = $this->requestTokens($discovery['token_endpoint'], [
            'grant_type' => 'refresh_token',
            'refresh_token' => $identity['refresh_token'],
        ]);

        $issuedAt = $identity['id_token_issued_at'];
        $expiresAt = $identity['id_token_expires_at'];
        if ($tokens['id_token'] !== null) {
            $claims = $this->validateIdToken($tokens['id_token'], $discovery['issuer'], $discovery['jwks_uri']);
            if ($claims['sub'] !== $identity['subject'] || $claims['iat'] < $issuedAt
                || (array_key_exists('nonce', $claims) && (! is_string($claims['nonce']) || ! hash_equals($identity['nonce'], $claims['nonce'])))
                || (array_key_exists('auth_time', $claims) && $claims['auth_time'] !== $identity['auth_time'])) {
                throw new KeycloakAuthenticationException;
            }

            $issuedAt = $claims['iat'];
            $expiresAt = $claims['exp'];
        }

        return [...$tokens, 'id_token_issued_at' => $issuedAt, 'id_token_expires_at' => $expiresAt];
    }

    /**
     * @param  array<string, string>  $form
     * @return array{id_token: ?string, refresh_token: ?string, refresh_expires_at: ?int, access_expires_at: int, refresh_at: int}
     */
    private function requestTokens(string $endpoint, #[SensitiveParameter] array $form): array
    {
        $requestedAt = now()->timestamp;

        try {
            $response = $this->request()
                ->asForm()
                ->withBasicAuth(urlencode(config('keycloak.client_id')), urlencode(config('keycloak.client_secret')))
                ->post($endpoint, $form);
        } catch (ConnectionException) {
            throw new KeycloakAuthenticationException;
        }

        $tokens = $this->json($response);
        $accessLifetime = $tokens['expires_in'] ?? null;
        $refreshLifetime = $tokens['refresh_expires_in'] ?? 0;

        if (array_key_exists('error', $tokens) || ! $this->validToken($tokens['access_token'] ?? null)
            || ! is_string($tokens['token_type'] ?? null) || strcasecmp($tokens['token_type'], 'Bearer') !== 0
            || ! is_int($accessLifetime) || $accessLifetime < 1 || $accessLifetime > 2_147_483_647
            || ! is_int($refreshLifetime) || $refreshLifetime < 0 || $refreshLifetime > 2_147_483_647
            || (array_key_exists('id_token', $tokens) && ! $this->validToken($tokens['id_token']))
            || (array_key_exists('refresh_token', $tokens) && ! $this->validToken($tokens['refresh_token']))) {
            throw new KeycloakAuthenticationException;
        }

        $expiresAt = $requestedAt + $accessLifetime;

        return [
            'id_token' => $tokens['id_token'] ?? null,
            'refresh_token' => $tokens['refresh_token'] ?? null,
            'refresh_expires_at' => $refreshLifetime > 0 ? $requestedAt + $refreshLifetime : null,
            'access_expires_at' => $expiresAt,
            'refresh_at' => $expiresAt - min((int) config('keycloak.refresh_threshold', 60), intdiv($accessLifetime, 2)),
        ];
    }

    private function validToken(#[SensitiveParameter] mixed $token): bool
    {
        return is_string($token) && preg_match('/\A[\x21-\x7e]{1,32768}\z/', $token) === 1;
    }

    /**
     * @return array<string, mixed>
     */
    private function validateIdToken(
        #[SensitiveParameter] string $idToken,
        string $issuer,
        string $jwksUri,
    ): array {
        if (strlen($idToken) > 32_768 || ! preg_match('/\A[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\z/', $idToken)) {
            throw new KeycloakAuthenticationException;
        }

        try {
            // The unverified header selects a key only from the discovered JWKS.
            $header = JWT::jsonDecode(JWT::urlsafeB64Decode(explode('.', $idToken, 2)[0]));

            if (! $header instanceof stdClass || ($header->alg ?? null) !== self::SIGNING_ALGORITHM
                || ! $this->validKeyId($header->kid ?? null) || property_exists($header, 'crit')) {
                throw new KeycloakAuthenticationException;
            }

            $key = JWK::parseKey($this->signingKey($issuer, $jwksUri, $header->kid), self::SIGNING_ALGORITHM);
            $claims = JWT::decode($idToken, $key);
        } catch (DomainException|InvalidArgumentException|UnexpectedValueException) {
            throw new KeycloakAuthenticationException;
        }

        $this->validateClaims($claims, $issuer);

        return (array) $claims;
    }

    private function validateClaims(#[SensitiveParameter] stdClass $claims, string $issuer): void
    {
        $clientId = config('keycloak.client_id');
        $audience = $claims->aud ?? null;
        $audiences = is_string($audience) ? [$audience] : $audience;
        $now = time();

        if (($claims->iss ?? null) !== $issuer
            || ! is_array($audiences) || ! array_is_list($audiences) || $audiences !== array_filter($audiences, 'is_string')
            || ! in_array($clientId, $audiences, true) || array_diff($audiences, [$clientId]) !== []
            || ((count($audiences) > 1 || property_exists($claims, 'azp')) && ($claims->azp ?? null) !== $clientId)
            || ! is_int($claims->exp ?? null) || $claims->exp <= $now
            || ! is_int($claims->iat ?? null) || $claims->iat <= 0 || $claims->iat > $now || $claims->iat >= $claims->exp
            || (property_exists($claims, 'nbf') && (! is_int($claims->nbf) || $claims->nbf > $now))
            || ! is_string($claims->sub ?? null) || trim($claims->sub) === '' || ! preg_match('/\A[\x20-\x7e]{1,255}\z/', $claims->sub)) {
            throw new KeycloakAuthenticationException;
        }
    }

    /**
     * @return array{kty: string, alg: string, n: string, e: string}
     */
    private function signingKey(string $issuer, string $jwksUri, string $keyId): array
    {
        $cacheKey = 'keycloak.jwks.'.hash('sha256', $issuer.'|'.$jwksUri.'|'.(int) config('keycloak.verify_ssl'));
        $keys = Cache::get($cacheKey);

        if ($keys === null || (! isset($keys[$keyId]) && Cache::add($cacheKey.'.refresh', true, self::JWKS_REFRESH_INTERVAL_SECONDS))) {
            $keys = $this->fetchSigningKeys($jwksUri);
            Cache::put($cacheKey, $keys, self::JWKS_TTL_SECONDS);
        }

        return $keys[$keyId] ?? throw new KeycloakAuthenticationException;
    }

    /**
     * @return array<string, array{kty: string, alg: string, n: string, e: string}>
     */
    private function fetchSigningKeys(string $jwksUri): array
    {
        try {
            $jwks = $this->json($this->request()->get($jwksUri));
        } catch (ConnectionException) {
            throw new KeycloakAuthenticationException;
        }

        if (! is_array($jwks['keys'] ?? null) || ! array_is_list($jwks['keys']) || count($jwks['keys']) > 32) {
            throw new KeycloakAuthenticationException;
        }

        $keys = [];
        foreach ($jwks['keys'] as $publishedKey) {
            if (! $publishedKey instanceof stdClass) {
                throw new KeycloakAuthenticationException;
            }

            $jwk = (array) $publishedKey;
            if (($jwk['kty'] ?? null) !== 'RSA' || ($jwk['alg'] ?? self::SIGNING_ALGORITHM) !== self::SIGNING_ALGORITHM
                || ($jwk['use'] ?? 'sig') !== 'sig' || array_key_exists('d', $jwk)
                || (array_key_exists('key_ops', $jwk) && (! is_array($jwk['key_ops']) || ! in_array('verify', $jwk['key_ops'], true)))) {
                continue;
            }

            $keyId = $jwk['kid'] ?? null;
            $modulus = $jwk['n'] ?? null;
            $exponent = $jwk['e'] ?? null;

            if (! $this->validKeyId($keyId) || isset($keys[$keyId])
                || ! is_string($modulus) || ! preg_match('/\A[A-Za-z0-9_-]{342,1400}\z/', $modulus)
                || ! is_string($exponent) || ! preg_match('/\A[A-Za-z0-9_-]{1,16}\z/', $exponent)) {
                throw new KeycloakAuthenticationException;
            }

            $keys[$keyId] = ['kty' => 'RSA', 'alg' => self::SIGNING_ALGORITHM, 'n' => $modulus, 'e' => $exponent];
        }

        if ($keys === []) {
            throw new KeycloakAuthenticationException;
        }

        return $keys;
    }

    private function validKeyId(mixed $keyId): bool
    {
        return is_string($keyId) && $keyId !== '' && strlen($keyId) <= 255 && ! preg_match('/[\x00-\x20\x7f]/', $keyId);
    }

    private function request(): PendingRequest
    {
        return Http::acceptJson()
            ->connectTimeout(config('keycloak.connect_timeout'))
            ->timeout(config('keycloak.timeout'))
            ->withOptions(['verify' => config('keycloak.verify_ssl')])
            ->withoutRedirecting();
    }

    /**
     * @return array<string, mixed>
     */
    private function json(#[SensitiveParameter] Response $response): array
    {
        $body = $response->body();

        if (! $response->ok() || strlen($body) > self::MAX_RESPONSE_BYTES) {
            throw new KeycloakAuthenticationException;
        }

        try {
            $data = json_decode($body, depth: 32, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new KeycloakAuthenticationException;
        }

        if (! $data instanceof stdClass) {
            throw new KeycloakAuthenticationException;
        }

        return (array) $data;
    }
}
