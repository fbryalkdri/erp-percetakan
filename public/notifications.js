(() => {
    'use strict';
    const center = document.querySelector('[data-notification-center]');
    if (!center) return;
    const toggle = center.querySelector('summary');
    const list = center.querySelector('[data-notification-list]');
    const status = center.querySelector('[data-notification-status]');
    const error = center.querySelector('[data-notification-error]');
    let busy = false;
    let expired = false;
    let previousFeed = '';

    const render = feed => {
        const count = feed.unread_count;
        const countLabel = center.querySelector('[data-notification-count]');
        countLabel.textContent = count > 99 ? '99+' : String(count);
        countLabel.hidden = count === 0;
        toggle.setAttribute('aria-label', `Notifikasi, ${count} belum dibaca`);
        center.querySelector('[data-notification-unread]').textContent = `${count} belum dibaca`;
        center.querySelector('.notification-read-all').disabled = count === 0;
        center.querySelector('[data-notification-empty]').hidden = feed.items.length > 0;
        const activeId = document.activeElement.closest('[data-notification-id]')?.dataset.notificationId;
        const fragment = document.createDocumentFragment();
        feed.items.forEach(item => {
            const entry = center.querySelector('[data-notification-template]').content.firstElementChild.cloneNode(true);
            entry.dataset.notificationId = item.id;
            entry.classList.toggle('is-unread', !item.read);
            for (const [field, value] of Object.entries({category: item.category, title: item.title, body: item.body, caption: item.caption, date: item.date_label, 'read-label': item.read ? 'Sudah dibaca' : 'Baru'})) {
                entry.querySelector(`[data-notification-${field}]`).textContent = value;
            }
            entry.querySelector('[data-notification-title]').href = item.url;
            entry.querySelector('[data-notification-caption]').className = `notification-timing ${item.level}`;
            const form = entry.querySelector('form');
            form.action = item.read_url;
            form.hidden = item.read;
            fragment.append(entry);
        });
        list.replaceChildren(fragment);
        if (activeId) {
            const entry = [...list.children].find(item => item.dataset.notificationId === activeId);
            (entry?.querySelector('[data-notification-title]') || toggle).focus({preventScroll: true});
        }
    };

    const update = async (url = center.dataset.feedUrl, method = 'GET') => {
        if (busy || expired) return;
        busy = true;
        try {
            const response = await fetch(url, {
                method,
                headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content},
                cache: 'no-store',
            });
            if (response.status === 401 || response.status === 419) {
                expired = true;
                error.textContent = 'Sesi berakhir. Muat ulang halaman untuk masuk kembali.';
                error.hidden = false;
                return;
            }
            if (!response.ok) throw new Error('Pengingat belum dapat diperbarui.');
            const feed = await response.json();
            error.hidden = true;
            const signature = JSON.stringify(feed);
            if (signature !== previousFeed || method !== 'GET') {
                render(feed);
                previousFeed = signature;
            }
            status.textContent = method === 'GET' ? `${feed.unread_count} pengingat belum dibaca.` : 'Pengingat ditandai sudah dibaca.';
        } catch {
            error.textContent = 'Pengingat belum dapat diperbarui. Buka kembali panel untuk mencoba lagi.';
            error.hidden = false;
        } finally {
            busy = false;
        }
    };

    center.addEventListener('submit', event => {
        if (!event.target.matches('[data-notification-form]') || busy || expired) return;
        event.preventDefault();
        update(event.target.action, 'PATCH');
    });
    center.addEventListener('toggle', () => {
        if (center.open) {
            if (document.querySelector('#sidebar')?.classList.contains('open')) document.querySelector('[data-menu-toggle]')?.click();
            update();
        }
    });
    document.addEventListener('click', event => { if (!center.contains(event.target)) center.open = false; });
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && center.open) { center.open = false; toggle.focus(); }
    });
    document.addEventListener('visibilitychange', () => { if (!document.hidden) update(); });
    window.setInterval(() => { if (!document.hidden) update(); }, 60000);
})();
