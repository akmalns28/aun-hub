import "@tabler/core";

const preview = document.querySelector('[data-ui-preview]');

if (preview) {
    import('./preview.js').then(({ initPreview }) => initPreview(preview));
}
