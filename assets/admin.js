document.addEventListener('DOMContentLoaded', () => {
    const quickDrawer = document.querySelector('[data-quick-drawer]');

    const closeDrawers = () => {
        document.querySelectorAll('.drawer-backdrop.is-open').forEach((drawer) => {
            drawer.classList.remove('is-open');
            drawer.setAttribute('aria-hidden', 'true');
        });
        document.body.classList.remove('drawer-open');
        document.body.classList.remove('receipt-open');
    };

    const focusDrawer = (drawer, selector) => {
        const field = drawer.querySelector(selector);
        if (!field) return false;
        requestAnimationFrame(() => requestAnimationFrame(() => field.focus()));
        return true;
    };

    document.querySelectorAll('[data-open-drawer]').forEach((button) => {
        button.addEventListener('click', () => {
            const drawer = document.querySelector(button.dataset.openDrawer);
            if (drawer) {
                drawer.classList.add('is-open');
                drawer.setAttribute('aria-hidden', 'false');
                document.body.classList.add('drawer-open');
                if (drawer.querySelector('.receipt-paper')) {
                    document.body.classList.add('receipt-open');
                }
                if (!focusDrawer(drawer, '[data-scanner-input]')) {
                    focusDrawer(drawer, 'input:not([type=hidden]), select');
                }
            }
        });
    });

    document.querySelectorAll('[data-close-drawer]').forEach((button) => {
        button.addEventListener('click', closeDrawers);
    });
    document.querySelectorAll('.drawer-backdrop').forEach((drawer) => {
        drawer.addEventListener('click', (event) => {
            if (event.target === drawer) closeDrawers();
        });
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') closeDrawers();
    });

    if (quickDrawer) {
        document.querySelectorAll('[data-open-quick]').forEach((button) => {
            button.addEventListener('click', () => {
                quickDrawer.classList.add('is-open');
                quickDrawer.setAttribute('aria-hidden', 'false');
                document.body.classList.add('drawer-open');
                focusDrawer(quickDrawer, '[name=scan_code]');
            });
        });
    }

    const quickMode = document.querySelector('[data-quick-mode]');
    const updateQuickMode = () => {
        if (!quickMode) return;
        document.querySelectorAll('[data-quick-fields]').forEach((fields) => {
            fields.classList.toggle('is-hidden', fields.dataset.quickFields !== quickMode.value);
            fields.querySelectorAll('input,select').forEach((field) => {
                field.disabled = fields.dataset.quickFields !== quickMode.value;
            });
        });
    };
    quickMode?.addEventListener('change', updateQuickMode);
    updateQuickMode();

    const scannerStatus = document.querySelector('[data-scanner-status]');
    document.querySelectorAll('[data-scanner-input]').forEach((input) => {
        input.addEventListener('focus', () => {
            if (scannerStatus) {
                scannerStatus.textContent = 'Input Focused';
                scannerStatus.classList.add('focused');
            }
        });
        input.addEventListener('blur', () => {
            if (scannerStatus) {
                scannerStatus.textContent = 'Scanner Ready';
                scannerStatus.classList.remove('focused');
            }
        });
    });

    const imageInput = document.querySelector('[data-image-input]');
    const imagePreview = document.querySelector('[data-image-preview]');
    imageInput?.addEventListener('change', () => {
        const [file] = imageInput.files;
        if (file && imagePreview) {
            imagePreview.src = URL.createObjectURL(file);
            imagePreview.classList.remove('is-hidden');
        }
    });

    const selectAllLabels = document.querySelector('[data-select-all-labels]');
    const labelCheckboxes = Array.from(document.querySelectorAll('[data-label-select]'));
    const printSelectedBtn = document.querySelector('[data-print-selected]');
    const selectedCountEl = document.querySelector('[data-selected-count]');

    const syncLabelSelection = () => {
        const selected = labelCheckboxes.filter((cb) => cb.checked);
        if (selectedCountEl) selectedCountEl.textContent = String(selected.length);
        if (printSelectedBtn) printSelectedBtn.classList.toggle('is-hidden', selected.length === 0);
        if (selectAllLabels && labelCheckboxes.length > 0) {
            selectAllLabels.checked = selected.length === labelCheckboxes.length;
            selectAllLabels.indeterminate = selected.length > 0 && selected.length < labelCheckboxes.length;
        }
    };

    selectAllLabels?.addEventListener('change', () => {
        labelCheckboxes.forEach((cb) => {
            cb.checked = selectAllLabels.checked;
        });
        syncLabelSelection();
    });

    labelCheckboxes.forEach((cb) => {
        cb.addEventListener('change', syncLabelSelection);
    });

    printSelectedBtn?.addEventListener('click', () => {
        const ids = labelCheckboxes.filter((cb) => cb.checked).map((cb) => cb.value);
        if (ids.length > 0) {
            window.location.href = `index.php?page=label&ids=${encodeURIComponent(ids.join(','))}`;
        }
    });
});
