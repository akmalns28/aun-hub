# Security baseline

## Deployment

- Serve only `public/`. Enforce HTTPS, configure trusted proxies for the deployment, and set an HTTPS `APP_URL`, `APP_ENV=production`, and `APP_DEBUG=false`.
- Set `SESSION_SECURE_COOKIE=true`, `SESSION_HTTP_ONLY=true`, and `SESSION_SAME_SITE=lax`. Leave `SESSION_DOMAIN` unset for host-only cookies unless a wider domain is required.
- Keep app keys, credentials, logs, private storage, and generated configuration caches private. Use an explicit database user. Install production Composer dependencies with `--no-dev` and use the sample seeder only in development.
- Generate config and route caches in the target environment. Exclude local caches and `public/hot` from deployments. Verify `/up` is available and the local preview and Boost routes are absent.

## Application

- Put state-changing browser routes under the `web` middleware and include `@csrf` in forms. Escape user output with Blade. Allow only HTTP and HTTPS external links and use `rel="noopener noreferrer"` for links that open a new tab. Require signed URLs for access to private local storage.
- Enforce authorization on the backend for every protected route. Keep diagnostics free of credentials, cookies, and tokens. See the [Keycloak authentication security requirements](../identity/keycloak-setup.md#authentication-security-requirements).
- Run `composer audit` and `npm audit` before checkpoint review.
