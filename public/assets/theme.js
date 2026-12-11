(() => {
    let preference = 'system';
    try {
        preference = localStorage.getItem('nexora-theme') || 'system';
    } catch {
        // The browser may block local storage.
    }
    const scheme = matchMedia('(prefers-color-scheme: dark)');
    function apply() {
        document.documentElement.dataset.theme = preference === 'system'
            ? (scheme.matches ? 'dark' : 'light') : preference;
    }
    apply();
    scheme.addEventListener('change', apply);
    window.nexoraTheme = {
        get: () => preference,
        set(value) {
            if (!['light', 'dark', 'system'].includes(value)) return;
            preference = value;
            try {
                localStorage.setItem('nexora-theme', value);
            } catch {
                // The selected theme still applies for this page.
            }
            apply();
        },
    };
})();
