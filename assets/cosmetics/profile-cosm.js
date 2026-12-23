/* Shop Godos — i cosmetici sul profilo (profile.php, fase B4).
 *
 * Si carica solo se il proprietario ha qualcosa addosso. Fa quattro cose:
 *   - fa girare l'effetto profilo nel canvas fisso dietro le card (fx.js);
 *   - l'ingresso all'apertura, una volta per sessione e per profilo, dopo il
 *     «clicca per entrare» se c'e'; nell'anteprima dell'editor solo con
 *     CripsumCosmProfile.replay() (pulsante «Riproduci ingresso»);
 *   - il riflesso del tema «Carta Olografica» segue il puntatore quando la
 *     card si inclina;
 *   - con il tema su tutte le card, quelli fuori dallo schermo stanno fermi;
 *   - la barra della «Prova» quando si arriva dallo shop (?cosm_try=…).
 * In piu' tiene il posto ai cosmetici nell'anteprima dell'editor, che cambia
 * nome ed effetti dal vivo («un posto, un effetto», piano § 5.2): l'effetto
 * del nome gratuito non riscrive il nome dello shop e l'effetto pagina
 * gratuito resta spento finche' c'e' l'effetto profilo. Quando l'anteprima
 * cambia i cosmetici senza ricaricare (assets/js/profile-live.js) si chiama
 * refresh(): si riaggancia tutto a quello che c'e' adesso nella pagina.
 */
