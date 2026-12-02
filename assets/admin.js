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
    const unitBarcodeForm = document.querySelector('[data-unit-barcode-form]');
    if (unitBarcodeForm) {
        const unitIdInput = unitBarcodeForm.querySelector('[name=id_unit]');
        const barcodeInput = unitBarcodeForm.querySelector('[name=kode_barcode]');
        document.querySelectorAll('[data-edit-unit]').forEach((button) => {
            button.addEventListener('click', () => {
                if (unitIdInput) unitIdInput.value = button.dataset.unitId || '';
                if (barcodeInput) barcodeInput.value = button.dataset.unitBarcode || '';
            });
        });
    }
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

    const borrowerItemsContainer = document.querySelector('[data-borrower-items]');
    if (borrowerItemsContainer) {
        const borrowerForm = document.querySelector('[data-borrower-loan-form]');
        const addButton = document.querySelector('[data-add-borrower-item]');
        const totalLabel = document.querySelector('[data-borrower-total]');
        const maxTotal = Number.parseInt(borrowerForm.dataset.maxTotal, 10) || 3;
        const rows = () => Array.from(borrowerItemsContainer.querySelectorAll('[data-borrower-item]'));
        const updateBorrowerItems = () => {
            const borrowerRows = rows();
            const selectedTools = borrowerRows.map((row) => row.querySelector('[data-borrower-tool]').value);
            const total = borrowerRows.reduce((sum, row) => {
                return sum + (Number.parseInt(row.querySelector('[data-borrower-quantity]').value, 10) || 0);
            }, 0);
            if (totalLabel) totalLabel.textContent = String(total);
            borrowerRows.forEach((row, index) => {
                const toolSelect = row.querySelector('[data-borrower-tool]');
                const quantityInput = row.querySelector('[data-borrower-quantity]');
                const option = toolSelect.selectedOptions[0];
                const otherTotal = total - (Number.parseInt(quantityInput.value, 10) || 0);
                quantityInput.max = String(Math.max(1, Math.min(
                    Number.parseInt(option.dataset.available, 10) || 1,
                    maxTotal - otherTotal
                )));
                toolSelect.name = `id_alat[${index}]`;
                quantityInput.name = `jumlah[${index}]`;
                Array.from(toolSelect.options).forEach((itemOption) => {
                    itemOption.disabled = itemOption.value !== toolSelect.value && selectedTools.includes(itemOption.value);
                });
            });
        };

        borrowerItemsContainer.addEventListener('change', (event) => {
            if (event.target.matches('[data-borrower-tool]')) {
                const row = event.target.closest('[data-borrower-item]');
                const quantity = row.querySelector('[data-borrower-quantity]');
                quantity.max = event.target.selectedOptions[0].dataset.available;
                if (Number.parseInt(quantity.value, 10) > Number.parseInt(quantity.max, 10)) quantity.value = quantity.max;
            }
            if (event.target.matches('[data-borrower-quantity]')) {
                const max = Number.parseInt(event.target.max, 10) || 3;
                event.target.value = String(Math.max(1, Math.min(max, Number.parseInt(event.target.value, 10) || 1)));
            }
            updateBorrowerItems();
        });
        borrowerItemsContainer.addEventListener('input', (event) => {
            if (event.target.matches('[data-borrower-quantity]')) updateBorrowerItems();
        });
        borrowerItemsContainer.addEventListener('click', (event) => {
            const removeButton = event.target.closest('[data-remove-borrower-item]');
            if (removeButton && rows().length > 1) {
                removeButton.closest('[data-borrower-item]').remove();
                updateBorrowerItems();
            }
        });
        addButton?.addEventListener('click', () => {
            const currentRows = rows();
            const currentTotal = currentRows.reduce((sum, row) => {
                return sum + (Number.parseInt(row.querySelector('[data-borrower-quantity]').value, 10) || 0);
            }, 0);
            if (currentRows.length >= 3 || currentTotal >= maxTotal) return;
            const newRow = currentRows[0].cloneNode(true);
            const toolSelect = newRow.querySelector('[data-borrower-tool]');
            const selectedTools = new Set(currentRows.map((row) => row.querySelector('[data-borrower-tool]').value));
            const nextTool = Array.from(toolSelect.options).find((option) => !selectedTools.has(option.value));
            if (!nextTool) return;
            toolSelect.value = nextTool.value;
            newRow.querySelector('[data-borrower-quantity]').value = '1';
            borrowerItemsContainer.appendChild(newRow);
            updateBorrowerItems();
        });
        borrowerForm?.addEventListener('submit', (event) => {
            const total = rows().reduce((sum, row) => {
                return sum + (Number.parseInt(row.querySelector('[data-borrower-quantity]').value, 10) || 0);
            }, 0);
            if (total < 1 || total > maxTotal) {
                event.preventDefault();
                alert(`Jumlah unit tidak boleh melebihi batas aktif ${maxTotal}.`);
            }
        });
        updateBorrowerItems();
    }

    document.querySelectorAll('[data-approval-scan-form]').forEach((form) => {
        const scanner = form.querySelector('[data-approval-scanner]');
        const hiddenCodes = form.querySelector('[data-approval-codes]');
        const feedback = form.querySelector('[data-approval-feedback]');
        const list = form.querySelector('[data-approval-list]');
        const requiredCount = Number.parseInt(form.dataset.requiredCount, 10) || 0;
        const scannedCodes = [];
        const addScannedCode = () => {
            const code = scanner.value.trim();
            if (!code) return;
            if (scannedCodes.some((item) => item.toLowerCase() === code.toLowerCase())) {
                if (feedback) feedback.textContent = 'Barcode ini sudah dipindai.';
                scanner.value = '';
                return;
            }
            if (scannedCodes.length >= requiredCount) {
                if (feedback) feedback.textContent = `Jumlah scan sudah mencapai ${requiredCount} unit.`;
                scanner.value = '';
                return;
            }
            scannedCodes.push(code);
            hiddenCodes.value = scannedCodes.join('\n');
            if (feedback) feedback.textContent = `${scannedCodes.length}/${requiredCount} barcode dipindai`;
            if (list) {
                const badge = document.createElement('span');
                badge.className = 'badge aktif';
                badge.textContent = code;
                list.appendChild(badge);
            }
            scanner.value = '';
        };
        scanner?.addEventListener('keydown', (event) => {
            if (event.key === 'Enter') {
                event.preventDefault();
                addScannedCode();
            }
        });
        scanner?.addEventListener('change', addScannedCode);
        form.addEventListener('submit', (event) => {
            if (scannedCodes.length !== requiredCount) {
                event.preventDefault();
                if (feedback) feedback.textContent = `Pindai ${requiredCount} barcode unit sebelum menyetujui.`;
                scanner?.focus();
            }
        });
    });
    document.querySelector('[data-approval-scanner]')?.focus();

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
