import Toastify from 'toastify-js';
import 'toastify-js/src/toastify.css';

const variants = {
    success: 'var(--tblr-success)',
    error: 'var(--tblr-danger)',
    warning: 'var(--tblr-warning)',
    info: 'var(--tblr-info)',
};

export function showToast(message, { type = 'info', duration = 4000 } = {}) {
    const color = Object.hasOwn(variants, type) ? variants[type] : variants.info;
    const toast = Toastify({
        text: String(message),
        escapeMarkup: true,
        duration,
        gravity: 'top',
        position: 'right',
        close: true,
        stopOnFocus: true,
        ariaLive: type === 'error' ? 'assertive' : 'polite',
        className: 'aun-toast',
        style: {
            background: 'var(--tblr-bg-surface)',
            color: 'var(--tblr-body-color)',
        },
    });

    toast.showToast();
    toast.toastElement.style.setProperty('--aun-toast-accent', color);
    toast.toastElement.querySelector('.toast-close')?.setAttribute('aria-label', 'Tutup notifikasi');

    return toast;
}
