<?php

namespace App\Services\Identity\Keycloak;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use JsonException;
use stdClass;

class KeycloakDiscovery
{
    private const int CACHE_TTL_SECONDS = 300;

    private const int MAX_METADATA_BYTES = 65_536;

    private const array REQUIRED_ENDPOINTS = [
        'authorization_endpoint',
        'token_endpoint',
        'userinfo_endpoint',
        'jwks_uri',
    ];

    /**
     * @return array{
     *     issuer: string,
     *     authorization_endpoint: string,
     *     token_endpoint: string,
     *     userinfo_endpoint: string,
     *     jwks_uri: string,
     *     end_session_endpoint: string|null
     * }
     */
    public function discover(bool $useCache = true): array
    {
        $trustedOrigin = $this->validateConfiguration();

        if (! $useCache) {
            return $this->fetchMetadata($trustedOrigin);
        }

        $cacheKey = 'keycloak.discovery.'.hash('sha256', config('keycloak.issuer').'|'.(int) config('keycloak.verify_ssl'));

        return Cache::remember($cacheKey, self::CACHE_TTL_SECONDS, fn () => $this->fetchMetadata($trustedOrigin));
    }

    private function validateConfiguration(): string
    {
        foreach (['base_url', 'realm', 'client_id', 'client_secret', 'redirect_uri', 'post_logout_redirect_uri'] as $setting) {
            $value = config('keycloak.'.$setting);

            if (! is_string($value) || trim($value) === '') {
                throw new KeycloakDiscoveryException('KEYCLOAK_'.strtoupper($setting).' is required.');
            }
        }

        $baseUrl = config('keycloak.base_url');
        $realm = config('keycloak.realm');
        $trustedOrigin = $this->origin($baseUrl);

        if ($trustedOrigin === null || str_contains($baseUrl, '?')) {
            throw new KeycloakDiscoveryException('KEYCLOAK_BASE_URL must be an absolute HTTP or HTTPS URL without credentials, a query, or a fragment.');
        }

        if (! preg_match('/\A[A-Za-z0-9_-][A-Za-z0-9._-]*\z/', $realm)) {
            throw new KeycloakDiscoveryException('KEYCLOAK_REALM must be a single valid realm name.');
        }

        $issuer = $baseUrl.'/realms/'.rawurlencode($realm);

        if (config('keycloak.issuer') !== $issuer || config('keycloak.discovery_url') !== $issuer.'/.well-known/openid-configuration') {
            throw new KeycloakDiscoveryException('The stored discovery URL and issuer must match the configured Keycloak realm.');
        }

        $requireHttps = ! app()->isLocal();
        if ($requireHttps && ! str_starts_with($trustedOrigin, 'https://')) {
            throw new KeycloakDiscoveryException('KEYCLOAK_BASE_URL must use HTTPS outside the local environment.');
        }

        foreach (['redirect_uri', 'post_logout_redirect_uri'] as $setting) {
            $url = config('keycloak.'.$setting);
            $origin = $this->origin($url);
            $variable = 'KEYCLOAK_'.strtoupper($setting);

            if ($origin === null || str_contains($url, '*')) {
                throw new KeycloakDiscoveryException($variable.' must be an absolute HTTP or HTTPS URL without credentials, a fragment, or a wildcard.');
            }

            if ($requireHttps && ! str_starts_with($origin, 'https://')) {
                throw new KeycloakDiscoveryException($variable.' must use HTTPS outside the local environment.');
            }
        }

        $verifySsl = config('keycloak.verify_ssl');
        if (! is_bool($verifySsl) || ($requireHttps && ! $verifySsl)) {
            throw new KeycloakDiscoveryException('KEYCLOAK_VERIFY_SSL must be true or false, with true required outside the local environment.');
        }

        foreach (['connect_timeout', 'timeout'] as $setting) {
            $seconds = config('keycloak.'.$setting);
            if (! is_int($seconds) || $seconds < 1) {
                throw new KeycloakDiscoveryException('KEYCLOAK_'.strtoupper($setting).' must be a positive integer in seconds.');
            }
        }

        if (! $this->containsString(config('keycloak.scopes'), 'openid')) {
            throw new KeycloakDiscoveryException('KEYCLOAK_SCOPES must include openid.');
        }

        return $trustedOrigin;
    }

