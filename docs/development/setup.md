# Local development setup

Install PHP 8.4 with `pdo_mysql` and `pdo_sqlite`, Composer 2, Node.js 24 with npm, and MySQL 8. Clone the repository and check out `development`. Create an empty MySQL database and a user scoped to that development database.

```sh
composer install
cp .env.example .env
```

Copy the template only when `.env` is absent. In PowerShell, use `Copy-Item .env.example .env` for a new checkout. Fill in the local MySQL settings before migrating. Generate the key once for the new local environment.

```sh
php artisan key:generate
php artisan migrate
npm ci
npm run build
php artisan serve
```

Run `npm run dev` in another terminal for live asset updates, or use `npm run build` to serve the production bundles. When switching back to the built assets, stop the Vite server so Laravel uses `public/build/manifest.json`. If the dev server stopped abruptly, check for a stale `public/hot` marker. Keep Vite assets local to the app. The welcome and error pages have embedded fallback styling.

The standard local drivers store sessions, cache, and jobs in MySQL after migrations. Use `php artisan queue:work` when testing features that dispatch queued jobs. The migration command above targets the dedicated development database you created.

## Environment settings

| Setting | Expected value or purpose |
| --- | --- |
| `APP_NAME`, `APP_ENV`, `APP_URL` | AUN Hub, `local`, and the app origin for local development. Set the correct HTTPS origin in deployed environments. |
| `APP_KEY` | Generate a unique key per environment. Keep it outside Git. |
| `APP_DEBUG` | Defaults to `false`. Set it to `true` locally when debugging. The application only enables it in `local`. |
| `APP_TIMEZONE`, `APP_LOCALE`, `APP_FALLBACK_LOCALE` | Default to `Asia/Jakarta`, `id`, and `en`. Application UI copy is Indonesian. Framework messages can use the English fallback. |
| `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | Set `mysql` and provide credentials for the intended MySQL 8 database. Alternatively supply `DB_URL` for the intended connection. |
| `SESSION_DRIVER`, `CACHE_STORE`, `QUEUE_CONNECTION` | Local defaults use `database`. The automated suite forces `array`, `array`, and `sync`. |
| `SESSION_SECURE_COOKIE`, `SESSION_HTTP_ONLY`, `SESSION_SAME_SITE`, `SESSION_DOMAIN` | Use secure, HTTP-only cookies over deployed HTTPS with `SameSite=Lax`. Leave the cookie host-only unless a reviewed design requires a wider domain. |
| `LOG_CHANNEL`, `LOG_LEVEL`, `MAIL_MAILER` | Use an environment-appropriate log destination and threshold. Local mail defaults to the `log` mailer, and tests use `array`. |
| `BOOST_BROWSER_LOGS_WATCHER` | Optional local opt-in to Laravel Boost browser logging. |

Keep actual values in the local `.env` or the environment's secret store. See the [security baseline](../security/security-baseline.md) for deployed HTTPS, cookies, and document root requirements.
