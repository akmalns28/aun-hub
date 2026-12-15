import Swal from 'sweetalert2/dist/sweetalert2.esm.js';
import 'sweetalert2/dist/sweetalert2.css';
import { showToast } from './toast.js';

const alert = Swal.mixin({
    buttonsStyling: false,
    confirmButtonText: 'Tutup',
    cancelButtonText: 'Batal',
    customClass: {
        popup: 'aun-alert',
        actions: 'gap-2',
        confirmButton: 'btn btn-primary',
        cancelButton: 'btn btn-outline-secondary',
    },
});

export function showAlert({ type = 'info', title, message }) {
    return alert.fire({
        icon: type,
        titleText: title,
        text: message,
    });
}

export async function confirmAction({
    title,
    message,
    confirmLabel = 'Lanjutkan',
    feedback,
    destructive = false,
}) {
    const { isConfirmed } = await alert.fire({
        icon: destructive ? 'warning' : 'question',
        titleText: title,
        text: message,
        showCancelButton: true,
        focusCancel: destructive,
        confirmButtonText: confirmLabel,
        customClass: {
            confirmButton: destructive ? 'btn btn-danger' : 'btn btn-primary',
        },
    });

    if (isConfirmed && feedback) {
        showToast(feedback, { type: 'success' });
    }

    return isConfirmed;
}

export function confirmDelete(options) {
    return confirmAction({ confirmLabel: 'Hapus', ...options, destructive: true });
}