    /**
     * @return array<string, string|null>
     */
    private function fetchMetadata(string $trustedOrigin): array
    {
        try {
            $response = Http::acceptJson()
                ->connectTimeout(config('keycloak.connect_timeout'))
                ->timeout(config('keycloak.timeout'))
                ->withOptions(['verify' => config('keycloak.verify_ssl')])
                ->withoutRedirecting()
                ->get(config('keycloak.discovery_url'));
        } catch (ConnectionException) {
            throw new KeycloakDiscoveryException('Could not connect to Keycloak discovery. Check network connectivity, timeouts, and TLS trust.');
        }

        if ($response->redirect()) {
            throw new KeycloakDiscoveryException('Keycloak discovery returned an unexpected redirect.');
        }

        if (! $response->ok()) {
            throw new KeycloakDiscoveryException('Keycloak discovery did not return HTTP 200.');
        }

        $body = $response->body();
        if (strlen($body) > self::MAX_METADATA_BYTES) {
            throw new KeycloakDiscoveryException('Keycloak discovery metadata exceeds the supported size.');
        }

        try {
            $metadata = json_decode($body, depth: 32, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new KeycloakDiscoveryException('Keycloak discovery metadata must be a JSON object.');
        }

        if (! $metadata instanceof stdClass) {
            throw new KeycloakDiscoveryException('Keycloak discovery metadata must be a JSON object.');
        }

        $issuer = config('keycloak.issuer');
        if (($metadata->issuer ?? null) !== $issuer) {
            throw new KeycloakDiscoveryException('The discovery issuer does not match the configured Keycloak issuer.');
        }

        if (! $this->containsString($metadata->response_types_supported ?? null, 'code')
            || (property_exists($metadata, 'grant_types_supported') && ! $this->containsString($metadata->grant_types_supported, 'authorization_code'))) {
            throw new KeycloakDiscoveryException('Keycloak discovery does not advertise Authorization Code Flow support.');
        }

        if (! $this->containsString($metadata->code_challenge_methods_supported ?? null, 'S256')) {
            throw new KeycloakDiscoveryException('Keycloak discovery does not advertise PKCE S256 support.');
        }

        $validated = ['issuer' => $issuer];
        foreach (self::REQUIRED_ENDPOINTS as $endpoint) {
            $validated[$endpoint] = $this->trustedEndpoint($metadata->{$endpoint} ?? null, $endpoint, $trustedOrigin);
        }

        $validated['end_session_endpoint'] = property_exists($metadata, 'end_session_endpoint')
            ? $this->trustedEndpoint($metadata->end_session_endpoint, 'end_session_endpoint', $trustedOrigin)
            : null;

        return $validated;
    }

    private function trustedEndpoint(mixed $url, string $endpoint, string $trustedOrigin): string
    {
        if (! is_string($url) || $url === '') {
            throw new KeycloakDiscoveryException('Keycloak discovery is missing a valid '.$endpoint.'.');
        }

        if ($this->origin($url) !== $trustedOrigin) {
            throw new KeycloakDiscoveryException('Keycloak discovery returned an untrusted '.$endpoint.'.');
        }

        return $url;
    }

    private function origin(string $url): ?string
    {
        if (! filter_var($url, FILTER_VALIDATE_URL) || str_contains($url, '\\') || preg_match('/[\x00-\x20\x7f]/', $url)) {
            return null;
        }

        $parts = parse_url($url);
        $scheme = strtolower($parts['scheme'] ?? '');
        if (! in_array($scheme, ['http', 'https'], true) || ! isset($parts['host'])
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment']) || ($parts['port'] ?? 1) < 1) {
            return null;
        }

        $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);

        return $scheme.'://'.strtolower($parts['host']).':'.$port;
    }

    private function containsString(mixed $values, string $value): bool
    {
        return is_array($values)
            && array_is_list($values)
            && $values === array_filter($values, 'is_string')
            && in_array($value, $values, true);
    }
}
