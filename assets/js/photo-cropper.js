/**
 * Cripsum™ — Ritaglio della foto profilo
 *
 * Il pannello che si apre appena scegli un file: sposti, ingrandisci e ruoti,
 * e quello che viene caricato e' gia' l'immagine sistemata. Prima il file
 * partiva com'era e la foto veniva tagliata dal CSS in modo diverso su ogni
 * pagina, senza che si potesse decidere cosa restava dentro.
 *
 * Non usa librerie: l'immagine sta su un canvas e il ritaglio e' lo stesso
 * disegno rifatto alla dimensione di uscita, quindi anteprima e risultato non
 * possono discostarsi.
 *
 *   const file = await CripsumPhotoCropper.open(fileScelto, { shape: 'circle' });
 *   // file === null se l'utente annulla
 *
 * La copertina invece non si taglia: si sceglie dove sta. L'originale resta
 * intero, quindi valgono le GIF, le tre altezze e ogni ripensamento.
 *
 *   const { x, y, zoom } = await CripsumPhotoCropper.place({ src, ratio });
 */
(() => {
    'use strict';

    if (window.CripsumPhotoCropper) return;

    /** Lato dell'immagine prodotta. Abbondante per gli schermi densi. */
    const OUTPUT = 512;

    /** Quanto si puo' ingrandire oltre il minimo che riempie il riquadro. */
    const MAX_ZOOM = 4;

    const isEnglish = () => document.documentElement.lang === 'en';

    const T = {
        title:   () => isEnglish() ? 'Adjust your photo' : 'Sistema la foto',
        hint:    () => isEnglish()
            ? 'Drag to move, scroll or use the slider to zoom.'
            : 'Trascina per spostare, rotella o cursore per ingrandire.',
        zoom:    () => isEnglish() ? 'Zoom' : 'Zoom',
        rotate:  () => isEnglish() ? 'Rotation' : 'Rotazione',
        left:    () => isEnglish() ? 'Rotate left' : 'Ruota a sinistra',
        right:   () => isEnglish() ? 'Rotate right' : 'Ruota a destra',
        reset:   () => isEnglish() ? 'Reset' : 'Reimposta',
        cancel:  () => isEnglish() ? 'Cancel' : 'Annulla',
        confirm: () => isEnglish() ? 'Use photo' : 'Usa la foto',
        coverTitle: () => isEnglish() ? 'Adjust your cover' : 'Sistema la copertina',
        coverConfirm: () => isEnglish() ? 'Use cover' : 'Usa la copertina',
        coverHint: () => window.matchMedia('(pointer: coarse)').matches
            ? (isEnglish() ? 'Drag to move, pinch to zoom.' : 'Trascina per spostare, due dita per ingrandire.')
            : T.hint(),
        coverStage: () => isEnglish() ? 'Cover position: drag, or use the arrow keys' : 'Posizione della copertina: trascina, o usa le frecce',
        loading: () => isEnglish() ? 'Loading…' : 'Caricamento…',
        broken:  () => isEnglish() ? "This file isn't a readable image." : 'Questo file non è un\'immagine leggibile.'
    };

    /**
     * Il file scelto diventa un'immagine gia' decodificata.
     *
     * `createImageBitmap` fa il lavoro fuori dal thread principale quando c'e';
     * l'alternativa con `<img>` serve a Safari piu' vecchi.
     */
    const decode = (file) => new Promise((resolve, reject) => {
        if (typeof createImageBitmap === 'function') {
            createImageBitmap(file).then(resolve).catch(() => fallback());
            return;
        }
        fallback();

        function fallback() {
            const url = URL.createObjectURL(file);
            const img = new Image();
            img.onload = () => { URL.revokeObjectURL(url); resolve(img); };
            img.onerror = () => { URL.revokeObjectURL(url); reject(new Error('decode')); };
            img.src = url;
        }
    });

    /** Le dimensioni del rettangolo che contiene l'immagine ruotata. */
    const rotatedSize = (w, h, rad) => {
        const c = Math.abs(Math.cos(rad));
        const s = Math.abs(Math.sin(rad));
        return { w: w * c + h * s, h: w * s + h * c };
    };

    const open = (file, { shape = 'circle' } = {}) => new Promise((resolve) => {
        // Le GIF animate non passano di qui: ridisegnarle su un canvas
        // lascerebbe solo il primo fotogramma, e chi carica una GIF la vuole
        // animata.
        if (file.type === 'image/gif') {
            resolve(file);
            return;
        }

        /*
         * Intestazione e barra dei pulsanti sono dei <div>, non <header> e
         * <footer>.
         *
         * L'editor del profilo nasconde ogni footer della pagina con una regola
         * "display: none !important" su .profile-editor-shell footer: la barra
         * dei pulsanti spariva, e senza "Usa la foto" il ritaglio non si poteva
         * confermare — la foto non veniva mai applicata. Con dei div non c'e'
         * niente da scavalcare.
         */
        const overlay = document.createElement('div');
        overlay.className = 'pc-overlay';
        overlay.setAttribute('role', 'dialog');
        overlay.setAttribute('aria-modal', 'true');
        overlay.setAttribute('aria-label', T.title());

        overlay.innerHTML = `
            <div class="pc-backdrop"></div>
            <div class="pc-card">
                <div class="pc-header">
                    <h3>${T.title()}</h3>
                    <button type="button" class="pc-close" data-pc="cancel" aria-label="${T.cancel()}">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </div>

                <div class="pc-stage">
                    <canvas class="pc-canvas" width="320" height="320"></canvas>
                    <div class="pc-mask pc-mask--${shape}" aria-hidden="true"></div>
                    <p class="pc-loading">${T.loading()}</p>
                </div>

                <p class="pc-hint">${T.hint()}</p>

                <div class="pc-control">
                    <label for="pcZoom"><i class="fa-solid fa-magnifying-glass"></i> ${T.zoom()}</label>
                    <input type="range" id="pcZoom" min="1" max="${MAX_ZOOM}" step="0.01" value="1">
                </div>

                <div class="pc-control">
                    <label for="pcRotate"><i class="fa-solid fa-rotate"></i> ${T.rotate()}</label>
                    <input type="range" id="pcRotate" min="-180" max="180" step="1" value="0">
                    <button type="button" class="pc-icon-btn" data-pc="rot-left" title="${T.left()}" aria-label="${T.left()}">
                        <i class="fa-solid fa-rotate-left"></i>
                    </button>
                    <button type="button" class="pc-icon-btn" data-pc="rot-right" title="${T.right()}" aria-label="${T.right()}">
                        <i class="fa-solid fa-rotate-right"></i>
                    </button>
                </div>

                <div class="pc-actions">
                    <button type="button" class="pc-btn pc-btn--ghost" data-pc="reset">${T.reset()}</button>
                    <span class="pc-spacer"></span>
                    <button type="button" class="pc-btn pc-btn--ghost" data-pc="cancel">${T.cancel()}</button>
                    <button type="button" class="pc-btn pc-btn--primary" data-pc="confirm">${T.confirm()}</button>
                </div>
            </div>
        `;

        document.body.appendChild(overlay);
        document.body.classList.add('pc-open');

        // Leggere offsetWidth forza il calcolo degli stili: la transizione
        // parte lo stesso, ma senza dipendere da requestAnimationFrame, che in
        // una scheda che non sta disegnando non viene mai chiamato — e il
        // pannello resterebbe invisibile con il fondo gia' bloccato.
        void overlay.offsetWidth;
        overlay.classList.add('is-visible');

        const canvas = overlay.querySelector('.pc-canvas');
        const ctx = canvas.getContext('2d');
        const zoomEl = overlay.querySelector('#pcZoom');
        const rotEl = overlay.querySelector('#pcRotate');
        const loadingEl = overlay.querySelector('.pc-loading');

        const view = canvas.width;
        const state = { zoom: 1, rot: 0, x: 0, y: 0 };
        let image = null;

        const chiudi = (risultato) => {
            overlay.classList.remove('is-visible');
            document.body.classList.remove('pc-open');
            document.removeEventListener('keydown', onKey);
            setTimeout(() => overlay.remove(), 200);
            resolve(risultato);
        };

        /**
         * Tiene l'immagine sempre a coprire il riquadro: senza questo si poteva
         * trascinare fuori e restava una fetta vuota nel ritaglio.
         */
        const clamp = () => {
            const rad = state.rot * Math.PI / 180;
            const r = rotatedSize(image.width, image.height, rad);
            const cover = Math.max(view / r.w, view / r.h) * state.zoom;

            const limiteX = Math.max(0, (r.w * cover - view) / 2);
            const limiteY = Math.max(0, (r.h * cover - view) / 2);

            state.x = Math.min(limiteX, Math.max(-limiteX, state.x));
            state.y = Math.min(limiteY, Math.max(-limiteY, state.y));

            return cover;
        };

        /**
         * Lo stesso disegno per l'anteprima e per il file finale: cambia solo
         * il lato, tutto il resto e' in proporzione. Cosi' quello che si vede
         * e' esattamente quello che si ottiene.
         */
        const disegna = (contesto, lato) => {
            const k = lato / view;
            const cover = clamp();

            contesto.save();
            contesto.clearRect(0, 0, lato, lato);
            contesto.fillStyle = '#0b0f1a';
            contesto.fillRect(0, 0, lato, lato);

            contesto.translate(lato / 2 + state.x * k, lato / 2 + state.y * k);
            contesto.rotate(state.rot * Math.PI / 180);
            contesto.scale(cover * k, cover * k);
            contesto.drawImage(image, -image.width / 2, -image.height / 2);
            contesto.restore();
        };

        const render = () => disegna(ctx, view);

        // ── Trascinamento ────────────────────────────────────────────────
        let trascino = null;

        canvas.addEventListener('pointerdown', (e) => {
            if (!image) return;
            trascino = { x: e.clientX - state.x, y: e.clientY - state.y };
            canvas.setPointerCapture(e.pointerId);
            canvas.classList.add('is-dragging');
        });

        canvas.addEventListener('pointermove', (e) => {
            if (!trascino) return;
            state.x = e.clientX - trascino.x;
            state.y = e.clientY - trascino.y;
            render();
        });

        const fineTrascino = () => { trascino = null; canvas.classList.remove('is-dragging'); };
        canvas.addEventListener('pointerup', fineTrascino);
        canvas.addEventListener('pointercancel', fineTrascino);

        canvas.addEventListener('wheel', (e) => {
            if (!image) return;
            e.preventDefault();
            const passo = e.deltaY < 0 ? 1.08 : 1 / 1.08;
            state.zoom = Math.min(MAX_ZOOM, Math.max(1, state.zoom * passo));
            zoomEl.value = String(state.zoom);
            render();
        }, { passive: false });

        zoomEl.addEventListener('input', () => {
            state.zoom = Number(zoomEl.value);
            render();
        });

        rotEl.addEventListener('input', () => {
            state.rot = Number(rotEl.value);
            render();
        });

        // ── Pulsanti ─────────────────────────────────────────────────────
        overlay.addEventListener('click', async (e) => {
            const azione = e.target.closest('[data-pc]')?.dataset.pc;
            if (!azione) return;

            if (azione === 'cancel') return chiudi(null);

            if (azione === 'reset') {
                state.zoom = 1; state.rot = 0; state.x = 0; state.y = 0;
                zoomEl.value = '1';
                rotEl.value = '0';
                return render();
            }

            if (azione === 'rot-left' || azione === 'rot-right') {
                // A scatti di 90 gradi partendo dall'angolo attuale, cosi' il
                // cursore e i pulsanti non si contraddicono.
                const passo = azione === 'rot-left' ? -90 : 90;
                state.rot = Math.max(-180, Math.min(180, Math.round((state.rot + passo) / 90) * 90));
                rotEl.value = String(state.rot);
                return render();
            }

            if (azione === 'confirm') {
                if (!image) return;
                chiudi(await esporta());
            }
        });

        overlay.querySelector('.pc-backdrop').addEventListener('click', () => chiudi(null));

        const onKey = (e) => {
            if (e.key === 'Escape') chiudi(null);
        };
        document.addEventListener('keydown', onKey);

        /**
         * Produce il file ritagliato.
         *
         * PNG quando l'originale puo' avere trasparenza, altrimenti JPEG: un
         * PNG di una foto peserebbe diverse volte tanto senza guadagnarci
         * niente, e il limite di caricamento e' di 2 MB per chi non ha il
         * Premium.
         */
        const esporta = () => new Promise((risolvi) => {
            const trasparente = file.type === 'image/png' || file.type === 'image/webp';
            const tipo = trasparente ? 'image/png' : 'image/jpeg';

            const out = document.createElement('canvas');
            out.width = OUTPUT;
            out.height = OUTPUT;
            disegna(out.getContext('2d'), OUTPUT);

            out.toBlob((blob) => {
                if (!blob) return risolvi(file);

                const nome = file.name.replace(/\.[^.]+$/, '') + (trasparente ? '.png' : '.jpg');
                risolvi(new File([blob], nome, { type: tipo, lastModified: Date.now() }));
            }, tipo, trasparente ? undefined : 0.92);
        });

        decode(file)
            .then((bitmap) => {
                image = bitmap;
                loadingEl.remove();
                render();
            })
            .catch(() => {
                loadingEl.textContent = T.broken();
                setTimeout(() => chiudi(null), 1600);
            });
    });

    const limit = (n, min, max) => Math.min(max, Math.max(min, n));

    /**
     * Posizione e zoom di una copertina.
     *
     * x e y sono percentuali come quelle di `object-position`, zoom moltiplica
     * la misura minima che riempie il riquadro: gli stessi tre numeri danno la
     * stessa inquadratura qui e sul profilo, a qualunque larghezza.
     *
     * `photo` e' la foto profilo al suo posto ({ src, left, top, size } in
     * frazioni della copertina): si vede subito che cosa finirebbe coperto.
     */
    const place = ({ src, x = 50, y = 50, zoom = 1, ratio = 3.2, photo = null }) => new Promise((resolve) => {
        const overlay = document.createElement('div');
        overlay.className = 'pc-overlay';
        overlay.setAttribute('role', 'dialog');
        overlay.setAttribute('aria-modal', 'true');
        overlay.setAttribute('aria-label', T.coverTitle());
        overlay.innerHTML = `
            <div class="pc-backdrop" data-pc="cancel"></div>
            <div class="pc-card pc-card--cover">
                <div class="pc-header">
                    <h3>${T.coverTitle()}</h3>
                    <button type="button" class="pc-close" data-pc="cancel" aria-label="${T.cancel()}"><i class="fa-solid fa-xmark"></i></button>
                </div>
                <div class="pc-stage pc-stage--cover" tabindex="0" role="group" aria-label="${T.coverStage()}">
                    <img class="pc-image" alt="" draggable="false">
                    <div class="pc-mask pc-mask--cover" aria-hidden="true"></div>
                    <p class="pc-loading">${T.loading()}</p>
                </div>
                <p class="pc-hint">${T.coverHint()}</p>
                <div class="pc-control">
                    <label for="pcCoverZoom"><i class="fa-solid fa-magnifying-glass"></i> ${T.zoom()}</label>
                    <input type="range" id="pcCoverZoom" min="1" max="${MAX_ZOOM}" step="0.01">
                </div>
                <div class="pc-actions">
                    <button type="button" class="pc-btn pc-btn--ghost" data-pc="reset">${T.reset()}</button>
                    <span class="pc-spacer"></span>
                    <button type="button" class="pc-btn pc-btn--ghost" data-pc="cancel">${T.cancel()}</button>
                    <button type="button" class="pc-btn pc-btn--primary" data-pc="confirm">${T.coverConfirm()}</button>
                </div>
            </div>`;

        const stage = overlay.querySelector('.pc-stage');
        const image = overlay.querySelector('.pc-image');
        const frame = overlay.querySelector('.pc-mask');
        const loading = overlay.querySelector('.pc-loading');
        const zoomEl = overlay.querySelector('#pcCoverZoom');
        const before = document.activeElement;
        const state = { x, y, zoom: limit(zoom, 1, MAX_ZOOM) };
        let ready = false;
        let ghost = null;

        if (photo?.src) {
            ghost = document.createElement('img');
            ghost.className = 'pc-ghost';
            ghost.alt = '';
            ghost.src = photo.src;
            ghost.style.borderRadius = photo.radius || '50%';
            if (photo.clip && photo.clip !== 'none') ghost.style.clipPath = photo.clip;
            frame.after(ghost);
        }

        /** Riquadro e immagine nel palco, con un margine per vedere cosa resta fuori. */
        const sizes = () => {
            const side = stage.clientWidth < 420 ? 18 : 30;
            const w = stage.clientWidth - side * 2;
            const h = w / ratio;
            const under = ghost ? Math.max(side, (photo.top + photo.size * ratio - 1) * h + 14) : side;
            const scale = ready ? Math.max(w / image.naturalWidth, h / image.naturalHeight) * state.zoom : 1;
            return { side, w, h, under, iw: image.naturalWidth * scale, ih: image.naturalHeight * scale };
        };

        const render = () => {
            const s = sizes();
            stage.style.height = `${s.side + s.h + s.under}px`;
            frame.style.cssText = `left:${s.side}px;top:${s.side}px;width:${s.w}px;height:${s.h}px`;
            if (ghost) {
                ghost.style.left = `${s.side + photo.left * s.w}px`;
                ghost.style.top = `${s.side + photo.top * s.h}px`;
                ghost.style.width = ghost.style.height = `${photo.size * s.w}px`;
            }
            if (!ready) return;
            image.style.width = `${s.iw}px`;
            image.style.height = `${s.ih}px`;
            image.style.transform = `translate(${s.side + (s.w - s.iw) * state.x / 100}px, ${s.side + (s.h - s.ih) * state.y / 100}px)`;
            zoomEl.value = String(state.zoom);
            zoomEl.style.setProperty('--fill', `${((state.zoom - 1) / (MAX_ZOOM - 1)) * 100}%`);
        };

        const moveBy = (dx, dy) => {
            const s = sizes();
            if (s.iw - s.w > 0.5) state.x = limit(state.x - (dx / (s.iw - s.w)) * 100, 0, 100);
            if (s.ih - s.h > 0.5) state.y = limit(state.y - (dy / (s.ih - s.h)) * 100, 0, 100);
            render();
        };

        /** Ingrandisce tenendo fermo quello che sta al centro del riquadro. */
        const zoomTo = (value) => {
            const a = sizes();
            const middle = (p, box, size) => ((size - box) * p / 100 + box / 2) / size;
            const cx = middle(state.x, a.w, a.iw);
            const cy = middle(state.y, a.h, a.ih);
            state.zoom = limit(value, 1, MAX_ZOOM);
            const b = sizes();
            const back = (c, box, size, now) => (size - box > 0.5 ? limit(((c * size - box / 2) / (size - box)) * 100, 0, 100) : now);
            state.x = back(cx, b.w, b.iw, state.x);
            state.y = back(cy, b.h, b.ih, state.y);
            render();
        };

        const onKey = (event) => {
            if (event.key === 'Escape') { event.stopPropagation(); close(null); return; }
            if (event.key === 'Tab') {
                const stops = [...overlay.querySelectorAll('button, input, [tabindex="0"]')];
                const edge = event.shiftKey ? stops[0] : stops[stops.length - 1];
                if (document.activeElement === edge) { event.preventDefault(); (event.shiftKey ? stops[stops.length - 1] : stops[0]).focus(); }
                return;
            }
            const step = { ArrowLeft: [12, 0], ArrowRight: [-12, 0], ArrowUp: [0, 12], ArrowDown: [0, -12] }[event.key];
            if (step && ready && document.activeElement === stage) { event.preventDefault(); moveBy(...step); }
        };
        const close = (result) => {
            overlay.classList.remove('is-visible');
            document.body.classList.remove('pc-open');
            document.removeEventListener('keydown', onKey, true);
            window.removeEventListener('resize', render);
            setTimeout(() => overlay.remove(), 200);
            before?.focus?.({ preventScroll: true });
            resolve(result);
        };

        // Un dito trascina, due ingrandiscono.
        const fingers = new Map();
        const spread = () => { const [a, b] = [...fingers.values()]; return Math.hypot(a.x - b.x, a.y - b.y); };
        stage.addEventListener('pointerdown', (event) => {
            if (!ready) return;
            event.preventDefault();
            stage.focus({ preventScroll: true });
            stage.setPointerCapture(event.pointerId);
            fingers.set(event.pointerId, { x: event.clientX, y: event.clientY });
            stage.classList.add('is-dragging');
        });
        stage.addEventListener('pointermove', (event) => {
            const last = fingers.get(event.pointerId);
            if (!last) return;
            const now = { x: event.clientX, y: event.clientY };
            const was = fingers.size === 2 ? spread() : 0;
            fingers.set(event.pointerId, now);
            if (fingers.size === 2) { if (was > 0) zoomTo(state.zoom * (spread() / was)); } else moveBy(now.x - last.x, now.y - last.y);
        });
        ['pointerup', 'pointercancel'].forEach((type) => stage.addEventListener(type, (event) => {
            fingers.delete(event.pointerId);
            if (!fingers.size) stage.classList.remove('is-dragging');
        }));
        stage.addEventListener('wheel', (event) => {
            if (!ready) return;
            event.preventDefault();
            zoomTo(state.zoom * (event.deltaY < 0 ? 1.08 : 1 / 1.08));
        }, { passive: false });
        zoomEl.addEventListener('input', () => { if (ready) zoomTo(Number(zoomEl.value)); });

        overlay.addEventListener('click', (event) => {
            const action = event.target.closest('[data-pc]')?.dataset.pc;
            if (action === 'cancel') close(null);
            if (action === 'reset') { Object.assign(state, { x: 50, y: 50, zoom: 1 }); render(); }
            if (action === 'confirm' && ready) close({ x: Math.round(state.x * 10) / 10, y: Math.round(state.y * 10) / 10, zoom: Math.round(state.zoom * 100) / 100 });
        });

        image.addEventListener('load', () => {
            ready = image.naturalWidth > 0;
            loading.remove();
            image.classList.add('is-ready');
            render();
        });
        image.addEventListener('error', () => {
            loading.textContent = T.broken();
            setTimeout(() => close(null), 1600);
        });

        document.body.appendChild(overlay);
        document.body.classList.add('pc-open');
        document.addEventListener('keydown', onKey, true);
        window.addEventListener('resize', render);
        render();
        void overlay.offsetWidth;
        overlay.classList.add('is-visible');
        stage.focus({ preventScroll: true });
        image.src = src;
    });

    window.CripsumPhotoCropper = { open, place };
})();
