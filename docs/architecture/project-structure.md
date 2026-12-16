# Project structure

| Path | Responsibility |
| --- | --- |
| `app/`, `bootstrap/` | Application classes, provider registration, middleware, error negotiation, and `/up`. |
| `routes/web.php` | The named home route and four local preview routes. |
| `config/` | Application defaults, infrastructure drivers, and administration navigation metadata. |
| `database/` | Laravel foundation migrations, the `User` factory, and the development seeder. |
| `resources/views/` | Landing page, preview fixtures, shared layouts, components, and custom error pages. |
| `resources/css/app.css` | Tabler and icon imports plus component styles that use Tabler theme variables. |
| `resources/js/` | Vite entry point, preview event handling, form initialization, and component modules. |
| `public/` | Web document root, PHP entry point, public files, and generated Vite assets. |
| `tests/`, `.github/workflows/ci.yml` | PHPUnit regression tests and the GitHub Actions quality checks. |

## Route inventory

| Path | Purpose | Availability |
| --- | --- | --- |
| `/` | Foundation welcome page | All environments |
| `/up` | Laravel application health | All environments |
| `/ui-preview` | Interactive component gallery | `APP_ENV=local` |
| `/ui-preview/public` | Fictional public application catalog | `APP_ENV=local` |
| `/ui-preview/portal` | Fictional employee portal | `APP_ENV=local` |
| `/ui-preview/admin` | Fictional administration dashboard | `APP_ENV=local` |
| `/storage/{path}` | Laravel temporary read and upload access to private local storage through signed URLs | All environments |
| `/_boost/browser-logs` | Laravel Boost collection of browser diagnostics | Local, with the watcher explicitly enabled |

## Layouts and frontend

`x-layouts.base` supplies shared HTML metadata, the CSRF meta tag, Vite assets, and theme initialization. The public, employee, and admin layouts use the base layout. Shared components are grouped under `components/layouts`, `components/ui`, `components/form`, and `components/portal`. Custom error pages can render independently of the Vite manifest.

The app entry point loads Tabler once. It imports DataTables only when an enhanced table exists, and initializes form or preview modules only when their markup is present. JSZip and pdfmake with its bundled fonts load when their respective export is requested. Bootstrap styling and behavior come from Tabler, with Bootstrap 5 adapters for DataTables and Tom Select.

The theme control supports system, light, and dark preferences. It stores the selected preference in `localStorage` under `aun-hub-theme`, applies `data-bs-theme` before styles load, and migrates the earlier preview setting. See the [layout guide](../design-system/layouts.md), [Blade component reference](../design-system/blade-components.md), and [theme guide](../design-system/theme.md).
