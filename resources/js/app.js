import '@tabler/core';

const preview = document.querySelector('[data-ui-preview]');
const tables = document.querySelectorAll('[data-ui-table]');
const selects = document.querySelectorAll('[data-tom-select]');
const forms = document.querySelectorAll('form[data-validate]');

if (preview?.querySelector('[data-toast], [data-alert], [data-confirm], [data-preview-favorite]')) {
    import('./preview.js').then(({ initPreview }) => initPreview(preview));
}

if (selects.length || forms.length) {
    import('./forms.js').then(({ initForms }) => initForms(selects, forms));
}

if (tables.length) {
    import('./components/datatable.js').then(({ initDataTable }) => {
        for (const table of tables) {
            initDataTable(table, { exports: table.dataset.exports !== 'false' });
        }
    }).catch(async (error) => {
        console.error(error);
        const { showToast } = await import('./components/toast.js');
        showToast('Kontrol tabel gagal dimuat.', { type: 'error' });
    });
}
