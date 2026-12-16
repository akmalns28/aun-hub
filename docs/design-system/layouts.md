# AUN Hub layouts

All portal layouts use `x-layouts.base` for document metadata, the CSRF meta tag, theme initialization, and the Vite entry points. Each page can set its title and push additional styles or scripts onto the matching Blade stack.

| Component | Use | Options |
| --- | --- | --- |
| `x-layouts.base` | Standalone pages | `title`, `lang`, `csrf`, and `assets`. The attribute bag is applied to `body`. |
| `x-layouts.public` | Public catalog and department listings | `title`, `home-route`, and optional `navigation`. The default slot is the page content. |
| `x-layouts.employee` | Employee-facing pages | `title`, `home-route`, and optional `identity` with `name`, `department`, and `division`. The default slot is the page content. |
| `x-layouts.admin` | Administration pages | `title`, `description`, `breadcrumbs`, optional `identity`, and an `actions` slot. The default slot is the main content. |

```blade
<x-layouts.admin title="Dashboard" description="Ringkasan layanan"
    :breadcrumbs="[['label' => 'Beranda', 'route' => 'home'], ['label' => 'Dashboard']]">
    <x-slot:actions>
        <x-ui.button data-bs-toggle="modal" data-bs-target="#help">Bantuan</x-ui.button>
    </x-slot:actions>

    <x-ui.card title="Layanan">
        <p class="mb-0">Layanan aktif ditampilkan di sini.</p>
    </x-ui.card>

    <x-ui.modal id="help" title="Bantuan">Pilih layanan untuk melihat detailnya.</x-ui.modal>

    @pushOnce('scripts')
        {{-- Register the page-specific Vite entry here when needed. --}}
    @endPushOnce
</x-layouts.admin>
```

The `styles` stack renders in the head and the `scripts` stack at the end of the body. Use the default Vite entry for shared JavaScript and styles. A page-specific Vite entry belongs in a stack only when that page needs it.

## Navigation

`config/navigation.php` defines portal links, administration groups, and stable permission keys. For public and employee layouts, set `home-route` to the named portal landing page with the matching section IDs. The public layout also accepts a custom list of labels and optional fragments.

An administration entry links to its `route` only when the route exists. Unavailable entries display `Segera`. Group summaries expand and collapse with the keyboard or pointer. The current route marks its link active and opens its group. To filter menu entries in the future, pass a `:can-view` callback that accepts an item array and returns a boolean based on its `permission` key. Named routes can be mapped with `route-overrides`, which the preview uses for Dashboard. Menu visibility is presentation logic. Enforce access on the route when authorization is introduced.

## Previews and error pages

The local environment registers `/ui-preview`, `/ui-preview/public`, `/ui-preview/portal`, and `/ui-preview/admin`. The handler also checks the environment at request time. The employee and admin examples pass an explicit fictional identity. Login, Profile, and Logout are disabled placeholders.

Laravel renders its 403, 404, 419, 500, and 503 templates from `resources/views/errors`. These views use static messages and render without session data or built assets. When Vite CSS is available, the shared error layout uses it. The layout includes a small inline fallback stylesheet for deployments where the build is temporarily unavailable.
