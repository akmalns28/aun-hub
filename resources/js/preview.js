export function initPreview(preview) {
    if (preview.dataset.initialized) {
        return;
    }

    preview.dataset.initialized = 'true';

    preview.addEventListener('click', async ({ target }) => {
        const trigger = target.closest('[data-toast], [data-alert], [data-confirm], [data-preview-favorite]');
        if (!trigger) {
            return;
        }

        const { toast, alert, confirm, title, message } = trigger.dataset;

        if (trigger.hasAttribute('data-preview-favorite')) {
            const favorite = trigger.getAttribute('aria-pressed') !== 'true';
            trigger.setAttribute('aria-pressed', String(favorite));
            const icon = trigger.querySelector('.ti');
            icon?.classList.toggle('ti-star-filled', favorite);
            icon?.classList.toggle('ti-star', !favorite);
            return;
        }

        if (toast) {
            const { showToast } = await import('./components/toast.js');
            showToast(message, { type: toast });
            return;
        }

        const { confirmAction, confirmDelete, showAlert } = await import('./components/alert.js');
        if (alert) {
            showAlert({ type: alert, title, message });
        } else if (confirm === 'delete') {
            confirmDelete({ title, message, feedback: 'Simulasi penghapusan selesai.' });
        } else {
            confirmAction({ title, message, feedback: 'Tindakan dikonfirmasi.' });
        }
    });
}
