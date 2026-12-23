/**
 * Anteprima dell'editor senza ricaricare.
 *
 * Quando l'editor salva la bozza, qui si chiede al server la stessa pagina e
 * si cambiano solo i pezzi diversi: musica, video, lettori ed effetti che non
 * c'entrano restano come sono, da dove erano arrivati.
 *
 * Il confronto e' fra due pagine del server, quella di prima e quella nuova.
 * La pagina vera non si guarda mai per capire cosa e' cambiato: gli script la
 * ritoccano (lettere del nome, bagliori, schermate) e sembrerebbe tutto
 * diverso. Per questo la prima copia si prende qui, prima che partano gli
 * script con `defer`, e una mappa lega ogni elemento della copia al suo vero.
 *
 * Se qualcosa non torna `refresh()` risponde false e la pagina si ricarica
 * come una volta (profile.php, «previewBridge»).
 */
(function () {
    'use strict';

    const SKIP = new Set(['SCRIPT', 'NOSCRIPT', 'TEMPLATE']);
    const MEDIA = new Set(['AUDIO', 'VIDEO', 'IFRAME']);
    // Gli script ne riscrivono il contenuto: se cambiano, si cambiano interi.
    const OPAQUE = '[data-name-effect], .bio-tagline, [data-pf-count], .discord-box, .pf-embed__box, [data-live-inside]';

    const live = new WeakMap(); // elemento della copia → elemento vero
    const known = new WeakSet(); // elementi veri che vengono dal server

    const link = (copy, real) => {
        live.set(copy, real);
        known.add(real);
    };

    /** Lega due alberi uguali, elemento per elemento. */
    const linkTree = (copy, real) => {
        link(copy, real);
        const a = copy.children;
        const b = real.children;
        for (let i = 0; i < a.length && i < b.length; i++) linkTree(a[i], b[i]);
    };

    /** Due copie uguali: la nuova eredita gli elementi veri della vecchia. */
    const inherit = (before, after) => {
        const real = live.get(before);
        if (real) live.set(after, real);
        for (let i = 0; i < before.children.length; i++) inherit(before.children[i], after.children[i]);
    };

    /** Prepara una copia al confronto. */
    const ready = (root) => {
        // Dentro i <template> (i riquadri «Carica») non si guarda: si scrive fuori.
        root.querySelectorAll('template').forEach((el) => el.parentElement?.setAttribute('data-live-inside', el.innerHTML));
        // Un conto alla rovescia cambia a ogni secondo: le cifre le scrive sections.js.
        root.querySelectorAll('[data-pf-count] .pb-count__row > * > :first-child').forEach((el) => { el.textContent = ''; });
        // Lo stesso per il tempo delle attivita' di Discord (profile.js).
        root.querySelectorAll('.js-activity-timestamp').forEach((el) => {
            const time = el.querySelector('.ds-activity-time');
            if (time) time.textContent = '';
            el.querySelector('.ds-activity-bar > span')?.removeAttribute('style');
        });
    };

    let base = document.body.cloneNode(true);
    linkTree(base, document.body);
    ready(base);
    let styles = Array.from(document.head.querySelectorAll('style'), (el) => el.textContent);
    const headStyles = Array.from(document.head.querySelectorAll('style'));

    // ── Stato di un aggiornamento ───────────────────────────────────────────
    let run = null;
    const note = (what, el, detail = '') => {
        run[what]++;
        run.log.push(`${what} ${el.tagName.toLowerCase()}${el.id ? '#' + el.id : ''}.${el.classList[0] || ''} ${detail}`.trim());
        if (what !== 'removed') run.touched.push(el);
    };

    const keyOf = (el) => {
        if (el.id) return `#${el.id}`;
        if (el.dataset?.sectionType) return `s:${el.dataset.sectionType}`;
        return null;
    };

    const kids = (el) => Array.from(el.children).filter((child) => !SKIP.has(child.tagName) && child.id !== 'clickToEnterOverlay');
    const hasText = (el) => Array.from(el.childNodes).some((node) => node.nodeType === 3 && node.nodeValue.trim() !== '');
    const place = (parent, node, before) => {
        // moveBefore non fa ripartire le cornici; dove manca si sposta e basta.
        if (parent.moveBefore && node.isConnected && parent.isConnected) {
            try { parent.moveBefore(node, before); return; } catch (_) { /* si sposta come sempre */ }
        }
        parent.insertBefore(node, before);
    };

    // ── Attributi ───────────────────────────────────────────────────────────
    const patchClass = (before, after, real) => {
        const a = new Set(before.classList);
        const b = new Set(after.classList);
        a.forEach((name) => { if (!b.has(name)) real.classList.remove(name); });
        b.forEach((name) => { if (!a.has(name) && name !== 'click-to-enter-active') real.classList.add(name); });
    };

    const patchStyle = (before, after, real) => {
        const a = before.style;
        const b = after.style;
        for (let i = 0; i < a.length; i++) if (!b.getPropertyValue(a[i])) real.style.removeProperty(a[i]);
        for (let i = 0; i < b.length; i++) {
            const name = b[i];
            if (a.getPropertyValue(name) !== b.getPropertyValue(name) || a.getPropertyPriority(name) !== b.getPropertyPriority(name)) {
                real.style.setProperty(name, b.getPropertyValue(name), b.getPropertyPriority(name));
            }
        }
    };

    const patchAttributes = (before, after, real, skip) => {
        const changed = [];
        const names = new Set([...before.getAttributeNames(), ...after.getAttributeNames()]);
        names.forEach((name) => {
            const a = before.getAttribute(name);
            const b = after.getAttribute(name);
            if (a === b || skip?.includes(name)) return;
            changed.push(name);
            if (name === 'class') patchClass(before, after, real);
            else if (name === 'style') patchStyle(before, after, real);
            else if (b === null) real.removeAttribute(name);
            else {
                real.setAttribute(name, b);
                if (name === 'value' && 'value' in real) real.value = b;
                // Il suggerimento gia' mostrato tiene il testo da un'altra parte (profile.js).
                if (name === 'title') real.removeAttribute('data-tooltip');
            }
        });
        if (changed.length) note('patched', real, changed.join(','));
    };

    // ── Elementi nuovi ──────────────────────────────────────────────────────
    const wake = (root) => {
        const all = [root, ...root.querySelectorAll('*')];
        all.forEach((el) => {
            if (el.classList.contains('js-reveal')) el.classList.add('is-visible');
            if (el.tagName === 'VIDEO') {
                el.muted = el.hasAttribute('muted');
                if (el.hasAttribute('autoplay')) run.after.push(() => el.play().catch(() => {}));
            }
        });
    };

    /**
     * Il vero elemento per una copia nuova. Musica e sezioni che esistevano
     * gia' altrove (cambia il layout, si accende il lettore) si spostano
     * invece di rifarsi.
     */
    const make = (copy) => {
        const key = keyOf(copy);
        const old = key && run.byKey.get(key);
        if (old && old.tagName === copy.tagName && !run.claimed.has(old) && live.get(old)?.isConnected) {
            run.claimed.add(old);
            const real = live.get(old);
            patch(old, copy, real);
            return live.get(copy) || real;
        }
        if (copy.querySelector('[id], [data-section-type]')) {
            const real = document.importNode(copy, false);
            link(copy, real);
            Array.from(copy.childNodes).forEach((child) => {
                if (child.nodeType === 1) {
                    if (SKIP.has(child.tagName)) return;
                    const node = make(child);
                    if (!node.isConnected) { real.appendChild(node); return; }
                    // C'e' gia' nella pagina: si sposta quando il suo nuovo
                    // posto e' in pagina, cosi' i lettori non ripartono.
                    const spot = document.createComment('');
                    real.appendChild(spot);
                    run.moves.push([spot, node]);
                } else if (child.nodeType === 3) real.appendChild(document.importNode(child));
            });
            if (real.classList.contains('js-reveal')) real.classList.add('is-visible');
            return real;
        }
        const real = document.importNode(copy, true);
        linkTree(copy, real);
        wake(real);
        return real;
    };

    // ── Figli ───────────────────────────────────────────────────────────────
    /** Le posizioni che possono restare ferme: la sottosequenza crescente piu' lunga. */
    const steady = (list) => {
        const best = [];
        const prev = new Array(list.length).fill(-1);
        list.forEach((value, i) => {
            if (value < 0) return;
            let lo = 0;
            let hi = best.length;
            while (lo < hi) {
                const mid = (lo + hi) >> 1;
                if (list[best[mid]] < value) lo = mid + 1; else hi = mid;
            }
            prev[i] = lo > 0 ? best[lo - 1] : -1;
            best[lo] = i;
        });
        const keep = new Set();
        for (let i = best.length ? best[best.length - 1] : -1; i >= 0; i = prev[i]) keep.add(i);
        return keep;
    };

    const pairUp = (before, after) => {
        const free = new Set(before.keys());
        const pairs = new Array(after.length).fill(-1);
        const match = (test) => after.forEach((node, i) => {
            if (pairs[i] >= 0) return;
            for (const j of free) {
                if (run.claimed.has(before[j]) || !test(before[j], node)) continue;
                pairs[i] = j;
                free.delete(j);
                break;
            }
        });
        match((a, b) => keyOf(a) !== null && keyOf(a) === keyOf(b) && a.tagName === b.tagName);
        match((a, b) => a.isEqualNode(b));
        match((a, b) => a.tagName === b.tagName && keyOf(a) === null && keyOf(b) === null && a.classList[0] === b.classList[0]);
        return { pairs, gone: [...free] };
    };

    const patchChildren = (before, after, real) => {
        if (hasText(before) || hasText(after)) {
            const fresh = Array.from(after.childNodes, (node) => document.importNode(node, true));
            real.replaceChildren(...fresh);
            let i = 0;
            fresh.forEach((node) => { if (node.nodeType === 1) { linkTree(after.children[i++], node); wake(node); } });
            note('patched', real);
            return;
        }

        const a = kids(before);
        const b = kids(after);
        const { pairs, gone } = pairUp(a, b);
        pairs.forEach((j) => { if (j >= 0) run.claimed.add(a[j]); });
        const keep = steady(pairs);

        const nodes = b.map((copy, i) => {
            if (pairs[i] < 0) return make(copy);
            const old = a[pairs[i]];
            const target = live.get(old);
            if (!target) return make(copy);
            patch(old, copy, target);
            return live.get(copy) || target;
        });

        // Dal fondo: ognuno va davanti a quello che lo segue.
        let next = null;
        const last = a.map((copy) => live.get(copy)).filter((el) => el?.parentNode === real).pop();
        for (let i = nodes.length - 1; i >= 0; i--) {
            const node = nodes[i];
            const stays = pairs[i] >= 0 && keep.has(i);
            if (stays && node.parentNode === real) { next = node; continue; }
            // Un paio uguale che uno script ha tolto o spostato resta dove l'ha messo.
            if (stays && a[pairs[i]].isEqualNode(b[i])) continue;
            // Uno script puo' averlo gia' messo da se' (il pensiero mentre si scrive).
            Array.from(real.children).forEach((el) => {
                if (el !== node && !known.has(el) && el.classList[0] && el.classList[0] === node.classList[0]) el.remove();
            });
            place(real, node, next || (last && last.parentNode === real && last !== node ? last.nextSibling : null));
            note('inserted', node);
            next = node;
        }

        // Si toglie alla fine: un'altra colonna puo' ancora prenderselo.
        gone.forEach((j) => run.trash.push([a[j], real]));
    };

    /** Chiude un confronto: gli spostamenti rimasti, poi quello che non serve piu'. */
    const settle = () => {
        run.moves.forEach(([spot, node]) => {
            if (!spot.parentNode) return;
            place(spot.parentNode, node, spot);
            spot.remove();
            note('inserted', node);
        });
        run.trash.forEach(([copy, parent]) => {
            if (run.claimed.has(copy)) return;
            const el = live.get(copy);
            if (!el || el.parentNode !== parent) return;
            el.remove();
            note('removed', el);
        });
    };

    // ── Un elemento ─────────────────────────────────────────────────────────
    const patchMedia = (before, after, real) => {
        const from = before.getAttribute('src') || '';
        const to = after.getAttribute('src') || '';
        // Appena salvato: il file scelto nell'editor sta gia' suonando, cambia
        // solo il suo indirizzo.
        const same = from === to || (run.saved && /^(blob|data):/.test(real.getAttribute('src') || ''));
        patchAttributes(before, after, real, ['src', 'data-default-volume']);
        if (same) return;
        const playing = real.tagName !== 'IFRAME' && (!real.paused || after.hasAttribute('autoplay') || after.dataset.autoplay === '1');
        if (to) real.setAttribute('src', to); else real.removeAttribute('src');
        note('patched', real);
        if (real.tagName !== 'IFRAME') {
            real.load();
            if (playing && to) run.after.push(() => real.play().catch(() => {}));
        }
    };

    function patch(before, after, real) {
        if (before.isEqualNode(after)) { inherit(before, after); return; }
        if (before === run.content && run.snap) { rebuild(after, real); return; }
        if (before.tagName !== after.tagName || after.matches(OPAQUE)) {
            const fresh = document.importNode(after, true);
            linkTree(after, fresh);
            wake(fresh);
            if (real.isConnected) real.replaceWith(fresh);
            note('inserted', fresh);
            return;
        }
        link(after, real);
        if (MEDIA.has(real.tagName)) { patchMedia(before, after, real); return; }
        patchAttributes(before, after, real);
        patchChildren(before, after, real);
    }

    /** Layout a schermate: profile.js ha spezzato le sezioni, si rifanno tutte. */
    const rebuild = (after, real) => {
        patchAttributes(run.content, after, real);
        const fresh = Array.from(after.childNodes, (node) => document.importNode(node, true));
        real.replaceChildren(...fresh);
        link(after, real);
        let i = 0;
        fresh.forEach((node) => { if (node.nodeType === 1) { linkTree(after.children[i++], node); wake(node); } });
        note('rebuilt', real);
    };

    // ── Fogli di stile e script che prima non servivano ─────────────────────
    const addSheets = (page) => Promise.all(Array.from(page.head.querySelectorAll('link[rel="stylesheet"]')).map((sheet) => {
        const href = sheet.getAttribute('href');
        if (!href || document.querySelector(`link[rel="stylesheet"][href="${CSS.escape(href)}"]`)) return null;
        return new Promise((done) => {
            const el = document.importNode(sheet);
            el.addEventListener('load', done);
            el.addEventListener('error', done);
            setTimeout(done, 2500);
            // In ordine: gli stili dei cosmetici vengono dopo quelli del profilo.
            const later = headStyles[0];
            if (later) later.before(el); else document.head.append(el);
        });
    }));

    /** I dati che gli script leggono dalla pagina (i cosmetici indossati). */
    const syncData = (page) => page.querySelectorAll('script[type="application/json"][id]').forEach((data) => {
        const old = document.getElementById(data.id);
        if (old) old.textContent = data.textContent;
        else document.body.append(document.importNode(data, true));
    });

    const addScripts = async (page) => {
        for (const script of page.querySelectorAll('script[src]')) {
            const src = script.getAttribute('src');
            if (document.querySelector(`script[src="${CSS.escape(src)}"]`)) continue;
            await new Promise((done, fail) => {
                const el = document.createElement('script');
                el.src = src;
                el.onload = done;
                el.onerror = () => fail(new Error(src));
                document.head.append(el);
            });
        }
    };

    // ── Aggiornamento ───────────────────────────────────────────────────────
    let request = null;

    const refresh = async ({ saved = false } = {}) => {
        request?.abort();
        const mine = request = new AbortController();
        try {
            const response = await fetch(window.location.href, { credentials: 'same-origin', cache: 'no-store', signal: mine.signal });
            if (!response.ok) return false;
            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            if (!page.getElementById('bioPage') || !document.getElementById('bioPage')) return false;
            ready(page.body);
            await addSheets(page);
            if (mine.signal.aborted) return null;

            const next = page.body;
            const wasSnap = document.body.dataset.layoutSnap === '1' || base.dataset.layoutSnap === '1';
            const willSnap = next.dataset.layoutSnap === '1';
            const composed = !!base.dataset.snapScreens || !!next.dataset.snapScreens;
            const snapChanged = base.dataset.snapScreens !== next.dataset.snapScreens || base.dataset.layoutSnap !== next.dataset.layoutSnap;
            run = {
                saved, log: [], after: [], moves: [], trash: [], touched: [], claimed: new Set(), byKey: new Map(),
                patched: 0, inserted: 0, removed: 0, rebuilt: 0,
                content: base.querySelector('.profile-smart-content'),
                snap: wasSnap || willSnap || composed,
            };
            base.querySelectorAll('[id], [data-section-type]').forEach((el) => {
                const key = keyOf(el);
                if (key && !run.byKey.has(key)) run.byKey.set(key, el);
            });

            const at = window._snapIndex || 0;
            const player = document.querySelector('[data-audio-player]');
            const audio = document.getElementById('profileAudio');
            const floating = document.querySelector('[data-floating-audio]');
            const cosm = base.querySelector('#cosmProfile')?.textContent || '';

            // Lo stile in testa cambia con i colori e il font.
            const nextStyles = Array.from(page.head.querySelectorAll('style'), (el) => el.textContent);
            nextStyles.forEach((text, i) => { if (headStyles[i] && text !== styles[i]) headStyles[i].textContent = text; });

            // Le schermate dipendono da un attributo della pagina: se cambia
            // quello, le sezioni si rifanno anche se sono uguali.
            // Spostare un elemento lo mette in pausa, anche un attimo dopo: chi
            // suonava riprende da dov'era.
            const playing = Array.from(document.querySelectorAll('audio, video')).filter((el) => !el.paused);
            const resume = () => playing.forEach((el) => { if (el.isConnected && el.paused && el.getAttribute('src')) el.play().catch(() => {}); });
            const oldContent = run.content;
            const newContent = next.querySelector('.profile-smart-content');
            patch(base, next, document.body);
            settle();
            if (run.snap && snapChanged && oldContent && newContent && !run.rebuilt && live.get(newContent)?.isConnected) rebuild(newContent, live.get(newContent));

            setTimeout(resume, 0);
            setTimeout(resume, 80);

            const report = run;
            base = next;
            styles = nextStyles;
            // Il corpo di questa copia ha appena preso il posto di quella vecchia.
            link(base, document.body);

            syncData(page);
            await addScripts(page);
            const cosmNow = next.querySelector('#cosmProfile')?.textContent || '';
            if (cosmNow !== cosm || report.touched.some((el) => el.closest?.('.bio-hero') || el.matches?.('.cosm-fx-page'))) {
                window.CripsumCosmProfile?.refresh?.(cosmNow);
            }

            if (report.rebuilt || snapChanged) {
                window.CripsumProfile?.compose();
                window.initScrollSnapPagination?.();
                if (willSnap && at) window._snapGo?.(at);
            }
            window.CripsumProfile?.refresh({
                player: player !== document.querySelector('[data-audio-player]') || audio !== document.getElementById('profileAudio'),
                floating: floating !== document.querySelector('[data-floating-audio]'),
                touched: report.touched,
            });
            window.CripsumSections?.refresh();
            window.CripsumProfileCard?.init();
            report.after.forEach((job) => job());
            api.last = { patched: report.patched, inserted: report.inserted, removed: report.removed, rebuilt: report.rebuilt, log: report.log };
            return true;
        } catch (error) {
            if (error.name === 'AbortError') return null;
            console.warn('[anteprima] si ricarica:', error);
            return false;
        } finally {
            if (request === mine) request = null;
        }
    };

    /** Uno script ha sostituito un elemento del server con uno suo (profile-card.js). */
    const swapped = (old, fresh) => {
        const find = (copy) => {
            if (live.get(copy) === old) return copy;
            for (const child of copy.children) {
                const hit = find(child);
                if (hit) return hit;
            }
            return null;
        };
        const copy = find(base);
        if (copy) link(copy, fresh);
    };

    const api = window.CripsumProfileLive = { refresh, swapped, last: null };
})();
