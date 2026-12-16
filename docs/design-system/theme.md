# Theme behavior

Every shared layout runs the same theme manager in the head before loading the Vite assets. It applies `data-bs-theme="light"` or `data-bs-theme="dark"` to the document element, so Tabler and the existing component styles can resolve their colors before the first paint.

| Preference | Behavior |
| --- | --- |
| System | Uses `prefers-color-scheme` and updates when the operating system preference changes. This is the default. |
| Light | Uses the Tabler light theme. |
| Dark | Uses the Tabler dark theme. |

`x-ui.theme-toggle` is a labeled native select. Its value represents the preference, so it stays on System when the effective theme changes. The change applies immediately and saves to `localStorage` under `aun-hub-theme`. Other tabs on the same origin follow storage changes. On first use, an existing Sprint 1E light or dark preference is migrated from `aun-hub-ui-preview-theme`. When browser storage is unavailable, selection still applies to the current page.

Use `--tblr-body-bg`, `--tblr-bg-surface`, `--tblr-body-color`, and Tabler's semantic state variables for new components. Verify the active, disabled, hover, focus, and invalid states in both modes. The shared preview table, Toastify, SweetAlert2, and Tom Select use these variables.
