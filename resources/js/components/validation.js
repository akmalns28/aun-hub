import { showToast } from './toast.js';

const initializedForms = new WeakSet();
const fieldSelector = 'input:not([type="hidden"]), select, textarea';

function isHttpUrl(value) {
    if (!/^https?:\/\/[^/\s]/i.test(value)) {
        return false;
    }

    try {
        return Boolean(new URL(value).hostname);
    } catch {
        return false;
    }
}

function validate(field) {
    const value = field.value.trim();
    let valid = field.validity.valid;

    if (field.required && !value) {
        valid = false;
    }

    if (value && field.minLength > 0 && value.length < field.minLength) {
        valid = false;
    }

    if (value && field.matches('[data-http-url]') && !isHttpUrl(value)) {
        valid = false;
    }

    setInvalid(field, !valid);

    return valid;
}

function setInvalid(field, invalid) {
    field.classList.toggle('is-invalid', invalid);
    field.tomselect?.wrapper.classList.toggle('is-invalid', invalid);

    for (const control of [field, field.tomselect?.control_input]) {
        if (invalid) {
            control?.setAttribute('aria-invalid', 'true');
        } else {
            control?.removeAttribute('aria-invalid');
        }
    }
}

export function initValidation(form, { onValidSubmit } = {}) {
    if (initializedForms.has(form)) {
        return;
    }

    initializedForms.add(form);
    form.noValidate = true;

    form.addEventListener('submit', (event) => {
        const invalidFields = Array.from(form.elements).filter((field) =>
            field.matches(fieldSelector) && field.willValidate && !validate(field),
        );

        if (invalidFields.length) {
            event.preventDefault();

            const firstVisible = invalidFields
                .map((field) => field.tomselect?.control_input ?? field)
                .find((control) => control.getClientRects().length && getComputedStyle(control).visibility === 'visible');

            firstVisible?.focus();
            showToast('Periksa kembali kolom yang ditandai.', { type: 'error' });
            return;
        }

        if (onValidSubmit) {
            event.preventDefault();
            onValidSubmit(form);
        }
    });

    const revalidate = ({ target }) => {
        if (target.matches('.is-invalid') && target.willValidate) {
            validate(target);
        }
    };

    form.addEventListener('input', revalidate);
    form.addEventListener('change', revalidate);
    form.addEventListener('reset', () => {
        for (const field of form.querySelectorAll(fieldSelector)) {
            setInvalid(field, false);
        }
    });
}
