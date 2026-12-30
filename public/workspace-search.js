(() => {
    'use strict';
    const form = document.querySelector('.global-search');
    const input = form?.querySelector('input[name="q"]');
    if (!input || !window.fetch) return;
    const results = document.createElement('div');
    results.id = 'global-order-results';
    results.className = 'global-search-results';
    results.setAttribute('role', 'region');
    results.setAttribute('aria-label', 'Hasil pencarian order');
    results.hidden = true;
    form.append(results);
    input.setAttribute('aria-controls', results.id);
    input.setAttribute('aria-expanded', 'false');
    let timer;
    let request;
    let generation = 0;

    const close = () => {
        clearTimeout(timer);
        request?.abort();
        ++generation;
        results.hidden = true;
        input.setAttribute('aria-expanded', 'false');
    };
    const message = text => {
        const label = document.createElement('p');
        label.className = 'small muted';
        label.setAttribute('role', 'status');
        label.textContent = text;
        results.replaceChildren(label);
        results.hidden = false;
        input.setAttribute('aria-expanded', 'true');
    };
    const search = async () => {
        const query = input.value.trim();
        if (!query) { close(); return; }
        request?.abort();
        request = new AbortController();
        const current = ++generation;
        const url = new URL(form.action);
        url.search = new URLSearchParams({q: query, completed: '1'});
        message('Mencari order\u2026');
        try {
            const response = await fetch(url, {headers: {'Accept': 'text/html', 'X-Requested-With': 'XMLHttpRequest'}, credentials: 'same-origin', cache: 'no-store', signal: request.signal});
            if (!response.ok) throw new Error('Pencarian belum tersedia. Tekan Enter untuk membuka daftar order.');
            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            if (current !== generation) return;
            if (!page.querySelector('#main')) throw new Error('Sesi berakhir. Muat ulang halaman untuk masuk kembali.');
            const rows = [...page.querySelectorAll('tbody tr')].filter(row => row.querySelector('a.identity')).slice(0, 6);
            if (!rows.length) { message('Tidak ada order yang cocok.'); return; }
            const fragment = document.createDocumentFragment();
            rows.forEach(row => {
                const source = row.querySelector('a.identity');
                const target = new URL(source.getAttribute('href'), location.href);
                if (target.origin !== location.origin || !/^\/orders\/\d+$/.test(target.pathname)) return;
                const link = document.createElement('a');
                link.href = target.href;
                const name = document.createElement('strong');
                name.textContent = source.textContent;
                const number = document.createElement('span');
                number.className = 'small muted';
                number.textContent = source.parentElement.querySelector('.subline')?.textContent || '';
                link.append(name, number);
                fragment.append(link);
            });
            results.replaceChildren(fragment);
            results.hidden = false;
            input.setAttribute('aria-expanded', 'true');
        } catch (error) {
            if (error.name !== 'AbortError' && current === generation) message(error.message);
        }
    };
    input.addEventListener('input', () => {
        clearTimeout(timer);
        request?.abort();
        ++generation;
        if (!input.value.trim()) { close(); return; }
        timer = setTimeout(search, 400);
    });
    input.addEventListener('keydown', event => {
        if (event.key === 'ArrowDown' && !results.hidden) { event.preventDefault(); results.querySelector('a')?.focus(); }
    });
    document.addEventListener('keydown', event => { if (event.key === 'Escape') { const focused = results.contains(document.activeElement); close(); if (focused) input.focus(); } });
    document.addEventListener('click', event => { if (!form.contains(event.target)) close(); });
})();
