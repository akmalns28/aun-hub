# Sprint 1 foundation summary

| Sprint | Delivered |
| --- | --- |
| 1A | Laravel 13 application, named home route, and health endpoint. |
| 1B | MySQL 8 development configuration and foundation tables for users, password resets, sessions, cache, and queues. |
| 1C | Tabler and Bootstrap integration, local component preview, and built Vite assets. |
| 1D–1E | Toastify, SweetAlert2, DataTables, form validation, and single and multiple Tom Select controls. |
| 1F | Shared layouts, public and employee portal previews, administration preview, Blade components, error pages, and persisted theme preferences. |
| 1G | Isolated PHPUnit environment, foundation regression tests, preview and debug safeguards, local asset cleanup, GitHub Actions CI, and project handover documentation. |

## Findings and limitations

| Severity | Status | Finding |
| --- | --- | --- |
| Critical | Clear | The code review and dependency audits found no unresolved critical issues. |
| High | Resolved | Test execution now rejects cached or non-memory database configuration. Production disables debug, and Boost browser logging requires a local opt-in. |
| Medium | Resolved | SQL connection settings require an explicit user, and sample users get generated passwords. |
| Medium | Open | The shared Tabler and icon CSS and the PDF export remain the largest assets. PDF code and its fonts load on demand. |
| Low | Open | The foundation suite verifies SQLite compatibility. A disposable MySQL 8 integration suite is deferred until MySQL-specific behavior needs coverage. |
| Low | Open | The stock welcome page retains its embedded styles. Tailwind packages remain in the lockfile pending dependency-change approval. Vite and shared portal styles have no Tailwind integration. |

## Frontend bundle measurements

Figures are Vite's minified and gzip sizes. Gzip reflects transfer size with compression enabled on the web server.

| Asset | Minified | Gzip | Cause and loading behavior |
| --- | ---: | ---: | --- |
| Main CSS | 1,036.06 kB | 149.83 kB | Tabler and Tabler icon definitions. The baseline was 1,253.76 kB before removing Tailwind from the shared pipeline. |
| Main JavaScript | 209.31 kB | 62.77 kB | Tabler, its Bootstrap behavior and Popper, plus component entry points. |
| DataTables | 208.09 kB | 66.17 kB | DataTables and its Bootstrap, responsive, and export adapters. Loaded on pages with an enhanced table. |
| JSZip | 95.90 kB | 28.46 kB | Loaded for Excel export. |
| pdfmake | 847.92 kB | 315.00 kB | Loaded for PDF export. |
| PDF virtual fonts | 854.71 kB | 468.59 kB | Loaded for PDF export. The two PDF chunks trigger Vite's 500 kB warning. |

## Completion and Sprint 2

- [x] SQLite regression suite and test service isolation are configured.
- [x] Local-only previews, compiled routes, secure session defaults, and generic errors have regression coverage.
- [x] Production assets build, and the project passes PHP formatting and dependency audits.
- [x] Headless Chrome smoke checks passed for notifications, confirmation dialogs, forms and searchable selects, DataTables and downloads, theme changes, and the Tabler admin modal and navigation.
- [x] CI and the development, architecture, security, and Git guides are in place.
- [ ] GitHub Actions must record its first successful run when the checkpoint is pushed and the pull request is opened.

The codebase is ready to begin Sprint 2. Supply the non-production Keycloak issuer, realm and client configuration, approved redirect and logout URLs, and test identities. Confirm which claims identify employees and how organizational membership maps to application roles. Define server-side authorization for employee and admin routes, and cover callback failure, expired sessions, logout, and denied access with isolated tests. Production deployment has separate HTTPS and operational requirements in the [security baseline](../security/security-baseline.md).
