(() => {
    const loading = document.createElement('div');
    loading.className = 'dashboard-loading';
    loading.hidden = true;
    loading.setAttribute('role', 'status');
    loading.setAttribute('aria-live', 'polite');
    loading.innerHTML = '<div class="dashboard-loading__card"><span class="spinner" aria-hidden="true"></span><span data-i18n="savingChanges">Saving your changes…</span></div>';
    const loadingMessage = loading.querySelector('[data-i18n="savingChanges"]');
    if (loadingMessage && typeof window.salonTranslate === 'function') {
        loadingMessage.textContent = window.salonTranslate('savingChanges');
    }
    document.body.append(loading);

    document.querySelectorAll('form[data-dashboard-submit]').forEach((form) => {
        form.addEventListener('submit', (event) => {
            const confirmMessage = form.dataset.i18nConfirm
                ? window.salonTranslate(form.dataset.i18nConfirm)
                : form.dataset.confirm;
            if (confirmMessage && !window.confirm(confirmMessage)) {
                event.preventDefault();
                return;
            }
            if (form.checkValidity()) loading.hidden = false;
        });
    });

    document.querySelectorAll('[data-closed-toggle]').forEach((toggle) => {
        toggle.addEventListener('change', () => {
            const row = toggle.closest('.dashboard-hours-row');
            if (!row) return;
            row.querySelectorAll('input[type="time"]').forEach((input) => {
                input.disabled = toggle.checked;
                input.required = !toggle.checked;
            });
        });
    });

    document.querySelectorAll('[data-toast]').forEach((toast) => {
        window.setTimeout(() => {
            toast.classList.add('is-leaving');
            window.setTimeout(() => toast.remove(), 250);
        }, 4200);
    });

    document.querySelectorAll('[data-image-preview]').forEach((input) => {
        input.addEventListener('change', () => {
            const preview = document.querySelector(input.dataset.imagePreview);
            const file = input.files && input.files[0];
            if (!preview || !file) return;
            const url = URL.createObjectURL(file);
            preview.src = url;
            preview.hidden = false;
            preview.addEventListener('load', () => URL.revokeObjectURL(url), { once: true });
        });
    });
})();
