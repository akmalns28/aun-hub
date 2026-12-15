# AUN Hub UI components

`/ui-preview` is available in Laravel's `local` environment. The preview uses fictional records and a form that only runs browser validation. The delete dialog simulates deletion.

## Component specifications

| Component | Behavior |
| --- | --- |
| Toastify | Top-right notification with a close button and four-second default dismissal. Supports success, error, warning, and info. Renders messages as text. |
| SweetAlert2 | Success, error, warning, and info dialogs, plus standard and destructive confirmations. Uses Tabler buttons and returns the confirmation decision. Destructive dialogs focus Cancel by default. |
| Native select | Use `form-select` and a labeled empty option when a choice is required. |
| Tom Select | Searches existing choices. Single select supports clearing. Multiple select also supports removing individual choices and wraps items on narrow screens. Form reset restores the options initially selected in the HTML. |
| Validation | Checks required controls, minimum length, email, and HTTP/HTTPS URLs. Displays feedback under each field and focuses the first visible invalid control. |
| DataTables | Bootstrap 5 styling and responsive row details. Includes Indonesian search, sorting, pagination, page sizes of 10, 25, 50, or 100, and client-side exports. |

## Initialize from the page that uses the component

Load the shared CSS and JS through `@vite(['resources/css/app.css', 'resources/js/app.js'])`. The entry point loads Tabler once. It imports the preview module only when it finds `[data-ui-preview]`. For another page, register its own page module and call the component helpers there after the DOM is available. Import Tom Select and initialize its fields before calling `initValidation`.

```js
import { confirmDelete, showAlert } from './components/alert.js';
import { initSelect } from './components/select.js';
import { showToast } from './components/toast.js';
import { initValidation } from './components/validation.js';

showToast('Pengaturan diperbarui.', { type: 'success' });
await showAlert({ type: 'info', title: 'Informasi', message: 'Tinjau detail aplikasi.' });

const confirmed = await confirmDelete({
    title: 'Hapus aplikasi?',
    message: 'Tinjau kembali pilihan Anda sebelum melanjutkan.',
});
// Use the decision to invoke an authorized action. Show success after that action succeeds.

const form = document.querySelector('#application-form');
for (const select of form.querySelectorAll('[data-tom-select]')) {
    initSelect(select);
}
initValidation(form);
```

`confirmAction` accepts the same options for a standard confirmation. Pass `feedback` when confirmation itself is the action, as in the preview. `initSelect` and `initDataTable` return the existing instance or API when called again for the same element.

## Validation standards

Use a visible label, native constraints such as `required` and `minlength`, and the appropriate input type. Add `data-http-url` to a URL field that must use HTTP or HTTPS. Use a unique feedback ID and link it using `aria-describedby`. Tom Select carries the validation state and description onto its visible control.

```html
<label class="form-label required" for="app-url">URL aplikasi</label>
<input class="form-control" id="app-url" name="url" type="url"
    required data-http-url aria-describedby="app-url-feedback">
<div class="invalid-feedback" id="app-url-feedback">
    Masukkan URL lengkap dengan skema http:// atau https://.
</div>
```

Use `data-placeholder` for searchable select instructions. Give a single select an empty first option and add `multiple` plus an array name such as `divisions[]` for multiple values. A standard reset button clears validation and restores the form defaults. Passing `onValidSubmit` to `initValidation` intercepts the valid submission, which the preview uses to show a toast. For persisted forms, allow the normal submit and enforce authorization, validation, and CSRF protection in Laravel. Use a Form Request as the source of truth for validation.

## Theme compatibility

Set `data-bs-theme="light"` or `data-bs-theme="dark"` on the document element. Components use Tabler surface, text, and state variables from the active theme. The preview restores the preference from browser storage on load. Selection and validation states apply in both themes.

## DataTables configuration and export limits

Use a labeled table with a header and body. The preview uses DOM rows and client-side processing.

```js
const { initDataTable } = await import('./components/datatable.js');

const table = document.querySelector('#applications');
initDataTable(table, { serverSide: false, order: [[0, 'asc']] });
```

For a future server-backed table, pass `serverSide: true`, `ajax`, and the appropriate `columns`. The endpoint must support DataTables search, pagination, and sorting parameters and return `draw`, `recordsTotal`, `recordsFiltered`, and `data`. Authorize the query, allow-list sortable fields, and use the DataTables text renderer for untrusted cell content.

Copy, Excel, CSV, PDF, and Print use the filtered and sorted client-side rows across pages. Excel loads JSZip when first used. PDF loads PDFMake and its bundled Roboto fonts when first used. Copy can fall back to manual clipboard instructions, and Print requires the browser to allow its print window. The exported PDF uses a fixed page layout and font set.

Export controls default to disabled in server-side mode. Enabling `exports: true` there can export only rows currently loaded in the browser. Use an authorized server-generated export for the full filtered result set.
