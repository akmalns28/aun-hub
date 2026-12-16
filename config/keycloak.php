<?php

$baseUrl = rtrim(trim((string) env('KEYCLOAK_BASE_URL', '')), '/');
$realm = trim((string) env('KEYCLOAK_REALM', ''));
$issuer = $baseUrl !== '' && $realm !== '' ? $baseUrl.'/realms/'.rawurlencode($realm) : null;

return [
    'base_url' => $baseUrl,
    'realm' => $realm,
    'issuer' => $issuer,
    'client_id' => env('KEYCLOAK_CLIENT_ID', 'aun-hub'),
    'client_secret' => env('KEYCLOAK_CLIENT_SECRET'),
    'redirect_uri' => env('KEYCLOAK_REDIRECT_URI'),
    'post_logout_redirect_uri' => env('KEYCLOAK_POST_LOGOUT_REDIRECT_URI'),
    'scopes' => preg_split('/\s+/', trim((string) env('KEYCLOAK_SCOPES', 'openid profile email')), -1, PREG_SPLIT_NO_EMPTY),
    'connect_timeout' => filter_var(env('KEYCLOAK_CONNECT_TIMEOUT', 5), FILTER_VALIDATE_INT),
    'timeout' => filter_var(env('KEYCLOAK_TIMEOUT', 10), FILTER_VALIDATE_INT),
    'refresh_threshold' => max(0, (int) env('KEYCLOAK_REFRESH_THRESHOLD', 60)),
    'verify_ssl' => env('KEYCLOAK_VERIFY_SSL', true),
    'discovery_url' => $issuer !== null ? $issuer.'/.well-known/openid-configuration' : null,
];
