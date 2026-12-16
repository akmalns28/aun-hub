<script>
    (() => {
        const key = 'aun-hub-theme';
        const previousKey = 'aun-hub-ui-preview-theme';
        const root = document.documentElement;
        const system = matchMedia('(prefers-color-scheme: dark)');
        const choices = ['light', 'dark', 'system'];

        function readPreference() {
            try {
                const saved = localStorage.getItem(key);
                if (choices.includes(saved)) {
                    return saved;
                }

                const previous = localStorage.getItem(previousKey);
                if (saved === null && ['light', 'dark'].includes(previous)) {
                    localStorage.setItem(key, previous);
                    return previous;
                }
            } catch {
                // System preference remains available when storage is blocked.
            }

            return 'system';
        }

        function apply(preference) {
            root.dataset.themePreference = preference;
            root.dataset.bsTheme = preference === 'system'
                ? (system.matches ? 'dark' : 'light')
                : preference;

            for (const option of document.querySelectorAll('input[type="radio"][data-theme-preference]')) {
                option.checked = option.value === preference;
            }
        }

        apply(readPreference());
        document.addEventListener('DOMContentLoaded', () => apply(root.dataset.themePreference), { once: true });

        document.addEventListener('change', ({ target }) => {
            if (!target.matches('input[type="radio"][data-theme-preference]:checked') || !choices.includes(target.value)) {
                return;
            }

            apply(target.value);
            try {
                localStorage.setItem(key, target.value);
            } catch {
                // The current page still uses the selected theme.
            }
        });

        system.addEventListener('change', () => {
            if (root.dataset.themePreference === 'system') {
                apply('system');
            }
        });

        window.addEventListener('storage', ({ key: changedKey, newValue }) => {
            if (changedKey === key || changedKey === null) {
                apply(choices.includes(newValue) ? newValue : 'system');
            }
        });
    })();
</script>
