import { initSelect } from './components/select.js';
import { showToast } from './components/toast.js';
import { initValidation } from './components/validation.js';

export function initForms(selects, forms) {
    for (const select of selects) {
        initSelect(select);
    }

    for (const form of forms) {
        if (form.hasAttribute('data-preview-submit')) {
            initValidation(form, {
                onValidSubmit: () => showToast('Validasi berhasil. Data contoh tidak disimpan.', { type: 'success' }),
            });
            for (const control of form.elements) {
                if (control.hasAttribute('data-preview-submit-button')) {
                    control.disabled = false;
                }
            }
        } else {
            initValidation(form);
        }
    }
}
