(() => {
    'use strict';
    if (!document.body.dataset.updatesUrl || !window.fetch || !window.DOMParser) return;

    const interval = 15000;
    const changedKey = 'contoh.data.changed';
    let revision = null;
    let checking = false;
    let writing = false;
    let reading = null;
    let generation = 0;
    let filterTimer;
    let lastInteraction = 0;

    const main = () => document.getElementById('main');
    const isFilter = form => form instanceof HTMLFormElement && form.method === 'get' && form.id !== 'invoice-selection' && !form.matches('.global-search');
    const status = (message, error = false) => {
        const label = document.querySelector('[data-live-status]');
        if (!label) return;
        label.textContent = message;
        label.hidden = !message;
        label.classList.toggle('negative', error);
    };
    // Fixed on screen, because the status line and error list sit at the top of the page, far from most forms.
    const toast = (message, error = false) => {
        let box = document.querySelector('[data-live-toast]');
        if (!box) {
            box = document.createElement('div');
            box.className = 'toast live-toast no-print';
            box.dataset.liveToast = '';
            const text = document.createElement('span');
            const close = document.createElement('button');
            close.type = 'button';
            close.textContent = 'Tutup';
            close.addEventListener('click', () => { box.hidden = true; });
            box.append(text, close);
            document.body.append(box);
        }
        clearTimeout(toast.timer);
        box.setAttribute('role', error ? 'alert' : 'status');
        box.classList.toggle('is-error', error);
        box.hidden = !message;
        box.firstElementChild.textContent = message;
        // A failure stays until it is closed or the form is sent again.
        if (message && !error) toast.timer = setTimeout(() => { box.hidden = true; }, 5000);
    };
    const formKey = form => `${form.method}:${new URL(form.action).pathname}:${form.querySelector('[name="_method"]')?.value || ''}`;
    const prepareFilters = () => {
        main().querySelectorAll('form').forEach(form => {
            if (!isFilter(form)) return;
            form.dataset.liveFilter = '1';
            form.querySelectorAll('button[type="submit"],button:not([type])').forEach(button => { button.hidden = true; });
        });
    };
    const canRefresh = () => !writing && !reading && !document.hidden && Date.now() - lastInteraction > 1000 &&
        !document.querySelector('#order-form,dialog[open],.dragging,[data-order-select]:checked,form[data-live-dirty],#main details[open] form') &&
        !new URL(location.href).searchParams.has('edit') &&
        !(main().contains(document.activeElement) && document.activeElement !== main() && !isFilter(document.activeElement.form));
    const filterUrl = form => {
        const url = new URL(form.action, location.href);
        url.search = new URLSearchParams(new FormData(form)).toString();
        url.searchParams.delete('page');
        return url;
    };
    const captureFocus = () => {
        const field = document.activeElement;
        if (!main().contains(field) || !field.name || !field.form) return null;
        return {form: formKey(field.form), name: field.name, start: field.selectionStart, end: field.selectionEnd};
    };
    const restoreFocus = focus => {
        if (!focus) return;
        const form = [...main().querySelectorAll('form')].find(form => formKey(form) === focus.form);
        const field = form?.querySelector(`[name="${CSS.escape(focus.name)}"]`);
        field?.focus({preventScroll: true});
        if (typeof focus.start === 'number' && field?.setSelectionRange) {
            try { field.setSelectionRange(focus.start, focus.end); } catch { /* Date and numeric fields have no caret range. */ }
        }
    };
    const preserveDraftForms = incoming => {
        main().querySelectorAll('form[data-live-dirty]').forEach(form => {
            const target = [...incoming.querySelectorAll('form')].find(candidate => formKey(candidate) === formKey(form));
            if (!target) return;
            const clone = form.cloneNode(true);
            [...form.elements].forEach((control, index) => {
                const copy = clone.elements[index];
                if (!copy) return;
                copy.value = control.value;
                if ('checked' in control) copy.checked = control.checked;
            });
            target.replaceWith(clone);
        });
    };
    const broadcast = () => {
        try { localStorage.setItem(changedKey, `${Date.now()}:${Math.random()}`); } catch { /* Other clients still receive periodic checks. */ }
    };
    const readPage = async (url, options = {}) => {
        const response = await fetch(url, {credentials: 'same-origin', cache: 'no-store', headers: {'Accept': 'text/html', 'X-Requested-With': 'XMLHttpRequest'}, ...options});
        if ([401, 419].includes(response.status)) throw new Error('Sesi berakhir. Muat ulang halaman untuk masuk kembali.');
        if (response.status === 413) throw new Error('File terlalu besar untuk diterima server. Perkecil filenya, lalu coba lagi.');
        if (!response.ok) throw new Error('Data belum dapat diperbarui. Isian Anda tetap tersedia.');
        if (new URL(response.url).origin !== location.origin || !response.headers.get('content-type')?.includes('text/html')) throw new Error('Respons pembaruan tidak sesuai.');
        const page = new DOMParser().parseFromString(await response.text(), 'text/html');
        if (!page.getElementById('main')) throw new Error('Sesi berakhir. Muat ulang halaman untuk masuk kembali.');
        return {page, url: response.url};
    };
    const render = (result, mode, historyMode = 'replace') => {
        const focus = mode === 'write' ? null : captureFocus();
        const scroll = {left: scrollX, top: scrollY};
        const scrolling = [...main().querySelectorAll('.kanban,.kanban-cards,.table-wrap')].map(element => ({left: element.scrollLeft, top: element.scrollTop}));
        const oldPath = location.pathname;
        const incoming = document.importNode(result.page.getElementById('main'), true);
        incoming.querySelectorAll('script:not([type="application/json"])').forEach(script => script.remove());
        if (mode === 'filter' && new URL(result.url).pathname === location.pathname) preserveDraftForms(incoming);
        main().replaceWith(incoming);
        document.title = result.page.title;
        document.body.dataset.livePage = result.page.body.dataset.livePage;
        document.body.dataset.clearDraft = result.page.body.dataset.clearDraft;
        const nav = result.page.querySelector('#sidebar nav');
        if (nav) document.querySelector('#sidebar nav').replaceChildren(...[...nav.childNodes].map(node => document.importNode(node, true)));
        const csrf = result.page.querySelector('meta[name="csrf-token"]');
        if (csrf) document.querySelector('meta[name="csrf-token"]').content = csrf.content;
        if (mode !== 'background') history[historyMode === 'push' ? 'pushState' : 'replaceState']({contohLive: true}, '', result.url);
        document.dispatchEvent(new Event('contoh:page-updated'));
        prepareFilters();
        restoreFocus(focus);
        main().querySelectorAll('.kanban,.kanban-cards,.table-wrap').forEach((element, index) => {
            if (scrolling[index]) element.scrollTo(scrolling[index]);
        });
        window.scrollTo(oldPath === location.pathname ? scroll : {top: 0, left: 0});
        if (mode === 'write') {
            const errors = incoming.querySelector('.notice.error[role="alert"]');
            status(errors ? 'Periksa kembali isian yang belum sesuai.' : 'Perubahan tersimpan.', !!errors);
            const reasons = errors ? [...errors.querySelectorAll('li')].map(item => item.textContent.trim()) : [];
            toast(errors ? `Belum tersimpan. ${reasons[0] || 'Periksa kembali isian Anda.'}${reasons.length > 1 ? ` (dan ${reasons.length - 1} lainnya)` : ''}`
                : incoming.querySelector('.notice.success')?.textContent.trim() || 'Perubahan tersimpan.', !!errors);
            if (errors) incoming.querySelector('[data-file-error]:not([hidden])')?.scrollIntoView({block: 'center'});
            if (errors) incoming.querySelectorAll('form[method="post"]').forEach(form => { form.dataset.liveDirty = '1'; });
            else broadcast();
        } else if (mode === 'filter') status('Hasil diperbarui.');
    };
    const visit = async (url, mode = 'filter', historyMode = 'replace') => {
        if (writing) return false;
        reading?.abort();
        const controller = new AbortController();
        reading = controller;
        const current = ++generation;
        if (mode !== 'background') status('Memperbarui data\u2026');
        main().setAttribute('aria-busy', 'true');
        try {
            const result = await readPage(url, {signal: controller.signal});
            if (current !== generation) return false;
            reading = null;
            if (mode === 'background' && !canRefresh()) return false;
            render(result, mode, historyMode);
            return true;
        } catch (error) {
            if (error.name !== 'AbortError' && mode !== 'background') status(error instanceof TypeError ? 'Koneksi terputus. Data terakhir tetap ditampilkan.' : error.message, true);
            return false;
        } finally {
            if (current === generation) { reading = null; main().removeAttribute('aria-busy'); }
        }
    };
    const checkUpdates = async () => {
        if (checking || !canRefresh()) return;
        checking = true;
        try {
            const response = await fetch(document.body.dataset.updatesUrl, {headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'}, credentials: 'same-origin', cache: 'no-store', signal: AbortSignal.timeout(10000)});
            if (!response.ok) return;
            const data = await response.json();
            if (typeof data.revision === 'string' && data.revision !== revision && canRefresh()) {
                if (await visit(location.href, 'background')) revision = data.revision;
            }
        } catch { /* Keep the last visible data and try again at the next interval. */ }
        finally { checking = false; }
    };

    document.addEventListener('input', event => {
        lastInteraction = Date.now();
        const form = event.target.form;
        if (isFilter(form)) {
            clearTimeout(filterTimer);
            reading?.abort();
            filterTimer = setTimeout(() => { if (form.isConnected && form.checkValidity()) visit(filterUrl(form)); }, 400);
        } else if (form?.method === 'post' && main().contains(form)) form.dataset.liveDirty = '1';
    });
    document.addEventListener('change', event => {
        lastInteraction = Date.now();
        const form = event.target.form;
        if (isFilter(form) && event.target.matches('select,input[type="month"],input[type="date"],input[type="checkbox"],input[type="radio"]')) {
            clearTimeout(filterTimer);
            if (form.checkValidity()) visit(filterUrl(form));
        } else if (form?.method === 'post' && main().contains(form)) form.dataset.liveDirty = '1';
    });
    // Tell the user at once when a file is over the limit, instead of after a long upload.
    document.addEventListener('change', event => {
        const input = event.target;
        if (!(input instanceof HTMLInputElement) || !input.dataset.maxMb) return;
        const file = input.files[0];
        const tooLarge = file && file.size > Number(input.dataset.maxMb) * 1024 * 1024;
        const message = tooLarge ? `File ini ${(file.size / 1048576).toLocaleString('id-ID', {maximumFractionDigits: 1})} MB, melebihi batas ${input.dataset.maxMb} MB. Pilih file yang lebih kecil.` : '';
        const label = input.closest('label')?.querySelector('[data-file-error]');
        input.setCustomValidity(message);
        if (tooLarge) input.setAttribute('aria-invalid', 'true'); else input.removeAttribute('aria-invalid');
        if (label) { label.textContent = message; label.hidden = !message; }
        toast(message, !!tooLarge);
    });
    document.addEventListener('reset', event => { if (event.target instanceof HTMLFormElement) delete event.target.dataset.liveDirty; });
    document.addEventListener('submit', async event => {
        const form = event.target;
        if (event.defaultPrevented || !main().contains(form)) return;
        if (isFilter(form)) { event.preventDefault(); clearTimeout(filterTimer); await visit(filterUrl(form)); return; }
        if (form.method !== 'post' || form.matches('[data-bank-create]') || form.target || new URL(form.action).origin !== location.origin) return;
        event.preventDefault();
        if (writing) return;
        clearTimeout(filterTimer);
        reading?.abort();
        ++generation;
        reading = null;
        writing = true;
        const data = new FormData(form);
        const controls = [...form.elements].map(control => [control, control.disabled]);
        controls.forEach(([control]) => { control.disabled = true; });
        const sending = [...form.querySelectorAll('input[type="file"]')].some(input => input.files.length);
        status('Menyimpan perubahan\u2026');
        toast(sending ? 'Mengunggah file\u2026 Jangan tutup halaman ini.' : '');
        clearTimeout(toast.timer);
        main().setAttribute('aria-busy', 'true');
        try {
            const result = await readPage(form.action, {method: 'POST', body: data});
            render(result, 'write', new URL(result.url).pathname === location.pathname ? 'replace' : 'push');
        } catch (error) {
            const message = error instanceof TypeError ? 'Pengiriman belum dapat dipastikan karena koneksi terputus.' : error.message;
            status(`${message} Periksa data sebelum mengirim ulang.`, true);
            toast(`${sending ? 'Unggah belum berhasil.' : 'Belum tersimpan.'} ${message} Periksa data sebelum mengirim ulang.`, true);
        } finally {
            controls.forEach(([control, disabled]) => { control.disabled = disabled; });
            writing = false;
            main().removeAttribute('aria-busy');
        }
    });
    document.addEventListener('click', event => {
        if (event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        const link = event.target.closest('#main .tabs a,#main .pagination a,#main .filter-bar a,#main .view-toggle a,#main .calendar-toolbar a');
        if (!link || link.target || link.hasAttribute('download') || new URL(link.href).origin !== location.origin) return;
        event.preventDefault();
        clearTimeout(filterTimer);
        visit(link.href, 'filter', 'push');
    });
    window.addEventListener('popstate', () => { visit(location.href); });
    window.addEventListener('storage', event => { if (event.key === changedKey) checkUpdates(); });
    document.addEventListener('visibilitychange', () => { if (!document.hidden) checkUpdates(); });
    window.addEventListener('focus', checkUpdates);
    window.ContohLive = {refresh: () => visit(location.href), changed: () => { broadcast(); checkUpdates(); }};
    prepareFilters();
    setTimeout(checkUpdates, 1000);
    setInterval(checkUpdates, interval);
})();
