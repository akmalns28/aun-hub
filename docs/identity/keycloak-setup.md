# Keycloak setup

## Configure Keycloak

1. Use separate clients and credentials for development and production. Create a confidential **OpenID Connect** client, such as `aun-hub`, with **Client authentication** and **Standard flow** enabled. Use **Client ID and Secret**, require **PKCE S256**, and leave implicit flow, direct access grants, and service accounts disabled. See the [Keycloak client settings](https://www.keycloak.org/docs/latest/server_admin/index.html#_clients).
2. Register the exact callback and post-logout URLs. Match scheme, host, port, path, and trailing slash. Use individual URIs without wildcards.
3. Use `openid profile email` as the starting scopes. For a future `groups` claim, use the [Group Membership mapper](https://www.keycloak.org/docs-api/latest/javadocs/org/keycloak/protocol/oidc/mappers/GroupMembershipMapper.html) with full group paths. Add its scope to `KEYCLOAK_SCOPES` if the client scope is optional.

## Configure Laravel

Set `KEYCLOAK_BASE_URL`, `KEYCLOAK_REALM`, `KEYCLOAK_CLIENT_ID`, `KEYCLOAK_CLIENT_SECRET`, `KEYCLOAK_REDIRECT_URI`, and `KEYCLOAK_POST_LOGOUT_REDIRECT_URI` using `.env.example` as a template. Keep the secret server-side and out of Git and logs. The base URL can include a proxy prefix and ends before `/realms`. Laravel derives the issuer and discovery URL from the base URL and realm. Discovery requires an exact issuer match and one trusted scheme, hostname, and port for the provider endpoints.

Outside `local`, use HTTPS for the provider and application URLs and keep `KEYCLOAK_VERIFY_SSL=true`. `KEYCLOAK_CONNECT_TIMEOUT` and `KEYCLOAK_TIMEOUT` are in seconds. Rebuild Laravel's config cache after changing settings or credentials.

Once the intended instance is configured, run:

```sh
php artisan keycloak:check
```

The check makes a fresh discovery request and verifies the issuer, required endpoints, and advertised Authorization Code Flow and PKCE S256. Client credentials, redirect registration, and sign-in require separate verification.

## Authentication security requirements

- Generate the PKCE verifier, state, and nonce with cryptographically secure randomness for each login attempt. Bind them to the server-side session, expire them, and consume them once. Verify state before exchanging the code. [OAuth 2.0 Security BCP](https://www.rfc-editor.org/rfc/rfc9700.html#section-2.1.1)
- Verify ID token signatures with trusted JWKS and an allowed algorithm. Validate issuer, audience, authorized party where required, expiry, and nonce. Match any UserInfo subject to the validated ID token. [OpenID Connect Core](https://openid.net/specs/openid-connect-core-1_0.html#IDTokenValidation)
- Keep tokens server-side and regenerate the session ID after login. Identify users by verified issuer and subject. Require explicit account linking and prohibit automatic linking by email. Enforce permissions on the backend and deny private access when identity or authorization is missing.
- Invalidate the local session and regenerate its CSRF token on logout. Use the trusted end-session endpoint when supported, with the registered return URL and validated logout state. [RP-Initiated Logout](https://openid.net/specs/openid-connect-rpinitiated-1_0.html)
