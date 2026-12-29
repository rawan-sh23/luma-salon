(() => {
    let theme = 'light';
    try {
        theme = localStorage.getItem('salon_theme') || 'light';
    } catch (error) {
        console.warn('Theme preference could not be read.', error);
    }

    const applyTheme = (value) => {
        theme = value === 'dark' ? 'dark' : 'light';
        document.documentElement.dataset.theme = theme;
        document.querySelectorAll('.theme-toggle__icon').forEach((icon) => {
            icon.textContent = theme === 'dark' ? '☀' : '☾';
        });
    };

    applyTheme(theme);
    document.addEventListener('click', (event) => {
        if (!event.target.closest('.theme-toggle')) return;
        applyTheme(theme === 'dark' ? 'light' : 'dark');
        try {
            localStorage.setItem('salon_theme', theme);
        } catch (error) {
            console.warn('Theme preference could not be saved.', error);
        }
    });
})();
