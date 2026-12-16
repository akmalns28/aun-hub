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

        return $endpoint.'?'.Arr::query([
            'response_type' => 'code',
            'client_id' => config('keycloak.client_id'),
            'redirect_uri' => config('keycloak.redirect_uri'),
            'scope' => implode(' ', array_unique(['openid', 'profile', 'email', ...config('keycloak.scopes')])),
            'state' => $transaction['state'],
            'nonce' => $transaction['nonce'],
            'code_challenge' => $transaction['challenge'],
            'code_challenge_method' => 'S256',
        ]);
    }

    /**
     * @param  array{nonce: string, verifier: string}  $transaction
     * @return array{id_token: string, claims: array<string, mixed>}
     */
    public function exchange(#[SensitiveParameter] string $code, #[SensitiveParameter] array $transaction): array
    {
        $discovery = $this->discovery->discover();

        try {
            $response = $this->request()
                ->asForm()
                ->withBasicAuth(urlencode(config('keycloak.client_id')), urlencode(config('keycloak.client_secret')))
                ->post($discovery['token_endpoint'], [
                    'grant_type' => 'authorization_code',
                    'code' => $code,
                    'redirect_uri' => config('keycloak.redirect_uri'),
                    'code_verifier' => $transaction['verifier'],
                ]);
        } catch (ConnectionException) {
            throw new KeycloakAuthenticationException;
        }

        $tokens = $this->json($response);
        $idToken = $tokens['id_token'] ?? null;

        if (array_key_exists('error', $tokens) || ! is_string($idToken) || ! is_string($tokens['access_token'] ?? null)
            || $tokens['access_token'] === '' || ! is_string($tokens['token_type'] ?? null)
            || strcasecmp($tokens['token_type'], 'Bearer') !== 0) {
            throw new KeycloakAuthenticationException;
        }

        return [
            'id_token' => $idToken,
            'claims' => $this->validateIdToken($idToken, $transaction['nonce'], $discovery['issuer'], $discovery['jwks_uri']),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function validateIdToken(
        #[SensitiveParameter] string $idToken,
        #[SensitiveParameter] string $nonce,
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

        $this->validateClaims($claims, $issuer, $nonce);

        return (array) $claims;
    }

    private function validateClaims(#[SensitiveParameter] stdClass $claims, string $issuer, #[SensitiveParameter] string $nonce): void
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
            || ! is_string($claims->nonce ?? null) || ! hash_equals($nonce, $claims->nonce)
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
