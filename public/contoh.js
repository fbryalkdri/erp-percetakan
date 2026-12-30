(() => {
    'use strict';
    let events;
    // Styled replacement for window.confirm(): resolves true only when the user presses the confirm button.
    const ask = ({message, title, confirmLabel, danger = false}) => new Promise(resolve => {
        const dialog = document.querySelector('[data-confirm-dialog]');
        if (!dialog || typeof dialog.showModal !== 'function') { resolve(window.confirm(message)); return; }
        let heading = title, body = '';
        if (!heading) {
            const split = message.indexOf('?');
            heading = split > 0 ? message.slice(0, split + 1) : message;
            body = split > 0 ? message.slice(split + 1).trim() : '';
        } else body = message;
        dialog.querySelector('[data-confirm-title]').textContent = heading;
        const bodyEl = dialog.querySelector('[data-confirm-body]');
        bodyEl.textContent = body; bodyEl.hidden = body === '';
        const ok = dialog.querySelector('[data-confirm-ok]');
        const cancel = dialog.querySelector('[data-confirm-cancel]');
        ok.textContent = confirmLabel || (danger ? 'Hapus' : 'Lanjutkan');
        ok.classList.toggle('danger-fill', danger);
        dialog.classList.toggle('is-danger', danger);
        dialog.returnValue = '';
        dialog.addEventListener('close', () => resolve(dialog.returnValue === 'ok'), {once: true});
        dialog.showModal();
        // A destructive action starts on the safe choice.
        (danger ? cancel : ok).focus();
    });
    document.addEventListener('click', event => {
        const dialog = event.target.closest?.('[data-confirm-dialog]');
        if (dialog && event.target === dialog) dialog.close('cancel');
    });
    const initializePage = () => {
        events?.abort();
        events = new AbortController();
        const signal = events.signal;
        const passwordToggle = document.querySelector('[data-password-toggle]');
        if (passwordToggle) {
            passwordToggle.hidden = false;
            passwordToggle.addEventListener('click', () => {
                const input = document.getElementById(passwordToggle.getAttribute('aria-controls'));
                const visible = input.type === 'password';
                input.type = visible ? 'text' : 'password';
                passwordToggle.textContent = visible ? 'Sembunyikan' : 'Tampilkan';
                passwordToggle.setAttribute('aria-pressed', String(visible));
            });
        }
        document.querySelector('[data-login-form]')?.addEventListener('submit', event => {
            const submit = event.target.querySelector('[data-login-submit]');
            submit.disabled = true;
            submit.textContent = 'Memproses\u2026';
        });
        window.addEventListener('pageshow', () => {
            const submit = document.querySelector('[data-login-submit]');
            if (submit) { submit.disabled = false; submit.textContent = 'Masuk'; }
        }, {signal});
        const money = value => 'Rp' + new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(Number(value) || 0);
        const number = element => Number(element?.value || 0);
        const productTotal = (quantity, unitPrice, pricing) => pricing ? Math.floor(quantity / pricing.quantity) * pricing.price + (quantity % pricing.quantity) * unitPrice : quantity * unitPrice;
        const packageNote = (quantity, unitPrice, pricing) => pricing ? `${Math.floor(quantity / pricing.quantity)} paket x ${pricing.quantity} barang @ ${money(pricing.price)} + ${quantity % pricing.quantity} barang @ ${money(unitPrice)} = ${money(productTotal(quantity, unitPrice, pricing))}` : `${quantity} barang x ${money(unitPrice)} = ${money(quantity * unitPrice)}`;
        const notify = message => {
            const toast = document.querySelector('.toast');
            if (!toast) return;
            toast.textContent = message; toast.hidden = false;
            clearTimeout(notify.timer); notify.timer = setTimeout(() => { toast.hidden = true; }, 5000);
        };
        const sidebar = document.querySelector('#sidebar');
        const menu = document.querySelector('[data-menu-toggle]');
        const setMenu = open => {
            sidebar?.classList.toggle('open', open);
            document.querySelector('.nav-overlay')?.classList.toggle('open', open);
            menu?.setAttribute('aria-expanded', String(open));
            if (open) sidebar?.querySelector('a')?.focus();
        };
        menu?.addEventListener('click', () => setMenu(!sidebar?.classList.contains('open')), {signal});
        document.querySelector('[data-menu-close]')?.addEventListener('click', () => setMenu(false), {signal});
        document.addEventListener('keydown', event => {
            if (event.key === 'Escape') { setMenu(false); }
            if (event.key === '/' && !event.ctrlKey && !event.metaKey && !/INPUT|TEXTAREA|SELECT/.test(document.activeElement?.tagName || '')) {
                event.preventDefault(); document.querySelector('.global-search input')?.focus();
            }
        }, {signal});
        document.querySelectorAll('form[data-confirm]').forEach(form => form.addEventListener('submit', async event => {
            if (form.dataset.confirmed === '1') { delete form.dataset.confirmed; return; }
            event.preventDefault();
            const submitter = event.submitter;
            const danger = form.querySelector('input[name="_method"][value="DELETE"]') !== null || submitter?.classList.contains('danger');
            const text = submitter?.textContent.trim() || '';
            const confirmed = await ask({message: form.dataset.confirm, title: form.dataset.confirmTitle, danger,
                confirmLabel: form.dataset.confirmButton || (text && text.length <= 24 ? text : '')});
            if (!confirmed) return;
            form.dataset.confirmed = '1';
            form.requestSubmit(submitter || undefined);
        }, {signal}));
        document.querySelectorAll('[data-print]').forEach(button => button.addEventListener('click', () => window.print()));
        document.querySelectorAll('[data-copy]').forEach(button => button.addEventListener('click', async () => {
            const source = document.querySelector(button.dataset.copy);
            if (!source) return;
            try {
                await navigator.clipboard.writeText(source.value || source.textContent);
                notify(button.dataset.copyMessage || 'Laporan disalin. Siap ditempel ke WhatsApp.');
            } catch {
                const selection = window.getSelection();
                if (typeof source.select === 'function') source.select(); else { const range = document.createRange(); range.selectNodeContents(source); selection.removeAllRanges(); selection.addRange(range); }
                notify('Teks sudah dipilih. Salin dengan Ctrl+C.');
            }
        }));
        const selectionInputs = [...document.querySelectorAll('[data-order-select]')];
        const updateSelection = () => {
            const count = selectionInputs.filter(input => input.checked).length;
            document.querySelectorAll('[data-selection-submit]').forEach(button => { button.disabled = count === 0; });
            document.querySelectorAll('[data-selection-count]').forEach(label => { label.textContent = String(count); });
        };
        selectionInputs.forEach(input => input.addEventListener('change', updateSelection));
        document.querySelector('[data-select-all]')?.addEventListener('change', event => {
            selectionInputs.forEach(input => { input.checked = event.target.checked; }); updateSelection();
        });
        updateSelection();
        const catalogForm = document.querySelector('[data-product-catalog-form]');
        if (catalogForm) {
            const catalogType = catalogForm.elements.namedItem('type');
            const unitPricing = catalogForm.querySelector('[data-unit-pricing]');
            const tierPricing = catalogForm.querySelector('[data-tier-pricing]');
            const packageToggle = catalogForm.querySelector('[data-catalog-package-toggle]');
            const packageFields = catalogForm.querySelector('[data-catalog-package-fields]');
            const syncCatalogPricing = () => {
                const tiered = catalogType.selectedOptions[0]?.dataset.tiered === '1';
                const targetPrice = tiered ? tierPricing.querySelector('[name$="[unit_price]"]') : catalogForm.elements.namedItem('unit_price');
                const sourcePrice = tiered ? catalogForm.elements.namedItem('unit_price') : tierPricing.querySelector('[name$="[unit_price]"]');
                const targetCost = tiered ? tierPricing.querySelector('[name$="[unit_cost]"]') : catalogForm.elements.namedItem('unit_cost');
                const sourceCost = tiered ? catalogForm.elements.namedItem('unit_cost') : tierPricing.querySelector('[name$="[unit_cost]"]');
                if (targetPrice && sourcePrice && targetPrice.value === '' && sourcePrice.value !== '') {
                    targetPrice.value = sourcePrice.value;
                    targetCost.value = sourceCost.value;
                }
                unitPricing.hidden = tiered; unitPricing.disabled = tiered;
                tierPricing.hidden = !tiered; tierPricing.disabled = !tiered;
                if (packageFields) {
                    packageFields.hidden = tiered || !packageToggle.checked;
                    packageFields.disabled = tiered || !packageToggle.checked;
                }
            };
            catalogType.addEventListener('change', syncCatalogPricing);
            packageToggle?.addEventListener('change', syncCatalogPricing);
            syncCatalogPricing();
        }
        document.querySelectorAll('[data-add-tier]').forEach(button => button.addEventListener('click', () => {
            const list = document.querySelector('#tier-list');
            const template = document.querySelector('#tier-template');
            const index = Number(list.dataset.nextIndex || 0);
            const fragment = template.content.cloneNode(true);
            fragment.querySelectorAll('[name]').forEach(input => { input.name = input.name.replace('__INDEX__', String(index)); });
            list.append(fragment); list.dataset.nextIndex = String(index + 1);
        }));
        document.addEventListener('click', event => {
            const remove = event.target.closest('[data-remove-tier]');
            if (remove) {
                if (document.querySelectorAll('#tier-list .tier-row').length > 1) remove.closest('.tier-row').remove();
                else notify('Produk memerlukan minimal satu tier harga.');
            }
        }, {signal});
        document.querySelectorAll('[data-cost-form]').forEach(form => {
            const rows = form.querySelector('[data-cost-rows]');
            const template = form.querySelector('[data-cost-template]');
            const panel = form.closest('.cost-panel');
            let nextIndex = rows.children.length;
            const updateCosts = () => {
                const lines = [...rows.querySelectorAll('[data-cost-row]')];
                let estimate = 0; let actual = 0; let missing = false; let filled = 0;
                lines.forEach(row => {
                    estimate += number(row.querySelector('[data-cost-estimate]'));
                    const actualInput = row.querySelector('[data-cost-actual]');
                    const qty = row.querySelector('[data-cost-qty]');
                    const unit = row.querySelector('[data-cost-unit]');
                    const unitPrice = row.querySelector('[data-cost-unit-price]');
                    const usage = qty && qty.value.trim() !== '';
                    if (qty) {
                        // Mirror the server: actual = usage x unit price, rounded to the nearest rupiah.
                        qty.required = unit.value.trim() !== '' || unitPrice.value.trim() !== '';
                        unit.required = usage;
                        actualInput.readOnly = usage;
                        actualInput.closest('.cost-actual')?.classList.toggle('is-computed', usage);
                        if (usage) actualInput.value = unitPrice.value.trim() === '' ? '' : String(Math.round(Number(qty.value) * Number(unitPrice.value) + 1e-9));
                    }
                    const hasContent = [...row.querySelectorAll('input')].some(input => input.value.trim() !== '');
                    if (hasContent) filled++;
                    if (actualInput.value === '') { if (hasContent) missing = true; } else actual += number(actualInput);
                });
                form.querySelector('[data-cost-total="estimate"]').textContent = money(estimate);
                form.querySelector('[data-cost-total="actual"]').textContent = money(actual);
                form.querySelector('[data-cost-missing]').hidden = !missing;
                const count = panel?.querySelector('[data-cost-count]');
                if (count) count.textContent = filled ? `${filled} baris` : 'Belum diisi';
                lines.forEach(row => {
                    const remove = row.querySelector('[data-remove-cost]');
                    remove.disabled = lines.length === 1;
                    remove.title = lines.length === 1 ? 'Minimal satu baris biaya' : 'Hapus baris';
                });
                form.querySelector('[data-add-cost]').disabled = lines.length >= 50;
            };
            form.addEventListener('click', event => {
                if (!(event.target instanceof Element)) return;
                if (event.target.closest('[data-add-cost]') && rows.children.length < 50) {
                    const row = template.content.cloneNode(true);
                    row.querySelectorAll('[name]').forEach(input => {
                        input.name = input.name.replace('__ROW__', String(nextIndex));
                    });
                    nextIndex += 1;
                    rows.append(row);
                    rows.lastElementChild.querySelector('input').focus();
                    updateCosts();
                }
                const remove = event.target.closest('[data-remove-cost]');
                if (remove && !remove.disabled && rows.children.length > 1) {
                    const row = remove.closest('[data-cost-row]');
                    (row.nextElementSibling || row.previousElementSibling)?.querySelector('input')?.focus();
                    row.remove();
                    updateCosts();
                }
            }, {signal});
            form.addEventListener('input', updateCosts, {signal});
            updateCosts();
        });
        document.querySelectorAll('input[type="file"]').forEach(input => {
            if (input.dataset.filePicker) return;
            input.dataset.filePicker = '1';
            input.classList.add('file-native');
            const picker = document.createElement('span');
            picker.className = 'file-picker';
            picker.setAttribute('aria-hidden', 'true');
            const button = document.createElement('span');
            button.className = 'file-picker-button';
            button.textContent = 'Pilih file';
            const name = document.createElement('span');
            name.className = 'file-picker-name';
            const showName = () => {
                const files = [...(input.files || [])];
                name.textContent = files.length ? files.map(file => file.name).join(', ') : 'Belum ada file dipilih';
                picker.classList.toggle('has-file', files.length > 0);
            };
            picker.append(button, name);
            input.after(picker);
            input.addEventListener('change', showName, {signal});
            showName();
        });
        document.querySelectorAll('[data-month-input]').forEach(input => {
            const sync = () => input.parentElement.classList.toggle('is-empty', input.value === '');
            input.addEventListener('input', sync, {signal});
            input.addEventListener('change', sync, {signal});
            sync();
        });
        document.querySelectorAll('table.stack-table').forEach(table => {
            // Phone layout stacks each row as a card; reuse the column headings as cell labels.
            const headings = [...table.querySelectorAll('thead th')].map(th => th.textContent.trim());
            table.querySelectorAll('tbody tr').forEach(row => [...row.children].forEach((cell, index) => {
                if (headings[index] && !cell.dataset.label) cell.dataset.label = headings[index];
            }));
        });
        document.querySelectorAll('.table-wrap').forEach(wrap => {
            const hint = wrap.previousElementSibling?.matches('[data-scroll-hint]') ? wrap.previousElementSibling : null;
            const updateScroll = () => {
                const scrollable = wrap.scrollWidth - wrap.clientWidth > 4;
                wrap.classList.toggle('is-scrollable', scrollable);
                wrap.classList.toggle('at-start', wrap.scrollLeft <= 4);
                wrap.classList.toggle('at-end', wrap.scrollLeft + wrap.clientWidth >= wrap.scrollWidth - 4);
                if (hint) hint.hidden = !scrollable || wrap.scrollLeft + wrap.clientWidth >= wrap.scrollWidth - 4;
            };
            wrap.addEventListener('scroll', updateScroll, {passive: true, signal});
            window.addEventListener('resize', updateScroll, {signal});
            updateScroll();
        });
        document.querySelectorAll('[data-kanban]').forEach(board => {
            const hint = board.previousElementSibling?.querySelector('[data-kanban-hint]') || null;
            if (!hint) return;
            const updateHint = () => {
                const overflow = board.scrollWidth - board.clientWidth > 4;
                const atEnd = board.scrollLeft + board.clientWidth >= board.scrollWidth - 4;
                hint.hidden = !overflow;
                hint.textContent = atEnd ? '\u2190 Geser kembali untuk melihat tahap awal' : 'Geser papan ke samping untuk melihat tahap lainnya \u2192';
                board.classList.toggle('has-more', overflow && !atEnd);
            };
            board.addEventListener('scroll', updateHint, {passive: true, signal});
            window.addEventListener('resize', updateHint, {signal});
            updateHint();
        });
        const accDialog = document.querySelector('[data-acc-dialog]');
        const askAccDuration = (label, legacy) => new Promise(resolve => {
            if (!accDialog) { resolve(null); return; }
            const form = accDialog.querySelector('[data-acc-dialog-form]');
            const custom = accDialog.querySelector('[data-acc-custom]');
            const customHours = accDialog.querySelector('[data-acc-custom-hours]');
            const legacyLine = accDialog.querySelector('[data-acc-legacy]');
            const legacySkip = accDialog.querySelector('[data-acc-legacy-skip]');
            const options = accDialog.querySelector('[data-acc-duration-options]');
            const error = accDialog.querySelector('[data-acc-dialog-error]');
            accDialog.querySelector('[data-acc-dialog-order]').textContent = `${label}. Tentukan berapa lama pelanggan dapat memeriksa dan menyetujui desain.`;
            legacyLine.hidden = !legacy; legacySkip.checked = false;
            error.hidden = true;
            const sync = () => {
                const choice = form.querySelector('[name=acc_choice]:checked')?.value;
                custom.hidden = choice !== 'custom' || legacySkip.checked;
                options.disabled = legacySkip.checked;
            };
            const controller = new AbortController();
            const finish = value => { controller.abort(); if (accDialog.open) accDialog.close(); resolve(value); };
            form.addEventListener('change', sync, {signal: controller.signal});
            form.addEventListener('submit', event => {
                event.preventDefault();
                if (legacySkip.checked) { finish({legacy: true}); return; }
                const choice = form.querySelector('[name=acc_choice]:checked')?.value;
                const hours = choice === 'custom' ? Number(customHours.value) : Number(choice);
                if (!Number.isInteger(hours) || hours < 1 || hours > 8760) {
                    error.textContent = 'Isi durasi berupa jam bulat antara 1 dan 8760.';
                    error.hidden = false; customHours.focus(); return;
                }
                finish({hours});
            }, {signal: controller.signal});
            accDialog.querySelectorAll('[data-acc-dialog-cancel]').forEach(button => button.addEventListener('click', () => finish(null), {signal: controller.signal}));
            accDialog.addEventListener('cancel', () => finish(null), {signal: controller.signal});
            signal.addEventListener('abort', () => finish(null), {once: true});
            sync();
            accDialog.showModal();
            form.querySelector('[name=acc_choice]:checked')?.focus();
        });
        const accExtra = async (element, stage) => {
            if (stage !== 'ACC' || !element.dataset.accFlow) return {};
            const answer = await askAccDuration(element.dataset.orderLabel || 'Order', element.dataset.accFlow === 'legacy');
            if (!answer) return null;
            return answer.legacy ? {} : {acc_duration_hours: answer.hours};
        };
        document.querySelectorAll('[data-acc-stage-form]').forEach(stageForm => stageForm.addEventListener('submit', async event => {
            if (stageForm.dataset.accReady === '1') { stageForm.dataset.accReady = ''; return; }
            if (stageForm.elements.namedItem('stage').value !== 'ACC') return;
            event.preventDefault();
            const extra = await accExtra(stageForm, 'ACC');
            if (!extra) return;
            stageForm.querySelector('input[name=acc_duration_hours]')?.remove();
            if (extra.acc_duration_hours) {
                const input = document.createElement('input');
                input.type = 'hidden'; input.name = 'acc_duration_hours'; input.value = String(extra.acc_duration_hours);
                stageForm.append(input);
            }
            stageForm.dataset.accReady = '1';
            stageForm.requestSubmit();
        }, {signal}));
        const formatRemaining = seconds => {
            const days = Math.floor(seconds / 86400);
            const hours = Math.floor((seconds % 86400) / 3600);
            const minutes = Math.floor((seconds % 3600) / 60);
            return `${days ? `${days} hari ` : ''}${hours} jam ${minutes} menit`;
        };
        const timers = [...document.querySelectorAll('[data-acc-timer]')];
        const updateTimers = () => timers.forEach(timer => {
            const start = Date.parse(timer.dataset.started);
            const deadline = Date.parse(timer.dataset.deadline);
            if (Number.isNaN(start) || Number.isNaN(deadline)) return;
            const now = Date.now();
            const remaining = Math.max(0, Math.floor((deadline - now) / 1000));
            const elapsed = Math.max(0, Math.floor((now - start) / 1000));
            const expired = now >= deadline;
            const color = expired ? 'expired' : remaining <= 6 * 3600 ? 'red' : elapsed > 12 * 3600 ? 'yellow' : 'green';
            const base = timer.classList.contains('acc-chip') ? 'acc-chip' : 'acc-timer';
            ['green', 'yellow', 'red', 'expired'].forEach(name => timer.classList.toggle(`${base}--${name}`, name === color));
            const text = timer.querySelector('[data-acc-remaining]');
            if (text) text.textContent = expired ? (base === 'acc-chip' ? 'Tenggat ACC lewat' : 'Akses pelanggan ditutup') : (base === 'acc-chip' ? `Sisa ${formatRemaining(remaining)}` : formatRemaining(remaining));
            const progress = timer.querySelector('[data-acc-progress]');
            if (progress) progress.style.transform = `scaleX(${Math.min(1, Math.max(0, (now - start) / (deadline - start)))})`;
        });
        if (timers.length) {
            updateTimers();
            const timerInterval = setInterval(updateTimers, 30000);
            signal.addEventListener('abort', () => clearInterval(timerInterval));
        }
        document.querySelectorAll('[data-acc-share]').forEach(async share => {
            const status = share.querySelector('[data-acc-share-status]');
            const bubble = share.querySelector('[data-acc-share-bubble]');
            try {
                const response = await fetch(share.dataset.accShare, {headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'}, credentials: 'same-origin', cache: 'no-store', signal});
                if (!response.ok) throw new Error('Tautan dan PIN belum tersedia. Muat ulang halaman.');
                const result = await response.json();
                share.querySelector('[data-acc-share-link]').value = result.link;
                share.querySelector('[data-acc-share-pin]').value = result.pin;
                share.querySelector('[data-acc-share-message]').value = result.message;
                if (bubble) bubble.textContent = result.message;
                share.querySelectorAll('[data-acc-share-ready]').forEach(button => { button.disabled = false; });
                const wa = share.querySelector('[data-acc-share-wa]');
                wa.href = `https://wa.me/${share.dataset.waPhone || ''}?text=${encodeURIComponent(result.message)}`;
                wa.removeAttribute('aria-disabled');
                const preview = share.querySelector('[data-acc-share-preview]');
                preview.href = result.link; preview.hidden = false;
            } catch (error) {
                if (error.name === 'AbortError') return;
                status.textContent = error.message;
                if (bubble) bubble.textContent = 'Pesan belum bisa dimuat.';
                share.classList.add('is-failed');
            } finally {
                share.removeAttribute('aria-busy');
            }
        });
        const moveCard = async (card, stage) => {
            if (!card || card.dataset.busy === '1') return;
            const extra = await accExtra(card, stage);
            if (!extra) return;
            card.dataset.busy = '1';
            card.setAttribute('aria-busy', 'true');
            try {
                const response = await fetch(card.dataset.stageUrl, {
                    method: 'PATCH', headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content},
                    body: JSON.stringify({stage, version: Number(card.dataset.version), ...extra})
                });
                if (!response.ok) {
                    const result = await response.json().catch(() => ({}));
                    throw new Error(Object.values(result.errors || {}).flat()[0] || 'Tahap belum tersimpan. Silakan coba lagi.');
                }
                notify(`${card.querySelector('.order-id')?.textContent || 'Order'} dipindahkan ke ${stage}.`);
                if (window.ContohLive) { await window.ContohLive.refresh(); window.ContohLive.changed(); }
                else window.location.reload();
            } catch (error) { notify(error.message); card.dataset.busy = '0'; card.removeAttribute('aria-busy'); }
        };
        document.querySelectorAll('.kanban-card[draggable]').forEach(card => {
            const board = card.closest('.kanban');
            card.addEventListener('dragstart', event => { event.dataTransfer.setData('text/plain', card.dataset.orderId); card.classList.add('dragging'); board?.classList.add('is-dragging'); });
            card.addEventListener('dragend', () => { card.classList.remove('dragging'); board?.classList.remove('is-dragging'); });
            card.querySelector('[data-advance-stage]')?.addEventListener('click', event => {
                const button = event.currentTarget;
                const stage = button.dataset.advanceStage;
                if (button.hasAttribute('data-advance-final')) {
                    ask({message: `Tandai ${card.querySelector('.order-id')?.textContent || 'order ini'} sebagai ${stage}? Kartu akan keluar dari papan.`, confirmLabel: `Tandai ${stage}`})
                        .then(confirmed => { if (confirmed) moveCard(card, stage); });
                    return;
                }
                moveCard(card, stage);
            }, {signal});
        });
        document.querySelectorAll('.kanban-column[data-stage]').forEach(column => {
            column.addEventListener('dragover', event => { event.preventDefault(); column.classList.add('drag-over'); });
            column.addEventListener('dragleave', () => column.classList.remove('drag-over'));
            column.addEventListener('drop', async event => {
                event.preventDefault(); column.classList.remove('drag-over');
                column.closest('.kanban')?.classList.remove('is-dragging');
                const id = event.dataTransfer.getData('text/plain');
                if (!/^\d+$/.test(id)) return;
                const card = document.querySelector(`.kanban-card[data-order-id="${id}"]`);
                if (!card || card.closest('.kanban-column') === column) return;
                moveCard(card, column.dataset.stage);
            });
        });
        const draftOwner = document.body.dataset.draftOwner || '';
        const draftPrefix = 'contoh.order.draft.v2.';
        const draftKey = draftPrefix + draftOwner;
        const draftMaxAge = 24 * 60 * 60 * 1000;
        const logoutKey = 'contoh.session.logout';
        const clearDrafts = () => {
            try {
                for (const key of Object.keys(localStorage)) {
                    if (key.startsWith('contoh.order.draft.')) localStorage.removeItem(key);
                }
            } catch { /* Storage may be disabled by the browser. */ }
        };
        try {
            const hadLegacyDraft = localStorage.getItem('contoh.order.draft.v1') !== null;
            localStorage.removeItem('contoh.order.draft.v1');
            if (document.body.dataset.clearDraft === '1') {
                if (draftOwner) localStorage.removeItem(draftKey);
                else {
                    clearDrafts();
                    localStorage.setItem(logoutKey, String(Date.now()));
                }
            }
            for (const key of Object.keys(localStorage)) {
                if (!key.startsWith(draftPrefix)) continue;
                try {
                    const stored = JSON.parse(localStorage.getItem(key) || 'null');
                    const age = Date.now() - Number(stored?.savedAt);
                    if (!stored || stored.owner !== key.slice(draftPrefix.length) || !Number.isFinite(age) || age < 0 || age > draftMaxAge || (draftOwner && key !== draftKey)) localStorage.removeItem(key);
                } catch { localStorage.removeItem(key); }
            }
            if (hadLegacyDraft) {
                const message = 'Draft lama di perangkat ini dihapus untuk melindungi data pelanggan. Draft baru tersimpan selama 24 jam.';
                const notice = document.querySelector('[data-draft-notice]');
                if (notice) { notice.textContent = message; notice.hidden = false; }
                else notify(message);
            }
        } catch { /* Invalid or unavailable storage must not prevent using the form. */ }
        window.addEventListener('storage', event => {
            if (event.key === logoutKey && event.newValue && draftOwner) {
                clearDrafts();
                window.location.replace(document.body.dataset.loginUrl);
            }
        }, {signal});
        document.querySelector('[data-logout]')?.addEventListener('submit', async event => {
            const logout = event.currentTarget;
            let hasDraft = false;
            try { hasDraft = localStorage.getItem(draftKey) !== null; } catch {}
            if (hasDraft && logout.dataset.confirmed !== '1') {
                event.preventDefault();
                if (!await ask({message: 'Keluar dan hapus draft order? Draft yang belum disimpan di perangkat ini akan hilang.', confirmLabel: 'Keluar', danger: true})) return;
                logout.dataset.confirmed = '1';
                logout.requestSubmit();
                return;
            }
            clearDrafts();
        }, {signal});
        const form = document.querySelector('#order-form');
        const bankDialog = document.querySelector('#bank-account-dialog');
        const bankForm = bankDialog?.querySelector('[data-bank-create]');
        document.querySelectorAll('[data-bank-open]').forEach(button => button.addEventListener('click', () => bankDialog?.showModal()));
        bankDialog?.querySelectorAll('[data-bank-close]').forEach(button => button.addEventListener('click', () => bankDialog.close()));
        bankForm?.addEventListener('submit', async event => {
            event.preventDefault();
            const submit = bankForm.querySelector('[type=submit]');
            const errors = bankForm.querySelector('[data-bank-errors]');
            submit.disabled = true;
            errors.hidden = true;
            try {
                const response = await fetch(bankForm.action, {method: 'POST', headers: {'Accept': 'application/json'}, body: new FormData(bankForm)});
                const result = await response.json().catch(() => ({}));
                if (!response.ok) {
                    throw new Error(Object.values(result.errors || {}).flat().join(' ') || ([401, 419].includes(response.status) ? 'Sesi berakhir. Muat ulang halaman untuk melanjutkan.' : 'Rekening belum tersimpan. Silakan coba lagi.'));
                }
                const select = document.getElementById(bankDialog.dataset.bankTarget);
                if (!select || typeof result.key !== 'string' || typeof result.label !== 'string') throw new Error('Rekening tersimpan, tetapi pilihan belum diperbarui. Muat ulang halaman.');
                select.add(new Option(result.label, result.key, true, true));
                select.dispatchEvent(new Event('change', {bubbles: true}));
                bankForm.reset();
                bankDialog.close();
                notify('Rekening berhasil ditambahkan dan dipilih.');
                window.ContohLive?.changed();
                if (select.hasAttribute('data-bank-auto-apply')) select.form.requestSubmit();
            } catch (error) {
                errors.textContent = error.message;
                errors.hidden = false;
                errors.focus();
            } finally {
                submit.disabled = false;
            }
        });
        document.querySelectorAll('[data-payment-entry]').forEach(entry => {
            const kind = entry.elements.namedItem('type');
            const syncPayment = () => {
                const refund = kind.value === 'Refund';
                entry.elements.namedItem('amount').max = refund ? entry.dataset.refundable : entry.dataset.balance;
                entry.querySelector('[data-payment-label]').textContent = refund ? 'Nominal refund (Rp)' : 'Nominal diterima (Rp)';
                entry.querySelector('[data-payment-date-label]').textContent = refund ? 'Tanggal refund' : 'Tanggal diterima';
                entry.querySelector('[data-refund-note]').hidden = !refund;
                const submit = entry.querySelector('[data-payment-submit]');
                submit.textContent = refund ? 'Catat refund' : 'Catat pembayaran';
                submit.classList.toggle('danger', refund);
                submit.classList.toggle('primary', !refund);
                const allocation = entry.querySelector('[data-payment-allocation]');
                if (allocation) allocation.textContent = refund ? 'Refund dibagi proporsional menurut pembayaran bersih setiap order.' : 'Pembayaran dibagi proporsional menurut sisa tagihan setiap order.';
            };
            kind.addEventListener('change', syncPayment);
            syncPayment();
        });
        if (!form) return;
        const data = JSON.parse(document.querySelector('#order-form-data').textContent);
        const field = name => form.elements.namedItem(name);
        const type = field('type');
        const product = field('product_id');
        const productSource = field('product_source');
        const mainPackageToggle = form.querySelector('[data-main-package-toggle]');
        const availableMainPackage = () => {
            if (isCustomProduct()) return null;
            const catalogPackage = data.products.find(item => item.id === Number(product.value))?.package_pricing;
            return data.editing && data.productId === Number(product.value) ? (data.packageSnapshot || catalogPackage) : catalogPackage;
        };
        const mainPackage = () => mainPackageToggle?.checked ? availableMainPackage() : null;
        const syncMainPackage = (reset = false) => {
            const wrapper = form.querySelector('[data-main-package]');
            if (!wrapper) return;
            const pricing = availableMainPackage();
            wrapper.hidden = !pricing; wrapper.disabled = !pricing;
            wrapper.querySelector('[data-main-package-quote]').value = pricing ? `${pricing.quantity}:${pricing.price}` : '';
            if (reset) mainPackageToggle.checked = !!pricing;
        };
        const paymentAmounts = [...form.querySelectorAll('[data-payment-amount]')];
        const initialPaymentSelect = field('initial_payment');
        const initialPaymentMode = () => initialPaymentSelect ? initialPaymentSelect.value : (field('dp_received')?.checked ? 'DP' : 'none');
        const additionalContainer = form.querySelector('[data-additional-items]');
        const additionalRows = () => [...(additionalContainer?.querySelectorAll('[data-additional-item]') || [])];
        const itemField = (row, name) => row.querySelector(`[data-item-field="${name}"]`);
        let nextItemIndex = additionalRows().reduce((next, row) => Math.max(next, Number(row.dataset.index) + 1), 0);
        const isCustomProduct = () => productSource ? productSource.value === 'custom' : type.value === 'lainnya';
        const dp = field('dp_target');
        let manualDp = data.editing || dp.value !== '';
        let manualPrice = data.editing;
        const updateType = () => {
            const custom = isCustomProduct();
            document.querySelector('[data-custom-product]').hidden = !custom;
            document.querySelector('[data-catalog-product]').hidden = custom;
            field('product_name').required = custom;
            product.required = !custom;
            product.disabled = custom;
            [...product.options].forEach(option => { if (option.value) option.hidden = option.dataset.type !== type.value; });
            const selected = product.selectedOptions[0];
            if (selected?.value && selected.dataset.type !== type.value) product.value = '';
            document.querySelector('[data-supplier-costs]').hidden = type.value !== 'undangan_reseller';
            const designerField = document.querySelector('[data-design-owner-field]');
            if (designerField) {
                const production = type.value === 'undangan_produksi';
                const designerInput = designerField.querySelector('input');
                designerField.hidden = !production;
                designerInput.disabled = !production;
                designerInput.required = production && designerField.dataset.required === '1';
            }
            syncMainPackage();
        };
        const productTier = (productId, qty) => {
            const selected = data.products.find(item => item.id === Number(productId));
            if (!selected) return {};
            if (selected.uses_tiers === false) return {tier: selected.tiers[0], matched: true, flat: true};
            const matched = selected.tiers.find(tier => qty >= tier.min_quantity && (tier.max_quantity === null || qty <= tier.max_quantity));
            const lower = selected.tiers.filter(tier => qty >= tier.min_quantity).at(-1);
            return {tier: matched || lower || selected.tiers[0], matched};
        };
        const availableItemPackage = row => {
            if (itemField(row, 'product_source').value !== 'catalog') return null;
            const productId = Number(itemField(row, 'product_id').value);
            const previous = data.additionalPackageSnapshots?.[row.querySelector('[name$="[id]"]').value];
            const catalogPackage = data.products.find(item => item.id === productId)?.package_pricing;
            return previous?.product_id === productId ? (previous.package_pricing || catalogPackage) : catalogPackage;
        };
        const applyTier = () => {
            if (isCustomProduct() || manualPrice || !product.value) return;
            const {tier, matched, flat} = productTier(product.value, number(field('quantity')));
            if (tier) {
                field('unit_price').value = tier.unit_price; field('unit_cost').value = tier.unit_cost;
            }
            const hint = document.querySelector('[data-tier-hint]');
            hint.textContent = tier ? (flat ? 'Harga per barang tetap. Total mengikuti kuantitas dikali harga satuan.' : (matched ? 'Harga mengikuti tier kuantitas. Anda dapat menyesuaikannya.' : 'Kuantitas di luar rentang tier. Harga dari batas minimum terdekat digunakan; periksa harga satuan.')) : 'Produk ini belum memiliki harga.';
        };
        const syncAdditionalItem = row => {
            const fee = itemField(row, 'product_source').value === 'fee';
            const internalFee = fee && itemField(row, 'fee_scope').value === 'internal';
            const custom = itemField(row, 'product_source').value !== 'catalog';
            row.querySelector('[data-item-catalog]').hidden = custom;
            row.querySelector('[data-item-custom]').hidden = !custom;
            itemField(row, 'product_id').disabled = custom;
            itemField(row, 'product_id').required = !custom;
            itemField(row, 'product_name').disabled = !custom;
            itemField(row, 'product_name').required = custom;
            row.querySelector('[data-item-heading]').textContent = fee ? (internalFee ? 'Fee / biaya internal' : 'Tambahan biaya (lama)') : 'Barang tambahan';
            row.querySelector('[data-item-name-label]').textContent = fee ? 'Nama fee / komisi *' : 'Nama barang custom *';
            row.querySelector('[data-item-price-label]').textContent = fee ? 'Nominal fee (Rp) *' : 'Harga satuan (Rp) *';
            row.querySelector('[data-item-subtotal-label]').textContent = fee ? 'Subtotal fee' : 'Subtotal barang';
            row.querySelector('[data-remove-item]').textContent = fee ? 'Hapus fee' : 'Hapus barang';
            row.querySelector('[data-item-quantity]').hidden = fee;
            row.querySelector('[data-item-cost]').hidden = fee;
            row.querySelector('[data-item-fee-note]').hidden = !fee;
            row.querySelector('[data-item-fee-note]').textContent = internalFee ? 'Biaya yang ditanggung perusahaan, misalnya komisi mitra. Mengurangi laba melalui HPP, tidak menambah tagihan dan tidak tampil pada invoice pelanggan. Hindari mencatat biaya yang sama lagi sebagai pengeluaran.' : 'Catatan lama ini masih menambah tagihan pelanggan. Pilih biaya internal untuk mengubahnya menjadi pengurang laba setelah memeriksa pembayaran.';
            row.querySelector('[data-item-fee-scope]').hidden = !fee || row.dataset.legacyFee !== '1';
            itemField(row, 'fee_scope').disabled = !fee;
            itemField(row, 'quantity').readOnly = fee;
            itemField(row, 'unit_cost').disabled = fee;
            if (fee) { itemField(row, 'quantity').value = '1'; itemField(row, 'unit_cost').value = '0'; }
            const packageWrapper = row.querySelector('[data-item-package]');
            if (packageWrapper) {
                packageWrapper.hidden = !availableItemPackage(row);
                packageWrapper.disabled = !availableItemPackage(row);
                const pricing = availableItemPackage(row);
                packageWrapper.querySelector('[data-item-package-quote]').value = pricing ? `${pricing.quantity}:${pricing.price}` : '';
            }
            if (!custom && row.dataset.manualPrice !== '1') {
                const {tier} = productTier(itemField(row, 'product_id').value, number(itemField(row, 'quantity')));
                if (tier) {
                    itemField(row, 'unit_price').value = tier.unit_price;
                    itemField(row, 'unit_cost').value = tier.unit_cost;
                }
            }
        };
        const appendAdditionalItem = (index = nextItemIndex++) => {
            if (!additionalContainer || additionalRows().length >= 50) return null;
            const fragment = document.querySelector('#additional-item-template').content.cloneNode(true);
            const row = fragment.querySelector('[data-additional-item]');
            row.dataset.index = String(index);
            row.querySelectorAll('[name]').forEach(input => { input.name = input.name.replaceAll('__INDEX__', String(index)); });
            additionalContainer.append(fragment);
            nextItemIndex = Math.max(nextItemIndex, index + 1);
            syncAdditionalItem(row);
            return row;
        };
        const updateAdditionalCount = () => {
            if (!additionalContainer) return;
            const count = additionalRows().length;
            form.querySelector('[data-add-item]').disabled = count >= 50;
            form.querySelector('[data-additional-empty]').hidden = count > 0;
            form.querySelector('[data-additional-status]').textContent = `${count} / 50 barang tambahan`;
            form.querySelector('[data-additional-override]').hidden = count === 0 || field('total_override').value === '';
        };
        let conflictTimer;
        let conflictRequest;
        const checkConflicts = () => {
            clearTimeout(conflictTimer); conflictRequest?.abort();
            const warning = document.querySelector('[data-conflict-warning]');
            warning.hidden = true;
            if (isCustomProduct() || type.value !== 'hantaran' || !product.value || !field('event_date').value) return;
            conflictTimer = setTimeout(async () => {
                conflictRequest = new AbortController();
                const params = new URLSearchParams({product_id: product.value, event_date: field('event_date').value});
                if (form.dataset.orderId) params.set('except', form.dataset.orderId);
                try {
                    const response = await fetch(form.dataset.conflictsUrl + '?' + params, {headers: {Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest'}, signal: conflictRequest.signal});
                    if (!response.ok) throw new Error('Pemeriksaan jadwal belum tersedia.');
                    const result = await response.json();
                    if (result.orders.length) {
                        warning.textContent = 'Model hantaran juga digunakan dalam rentang 11 hari sebelum/sesudah acara: ' + result.orders.map(order => order.number + ' (' + order.customer_name + ')').join(', ') + '. Periksa jadwal sebelum melanjutkan.';
                        warning.hidden = false;
                    }
                } catch (error) {
                    if (error.name !== 'AbortError') { warning.textContent = 'Jadwal model hantaran belum dapat diperiksa. Periksa kalender sebelum menyimpan.'; warning.hidden = false; }
                }
            }, 250);
        };
        const calculate = () => {
            let base = productTotal(number(field('quantity')), number(field('unit_price')), mainPackage());
            let fee = 0;
            let customerFee = 0;
            const mainNote = form.querySelector('[data-main-package-note]');
            if (mainNote) mainNote.textContent = packageNote(number(field('quantity')), number(field('unit_price')), mainPackage());
            additionalRows().forEach(row => {
                const isFee = itemField(row, 'product_source').value === 'fee';
                const pricing = row.querySelector('[data-item-package-toggle]')?.checked ? availableItemPackage(row) : null;
                const subtotal = isFee ? number(itemField(row, 'unit_price')) : productTotal(number(itemField(row, 'quantity')), number(itemField(row, 'unit_price')), pricing);
                if (isFee && itemField(row, 'fee_scope').value === 'internal') fee += subtotal;
                else if (isFee) customerFee += subtotal;
                else base += subtotal;
                row.querySelector('[data-item-subtotal]').textContent = money(subtotal);
                const note = row.querySelector('[data-item-package-note]');
                if (note) note.textContent = packageNote(number(itemField(row, 'quantity')), number(itemField(row, 'unit_price')), pricing);
            });
            updateAdditionalCount();
            const feeSummary = document.querySelector('[data-fee-summary]');
            if (feeSummary) feeSummary.hidden = fee === 0;
            const customerFeeSummary = document.querySelector('[data-customer-fee-summary]');
            if (customerFeeSummary) customerFeeSummary.hidden = customerFee === 0;
            let addon = 0; let rental = Number(data.rentalTotal || 0);
            form.querySelectorAll('[data-addon-option]').forEach(row => {
                if (row.querySelector('[type=checkbox]').checked) addon += Number(row.dataset.price) * number(row.querySelector('[type=number]'));
            });
            form.querySelectorAll('[data-rental-option]').forEach(row => {
                if (row.querySelector('[type=checkbox]').checked) rental += Number(row.dataset.price) * number(row.querySelector('[type=number]'));
            });
            const basisPoints = Math.round(number(field('express_percent')) * 100);
            const express = Number((BigInt(Math.trunc(base + addon)) * BigInt(basisPoints) + 5000n) / 10000n);
            const normal = base + addon + express + rental + customerFee;
            const override = field('total_override');
            const beforeRefund = override && override.value !== '' ? number(override) : normal;
            const refund = paymentAmounts.length ? paymentAmounts.filter(input => input.dataset.paymentDirection === '-1').reduce((sum, input) => sum + number(input), 0) : Number(data.refunded || 0);
            const total = beforeRefund - refund;
            const paid = paymentAmounts.length ? paymentAmounts.reduce((sum, input) => sum + number(input) * Number(input.dataset.paymentDirection || 1), 0) : Number(data.paid || 0);
            const paymentError = document.querySelector('[data-payment-error]');
            const error = paid < 0 ? 'Refund tidak boleh melebihi pembayaran yang diterima.' : (total < 0 ? 'Nilai tagihan sebelum refund tidak boleh kurang dari total refund.' : (paid > total ? 'Total pembayaran tidak boleh melebihi total tagihan.' : ''));
            if (paymentError) { paymentError.hidden = !error; paymentError.textContent = error; }
            if (paymentAmounts.length) paymentAmounts[0].setCustomValidity(error);
            if (!manualDp) dp.value = String(Math.round(total / 2));
            if (refund > 0 && number(dp) > total) dp.value = String(Math.max(0, total));
            const initialAmount = initialPaymentMode() === 'Pelunasan' ? total : (initialPaymentMode() === 'DP' ? number(dp) : 0);
            for (const [key, value] of Object.entries({base, addon, express, rental, fee: -fee, customer_fee: customerFee, normal, total, refund: -refund, adjustment: beforeRefund - normal, dp: number(dp), paid, balance: total - paid, initial_payment_amount: initialAmount, initial_balance: total - initialAmount})) {
                document.querySelectorAll(`[data-total="${key}"]`).forEach(element => { element.textContent = money(value); });
            }
            const percentage = total > 0 ? number(dp) / total * 100 : 0;
            document.querySelector('[data-dp-percent]').textContent = percentage.toLocaleString('id-ID', {maximumFractionDigits: 2}) + '% dari total';
            const dpFields = document.querySelector('[data-dp-fields]');
            if (dpFields) {
                const received = initialPaymentMode() !== 'none';
                dpFields.hidden = !received;
                field('payment_date').required = received;
                field('payment_date').disabled = !received;
                field('payment_notes').disabled = !received;
            }
        };
        const saveDraft = () => {
            if (data.editing || !draftOwner) return;
            try {
                const values = [...new FormData(form).entries()].filter(([name]) => name !== '_token' && name !== '_method');
                const additionalManualPrices = Object.fromEntries(additionalRows().map(row => [row.dataset.index, row.dataset.manualPrice === '1']));
                localStorage.setItem(draftKey, JSON.stringify({owner: draftOwner, savedAt: Date.now(), values, manualDp, manualPrice, additionalManualPrices}));
                document.querySelector('[data-draft-status]').textContent = 'Draft tersimpan di perangkat ini selama 24 jam';
            } catch { document.querySelector('[data-draft-status]').textContent = 'Draft tidak dapat disimpan di perangkat ini'; }
        };
        if (!data.editing && !data.prefilled && !data.hasOldInput) {
            try {
                const stored = JSON.parse(localStorage.getItem(draftKey) || 'null');
                const saved = stored?.values;
                if (stored?.owner === draftOwner && Array.isArray(saved) && Date.now() - Number(stored.savedAt) <= draftMaxAge) {
                    const names = new Set(saved.map(([name]) => name));
                    names.forEach(name => {
                        const match = /^additional_items\[(\d+)\]/.exec(name);
                        const index = match ? Number(match[1]) : -1;
                        if (Number.isSafeInteger(index) && index >= 0 && index < 100000 && !additionalRows().some(row => Number(row.dataset.index) === index)) appendAdditionalItem(index);
                    });
                    [...form.elements].forEach(input => { if (input.type === 'checkbox') input.checked = saved.some(([name, value]) => name === input.name && String(value) === input.value); });
                    saved.forEach(([name, value]) => {
                        if (name === '_token' || name === '_method') return;
                        const input = field(name);
                        if (input && typeof input.value !== 'undefined' && input.type !== 'checkbox') input.value = value;
                    });
                    if (productSource && !names.has('product_source')) productSource.value = type.value === 'lainnya' ? 'custom' : 'catalog';
                    if (initialPaymentSelect && !names.has('initial_payment')) initialPaymentSelect.value = names.has('dp_received') ? 'DP' : 'none';
                    manualDp = stored.manualDp;
                    manualPrice = stored.manualPrice;
                    additionalRows().forEach(row => { row.dataset.manualPrice = stored.additionalManualPrices?.[row.dataset.index] ? '1' : '0'; });
                    const expressSelect = document.querySelector('[data-express-service]');
                    const selectedService = [...expressSelect.options].find(option => (option.dataset.label || '') === field('express_name').value);
                    if (selectedService) selectedService.selected = true;
                    document.querySelector('[data-draft-status]').textContent = 'Draft sebelumnya dipulihkan';
                }
            } catch { /* Storage can be unavailable in private browser modes. */ }
        }
        form.querySelector('[data-add-item]')?.addEventListener('click', () => {
            const row = appendAdditionalItem();
            if (!row) return;
            calculate(); saveDraft(); itemField(row, 'product_source').focus();
        });
        additionalContainer?.addEventListener('click', event => {
            const remove = event.target.closest('[data-remove-item]');
            if (!remove) return;
            remove.closest('[data-additional-item]').remove();
            calculate(); saveDraft(); form.querySelector('[data-add-item]').focus();
        });
        additionalContainer?.addEventListener('change', event => {
            const row = event.target.closest('[data-additional-item]');
            if (!row) return;
            if (['product_source', 'product_id'].includes(event.target.dataset.itemField)) {
                row.dataset.manualPrice = '0';
                const toggle = row.querySelector('[data-item-package-toggle]');
                if (toggle) toggle.checked = !!availableItemPackage(row);
            }
            syncAdditionalItem(row);
        });
        additionalContainer?.addEventListener('input', event => {
            const row = event.target.closest('[data-additional-item]');
            if (!row) return;
            if (['unit_price', 'unit_cost'].includes(event.target.dataset.itemField)) row.dataset.manualPrice = '1';
            if (event.target.dataset.itemField === 'unit_price') {
                const toggle = row.querySelector('[data-item-package-toggle]');
                if (toggle) toggle.checked = false;
            }
            if (event.target.dataset.itemField === 'quantity') syncAdditionalItem(row);
        });
        type.addEventListener('change', () => { manualPrice = false; updateType(); applyTier(); calculate(); saveDraft(); });
        productSource?.addEventListener('change', () => { manualPrice = isCustomProduct(); updateType(); syncMainPackage(true); applyTier(); calculate(); saveDraft(); });
        product.addEventListener('change', () => { manualPrice = false; syncMainPackage(true); applyTier(); calculate(); saveDraft(); });
        field('quantity').addEventListener('input', () => { applyTier(); calculate(); });
        field('unit_price').addEventListener('input', () => { manualPrice = true; if (mainPackageToggle) mainPackageToggle.checked = false; });
        dp.addEventListener('input', () => { manualDp = true; });
        document.querySelector('[data-express-service]').addEventListener('change', event => {
            const option = event.target.selectedOptions[0];
            field('express_name').value = option.dataset.label || '';
            field('express_percent').value = option.value || 0;
            calculate(); saveDraft();
        });
        const orderDate = field('order_date');
        const paymentDate = field('payment_date');
        if (!data.editing && orderDate && paymentDate) {
            let paymentDateFollowsOrder = !data.hasOldInput && paymentDate.value === orderDate.value;
            paymentDate.addEventListener('input', () => { paymentDateFollowsOrder = paymentDate.value === orderDate.value; });
            orderDate.addEventListener('input', () => { if (paymentDateFollowsOrder) paymentDate.value = orderDate.value; });
        }
        form.addEventListener('input', () => { calculate(); saveDraft(); });
        form.addEventListener('change', () => { calculate(); saveDraft(); });
        [type, product, productSource, field('event_date')].filter(Boolean).forEach(input => input.addEventListener('change', checkConflicts));
        form.addEventListener('submit', () => { saveDraft(); if (!window.ContohLive) form.querySelector('[type=submit]').disabled = true; });
        document.querySelector('[data-reset-draft]')?.addEventListener('click', () => {
            ask({message: 'Hapus draft order? Form akan dimulai lagi dari kosong.', confirmLabel: 'Hapus draft', danger: true}).then(confirmed => {
                if (!confirmed) return;
                try { localStorage.removeItem(draftKey); } catch {}
                window.location.assign(form.dataset.createUrl);
            });
        });
        const optionGroups = [...form.querySelectorAll('[data-option-group]')];
        const updateOptionGroups = () => {
            optionGroups.forEach(group => {
                const status = group.querySelector('[data-option-status]');
                let count = 0; let text = '';
                if (group.dataset.optionGroup === 'items') { count = additionalRows().length; text = count ? `${count} barang` : 'Belum ada'; }
                if (group.dataset.optionGroup === 'addons') { count = group.querySelectorAll('[data-addon-option] input[type=checkbox]:checked').length; text = count ? `${count} dipilih` : 'Tidak dipakai'; }
                if (group.dataset.optionGroup === 'express') {
                    count = number(field('express_percent')) > 0 ? 1 : 0;
                    text = count ? `${field('express_name').value || 'Express'} \u00b7 ${field('express_percent').value}%` : 'Reguler';
                }
                if (group.dataset.optionGroup === 'rental') {
                    count = Number(group.dataset.existing || 0) + group.querySelectorAll('[data-rental-option] input[type=checkbox]:checked').length;
                    text = count ? `${count} wadah` : 'Tidak dipakai';
                }
                status.textContent = text;
                status.classList.toggle('is-active', count > 0);
                if (count > 0 && !group.open && group.dataset.userClosed !== '1') group.open = true;
            });
        };
        optionGroups.forEach(group => group.querySelector('summary').addEventListener('click', () => {
            group.dataset.userClosed = group.open ? '1' : '0';
        }, {signal}));
        form.addEventListener('input', updateOptionGroups, {signal});
        form.addEventListener('change', updateOptionGroups, {signal});
        form.addEventListener('click', () => queueMicrotask(updateOptionGroups), {signal});
        form.addEventListener('invalid', event => {
            const group = event.target.closest('details');
            if (group && !group.open) group.open = true;
        }, {capture: true, signal});
        const stepLinks = [...document.querySelectorAll('[data-form-steps] a')];
        if (stepLinks.length && 'IntersectionObserver' in window) {
            const markStep = id => stepLinks.forEach(link => {
                const current = link.getAttribute('href') === `#${id}`;
                link.classList.toggle('active', current);
                if (current) link.setAttribute('aria-current', 'step'); else link.removeAttribute('aria-current');
            });
            const observer = new IntersectionObserver(entries => {
                const visible = entries.filter(entry => entry.isIntersecting).sort((a, b) => a.boundingClientRect.top - b.boundingClientRect.top)[0];
                if (visible) markStep(visible.target.id);
            }, {rootMargin: '-130px 0px -55% 0px'});
            stepLinks.forEach(link => { const section = document.querySelector(link.getAttribute('href')); if (section) observer.observe(section); });
            signal.addEventListener('abort', () => observer.disconnect());
            markStep(stepLinks[0].getAttribute('href').slice(1));
        }
        additionalRows().forEach(syncAdditionalItem);
        updateType(); calculate(); checkConflicts();
        updateOptionGroups();
    };
    initializePage();
    document.addEventListener('contoh:page-updated', initializePage);
})();

// "Cara pakai" closes when the person clicks elsewhere or presses Escape.
document.addEventListener('click', event => {
    document.querySelectorAll('details[data-page-guide][open]').forEach(guide => {
        if (!guide.contains(event.target)) guide.open = false;
    });
});
document.addEventListener('keydown', event => {
    if (event.key !== 'Escape') return;
    const guide = document.querySelector('details[data-page-guide][open]');
    if (!guide) return;
    guide.open = false;
    guide.querySelector('summary')?.focus();
});
