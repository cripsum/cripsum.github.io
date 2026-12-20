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
 *   CripsumCosm.cardAttrs(piece, base)               attributi del tema della card (anche su misura)
 *   CripsumCosm.cardLayer(piece, motion)             il livello .cosm-k-l (con il video su misura)
 *
 * R8: il modello «su_misura» porta la descrizione d (ripulita dal server,
 * includes/cosmetics/design.php): qui diventa lo stesso markup del PHP.
 *
 * «render» e' quello salvato nel guardaroba (user_cosmetic_loadout.render):
 * {f, x, n, ti, k, c, e, b, s, m, sl}. sl (GODO!): CripsumCosm.sleeve(render.sl), il retro delle carte. Ogni pezzo: {t: modello, p: tavolozza, r: rarita'}.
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

    /* Varianti di colore: la tinta «gradi,saturazione» di un pezzo con i colori fissi (come cosm_tint_clean/css in PHP). */
    function tint(h) {
        const m = /^\s*(-?\d{1,3})\s*,\s*(\d{1,3})\s*$/.exec(typeof h === 'string' ? h : '');
        if (!m) return '';
        const deg = Math.max(-180, Math.min(180, +m[1])), sat = Math.max(20, Math.min(300, +m[2]));
        return deg === 0 && sat === 100 ? '' : `hue-rotate(${deg}deg) saturate(${sat}%)`;
    }
    const tintBits = (piece) => { const css = piece && piece.t !== SM ? tint(piece.h) : ''; return css ? [' data-tint', '--tint:' + css] : ['', '']; };
    const styleJoin = (...parts) => parts.filter(Boolean).join(';');

    /* ── Su misura (R8): le stesse regole di design.php ─────────────────── */
    const SM = 'su_misura';
    const HEX = /^#[0-9a-f]{6}$/;
    const MEDIA = /^\/(img|vid)\/cosmetici\/[a-z0-9][a-z0-9._-]{0,150}\.(png|apng|gif|webp|jpe?g|svg|mp4|webm)$/;
    const url = (u) => (typeof u === 'string' && MEDIA.test(u) && !u.includes('..') ? u : '');
    const hex = (c, def) => (typeof c === 'string' && HEX.test(c) ? c : def);
    const int = (v, def) => (Number.isFinite(+v) ? Math.round(+v) : def);
    const isVideo = (u) => /\.(mp4|webm)$/.test(u);
    const cols = (d) => (Array.isArray(d.c) ? d.c.filter((c) => HEX.test(c)) : []);
    function fill(d) {
        const c = cols(d);
        if (d.bg === 'img' && url(d.src)) return `url(${url(d.src)}) center / cover, ${c[0] || '#111111'}`;
        if (d.bg === 'grad' && c.length >= 2) return `linear-gradient(135deg, ${c[0]}, ${c[1]})`;
        return c[0] || '#111111';
    }
    function nameGradient(d) {
        const c = cols(d).length ? cols(d) : ['#ffffff', '#cccccc'];
        const n = c.length;
        return `linear-gradient(${int(d.an, 100)}deg, ${c.map((col, i) => `${col} ${n > 1 ? Math.round(i * 100 / (n - 1)) : 0}%`).join(', ')})`;
    }
    function frameParts(d, lod) {
        const m = ['img', 'vid', 'shape'].includes(d.m) ? d.m : 'shape';
        const v = [`--ffb:${hex(d.fb, '#f5f5f7')}`];
        let attrs = ` data-fm="${m}"`;
        let inner = '<i></i><i></i><i></i><i></i>';
        if (m === 'img') {
            v.push(`--fsc:${int(d.sc, 130) / 100}`);
            attrs += ` data-mo="${safe(d.mo || 'none')}"${d.un ? ' data-un' : ''}`;
            const img = url(d.src) ? `<img src="${url(d.src)}" alt="" loading="lazy" decoding="async">` : '';
            inner = d.un ? `<i>${img}</i><i></i><i></i><i></i>` : `<i></i><i></i><i>${img}</i><i></i>`;
        } else if (m === 'vid') {
            v.push(`--fbd:${int(d.bd, 16) / 100}`);
            attrs += ` data-ed="${safe(d.ed || 'white')}"`;
            if (lod === 'l' && url(d.src)) inner = `<i><video src="${url(d.src)}" muted autoplay loop playsinline preload="metadata" disablepictureinpicture></video></i><i></i><i></i><i></i>`;
        } else {
            cols(d).slice(0, 3).forEach((c, i) => v.push(`--fc${i + 1}:${c}`));
            v.push(`--fth:${int(d.th, 4)}`, `--fgp:${int(d.gp, 2)}`);
            attrs += ` data-fs="${safe(d.sh || 'filo')}" data-mo="${safe(d.mo || 'none')}"`;
        }
        // Le immagini attorno alla foto (come cosm_design_frame_parts).
        const clamp = (x, lo, hi, def) => Math.max(lo, Math.min(hi, int(x, def)));
        (Array.isArray(d.dc) ? d.dc.slice(0, 4) : []).forEach((dc) => {
            if (!dc || !url(dc.src)) return;
            inner += `<b class="cosm-fd" data-z="${dc.z === 'back' ? 'back' : 'front'}" data-mo="${['float', 'sway', 'spin'].includes(dc.mo) ? dc.mo : 'none'}"${dc.f ? ' data-fl' : ''}`
                + ` style="--dx:${clamp(dc.x, -130, 130, 60)};--dy:${clamp(dc.y, -130, 130, -60)};--ds:${clamp(dc.s, 10, 500, 55)};--dr:${clamp(dc.r, -180, 180, 0)}deg">`
                + `<img src="${url(dc.src)}" alt="" loading="lazy" decoding="async"></b>`;
        });
        return [attrs, v.join(';'), inner];
    }
    function nameParts(d, lite) {
        const c = cols(d).length ? cols(d) : ['#ffffff'];
        const v = [`--ng:${d.fl === 'solid' ? `linear-gradient(${c[0]}, ${c[0]})` : nameGradient(d)}`];
        if (!lite && d.fl === 'img' && url(d.src)) v.push(`--nf:url(${url(d.src)})`);
        v.push(`--nwt:${int(d.wt, 800)}`, `--nls:${Math.round(int(d.ls, 0)) / 100}em`);
        if (int(d.ol, 0) > 0) v.push(`--nol:${int(d.ol, 0)}px`, `--nolc:${hex(d.olc, '#000000')}`);
        if (!lite) {
            v.push(`--ngl:${Math.round(int(d.gl, 0) * 1.8) / 10}px`, `--nglc:${hex(d.glc, c[0])}`, `--nsd:${int(d.sd, 0)}px`, `--nsdc:${hex(d.sdc, '#000000')}`);
        }
        const attrs = ` data-nf="${safe(d.fl || 'grad')}"${lite ? '' : ` data-mo="${safe(d.mo || 'none')}"`}${d.it ? ' data-it' : ''}${d.up ? ' data-up' : ''}`;
        return [attrs, v.join(';')];
    }
    function titleParts(d) {
        const v = [`--tbg:${fill(d)}`, `--tink:${hex(d.ink, '#ffffff')}`, `--ted:${hex(d.ed, '#ffffff')}`];
        let icon = '';
        if (d.ic === 'icon' && /^fa-(solid|regular|brands) fa-[a-z0-9-]{1,40}$/.test(d.icn || '')) icon = `<i class="${d.icn}" aria-hidden="true"></i>`;
        else if (d.ic === 'img' && url(d.ics)) icon = `<img class="cosm-t-ic" src="${url(d.ics)}" alt="" loading="lazy" decoding="async">`;
        return [` data-ts="${safe(d.sh || 'plate')}" data-mo="${safe(d.mo || 'none')}"`, v.join(';'), icon];
    }
    function flairParts(d) {
        const v = [`--sk-bg:${fill(d)}`, `--sk-ink:${hex(d.ink, '#ffffff')}`, `--sk-edge:${hex(d.ed, '#ffffff')}`, `--sk-rad:${int(d.ra, 16)}px`, `--sk-bw:${int(d.bw, 1)}px`];
        return [` data-ar="${safe(d.ar || 'none')}"`, v.join(';')];
    }
    function cardParts(d, motion = true) {
        const src = url(d.src);
        const video = src && isVideo(src);
        const v = [`--kop:${Math.round(int(d.op, 35)) / 100}`, `--kbl:${int(d.bl, 0)}px`];
        if (src && !video) v.push(`--kimg:url(${src})`);
        cols(d).slice(0, 2).forEach((c, i) => v.push(`--kc${i + 1}:${c}`));
        const attrs = ` data-kf="${safe(d.fit || 'cover')}" data-kb="${safe(d.bo || 'none')}"${video ? ' data-kv' : ''}`;
        const layer = video && motion ? `<video class="cosm-k-v" src="${src}" muted autoplay loop playsinline preload="metadata" disablepictureinpicture></video>` : '';
        return [attrs, v.join(';'), layer];
    }

    function frame(piece, lod) {
        if (!piece || !piece.t) return '';
        if (piece.t === SM) {
            if (!piece.d) return '';
            const [attrs, style, inner] = frameParts(piece.d, lod || 'l');
            return `<span class="cosm-f" data-cf="su_misura" data-lod="${safe(lod || 'l')}"${attrs}${RAR.includes(piece.r) ? ` data-r="${piece.r}"` : ''} style="${style}" aria-hidden="true">${inner}</span>`;
        }
        const [ta, ts] = tintBits(piece);
        return `<span class="cosm-f" data-cf="${safe(piece.t)}" data-lod="${safe(lod || 'l')}"${RAR.includes(piece.r) ? ` data-r="${piece.r}"` : ''}${ta} style="${styleJoin(vars(piece.p), ts)}" aria-hidden="true"><i></i><i></i><i></i><i></i></span>`;
    }

    function avatar(url, size, piece, opts = {}) {
        const s = Math.max(12, Math.round(+size || 40));
        return `<span class="cosm-av" style="--s:${s}px"><img src="${esc(url)}" alt="${esc(opts.alt || '')}" loading="lazy" decoding="async">${frame(piece, opts.lod || lodFor(s))}</span>`;
    }

    // Le emoji in .name-emoji, come cosm_name_text() in render.php.
    const EMOJI = /[\u{1F000}-\u{1FAFF}\u{FE0F}]/u;
    const segmenter = window.Intl && Intl.Segmenter ? new Intl.Segmenter(undefined, { granularity: 'grapheme' }) : null;
    function nameText(text) {
        if (!segmenter || !EMOJI.test(text)) return esc(text);
        return Array.from(segmenter.segment(String(text)), ({ segment: c }) => (EMOJI.test(c) ? `<span class="name-emoji">${esc(c)}</span>` : esc(c))).join('');
    }

    function name(text, piece, opts = {}) {
        const t = esc(text);
        const shown = nameText(text);
        if (!piece || !piece.t) return `<span class="cosm-n">${shown}</span>`;
        if (piece.t === SM) {
            if (!piece.d) return `<span class="cosm-n">${shown}</span>`;
            const [attrs, style] = nameParts(piece.d, !!opts.lite);
            return `<span class="cosm-n" data-cn="su_misura" data-text="${t}"${attrs}${opts.lite ? ' data-lite' : ''} style="${style}">${shown}</span>`;
        }
        const html = `<span class="cosm-n" data-cn="${safe(piece.t)}" data-text="${t}"${opts.lite ? ' data-lite' : ''} style="${vars(piece.p)}">${shown}</span>`;
        const [, ts] = tintBits(piece); // la tinta su un contenitore: molti stili del nome hanno gia' il loro filter
        return ts ? `<span class="cosm-tint" style="${ts}">${html}</span>` : html;
    }

    function title(ti, lang, opts = {}) {
        if (!ti) return '';
        const text = lang === 'en' ? (ti.en || ti.it) : (ti.it || ti.en);
        if (!text) return '';
        const tpl = safe(ti.t || 'semplice');
        if (tpl === SM && ti.d) {
            const [attrs, style, icon] = titleParts(ti.d);
            return `<span class="cosm-t${opts.small ? ' is-sm' : ''}" data-ct="su_misura"${attrs}${RAR.includes(ti.r) ? ` data-r="${ti.r}"` : ''} style="${style}">${icon}${esc(text)}</span>`;
        }
        const [ta, ts] = tintBits(ti);
        return `<span class="cosm-t${opts.small ? ' is-sm' : ''}"${tpl !== 'semplice' ? ` data-ct="${tpl}"` : ''}${RAR.includes(ti.r) ? ` data-r="${ti.r}"` : ''}${ta}${ts ? ` style="${ts}"` : ''}>${esc(text)}</span>`;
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
        if (piece.t === SM) {
            if (!piece.d) return '';
            const [attrs, style] = flairParts(piece.d);
            return ` data-cfl="su_misura"${attrs} style="${style}"`;
        }
        const [ta, ts] = tintBits(piece);
        return ` data-cfl="${safe(piece.t)}"${ta} style="${styleJoin(vars(piece.p), ts)}"`;
    }

    /** Attributi del tema della card: ' data-ck="…" style="…"' (la classe cosm-k la mette chi chiama). */
    function cardAttrs(piece, base = false) {
        if (!piece || !piece.t) return '';
        if (piece.t === SM) {
            if (!piece.d) return '';
            const [attrs, style] = cardParts(piece.d);
            return ` data-ck="su_misura"${attrs}${base ? ' data-ck-base' : ''} style="${style}"`;
        }
        const [ta, ts] = tintBits(piece);
        return ` data-ck="${safe(piece.t)}"${base ? ' data-ck-base' : ''}${ta} style="${styleJoin(vars(piece.p), ts)}"`;
    }
    /** Il livello del tema della card: con il video su misura dentro, se si muove. */
    function cardLayer(piece, motion = true) {
        const inner = piece && piece.t === SM && piece.d ? cardParts(piece.d, motion)[2] : '';
        return `<i class="cosm-k-l" aria-hidden="true">${inner}</i>`;
    }

    /* ── GODO!: la sleeve, il retro delle carte (gemella di design.php: cosm_sleeve_preset,
       cosm_design_sleeve_parts; render.php: cosm_html_sleeve). Le due vanno cambiate insieme. ── */
    function sleevePreset(t, palette) {
        const pal = String(palette || '').split(',').map((c) => c.trim().toLowerCase()).filter((c) => HEX.test(c));
        const c = (i, def) => pal[i] || def;
        const gold = '#e5b443';
        switch (t) {
            case 'tinta': return { bg: 'solid', c: [c(0, '#1e64d8')], an: 135, pt: 'none', bd: 'solid', bc: c(1, '#f5f5f7'), bw: 4, em: 'godo', es: 74, mo: 'none' };
            case 'righe': return { bg: 'grad', c: [c(0, '#15161a'), c(1, '#2a2d35')], an: 135, pt: 'stripes', pc: c(2, '#e52521'), po: 26, bd: 'solid', bc: '#f5f5f7', bw: 4, em: 'godo', es: 78, mo: 'none' };
            case 'pois': return { bg: 'grad', c: [c(0, '#229a48'), c(1, '#0f5a2a')], an: 160, pt: 'dots', pc: c(2, '#ffffff'), po: 22, bd: 'solid', bc: '#f5f5f7', bw: 4, em: 'godo', es: 78, mo: 'none' };
            case 'griglia': return { bg: 'grad', c: [c(0, '#1e64d8'), c(1, '#0b2f6b')], an: 180, pt: 'grid', pc: c(2, '#9cc3ff'), po: 24, bd: 'double', bc: '#f5f5f7', bw: 4, em: 'godo', es: 78, mo: 'none' };
            case 'onde': return { bg: 'grad', c: [c(0, '#0e7490'), c(1, '#083344')], an: 180, pt: 'waves', pc: c(2, '#a5f3fc'), po: 26, bd: 'solid', bc: '#e0faff', bw: 4, em: 'godo', es: 78, mo: 'shine' };
            case 'stellato': return { bg: 'grad', c: [c(0, '#0b1026'), c(1, '#1b1f4a')], an: 200, pt: 'stars', pc: c(2, '#fff4c2'), po: 46, bd: 'solid', bc: '#c9d2ff', bw: 3, em: 'godo', es: 78, mo: 'sparkle' };
            case 'carbonio': return { bg: 'grad', c: [c(0, '#1c1d21'), c(1, '#0b0b0d')], an: 135, pt: 'diamonds', pc: c(2, '#3a3c44'), po: 40, bd: 'double', bc: '#9a9ca6', bw: 4, em: 'godo', es: 80, mo: 'shine' };
            case 'filigrana': return { bg: 'grad', c: [c(0, '#2a1d0a'), c(1, '#120c04')], an: 150, pt: 'waves', pc: c(2, gold), po: 30, bd: 'double', bc: c(2, gold), bw: 5, em: 'godo', es: 80, mo: 'shine' };
            case 'neon': return { bg: 'solid', c: [c(0, '#07070a')], an: 135, pt: 'grid', pc: c(1, '#ff2d95'), po: 12, bd: 'glow', bc: c(1, '#ff2d95'), bw: 3, em: 'godo', es: 80, mo: 'pulse' };
            case 'eclissi': return { bg: 'solid', c: [c(0, '#0b0b0c'), c(1, '#ffd98a'), c(2, '#fff6e0')], an: 135, pt: 'none', bd: 'solid', bc: c(1, '#ffd98a'), bw: 3, em: 'godo', es: 56, mo: 'none' };
            case 'prisma': return { bg: 'grad', c: [c(0, '#f4f1ea'), c(1, '#dfe8ff'), c(2, '#ffe1f1')], an: 135, pt: 'none', bd: 'solid', bc: '#1a1a1c', bw: 3, em: 'godo', es: 58, mo: 'shine' };
            case 'lacca': return { bg: 'grad', c: [c(0, '#4a0f14'), c(1, '#1a0507'), c(2, '#d6a84f')], an: 160, pt: 'none', bd: 'double', bc: c(2, '#d6a84f'), bw: 5, em: 'godo', es: 56, mo: 'shine' };
            case 'hanami': return { bg: 'grad', c: [c(0, '#0e0f13'), c(1, '#26141d'), c(2, '#ffb3c4')], an: 170, pt: 'none', bd: 'solid', bc: c(2, '#ffb3c4'), bw: 3, em: 'godo', es: 58, mo: 'sparkle' };
            case 'hud': return { bg: 'solid', c: [c(0, '#070807'), c(1, '#c8ff2e'), c(2, '#ff2d55')], an: 135, pt: 'grid', pc: c(1, '#c8ff2e'), po: 10, bd: 'solid', bc: c(1, '#c8ff2e'), bw: 2, em: 'godo', es: 54, mo: 'glitch' };
            case 'abisso': return { bg: 'grad', c: [c(0, '#020608'), c(1, '#06303a'), c(2, '#3fe0c5')], an: 180, pt: 'none', bd: 'solid', bc: c(2, '#3fe0c5'), bw: 3, em: 'godo', es: 58, mo: 'sparkle' };
            case 'cremisi': return { bg: 'grad', c: [c(0, '#0a0607'), c(1, '#e3122f'), c(2, '#ff7a2f')], an: 180, pt: 'none', bd: 'solid', bc: c(1, '#e3122f'), bw: 3, em: 'godo', es: 56, mo: 'none' };
            case 'gelo': return { bg: 'grad', c: [c(0, '#eafcff'), c(1, '#8fdcff'), c(2, '#06202b')], an: 165, pt: 'none', bd: 'solid', bc: c(2, '#06202b'), bw: 4, em: 'godo', es: 58, mo: 'shine' };
            case 'tesoro': return { bg: 'grad', c: [c(0, '#f2c14e'), c(1, '#2f8f5b'), c(2, '#0a0a0b')], an: 180, pt: 'none', bd: 'double', bc: c(0, '#f2c14e'), bw: 5, em: 'godo', es: 56, mo: 'sparkle' };
            case 'aura': return { bg: 'grad', c: [c(0, '#f4f1ea'), c(1, '#e7e2ff'), c(2, '#ffe9d6')], an: 145, pt: 'none', bd: 'glow', bc: c(1, '#bfb4ff'), bw: 3, em: 'godo', es: 80, mo: 'holo' };
            case 'fornace': return { bg: 'grad', c: [c(0, '#1a0805'), c(1, '#3a1206'), c(2, '#ff6a1a')], an: 180, pt: 'none', bd: 'solid', bc: c(2, '#ff6a1a'), bw: 3, em: 'godo', es: 78, mo: 'pulse' };
            case 'impresa': return { bg: 'grad', c: [c(0, '#101013'), c(1, '#050506')], an: 180, pt: 'none', bd: 'double', bc: c(2, gold), bw: 5, em: 'godo', es: 78, mo: 'shine' };
            default: return null;
        }
    }
    function sleeveDesign(piece) {
        if (!piece || !piece.t) return null;
        if (piece.t === SM) return piece.d && typeof piece.d === 'object' ? piece.d : null;
        return sleevePreset(piece.t, piece.p);
    }
    const r2 = (v) => String(Math.round(+v) / 100);
    function sleeveParts(d) {
        const c = cols(d).length ? cols(d) : ['#15161a'];
        const vars = ['--sl1:' + c[0], '--sl2:' + (c[1] || c[0]), '--sl3:' + (c[2] || c[1] || c[0]), '--sla:' + int(d.an, 135) + 'deg'];
        const bg = d.bg || 'grad';
        let attrs = ` data-bg="${safe(bg)}"`;
        let inner = '<i class="sl-bg"></i>';
        if (bg === 'img' && url(d.src)) {
            vars.push('--slimg:url(' + d.src + ')', '--slsc:' + r2(d.sc ?? 100), '--slop:' + r2(d.op ?? 0));
            attrs += ` data-fit="${safe(d.fit || 'cover')}"`;
            inner += '<i class="sl-img"></i>';
        }
        const pt = d.pt || 'none';
        attrs += ` data-pt="${safe(pt)}"`;
        if (pt !== 'none') {
            vars.push('--slpc:' + hex(d.pc, '#ffffff'), '--slpo:' + r2(d.po ?? 18));
            inner += '<i class="sl-pt"></i>';
        }
        const em = d.em || 'godo';
        attrs += ` data-em="${safe(em)}"`;
        if (em === 'img' && url(d.emi)) vars.push('--slemi:url(' + d.emi + ')');
        if (em !== 'none') vars.push('--sles:' + r2(d.es ?? 100));
        inner += '<i class="sl-x"></i>';
        if (em !== 'none') inner += '<i class="sl-em"></i>';
        const bd = d.bd || 'solid';
        attrs += ` data-bd="${safe(bd)}"`;
        if (bd !== 'none') {
            vars.push('--slbc:' + hex(d.bc, '#f5f5f7'), '--slbw:' + int(d.bw, 4));
            inner += '<i class="sl-bd"></i>';
        }
        const mo = d.mo || 'none';
        attrs += ` data-mo="${safe(mo)}"`;
        if (mo !== 'none') inner += '<i class="sl-fx"></i>';
        return [attrs, vars.join(';'), inner];
    }
    /** La sleeve (va dentro un contenitore con le misure della carta). '' senza un pezzo valido. */
    function sleeve(piece) {
        const d = sleeveDesign(piece);
        if (!d) return '';
        const tpl = safe(piece.t);
        const [attrs, style, inner] = sleeveParts(d);
        const [ta, ts] = tintBits(piece);
        return `<span class="cosm-sl" data-sl="${tpl}"${RAR.includes(piece.r) ? ` data-r="${piece.r}"` : ''}${attrs}${ta} style="${esc(styleJoin(style, ts))}" aria-hidden="true">${inner}</span>`;
    }
    /** Una carta col retro: la sleeve, o il retro classico GODO! se non c'e'. */
    function sleeveCard(piece, cls = '') {
        const inner = sleeve(piece) || '<img class="cosm-sl-def" src="/assets/godo/cards/back.svg" alt="" draggable="false">';
        return `<span class="cosm-sl-card${cls ? ' ' + safe(cls) : ''}">${inner}</span>`;
    }
    /** Il ventaglio di tre carte (anteprima nello shop, nell'editor e nel pannello). */
    function sleeveFan(piece) {
        return `<span class="cosm-sl-fan">${sleeveCard(piece, 'is-l')}${sleeveCard(piece, 'is-c')}${sleeveCard(piece, 'is-r')}</span>`;
    }
    /** Il ventaglio segue il puntatore (inclinazione 3D); niente con «Riduci movimento». */
    function sleeveTilt(root) {
        if (!root || root._slTilt || (window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches)) return;
        root._slTilt = true;
        root.addEventListener('pointermove', (ev) => {
            const fan = ev.target.closest && ev.target.closest('.cosm-sl-fan');
            if (!fan) return;
            const r = fan.getBoundingClientRect();
            fan.style.setProperty('--tx', (((ev.clientX - r.left) / r.width - 0.5) * 24).toFixed(1) + 'deg');
            fan.style.setProperty('--ty', (-((ev.clientY - r.top) / r.height - 0.5) * 18).toFixed(1) + 'deg');
            fan.style.setProperty('--gx', (((ev.clientX - r.left) / r.width) * 100).toFixed(1) + '%');
        });
        root.addEventListener('pointerleave', () => root.querySelectorAll('.cosm-sl-fan').forEach((f) => { f.style.removeProperty('--tx'); f.style.removeProperty('--ty'); }), true);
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

    window.CripsumCosm = { esc, vars, lodFor, tint, frame, avatar, name, title, badges, emblem, flairAttrs, cardAttrs, cardLayer, observe,
        sleeve, sleeveDesign, sleeveCard, sleeveFan, sleeveTilt };
    if (document.readyState !== 'loading') observe(); else document.addEventListener('DOMContentLoaded', () => observe());
})();
