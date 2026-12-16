# AUN Hub

AUN Hub is the foundation for a public application catalog, an employee portal, and an administration area. The Sprint 1 previews use fictional data. The home page and health endpoint are available in every environment. Keycloak sign-in and authorization are planned for Sprint 2.

The stack is Laravel 13, PHP 8.4, MySQL 8, Blade, JavaScript, Bootstrap 5 through Tabler, and Vite. UI modules use Toastify, SweetAlert2, DataTables, and Tom Select. PHPUnit runs the regression suite and Laravel Pint checks PHP formatting. Use Node.js 24 with npm and Composer 2.

## Development

Follow the [local setup guide](docs/development/setup.md) to configure a dedicated MySQL development database, build assets, and run the app. With Laravel running in the `local` environment, open `/ui-preview`, `/ui-preview/public`, `/ui-preview/portal`, or `/ui-preview/admin` on the local app origin.

```sh
php artisan test
vendor/bin/pint --test
npm run build
```

The PHPUnit suite provisions its own SQLite database in memory. CI installs from the lockfiles and runs these checks on pull requests to `development` and `main`, and on pushes to `development`.

## Project guides

- [Project structure](docs/architecture/project-structure.md) and [design system](docs/design-system/ui-components.md)
- [Testing and browser checks](docs/development/testing.md)
- [Git workflow](docs/development/git-workflow.md)
- [Security baseline](docs/security/security-baseline.md)
- [Sprint 1 summary and Sprint 2 prerequisites](docs/sprints/sprint-1-summary.md)
