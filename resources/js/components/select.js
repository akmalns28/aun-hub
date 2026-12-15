import TomSelect from 'tom-select';
import 'tom-select/dist/css/tom-select.bootstrap5.css';

export function initSelect(select) {
    if (select.tomselect) {
        return select.tomselect;
    }

    const initialValues = Array.from(select.selectedOptions, (option) => option.value).filter(Boolean);
    const plugins = {
        clear_button: {
            title: 'Kosongkan pilihan',
            html: () => '<button type="button" class="clear-button btn btn-link" aria-label="Kosongkan pilihan">&times;</button>',
        },
    };

    if (select.multiple) {
        plugins.remove_button = { title: 'Hapus pilihan' };
    }

    const control = new TomSelect(select, {
        create: false,
        placeholder: select.dataset.placeholder,
        plugins,
        render: {
            no_results: () => '<div class="no-results">Pilihan tidak ditemukan</div>',
        },
    });

    control.wrapper.classList.add('aun-select');

    for (const attribute of ['aria-describedby', 'aria-required', 'aria-invalid']) {
        if (select.hasAttribute(attribute)) {
            control.control_input.setAttribute(attribute, select.getAttribute(attribute));
        }
    }

    if (select.required) {
        control.control_input.setAttribute('aria-required', 'true');
    }

    const reset = (event) => {
        requestAnimationFrame(() => {
            if (!event.defaultPrevented && select.tomselect === control) {
                control.setValue(initialValues, true);
            }
        });
    };

    const form = select.form;
    form?.addEventListener('reset', reset);
    control.on('destroy', () => form?.removeEventListener('reset', reset));

    return control;
}
