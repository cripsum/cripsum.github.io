/* Shop Godos — disegno dei cosmetici in JS (chat, shop, editor, classifiche
 * disegnate dal browser). Fa esattamente quello che fa
 * includes/cosmetics/render.php: le due vanno cambiate insieme.
 *
 *   CripsumCosm.avatar(url, 40, render.f, { alt })   foto con cornice
 *   CripsumCosm.name('mario', render.n, { lite: true })
 *   CripsumCosm.title(render.ti, 'it', { small: true })
 *   CripsumCosm.badges(render.b, 'it')
 *   CripsumCosm.flairAttrs(render.c)                 attributi per la riga del messaggio
 *   CripsumCosm.observe(root)                        ferma le animazioni fuori schermo
 *
 * «render» e' quello salvato nel guardaroba (user_cosmetic_loadout.render):
 * {f, x, n, ti, k, c, e, b, s, m}. Ogni pezzo: {t: modello, p: tavolozza, r: rarita'}.
 */
(function () {
    'use strict';
    if (window.CripsumCosm) return;

    const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const safe = (v) => String(v ?? '').replace(/[^a-z0-9_-]/gi, '');
    const RAR = ['comune', 'raro', 'epico', 'leggendario', 'mitico'];

    /** --p1..--p3 da una tavolozza «#aaa,#bbb» (solo colori #rrggbb). */
    function vars(palette) {
        const list = Array.isArray(palette) ? palette : String(palette || '').split(',');
        return list.map((c) => String(c).trim().toLowerCase()).filter((c) => /^#[0-9a-f]{6}$/.test(c)).slice(0, 3)
            .map((c, i) => `--p${i + 1}:${c}`).join(';');
    }

    function lodFor(size) { return size <= 40 ? 's' : size <= 96 ? 'm' : 'l'; }

    function frame(piece, lod) {
        if (!piece || !piece.t) return '';
        return `<span class="cosm-f" data-cf="${safe(piece.t)}" data-lod="${safe(lod || 'l')}"${RAR.includes(piece.r) ? ` data-r="${piece.r}"` : ''} style="${vars(piece.p)}" aria-hidden="true"><i></i><i></i><i></i><i></i></span>`;
    }

    function avatar(url, size, piece, opts = {}) {
        const s = Math.max(12, Math.round(+size || 40));
        return `<span class="cosm-av" style="--s:${s}px"><img src="${esc(url)}" alt="${esc(opts.alt || '')}" loading="lazy" decoding="async">${frame(piece, opts.lod || lodFor(s))}</span>`;
    }

    function name(text, piece, opts = {}) {
        const t = esc(text);
        if (!piece || !piece.t) return `<span class="cosm-n">${t}</span>`;
        return `<span class="cosm-n" data-cn="${safe(piece.t)}" data-text="${t}"${opts.lite ? ' data-lite' : ''} style="${vars(piece.p)}">${t}</span>`;
    }

    function title(ti, lang, opts = {}) {
        if (!ti) return '';
        const text = lang === 'en' ? (ti.en || ti.it) : (ti.it || ti.en);
        if (!text) return '';
        const tpl = safe(ti.t || 'semplice');
        return `<span class="cosm-t${opts.small ? ' is-sm' : ''}"${tpl !== 'semplice' ? ` data-ct="${tpl}"` : ''}${RAR.includes(ti.r) ? ` data-r="${ti.r}"` : ''}>${esc(text)}</span>`;
    }

    function badges(list, lang) {
        if (!Array.isArray(list) || !list.length) return '';
        return `<span class="cosm-bs">${list.map((b) => {
            const label = esc(lang === 'en' ? (b.en || b.it) : (b.it || b.en));
            const color = /^#[0-9a-f]{6}$/i.test(b.c || '') ? ` style="--bc:${b.c}"` : '';
            if (b.img) return `<span class="cosm-b" title="${label}"${color}><img src="${esc(b.img)}" alt="${label}" loading="lazy"></span>`;
            const icon = String(b.ic || 'fa-solid fa-certificate').replace(/[^a-z0-9 -]/gi, '');
            return `<span class="cosm-b is-icon" title="${label}"${color}><i class="${icon}" aria-hidden="true"></i></span>`;
        }).join('')}</span>`;
    }

    function emblem(slug) {
        const s = safe(slug);
        return s ? `<span class="cosm-emb" style="background-image:url(/img/shopgodos/set-${s}.svg)" aria-hidden="true"></span>` : '';
    }

    /** Attributi per la riga di un messaggio con effetto chat. */
    function flairAttrs(piece) {
        if (!piece || !piece.t) return '';
        return ` data-cfl="${safe(piece.t)}" style="${vars(piece.p)}"`;
    }

    /* Ferma cornici e nomi fuori schermo (data-off): con 50 messaggi in chat
       si anima solo quello che si vede. */
    let io = null;
    function observe(root = document) {
        if (!('IntersectionObserver' in window)) return;
        io = io || new IntersectionObserver((entries) => {
            entries.forEach((e) => { if (e.isIntersecting) e.target.removeAttribute('data-off'); else e.target.setAttribute('data-off', ''); });
        }, { rootMargin: '80px' });
        const SEL = '.cosm-f, .cosm-n[data-cn], [data-cfl]';
        const list = [...root.querySelectorAll(SEL)];
        if (root.matches && root.matches(SEL)) list.push(root); // il messaggio stesso (dressCosm)
        list.forEach((el) => { if (!el._cosmSeen) { el._cosmSeen = true; io.observe(el); } });
    }

    /* Rifrazione: la luce entra dal lato del puntatore e lo spettro esce dall'altro (--pr-pt, in gradi
       da mezzogiorno in senso orario). Un solo ascoltatore, al massimo un calcolo per fotogramma, solo
       con il mouse; il valore segue la via piu' corta, cosi' la transizione CSS non fa il giro lungo. */
    function prismPointer() {
        if (!window.matchMedia || !matchMedia('(hover: hover)').matches || matchMedia('(prefers-reduced-motion: reduce)').matches) return;
        let raf = 0, px = 0, py = 0;
        document.addEventListener('pointermove', (e) => {
            px = e.clientX; py = e.clientY;
            if (raf) return;
            raf = requestAnimationFrame(() => {
                raf = 0;
                document.querySelectorAll('.cosm-f[data-cf="prisma"]:not([data-off]):not([data-lod="s"])').forEach((el) => {
                    const b = el.getBoundingClientRect();
                    if (!b.width) return;
                    const deg = Math.atan2(px - (b.left + b.width / 2), (b.top + b.height / 2) - py) * 180 / Math.PI;
                    const prev = el._prPt ?? deg;
                    const next = prev + ((((deg - prev) % 360) + 540) % 360 - 180);
                    el._prPt = next;
                    el.style.setProperty('--pr-pt', next.toFixed(1) + 'deg');
                });
            });
        }, { passive: true });
    }
    prismPointer();

    window.CripsumCosm = { esc, vars, lodFor, frame, avatar, name, title, badges, emblem, flairAttrs, observe };
    if (document.readyState !== 'loading') observe(); else document.addEventListener('DOMContentLoaded', () => observe());
})();
