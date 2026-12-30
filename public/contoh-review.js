const approvalForm = document.querySelector('[data-design-approval]');

if (approvalForm) {
    const checks = [...approvalForm.querySelectorAll('input[type="checkbox"][name^="checklist"]')];
    const approve = approvalForm.querySelector('[value="approve"]');
    const count = approvalForm.querySelector('[data-checked-count]');
    const updateApproval = () => {
        const checked = checks.filter(check => check.checked).length;
        count.textContent = `${checked} dari ${checks.length} poin sudah dicek`;
        approve.disabled = checked !== checks.length;
    };

    approvalForm.addEventListener('change', updateApproval);
    updateApproval();

    const pad = approvalForm.querySelector('[data-signature-pad]');
    if (pad && approvalForm.hasAttribute('data-signature-required')) {
        const fileInput = approvalForm.querySelector('[data-signature-file]');
        const error = approvalForm.querySelector('[data-signature-error]');
        const context = pad.getContext('2d');
        let drawn = false;
        let drawing = false;
        let last = null;

        const resize = () => {
            const ratio = Math.max(window.devicePixelRatio || 1, 1);
            const width = pad.clientWidth;
            const height = pad.clientHeight;
            if (!width || !height) return;
            pad.width = Math.round(width * ratio);
            pad.height = Math.round(height * ratio);
            context.setTransform(ratio, 0, 0, ratio, 0, 0);
            context.lineWidth = 2.4;
            context.lineCap = 'round';
            context.lineJoin = 'round';
            context.strokeStyle = getComputedStyle(pad).color || '#1f2a21';
            drawn = false;
            pad.classList.remove('has-signature');
        };
        const point = event => {
            const box = pad.getBoundingClientRect();
            return {x: event.clientX - box.left, y: event.clientY - box.top};
        };

        pad.addEventListener('pointerdown', event => {
            event.preventDefault();
            pad.setPointerCapture(event.pointerId);
            drawing = true;
            last = point(event);
            context.beginPath();
            context.arc(last.x, last.y, context.lineWidth / 2, 0, Math.PI * 2);
            context.fillStyle = context.strokeStyle;
            context.fill();
        });
        pad.addEventListener('pointermove', event => {
            if (!drawing) return;
            const next = point(event);
            context.beginPath();
            context.moveTo(last.x, last.y);
            context.lineTo(next.x, next.y);
            context.stroke();
            last = next;
            if (!drawn) {
                drawn = true;
                pad.classList.add('has-signature');
                error.hidden = true;
            }
        });
        ['pointerup', 'pointercancel', 'pointerleave'].forEach(name => pad.addEventListener(name, () => { drawing = false; }));
        approvalForm.querySelector('[data-signature-clear]').addEventListener('click', () => {
            context.clearRect(0, 0, pad.width, pad.height);
            drawn = false;
            pad.classList.remove('has-signature');
        });
        let lastWidth = window.innerWidth;
        window.addEventListener('resize', () => {
            // Only redraw on real width changes; mobile browsers fire resize when the toolbar hides.
            if (window.innerWidth !== lastWidth && !drawn) { lastWidth = window.innerWidth; resize(); }
        });
        resize();

        approvalForm.addEventListener('submit', event => {
            if (!event.submitter || event.submitter.value !== 'approve') return;
            event.preventDefault();
            if (!drawn) {
                error.hidden = false;
                pad.scrollIntoView({behavior: 'smooth', block: 'center'});
                return;
            }
            if (typeof DataTransfer === 'undefined') {
                error.textContent = 'Browser ini belum mendukung tanda tangan digital. Buka tautan dengan Chrome atau Safari terbaru.';
                error.hidden = false;
                return;
            }
            approve.disabled = true;
            approve.textContent = 'Mengirim persetujuan…';
            pad.toBlob(blob => {
                if (!blob) {
                    approve.disabled = false;
                    approve.textContent = 'Setujui desain final';
                    error.textContent = 'Tanda tangan gagal diproses. Hapus lalu tanda tangani lagi.';
                    error.hidden = false;
                    return;
                }
                const transfer = new DataTransfer();
                transfer.items.add(new File([blob], 'tanda-tangan.png', {type: 'image/png'}));
                fileInput.files = transfer.files;
                const decision = document.createElement('input');
                decision.type = 'hidden';
                decision.name = 'decision';
                decision.value = 'approve';
                approvalForm.append(decision);
                approvalForm.submit();
            }, 'image/png');
        });
    }
}

