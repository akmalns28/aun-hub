# AUN Hub

A Laravel application for a public application catalog, employee portal, and administration area.

## Local setup

Use PHP 8.4 with `pdo_mysql` and `pdo_sqlite`, Composer 2, Node.js 24, and MySQL 8.

On a fresh checkout, copy `.env.example` to `.env`. Set `APP_ENV=local` and point the `DB_*` settings at a dedicated development database with its own MySQL user. Then run:

```sh
composer install
php artisan key:generate
php artisan migrate
npm ci
npm run build
php artisan serve
```

For live asset updates, run `npm run dev` in another terminal. Open `/ui-preview` for the fictional component gallery and links to the three portal previews. Run `php artisan queue:work` when testing queued jobs.

## Checks

```sh
php artisan test
vendor/bin/pint --test
npm run build
```

Tests use SQLite in memory and fake outbound HTTP. Use a dedicated disposable database for any MySQL-specific integration tests.

Open checkpoint pull requests against `development` and use GitHub's **Create a merge commit** after CI passes. Keep checkpoint branches and reserve `main` for releases.

## Configuration

- [Keycloak client and discovery setup](docs/identity/keycloak-setup.md)
- [Production security settings](docs/security/security-baseline.md)
