import { confirmAction, confirmDelete, showAlert } from './components/alert.js';
import { initSelect } from './components/select.js';
import { showToast } from './components/toast.js';
import { initValidation } from './components/validation.js';

const themeKey = 'aun-hub-ui-preview-theme';

function initTheme(preview) {
    const button = preview.querySelector('[data-preview-theme]');
    const root = document.documentElement;

    const applyTheme = (theme) => {
        root.dataset.bsTheme = theme;
        button.setAttribute('aria-pressed', String(theme === 'dark'));
    };

    let storedTheme;
    try {
        storedTheme = localStorage.getItem(themeKey);
    } catch {
        // The toggle still works when browser storage is unavailable.
    }
    applyTheme(storedTheme === 'dark' ? 'dark' : 'light');

    button.addEventListener('click', () => {
        const theme = root.dataset.bsTheme === 'dark' ? 'light' : 'dark';
        applyTheme(theme);

        try {
            localStorage.setItem(themeKey, theme);
        } catch {
            // Keep the active theme even when the preference cannot be saved.
        }
    });
}

export function initPreview(preview) {
    if (preview.dataset.initialized) {
        return;
    }

    preview.dataset.initialized = 'true';
    initTheme(preview);

    for (const select of preview.querySelectorAll('[data-tom-select]')) {
        initSelect(select);
    }

    const form = preview.querySelector('[data-preview-validation]');
    initValidation(form, {
        onValidSubmit: () => showToast('Validasi berhasil. Data contoh tidak disimpan.', { type: 'success' }),
    });
    form.querySelector('[type="submit"]').disabled = false;

    preview.addEventListener('click', ({ target }) => {
        const trigger = target.closest('[data-toast], [data-alert], [data-confirm]');
        if (!trigger) {
            return;
        }

        const { toast, alert, confirm, title, message } = trigger.dataset;

        if (toast) {
            showToast(message, { type: toast });
        } else if (alert) {
            showAlert({ type: alert, title, message });
        } else if (confirm === 'delete') {
            confirmDelete({ title, message, feedback: 'Simulasi penghapusan selesai.' });
        } else {
            confirmAction({ title, message, feedback: 'Tindakan dikonfirmasi.' });
        }
    });

    const table = preview.querySelector('[data-preview-table]');
    import('./components/datatable.js')
        .then(({ initDataTable }) => initDataTable(table, { serverSide: false }))
        .catch((error) => {
            console.error(error);
            showToast('Kontrol tabel gagal dimuat.', { type: 'error' });
        });
}