const pinInput = document.querySelector('[data-design-pin] input[name="pin"]');
if (pinInput) {
    pinInput.addEventListener('input', () => {
        const digits = pinInput.value.replace(/\D/g, '').slice(0, 6);
        if (digits !== pinInput.value) pinInput.value = digits;
    });
}

// In-page image viewer: the customer stays on the approval link and can pinch, double-tap, scroll or use the buttons to zoom.
const zoomDialog = document.querySelector('[data-zoom-dialog]');
if (zoomDialog && typeof zoomDialog.showModal === 'function') {
    const stage = zoomDialog.querySelector('[data-zoom-stage]');
    const image = zoomDialog.querySelector('[data-zoom-image]');
    const level = zoomDialog.querySelector('[data-zoom-level]');
    const MIN = 1;
    const MAX = 6;
    const pointers = new Map();
    let scale = 1;
    let x = 0;
    let y = 0;
    let pan = null;
    let pinch = null;
    let tap = null;
    let lastTap = {time: 0, x: 0, y: 0};

    const center = () => {
        const box = stage.getBoundingClientRect();
        return {left: box.left + box.width / 2, top: box.top + box.height / 2, width: box.width, height: box.height};
    };
    const apply = () => {
        const box = center();
        const maxX = Math.max(0, (image.offsetWidth * scale - box.width) / 2);
        const maxY = Math.max(0, (image.offsetHeight * scale - box.height) / 2);
        x = Math.min(maxX, Math.max(-maxX, x));
        y = Math.min(maxY, Math.max(-maxY, y));
        image.style.transform = `translate(${x}px, ${y}px) scale(${scale})`;
        level.value = `${Math.round(scale * 100)}%`;
        zoomDialog.classList.toggle('is-zoomed', scale > 1.01);
    };
    // Zoom so the point under the finger or cursor stays where it is.
    const zoomAt = (next, clientX, clientY) => {
        const box = center();
        const target = Math.min(MAX, Math.max(MIN, next));
        const px = (clientX === undefined ? box.left : clientX) - box.left;
        const py = (clientY === undefined ? box.top : clientY) - box.top;
        const ratio = target / scale;
        x = px - (px - x) * ratio;
        y = py - (py - y) * ratio;
        scale = target;
        if (scale === MIN) { x = 0; y = 0; }
        apply();
    };
    const reset = () => { scale = 1; x = 0; y = 0; apply(); };
    const distance = (a, b) => Math.hypot(a.x - b.x, a.y - b.y);

    // Delegated, because PDF pages are added after this script runs.
    document.addEventListener('click', event => {
        const link = event.target.closest('[data-zoom]');
        if (!link) return;
        event.preventDefault();
        const source = link.querySelector('img');
        image.src = (source && source.currentSrc) || link.href;
        image.alt = source ? source.alt : '';
        scale = 1; x = 0; y = 0;
        image.style.transform = '';
        level.value = '100%';
        zoomDialog.classList.remove('is-zoomed');
        document.documentElement.classList.add('is-zoom-open');
        zoomDialog.showModal();
        zoomDialog.querySelector('[data-zoom-close]').focus();
    });
    zoomDialog.addEventListener('close', () => {
        document.documentElement.classList.remove('is-zoom-open');
        pointers.clear(); pan = null; pinch = null;
    });
    zoomDialog.querySelector('[data-zoom-close]').addEventListener('click', () => zoomDialog.close());
    zoomDialog.querySelector('[data-zoom-in]').addEventListener('click', () => zoomAt(scale * 1.5));
    zoomDialog.querySelector('[data-zoom-out]').addEventListener('click', () => zoomAt(scale / 1.5));
    zoomDialog.querySelector('[data-zoom-fit]').addEventListener('click', reset);
    zoomDialog.addEventListener('keydown', event => {
        if (event.key === '+' || event.key === '=') { event.preventDefault(); zoomAt(scale * 1.5); }
        if (event.key === '-') { event.preventDefault(); zoomAt(scale / 1.5); }
        if (event.key === '0') { event.preventDefault(); reset(); }
        const step = {ArrowLeft: [80, 0], ArrowRight: [-80, 0], ArrowUp: [0, 80], ArrowDown: [0, -80]}[event.key];
        if (step && scale > 1) { event.preventDefault(); x += step[0]; y += step[1]; apply(); }
    });
    stage.addEventListener('wheel', event => {
        event.preventDefault();
        zoomAt(scale * (event.deltaY < 0 ? 1.15 : 1 / 1.15), event.clientX, event.clientY);
    }, {passive: false});
    stage.addEventListener('pointerdown', event => {
        try { stage.setPointerCapture(event.pointerId); } catch { /* Capture is a nicety; zooming works without it. */ }
        pointers.set(event.pointerId, {x: event.clientX, y: event.clientY});
        if (pointers.size === 2) {
            const [a, b] = [...pointers.values()];
            pinch = {distance: distance(a, b), scale};
            pan = null; tap = null;
        } else if (pointers.size === 1) {
            pan = {x: event.clientX, y: event.clientY, startX: x, startY: y};
            tap = {x: event.clientX, y: event.clientY, time: Date.now()};
        }
    });
    stage.addEventListener('pointermove', event => {
        if (!pointers.has(event.pointerId)) return;
        pointers.set(event.pointerId, {x: event.clientX, y: event.clientY});
        if (pinch && pointers.size === 2) {
            const [a, b] = [...pointers.values()];
            zoomAt(pinch.scale * distance(a, b) / pinch.distance, (a.x + b.x) / 2, (a.y + b.y) / 2);
        } else if (pan && scale > 1) {
            x = pan.startX + event.clientX - pan.x;
            y = pan.startY + event.clientY - pan.y;
            apply();
        }
        if (tap && Math.hypot(event.clientX - tap.x, event.clientY - tap.y) > 10) tap = null;
    });
    const release = event => {
        pointers.delete(event.pointerId);
        if (pointers.size < 2) pinch = null;
        if (pointers.size === 1) {
            const [rest] = [...pointers.values()];
            pan = {x: rest.x, y: rest.y, startX: x, startY: y};
        }
        if (event.type !== 'pointerup' || !tap || pointers.size) return;
        const now = Date.now();
        if (now - tap.time < 300) {
            // Double tap or double click: zoom into that spot, or back to fit.
            if (now - lastTap.time < 320 && Math.hypot(tap.x - lastTap.x, tap.y - lastTap.y) < 30) {
                if (scale > 1.01) reset(); else zoomAt(2.5, tap.x, tap.y);
                lastTap = {time: 0, x: 0, y: 0};
            } else {
                lastTap = {time: now, x: tap.x, y: tap.y};
                // A single tap on the dark area around a fitted image closes the viewer.
                if (event.target === stage && scale <= 1.01) {
                    setTimeout(() => { if (lastTap.time === now) zoomDialog.close(); }, 320);
                }
            }
        }
        tap = null;
    };
    stage.addEventListener('pointerup', release);
    stage.addEventListener('pointercancel', release);
    window.addEventListener('resize', () => { if (zoomDialog.open) apply(); });
}