(function () {
    'use strict';

    const cfgEl = document.getElementById('cosmProfile');
    if (!cfgEl || window.CripsumCosmProfile) return;
    let cfg;
    try { cfg = JSON.parse(cfgEl.textContent); } catch (e) { return; }

    const en = cfg.lang === 'en';
    const body = document.body;
    let hero, wrap, nameEl, shopName, themed;
    const find = () => {
        hero = document.querySelector('.profile-smart-hero');
        wrap = document.querySelector('.bio-avatar-wrap');
        nameEl = document.querySelector('.profile-display-name');
        shopName = nameEl && nameEl.querySelector('.cosm-n[data-cn]');
        themed = [...document.querySelectorAll('.bio-page .cosm-k')]; // la card principale, o tutte
    };
    find();
    const reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    /* ── Il nome dello shop resta suo ─────────────────────────────────── */
    if (window.CripsumNameEffects) {
        const apply = window.CripsumNameEffects.apply;
        window.CripsumNameEffects.apply = function (el, effect, opts) {
            if (el !== nameEl || !shopName) return apply.call(this, el, effect, opts);
            // Cambia solo il testo (l'editor manda il nome a ogni tasto).
            const text = opts && opts.text !== undefined ? String(opts.text) : null;
            if (text && shopName.textContent !== text) {
                window.CripsumNameEffects.fill(shopName, text);
                shopName.dataset.text = text;
                el.dataset.text = text;
            }
            el.dataset.nameEffect = 'none';
        };
    }

    /* ── Effetto profilo ──────────────────────────────────────────────── */
    let running = { canvas: null, what: '', handle: null };
    const effect = () => {
        const canvas = document.querySelector('.cosm-fx-page');
        const what = cfg && cfg.x ? JSON.stringify(cfg.x) : '';
        if (running.canvas === canvas && running.what === what) return;
        if (running.handle && running.handle.destroy) running.handle.destroy();
        running = { canvas, what, handle: null };
        if (canvas && what && window.CripsumFx) running.handle = window.CripsumFx.mount(canvas, cfg.x.t, { seed: cfg.id, design: cfg.x.d, tint: cfg.x.h });
    };
    effect();
    if (typeof window.initProfileEffects === 'function') {
        const init = window.initProfileEffects;
        window.initProfileEffects = function () {
            if (!cfg || !cfg.x) return init.apply(this, arguments);
            // La grana resta (data-bg-grain), le particelle gratuite no.
            body.dataset.profileEffect = 'none';
            document.querySelectorAll('.profile-effects-layer > *').forEach((node) => node.remove());
            return init.apply(this, arguments);
        };
    }

    /* ── Ingresso ─────────────────────────────────────────────────────── */
    let entrance = null;
    // L'ingresso gia' visto dall'editor: niente, se questo script e' arrivato a pagina aperta (profile-live.js).
    let shown = document.readyState === 'complete' ? 'null' : JSON.stringify(cfg.e || null);
    function play(force) {
        if (!cfg || !cfg.e || !hero || !window.CripsumEntrance) return null;
        if (entrance && entrance.cleanup) entrance.cleanup();
        const opts = { card: hero, avatar: wrap, lang: cfg.lang, design: cfg.e.d, tint: cfg.e.h }; // R8: d = l'ingresso su misura
        entrance = force ? window.CripsumEntrance.play(cfg.e.t, opts) : window.CripsumEntrance.once(cfg.e.t, 'profilo-' + cfg.id, opts);
        return entrance;
    }
    if (cfg.e && !cfg.preview) {
        const overlay = document.getElementById('clickToEnterOverlay');
        const go = () => window.CripsumEntrance.ready().then(() => play(cfg.try));
        if (overlay && window.CripsumEntrance) {
            // Dopo il clic: prima non si vede niente.
            overlay.addEventListener('click', () => setTimeout(go, 60), { once: true });
        } else if (window.CripsumEntrance) {
            go();
        }
    }

    /* ── Carta Olografica: il riflesso segue l'inclinazione ───────────── */
    const followed = new WeakSet();
    const follow = () => {
        if (reduced || !window.matchMedia('(hover: hover)').matches) return;
        themed.filter((card) => card.dataset.ck === 'holo' && card.dataset.tiltEnabled !== '0' && !followed.has(card)).forEach((card) => {
            followed.add(card);
            let raf = 0;
            card.addEventListener('pointermove', (event) => {
                if (raf || card.dataset.ck !== 'holo') return;
                raf = requestAnimationFrame(() => {
                    raf = 0;
                    const box = card.getBoundingClientRect();
                    const x = Math.max(0, Math.min(100, ((event.clientX - box.left) / box.width) * 100));
                    card.dataset.tiltX = '';
                    card.style.setProperty('--tilt-x', x.toFixed(1) + '%');
                });
            });
            card.addEventListener('pointerleave', () => {
                delete card.dataset.tiltX;
                card.style.removeProperty('--tilt-x');
            });
        });
    };
    follow();

    /* ── Telefoni: bordi e riflessi senza ridisegnare la card ──────────
       I pezzi che li sostituiscono stanno in profile-cosm.css, dove c'e' il
       perche'. Qui si aggiungono e si danno le misure del bordo. */
    const phone = window.matchMedia('(hover: none)').matches;
    if (phone && !reduced) {
        const RINGS = { iride: '::before', lineasottile: '::before', totalita: '::before', holo: '::after' };
        const MOVERS = ['carbonio', 'lacca', 'holo', 'hud'];
        const measure = (layer) => {
            const ring = layer.querySelector(':scope > .cosm-rs');
            if (!ring) return;
            // Dalla card: il bordo, quando e' spento fuori schermo, misura zero.
            const inset = 2 * Number(ring.dataset.inset);
            const w = layer.clientWidth - inset;
            const h = layer.clientHeight - inset;
            if (w <= 0 || h <= 0) return;
            const radius = Math.min(Number(ring.dataset.radius), w / 2, h / 2);
            ring.style.setProperty('--kw', `${w}px`);
            ring.style.setProperty('--kh', `${h}px`);
            ring.style.setProperty('--rr', `${Math.max(1.5, radius)}px`);
        };
        const sizes = new ResizeObserver((entries) => entries.forEach((entry) => measure(entry.target)));
        // Solo qui: l'anteprima dell'editor, l'unica che cambia tema a pagina
        // aperta, si guarda dal computer.
        themed.forEach((card) => {
            const layer = card.querySelector(':scope > .cosm-k-l');
            const kind = card.dataset.ck;
            if (!layer) return;
            if (RINGS[kind]) {
                const from = getComputedStyle(layer, RINGS[kind]);
                const ring = document.createElement('b');
                ring.className = 'cosm-rs';
                ring.dataset.radius = parseFloat(from.borderTopLeftRadius) || 0;
                ring.dataset.inset = parseFloat(from.top) || 0;
                ring.style.setProperty('--ri', from.top);
                ring.append(...Array.from({ length: 4 }, () => document.createElement('b')));
                layer.append(ring);
            }
            if (MOVERS.includes(kind)) {
                const clip = document.createElement('b');
                clip.className = 'cosm-mw';
                clip.append(document.createElement('b'));
                layer.prepend(clip);
            }
            if (RINGS[kind] || MOVERS.includes(kind) || kind === 'circuito') layer.classList.add('is-light');
            measure(layer);
            sizes.observe(layer);
        });
    }

    /* ── Tema su tutte le card: si muove solo quello che si vede ──────── */
    const seen = 'IntersectionObserver' in window
        ? new IntersectionObserver((entries) => entries.forEach((entry) => {
            const layer = entry.target.querySelector(':scope > .cosm-k-l');
            if (!layer) return;
            layer.classList.toggle('is-away', !entry.isIntersecting);
            const video = layer.querySelector('video');
            if (video) { if (entry.isIntersecting) video.play().catch(() => {}); else video.pause(); }
        }), { rootMargin: '120px 0px' })
        : null;
    const watch = () => {
        if (!seen) return;
        seen.disconnect();
        if (themed.length > (phone ? 0 : 1)) themed.forEach((card) => seen.observe(card));
    };
    watch();

    /* ── «Prova» dallo Shop Godos ─────────────────────────────────────── */
    if (cfg.try) {
        const bar = document.createElement('div');
        bar.className = 'cosm-trybar';
        bar.setAttribute('role', 'status');
        const shop = /^\/(it|en)\/shop$/.test(cfg.shop || '') ? cfg.shop : '/it/shop';
        bar.innerHTML = `<b>${en ? 'Godos Shop try-on' : 'Prova dello Shop Godos'}</b>`
            + `<span>${en ? 'Not saved: only you can see this.' : 'Non è salvato: lo vedi solo tu.'}</span>`
            + `<a href="${shop}"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i>${en ? 'Back to the shop' : 'Torna allo shop'}</a>`;
        body.appendChild(bar);
    }

    window.CripsumCosmProfile = {
        replay: () => play(true),
        get hasEntrance() { return !!(cfg && cfg.e); },
        /** `text`: il nuovo #cosmProfile, vuoto se non c'e' piu' niente addosso. */
        refresh(text) {
            const had = !!(cfg && cfg.x);
            try { cfg = text ? JSON.parse(text) : null; } catch (e) { cfg = null; }
            find();
            effect();
            follow();
            watch();
            window.CripsumCosm?.observe();
            if (had !== !!(cfg && cfg.x) && typeof window.initProfileEffects === 'function') window.initProfileEffects();
            // Un ingresso appena scelto si fa vedere da solo.
            const now = JSON.stringify((cfg && cfg.e) || null);
            if (now !== shown && cfg && cfg.e && window.CripsumEntrance) window.CripsumEntrance.ready().then(() => play(true));
            shown = now;
        },
    };
})();
