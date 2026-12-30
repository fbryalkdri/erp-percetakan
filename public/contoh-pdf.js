// Draws the final design (PDF) on the approval page, so customers see it without a PDF app or a download.
// Kept to older syntax on purpose: WhatsApp and older Android phones open this page in outdated browsers.
(function () {
    'use strict';

    var root = document.querySelector('[data-pdf-preview]');
    if (!root) return;

    var MAX_PAGES = 20;
    // Pages load at screen size; opening one draws it again from the PDF at zoom size, so small text stays sharp.
    var LOW_MEMORY = navigator.deviceMemory && navigator.deviceMemory <= 2;
    var PAGE_SIDE = LOW_MEMORY ? 1400 : 2000;
    var ZOOM_SIDE = LOW_MEMORY ? 2600 : 4096;
    var status = root.querySelector('[data-pdf-status]');
    var pages = root.querySelector('[data-pdf-pages]');
    var fallback = root.querySelector('[data-pdf-fallback]');
    var note = root.querySelector('[data-pdf-note]');
    var shown = 0;

    function say(text) {
        status.textContent = text;
        status.hidden = text === '';
    }

    function fail(error) {
        if (window.console) console.error(error);
        say('');
        root.querySelector('[data-pdf-message]').textContent = shown
            ? 'Sebagian halaman tidak bisa ditampilkan. Buka file aslinya untuk melihat semuanya.'
            : 'Desain belum bisa ditampilkan di sini. Muat ulang halaman ini, atau buka file aslinya.';
        fallback.hidden = false;
    }

    function render(page, side) {
        var size = page.getViewport({scale: 1});
        var viewport = page.getViewport({scale: side / Math.max(size.width, size.height)});
        var canvas = document.createElement('canvas');
        canvas.width = Math.max(1, Math.round(viewport.width));
        canvas.height = Math.max(1, Math.round(viewport.height));
        return page.render({canvasContext: canvas.getContext('2d'), viewport: viewport, background: '#ffffff'}).promise.then(function () {
            var source = canvas.toDataURL('image/jpeg', 0.95);
            // Phones keep canvas memory until it is emptied.
            canvas.width = canvas.height = 0;
            return source;
        });
    }

    // Swap in the sharp version once it is ready, if the customer is still looking at this page.
    function sharpen(page, image) {
        var dialog = document.querySelector('[data-zoom-dialog]');
        var target = dialog && dialog.querySelector('[data-zoom-image]');
        if (!target) return;
        render(page, ZOOM_SIDE).then(function (source) {
            var ready = new Image();
            ready.onload = function () {
                if (dialog.open && target.src === image.src) target.src = source;
            };
            ready.src = source;
        }).catch(function (error) { if (window.console) console.error(error); });
    }

    function add(page, source, number, total) {
        var link = document.createElement('a');
        var image = document.createElement('img');
        var suffix = total > 1 ? ', halaman ' + number + ' dari ' + total : '';
        link.className = 'acc-sheet';
        link.href = root.getAttribute('data-src');
        link.target = '_blank';
        link.rel = 'noopener noreferrer';
        link.setAttribute('data-zoom', '');
        link.setAttribute('aria-label', 'Perbesar desain final' + suffix);
        image.alt = root.getAttribute('data-label') + suffix;
        image.src = source;
        link.addEventListener('click', function () { sharpen(page, image); });
        link.appendChild(image);
        pages.appendChild(link);
        shown++;
    }

    function draw(pdf, number, total) {
        say(total > 1 ? 'Memuat desain, halaman ' + number + ' dari ' + total + '…' : 'Memuat desain…');
        return pdf.getPage(number).then(function (page) {
            return render(page, PAGE_SIDE).then(function (source) {
                add(page, source, number, pdf.numPages);
            });
        });
    }

    fallback.hidden = true;
    say('Memuat desain…');
    if (!window.pdfjsLib) {
        fail(new Error('PDF viewer did not load'));
        return;
    }

    window.pdfjsLib.GlobalWorkerOptions.workerSrc = root.getAttribute('data-worker');
    window.pdfjsLib.getDocument({
        url: root.getAttribute('data-src'),
        standardFontDataUrl: root.getAttribute('data-fonts'),
        // Never compile code found inside an uploaded PDF (CVE-2024-4367).
        isEvalSupported: false,
    }).promise.then(function (pdf) {
        var total = Math.min(pdf.numPages, MAX_PAGES);
        var queue = Promise.resolve();
        if (pdf.numPages > 1) root.parentNode.classList.add('acc-proof--pages');
        for (var number = 1; number <= total; number++) {
            queue = queue.then(draw.bind(null, pdf, number, total));
        }
        return queue.then(function () {
            say(pdf.numPages > total ? 'Halaman berikutnya bisa dilihat di file aslinya.' : '');
            note.hidden = false;
        });
    }).catch(fail);
})();
