/**
 * Il tavolo di lavoro dell'editor sul computer: quanto e' largo il pannello,
 * con che schermo si guarda l'anteprima, e l'anteprima a tutta larghezza.
 *
 * L'anteprima «computer» e' sempre larga almeno 1280px e si rimpicciolisce per
 * stare nello spazio che c'e': cosi' le colonne del profilo sono quelle vere,
 * anche con il pannello largo. Tablet e telefono hanno le loro misure.
 */
(() => {
    'use strict';

    const app = document.getElementById('profileEditForm');
    const frame = document.getElementById('peFrame');
    const iframe = document.getElementById('profilePreviewIframe');
    const stage = document.querySelector('.pe-preview-stage');
    const grip = document.getElementById('peGrip');
    if (!app || !frame || !iframe || !stage) return;

    const body = document.body;
    const PE = (window.PE = window.PE || {});
    const wide = window.matchMedia('(min-width: 861px)');
    const memory = {
        get(name) { try { return localStorage.getItem(`cripsum.editor.${name}`); } catch (_) { return null; } },
        set(name, value) {
            try {
                if (value === null) localStorage.removeItem(`cripsum.editor.${name}`);
                else localStorage.setItem(`cripsum.editor.${name}`, value);
            } catch (_) { /* memoria del browser chiusa */ }
        },
    };

    // ── Anteprima in scala ──────────────────────────────────────────────────
    const DEVICES = { desktop: [1280, 0], tablet: [820, 1180], mobile: [390, 844] };
    const BEZEL = 8; // il bordo di tablet e telefono, come nel CSS
    let device = 'desktop';

    const fit = () => {
        if (!wide.matches) {
            [frame, iframe].forEach((el) => ['width', 'height', 'transform'].forEach((name) => el.style.removeProperty(name)));
            return;
        }
        const box = getComputedStyle(stage);
        const w = stage.clientWidth - parseFloat(box.paddingLeft) - parseFloat(box.paddingRight);
        const h = stage.clientHeight - parseFloat(box.paddingTop) - parseFloat(box.paddingBottom);
        if (w < 40 || h < 40) return;

        const [dw, dh] = DEVICES[device];
        const edge = device === 'desktop' ? 1 : BEZEL;
        const inW = w - edge * 2;
        const inH = h - edge * 2;
        const pageW = device === 'desktop' ? Math.max(dw, Math.floor(inW)) : dw;
        const scale = device === 'desktop' ? inW / pageW : Math.min(1, inW / dw, inH / dh);
        const pageH = device === 'desktop' ? Math.ceil(inH / scale) : dh;

        frame.style.width = `${Math.round(pageW * scale) + edge * 2}px`;
        frame.style.height = `${Math.round((device === 'desktop' ? inH : dh * scale)) + edge * 2}px`;
        iframe.style.width = `${pageW}px`;
        iframe.style.height = `${pageH}px`;
        iframe.style.transform = scale === 1 ? '' : `scale(${scale})`;
    };

    const setDevice = (name) => {
        device = DEVICES[name] ? name : 'desktop';
        document.querySelectorAll('[data-device]').forEach((btn) => {
            const on = btn.dataset.device === device;
            btn.classList.toggle('is-active', on);
            btn.setAttribute('aria-pressed', on ? 'true' : 'false');
        });
        Object.keys(DEVICES).forEach((key) => frame.classList.toggle(`is-${key}`, key === device));
        memory.set('device', device);
        fit();
    };

    document.querySelectorAll('[data-device]').forEach((btn) => btn.addEventListener('click', () => setDevice(btn.dataset.device)));

    // ── Larghezza del pannello ──────────────────────────────────────────────
    const MIN = 380;
    const limit = () => Math.max(MIN, Math.min(900, window.innerWidth - 84 - 420));
    const width = () => Math.round(document.getElementById('pePanel').getBoundingClientRect().width || MIN);

    const setWidth = (value, { save = true } = {}) => {
        if (value === null) {
            app.style.removeProperty('--pe-panel-user');
            if (save) memory.set('panel', null);
        } else {
            const next = Math.round(Math.min(limit(), Math.max(MIN, value)));
            app.style.setProperty('--pe-panel-user', `${next}px`);
            if (save) memory.set('panel', String(next));
        }
        grip?.setAttribute('aria-valuenow', String(width()));
        fit();
    };

    if (grip) {
        grip.addEventListener('pointerdown', (event) => {
            if (event.button !== 0) return;
            event.preventDefault();
            grip.setPointerCapture(event.pointerId);
            const from = event.clientX;
            const start = grip.getBoundingClientRect().left + grip.offsetWidth / 2 - app.querySelector('.pe-rail').getBoundingClientRect().right;
            body.classList.add('pe-resizing');
            const move = (e) => setWidth(start + e.clientX - from, { save: false });
            const stop = (e) => {
                grip.removeEventListener('pointermove', move);
                body.classList.remove('pe-resizing');
                if (Math.abs(e.clientX - from) > 2) setWidth(start + e.clientX - from);
            };
            grip.addEventListener('pointermove', move);
            grip.addEventListener('pointerup', stop, { once: true });
            grip.addEventListener('pointercancel', stop, { once: true });
        });
        grip.addEventListener('dblclick', () => setWidth(null));
        grip.addEventListener('keydown', (event) => {
            const step = { ArrowLeft: -24, ArrowRight: 24 }[event.key];
            if (step) { event.preventDefault(); setWidth(width() + step); }
            if (event.key === 'Home') { event.preventDefault(); setWidth(null); }
        });
    }

    // ── Anteprima a tutta larghezza ─────────────────────────────────────────
    const full = document.getElementById('pePreviewFull');
    const setFull = (on) => {
        body.classList.toggle('pe-preview-full', on);
        if (full) {
            full.setAttribute('aria-pressed', on ? 'true' : 'false');
            full.querySelector('i').className = on ? 'fa-solid fa-compress' : 'fa-solid fa-expand';
        }
        document.getElementById('pePanel').inert = on || body.classList.contains('pe-block-open');
        fit();
    };
    PE.workspace = { leaveFull: () => { if (body.classList.contains('pe-preview-full')) setFull(false); } };
    full?.addEventListener('click', () => setFull(!body.classList.contains('pe-preview-full')));
    document.querySelectorAll('.pe-rail-btn[data-view]').forEach((btn) => btn.addEventListener('click', PE.workspace.leaveFull));
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !event.defaultPrevented && !document.querySelector('dialog[open]')) PE.workspace.leaveFull();
    });

    // ── Avvio ───────────────────────────────────────────────────────────────
    const saved = Number(memory.get('panel'));
    if (saved >= MIN) setWidth(saved, { save: false });
    setDevice(memory.get('device') || 'desktop');
    new ResizeObserver(fit).observe(stage);
    wide.addEventListener('change', fit);
    // Una finestra piu' stretta non deve lasciare il pannello fuori misura.
    window.addEventListener('resize', () => {
        const user = parseFloat(app.style.getPropertyValue('--pe-panel-user'));
        if (user > limit()) setWidth(limit(), { save: false });
    });
})();
