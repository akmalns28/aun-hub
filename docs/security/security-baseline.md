# Security baseline

## Application controls

- State-changing browser forms must use the `web` middleware and include `@csrf`. The previews use browser-only forms with no save route. The shared layout exposes Laravel's CSRF token for future same-origin JavaScript requests.
- Blade escapes labels and other text by default. Application cards allow valid HTTP and HTTPS targets, escape the rendered URL, and set `rel="noopener noreferrer"` on external links. Preview records are fictional. Navigation visibility callbacks control presentation. Sprint 2 authorization must also protect the corresponding routes.
- Preview routes register only in `local` and independently check the environment when requested. Boost is local-only and its browser logging watcher is opt-in. Private local storage routes require signed URLs. `/up` is the framework health response.
- The custom 403, 404, 419, 500, and 503 HTML pages omit exception messages and stack traces. The production app disables debug even if `APP_DEBUG` is accidentally enabled. Keep diagnostic logs private and avoid logging credentials, cookies, or future SSO tokens.

## Deployed environment requirements

- Use `APP_ENV=production`, `APP_DEBUG=false`, and an HTTPS `APP_URL`. Terminate and enforce HTTPS at the ingress and configure trusted proxies for the actual deployment so Laravel can determine the request scheme.
- Set `SESSION_SECURE_COOKIE=true`, `SESSION_HTTP_ONLY=true`, and `SESSION_SAME_SITE=lax`. Keep `SESSION_DOMAIN` unset for a host-only cookie unless the application deliberately needs a wider domain. Confirm the SSO callback and logout flow against this cookie policy in Sprint 2.
- Serve only `public/` as the document root. Keep the application `.env`, private storage, logs, source, and dependency directories outside public reach. Store real app keys and database credentials outside Git. SQL connections require an explicit database user. Use the sample seeder only in development. Factory-created users get generated passwords. Install production Composer dependencies with `--no-dev`.
- Generate configuration and route caches within the target environment. Keep locally generated caches and `public/hot` out of deployment artifacts. After caching, verify that `/up` responds and that preview and debug endpoints are absent.

## Dependency audits

Run `composer audit` and `npm audit` before checkpoint review. Inspect the affected dependency, advisory severity, and available compatible fix for every finding. At Sprint 1G validation both audits reported zero vulnerable dependencies. The result reflects advisories available to the audit services at the time. Review again when dependencies or advisory data change.
