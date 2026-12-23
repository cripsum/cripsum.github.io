/*
 * Pannello admin › Shop Godos · R8 (tavole 23–27): «Crea cosmetico» in tre
 * passi (Tipo → Aspetto → Vendita), l'aspetto «su misura» con foto, GIF,
 * video, colori e forme, e la scheda Badge.
 *
 * I pezzi animati fatti a mano restano nel codice; qui si fanno quelli su
 * misura (modello «su_misura» + descrizione controllata dal server in
 * includes/cosmetics/design.php) e si ritoccano quelli che ci sono gia'
 * (testi, colori, modello). I file vanno in /img/cosmetici e /vid/cosmetici.
 *
 * Permessi come prima (D13): gli admin creano e modificano bozze e aspetto;
 * mettere in vendita, prezzi, date e pezzi contati sono dell'owner.
 * Usa i pezzi di admin-cosmetics.js (A.cosmShop).
 */
(() => {
    'use strict';

    const A = window.CripsumAdmin;
    if (!A || !A.cosmShop) return;

    const S = A.cosmShop;
    const e = A.escapeHtml;
    const $ = (sel, root = document) => root.querySelector(sel);
    const $$ = (sel, root = document) => Array.from(root.querySelectorAll(sel));
    const C = () => window.CripsumCosm;
    const HEX = /^#[0-9a-f]{6}$/;
    const ICON = /^fa-(solid|regular|brands) fa-[a-z0-9-]{1,40}$/;
    const clone = (o) => JSON.parse(JSON.stringify(o ?? null));
    const SM = 'su_misura';

    /* ── Tipi e aspetti di partenza ───────────────────────────────────── */

    const TYPES = {
        badge: ['Badge', 'Accanto al nome e nella sezione Badge.', ['foto', 'GIF', 'icona']],
        frame: ['Cornice', 'Attorno alla foto profilo.', ['foto', 'GIF', 'video', 'forme']],
        name_style: ['Nome', 'Le lettere del nome, sul profilo e in chat.', ['colori', 'GIF', 'effetti']],
        title: ['Titolo', 'Sotto il nome.', ['testo', 'colori', 'icona']],
        card_theme: ['Card', 'La trama e il bordo della card.', ['foto', 'GIF', 'video']],
        chat_flair: ['Chat', 'La bolla dei tuoi messaggi.', ['colori', 'foto', 'GIF']],
        profile_fx: ['Effetto pagina', 'Particelle con le tue immagini, o un video dietro la card.', ['foto', 'GIF', 'video']],
        entrance: ['Ingresso', 'Quando qualcuno apre il profilo.', ['GIF', 'video', 'colori']],
        card_sleeve: ['Sleeve GODO!', 'Il retro delle carte al tavolo di GODO!.', ['colori', 'foto', 'GIF', 'trame']],
    };
    const DEF = {
        frame: { m: 'shape', sh: 'sfumatura', c: ['#ff9fb8', '#ffd36b', '#7ff0c4'], th: 4, gp: 2, mo: 'spin', sc: 130, bd: 16, ed: 'white', fb: '#f5f5f7' },
        name_style: { fl: 'grad', c: ['#ff6aa2', '#ffd36b', '#7ff0c4'], an: 100, gl: 40, glc: '#ff6aa2', ol: 0, olc: '#000000', sd: 0, sdc: '#000000', mo: 'flow', wt: '800', it: 0, ls: 0, up: 0 },
        title: { sh: 'plate', bg: 'grad', c: ['#ffe7b0', '#f4b34d'], ink: '#2a1206', ed: '#fff3d6', ic: 'icon', icn: 'fa-solid fa-crown', mo: 'sheen' },
        chat_flair: { bg: 'grad', c: ['#2b1f4d', '#0f3b4a'], ink: '#e8f7ff', ed: '#6fd3ff', ra: 16, bw: 1, ar: 'sweep' },
        card_theme: { src: '', fit: 'cover', op: 38, bl: 2, bo: 'grad', c: ['#7fd8ff', '#ff7ad9'] },
        profile_fx: { k: 'particles', sp: [], mv: 'fall', n: 40, sz: 28, ve: 5, ro: 3, op: 60 },
        entrance: { src: '', rv: 'wipe', c: ['#7fd8ff'], du: 3 },
        card_sleeve: { bg: 'grad', c: ['#15161a', '#2a2d35', '#e52521'], an: 135, fit: 'cover', sc: 100, op: 0, pt: 'none', pc: '#ffffff', po: 18, bd: 'solid', bc: '#f5f5f7', bw: 4, em: 'godo', es: 100, mo: 'shine' },
    };
    const ICONS = ['fa-solid fa-crown', 'fa-solid fa-star', 'fa-solid fa-fire', 'fa-solid fa-bolt', 'fa-solid fa-gem', 'fa-solid fa-heart', 'fa-solid fa-skull',
        'fa-solid fa-dragon', 'fa-solid fa-ghost', 'fa-solid fa-shield-halved', 'fa-solid fa-music', 'fa-solid fa-gamepad', 'fa-solid fa-moon', 'fa-solid fa-leaf', 'fa-solid fa-trophy', 'fa-solid fa-flask'];
    const BADGE_ANIM = [['none', 'Nessuna'], ['pulse', 'Pulsa'], ['shine', 'Riflesso'], ['float', 'Galleggia'], ['glitch', 'Glitch']];
    const WAYS = [
        ['permanente', 'fa-solid fa-store', 'Sempre in vendita', 'Nel catalogo dello shop, tutto l\'anno.'],
        ['rotazione', 'fa-solid fa-arrows-rotate', 'Solo in vetrina', 'Esce a rotazione nella vetrina del lunedì.'],
        ['limitato', 'fa-solid fa-hourglass-half', 'Edizione limitata', 'Da una data a un\'altra, e/o pezzi contati.'],
        ['esclusivo', 'fa-solid fa-gem', 'Esclusivo', 'Visibile nello shop, non acquistabile: lo assegni tu a mano.'],
        ['premio', 'fa-solid fa-trophy', 'Premio (regola)', 'Non si compra: si sblocca in automatico con una regola.'],
        ['nascosto', 'fa-solid fa-eye-slash', 'Nascosto', 'Invisibile nello shop e non acquistabile: solo assegnazione manuale o bozza.'],
    ];
    const LIMITS = 'Immagini fino a 2 MB (GIF/APNG 4 MB, SVG 1 MB), video fino a 8 MB (MP4 o WebM).';

    const designFor = (slot, palette) => {
        const d = clone(DEF[slot]) || {};
        // Da un pezzo del codice: i suoi colori al posto dei primi, quanti ne servono.
        const pal = (palette || []).filter((c) => HEX.test(c));
        if (pal.length && Array.isArray(d.c) && d.c.length) d.c = pal.concat(d.c.slice(pal.length)).slice(0, d.c.length);
        return d;
    };
    const codeTemplates = (slot) => ((S.meta().templates || {})[slot] || []).filter((t) => t !== SM);

    /* ── Stato della finestra ─────────────────────────────────────────── */

    let W = null;
    let badgeList = null;
    const loadBadgeList = async (force = false) => {
        if (!badgeList || force) badgeList = (await S.get('badges_full')).badges;
        return badgeList;
    };
    const badgeById = (id) => (badgeList || []).find((b) => b.id === Number(id));
    const badgeDraft = (b) => ({
        id: b ? b.id : 0,
        name: b ? b.name : '', name_en: b ? b.name_en : '', tooltip: b ? b.tooltip : '', tooltip_en: b ? b.tooltip_en : '', desc: b ? b.desc : '', desc_en: b ? b.desc_en : '',
        look: b && b.image_url ? 'img' : 'icon', image_url: b ? b.image_url : '', img: b ? b.img : '', icon: b && b.icon ? b.icon : 'fa-solid fa-star',
        color: b && HEX.test(b.color) ? b.color : '#fbbf24', glow: b ? b.glow : true, animation: b ? b.animation : 'none',
    });

    const wayOf = (it) => {
        if (!it.active) return 'nascosto';
        if (it.pool === 'esclusivo') return it.unlock_rule ? 'premio' : 'esclusivo';
        return it.pool;
    };
    const draftOf = (it) => {
        const st = {
            id: it ? it.id : 0, slot: it ? it.slot : null, template: it ? it.template : SM, codeTemplate: it && it.template !== SM ? it.template : null,
            design: it && it.template === SM && it.design ? clone(it.design) : null, palette: it ? (it.palette || []).slice() : [],
            rarity: it ? it.rarity : 'epico', name_it: it ? it.name_it : '', name_en: it ? it.name_en : '', desc_it: it ? it.desc_it : '', desc_en: it ? it.desc_en : '',
            price: it ? it.price : 0, pool: it ? it.pool : 'rotazione', unlock_rule: it ? it.unlock_rule : '', stock_total: it ? it.stock_total : null,
            stock_left: it ? it.stock_left : null, available_from: it ? S.toLocal(it.available_from) : '', available_until: it ? S.toLocal(it.available_until) : '',
            active: it ? it.active : false, archived: it ? it.archived : false, badge_id: it ? it.badge_id : null, badge: null, badgeMode: 'new',
            way: it ? wayOf(it) : 'rotazione',
        };
        if (!it) st.price = 0;
        if (st.unlock_rule === null) st.unlock_rule = '';
        st.priceTouched = !!it;
        return st;
    };
    // «cornice epica», «titolo epico»: la rarità si accorda con il tipo.
    const FEM = new Set(['frame', 'card_theme', 'chat_flair', 'card_sleeve']);
    const kindRar = (slot, rarity) => {
        const r = ((S.RARITY[rarity] || [rarity])[0] || '').toLowerCase();
        return `${((TYPES[slot] || [slot])[0] || '').toLowerCase()} ${FEM.has(slot) && r.endsWith('o') ? r.slice(0, -1) + 'a' : r}`;
    };
    const suggested = (st) => ((S.meta().prices || {})[st.slot] || {})[st.rarity] || 0;

    /* ── Controlli (ognuno scrive in W.st.design) ─────────────────────── */

    const sec = (label, body, attr = '') => `<div class="cst-sec"${attr}><label>${label}</label>${body}</div>`;
    const chips = (k, list, val, opts = {}) => `<div class="cadm-chips" data-chips="${k}"${opts.num ? ' data-num' : ''}${opts.f ? ' data-chips-f' : ''}>${list.map(([v, label]) => `<button type="button" class="cadm-chip${String(v) === String(val) ? ' is-on' : ''}" data-v="${e(v)}">${label}</button>`).join('')}</div>`;
    const FMT = {}; // come si scrive il valore di ogni cursore
    const range = (k, min, max, val, fmt = (v) => v, opts = {}) => {
        FMT[k] = fmt;
        if (opts.unit) {
            return `<div class="cst-range cst-range--num"><input type="range" min="${min}" max="${max}" step="1" value="${Number(val)}" data-k="${k}" aria-label="${e(k)}"><label class="cst-range-num"><input type="number" min="${min}" max="${max}" step="1" value="${Number(val)}" data-knum="${k}" aria-label="${e(k)}"><span>${e(opts.unit)}</span></label></div>`;
        }
        return `<div class="cst-range"><input type="range" min="${min}" max="${max}" step="1" value="${Number(val)}" data-k="${k}" aria-label="${e(k)}"><span data-out="${k}">${e(fmt(Number(val)))}</span></div>`;
    };
    const color = (k, val, label = '') => `<label class="cst-color">${label ? `<small>${e(label)}</small>` : ''}<input type="color" value="${e(HEX.test(val) ? val : '#ffffff')}" data-kc="${k}"></label>`;
    const colors = (k, list, min, max, label = '') => {
        const l = (list || []).filter((c) => HEX.test(c));
        return `<div class="cst-row" data-cl="${k}">${label ? `<small class="cst-clab">${e(label)}</small>` : ''}${l.map((c, i) => `<span class="cst-colorbox"><input type="color" value="${e(c)}" data-ci="${i}" aria-label="Colore ${i + 1}">${l.length > min ? `<button type="button" class="cst-x" data-crm="${i}" aria-label="Togli il colore"><i class="fa-solid fa-xmark"></i></button>` : ''}</span>`).join('')}
            ${l.length < max ? '<button type="button" class="admin-btn admin-btn--small" data-cadd aria-label="Aggiungi un colore"><i class="fa-solid fa-plus"></i></button>' : ''}</div>`;
    };
    const toggle = (k, label, val) => `<label class="cadm-check"><input type="checkbox" data-kt="${k}"${val ? ' checked' : ''}> ${e(label)}</label>`;
    const isVid = (u) => /\.(mp4|webm)$/i.test(u || '');
    const media = (u) => (!u ? '<i class="fa-regular fa-image"></i>' : isVid(u) ? `<video src="${e(u)}" muted loop autoplay playsinline preload="metadata"></video>` : `<img src="${e(u)}" alt="">`);
    const accept = (kind) => (kind === 'vid' ? 'video/mp4,video/webm,.mp4,.webm' : kind === 'any' ? 'image/png,image/apng,.apng,image/gif,image/webp,image/jpeg,image/svg+xml,.svg,video/mp4,video/webm' : 'image/png,image/apng,.apng,image/gif,image/webp,image/jpeg,image/svg+xml,.svg');
    const file = (k, kind, val, hint = '') => `<div class="cst-file" data-file="${k}">
            <span class="cst-thumb">${media(val)}</span>
            <div><b>${val ? e(val.split('/').pop()) : 'Nessun file'}</b><small>${e(hint || LIMITS)}</small></div>
            <label class="admin-btn admin-btn--small"><i class="fa-solid fa-arrow-up-from-bracket"></i> ${val ? 'Sostituisci' : 'Carica'}<input type="file" hidden accept="${accept(kind)}" data-up="${k}" data-kind="${kind}"></label>
        </div>`;
    const note = (icon, html) => `<p class="cst-note"><i class="${icon}"></i><span>${html}</span></p>`;
    const grid = (...cells) => `<div class="admin-form-grid cst-grid">${cells.join('')}</div>`;

    /* ── Costruttori dell'aspetto su misura ───────────────────────────── */

    const B = {};
    B.frame = (d) => {
        let out = sec('Da dove viene l\'aspetto', chips('m', [['img', 'Immagine o GIF'], ['vid', 'Video nell\'anello'], ['shape', 'Forme e colori']], d.m));
        if (d.m === 'img') {
            out += sec('Il file', file('src', 'img', d.src, 'PNG, APNG o GIF quadrato, sfondo trasparente · fino a 2 MB (GIF/APNG 4 MB)'))
                + note('fa-solid fa-lightbulb', 'Va bene un <b>PNG, APNG o GIF quadrato con lo sfondo trasparente</b>: il centro resta libero per la foto.')
                + sec('Movimento', chips('mo', [['none', 'Ferma'], ['slow', 'Gira piano'], ['spin', 'Gira'], ['pulse', 'Pulsa']], d.mo))
                + sec('Dove', chips('un', [[0, 'Sopra la foto'], [1, 'Sotto la foto']], d.un ? 1 : 0, { num: true }))
                + sec('Grandezza', range('sc', 100, 500, d.sc ?? 130, (v) => `${v}%`, { unit: '%' }));
        } else if (d.m === 'vid') {
            out += sec('Il file', file('src', 'vid', d.src, 'MP4 o WebM · fino a 8 MB'))
                + note('fa-solid fa-lightbulb', 'Qualunque video diventa <b>la fascia attorno alla foto</b>. Gira solo sul profilo: in chat e in classifica resta il <b>colore di riserva</b>.')
                + grid(sec('Spessore della fascia', range('bd', 6, 30, d.bd ?? 16, (v) => `${v}%`)), sec('Filo sui bordi', chips('ed', [['none', 'Nessuno'], ['white', 'Bianco'], ['color', 'Colore']], d.ed || 'white')))
                + sec('Colore di riserva (chat e liste)', color('fb', d.fb || '#f5f5f7'));
        } else {
            const tile = (k, label) => [k, `<i class="cst-ring cst-ring--${k}"></i>${label}`];
            out += sec('Forma', `<div class="cst-tiles">${chips('sh', [tile('filo', 'Filo'), tile('doppio', 'Doppio'), tile('tratteggio', 'Tratteggio'), tile('puntini', 'Puntini'), tile('bagliore', 'Bagliore'), tile('sfumatura', 'Sfumatura'), tile('nessuna', 'Nessuna')], d.sh)}</div>`)
                + sec('Colori', colors('c', d.c, 1, 3))
                + grid(sec('Spessore', range('th', 1, 14, d.th ?? 4, (v) => `${v} px`)), sec('Distanza dalla foto', range('gp', 0, 10, d.gp ?? 2, (v) => `${v} px`)))
                + sec('Movimento', chips('mo', [['none', 'Ferma'], ['spin', 'Gira'], ['pulse', 'Pulsa'], ['spark', 'Scintille']], d.mo));
        }
        return out + decorSec(d);
    };
    /* Le immagini attorno alla foto (d.dc): dove vuoi, anche un po' fuori dal bordo, davanti o dietro la foto. */
    const DC_MAX = 4;
    const decorRange = (i, k, min, max, val, fmt, unit = '') => (unit
        ? `<div class="cst-range cst-range--num"><input type="range" min="${min}" max="${max}" step="1" value="${Number(val)}" data-dck="${k}" data-dci="${i}" aria-label="${e(k)}"><label class="cst-range-num"><input type="number" min="${min}" max="${max}" step="1" value="${Number(val)}" data-dcnum="${k}" data-dci="${i}" aria-label="${e(k)}"><span>${e(unit)}</span></label></div>`
        : `<div class="cst-range"><input type="range" min="${min}" max="${max}" step="1" value="${Number(val)}" data-dck="${k}" data-dci="${i}" aria-label="${e(k)}"><span data-dcout="${k}-${i}">${e(fmt(Number(val)))}</span></div>`);
    const decorChips = (i, k, list, val) => `<div class="cadm-chips" data-dcchips="${k}" data-dci="${i}">${list.map(([v, label]) => `<button type="button" class="cadm-chip${v === val ? ' is-on' : ''}" data-v="${e(v)}">${label}</button>`).join('')}</div>`;
    const DC_FMT = { x: (v) => (v === 0 ? 'al centro' : v > 0 ? `${v}% a destra` : `${-v}% a sinistra`), y: (v) => (v === 0 ? 'al centro' : v > 0 ? `${v}% sotto` : `${-v}% sopra`), s: (v) => `${v}% della foto`, r: (v) => `${v}°` };
    const decorSec = (d) => {
        const dc = Array.isArray(d.dc) ? d.dc : [];
        const rows = dc.map((x, i) => `<div class="cst-dc" data-dcrow="${i}">
                <span class="cst-thumb">${media(x.src)}</span>
                <div class="cst-dc-body">
                    <div class="admin-form-grid cst-grid">${sec('Orizzontale', decorRange(i, 'x', -130, 130, x.x ?? 60, DC_FMT.x, '%'))}${sec('Verticale', decorRange(i, 'y', -130, 130, x.y ?? -60, DC_FMT.y, '%'))}
                        ${sec('Grandezza', decorRange(i, 's', 10, 500, x.s ?? 55, DC_FMT.s, '%'))}${sec('Rotazione', decorRange(i, 'r', -180, 180, x.r ?? 0, DC_FMT.r, '°'))}</div>
                    <div class="cst-row">${decorChips(i, 'z', [['front', 'Davanti'], ['back', 'Dietro la foto']], x.z || 'front')}
                        ${decorChips(i, 'mo', [['none', 'Ferma'], ['float', 'Fluttua'], ['sway', 'Oscilla'], ['spin', 'Gira']], x.mo || 'none')}
                        <label class="cadm-check"><input type="checkbox" data-dcflip="${i}"${x.f ? ' checked' : ''}> Specchia</label></div>
                </div>
                <button type="button" class="cst-x cst-dc-x" data-dcrm="${i}" aria-label="Togli l'immagine"><i class="fa-solid fa-xmark"></i></button>
            </div>`).join('');
        return `<div class="cst-group"><b class="cst-group-h">Immagini attorno alla foto <small>fino a ${DC_MAX}, anche un po' fuori dal bordo: trascinale nell'anteprima</small></b>
            ${rows}
            ${dc.length < DC_MAX ? `<label class="admin-btn admin-btn--small cst-dc-add"><i class="fa-solid fa-plus"></i> Aggiungi un'immagine<input type="file" hidden accept="${accept('img')}" data-dcup></label>` : ''}
            ${note('fa-solid fa-lightbulb', 'Va bene un <b>PNG, APNG o GIF con lo sfondo trasparente</b>. «Dietro la foto» la mette sotto la foto: si vede solo la parte che esce. Con la forma <b>Nessuna</b> la cornice è fatta solo di immagini.')}
        </div>`;
    };
    B.name_style = (d) => {
        const grad = d.fl !== 'solid';
        let out = sec('Riempimento', chips('fl', [['solid', 'Tinta unita'], ['grad', 'Sfumatura'], ['img', 'Immagine o GIF nelle lettere']], d.fl));
        if (d.fl === 'img') out += sec('Il file', file('src', 'img', d.src, 'Riempie le lettere sul profilo · fino a 2 MB (GIF 4 MB)'));
        out += sec(d.fl === 'img' ? 'Colori di riserva (chat e liste)' : d.fl === 'grad' ? 'Colori della sfumatura' : 'Colore', colors('c', d.c, grad ? 2 : 1, 4));
        if (grad) out += sec('Direzione', range('an', 0, 360, d.an ?? 100, (v) => `${v}°`));
        out += `<div class="cst-group"><b class="cst-group-h">Effetti <small>si sommano: per esempio sfumatura + bagliore + contorno</small></b>
            ${grid(sec('Bagliore', `${range('gl', 0, 100, d.gl ?? 0, (v) => (v ? `${v}%` : 'spento'))}${color('glc', d.glc || (d.c || [])[0] || '#ffffff', 'colore')}`),
                sec('Contorno', `${range('ol', 0, 3, d.ol ?? 0, (v) => (v ? `${v} px` : 'nessuno'))}${color('olc', d.olc || '#000000', 'colore')}`),
                sec('Ombra', `${range('sd', 0, 4, d.sd ?? 0, (v) => (v ? `${v} px` : 'nessuna'))}${color('sdc', d.sdc || '#000000', 'colore')}`))}
            </div>`;
        out += sec('Movimento', chips('mo', [['none', 'Fermo'], ['flow', 'Scorre'], ['shine', 'Riflesso'], ['pulse', 'Pulsa'], ['flicker', 'Neon'], ['glitch', 'Glitch']], d.mo || 'none'));
        out += sec('Lettere', `${chips('wt', [['400', 'Normale'], ['600', 'Medio'], ['800', 'Grassetto'], ['900', 'Nero']], String(d.wt || '800'))}
            <div class="cst-row">${toggle('it', 'Corsivo', d.it)}${toggle('up', 'Tutto maiuscolo', d.up)}</div>`)
            + sec('Spaziatura', range('ls', -4, 20, d.ls ?? 0, (v) => `${v > 0 ? '+' : ''}${v}`));
        return out + note('fa-solid fa-image', 'In chat e nelle classifiche, dove il nome è piccolo, si vedono i colori senza GIF e senza bagliore.');
    };
    B.title = (d) => {
        let out = sec('Forma', chips('sh', [['pill', 'Pillola'], ['plate', 'Targa'], ['ribbon', 'Nastro'], ['outline', 'Contorno']], d.sh))
            + sec('Sfondo', chips('bg', [['solid', 'Tinta unita'], ['grad', 'Sfumatura'], ['img', 'Immagine']], d.bg));
        if (d.bg === 'img') out += sec('L\'immagine', file('src', 'img', d.src));
        out += sec('Colori', `<div class="cst-row">${colors('c', d.c, d.bg === 'grad' ? 2 : 1, 2, 'Sfondo')}${color('ink', d.ink || '#ffffff', 'Testo')}${color('ed', d.ed || '#ffffff', 'Bordo')}</div>`)
            + sec('Icona a sinistra', chips('ic', [['none', 'Nessuna'], ['icon', 'Icona'], ['img', 'Piccola immagine']], d.ic || 'none'));
        if (d.ic === 'icon') {
            out += `<div class="cst-icons">${ICONS.map((i) => `<button type="button" class="cst-icon${i === d.icn ? ' is-on' : ''}" data-icn="${e(i)}" title="${e(i)}" aria-label="${e(i)}" aria-pressed="${i === b.icon}">${artOfIcon(i) ? `<img src="${e(artOfIcon(i))}" alt="" width="24" height="24">` : `<i class="${e(i)}"></i>`}</button>`).join('')}
                <input data-kx="icn" value="${e(d.icn || '')}" placeholder="fa-solid fa-crown" maxlength="60" aria-label="Nome dell'icona"></div>`;
        } else if (d.ic === 'img') out += sec('La piccola immagine', file('ics', 'img', d.ics));
        return out + sec('Movimento', chips('mo', [['none', 'Fermo'], ['sheen', 'Riflesso che passa'], ['glow', 'Brilla']], d.mo || 'none'));
    };
    B.chat_flair = (d) => {
        let out = sec('Sfondo della bolla', chips('bg', [['solid', 'Tinta unita'], ['grad', 'Sfumatura'], ['img', 'Immagine o GIF']], d.bg));
        if (d.bg === 'img') out += sec('L\'immagine', file('src', 'img', d.src));
        return out + sec('Colori', `<div class="cst-row">${colors('c', d.c, d.bg === 'grad' ? 2 : 1, 2, 'Bolla')}${color('ink', d.ink || '#ffffff', 'Testo')}${color('ed', d.ed || '#ffffff', 'Bordo')}</div>`)
            + grid(sec('Angoli', range('ra', 4, 24, d.ra ?? 16, (v) => `${v} px`)), sec('Bordo', range('bw', 0, 3, d.bw ?? 1, (v) => (v ? `${v} px` : 'nessuno'))))
            + sec('All\'arrivo del messaggio', chips('ar', [['none', 'Niente'], ['sweep', 'Riflesso'], ['flash', 'Lampo']], d.ar || 'none'))
            + note('fa-solid fa-circle-info', 'La versione per i tuoi messaggi (a destra) la fa da sola.');
    };
    B.card_theme = (d) => sec('La trama', file('src', 'any', d.src, 'Immagine, GIF o video · ' + LIMITS))
        + sec('Come si stende', chips('fit', [['cover', 'Copre la card'], ['tile', 'Si ripete']], d.fit || 'cover'))
        + grid(sec('Intensità', range('op', 5, 100, d.op ?? 35, (v) => `${v}%`)), sec('Sfocatura', range('bl', 0, 10, d.bl ?? 0, (v) => `${v} px`)))
        + sec('Bordo', `${chips('bo', [['none', 'Nessuno'], ['solid', 'Tinta'], ['grad', 'Sfumatura']], d.bo || 'none')}${d.bo && d.bo !== 'none' ? colors('c', d.c, d.bo === 'grad' ? 2 : 1, 2) : ''}`)
        + note('fa-solid fa-circle-info', 'Colore, opacità e sfocatura della card restano quelli che la persona sceglie in Aspetto. Con un <b>video</b> la trama si muove solo sul profilo.');
    B.profile_fx = (d) => {
        let out = sec('Che cosa', chips('k', [['particles', 'Particelle con le tue immagini'], ['video', 'Video dietro la card']], d.k || 'particles'));
        if (d.k === 'video') {
            return out + sec('Il video', file('src', 'vid', d.src, 'MP4 o WebM · fino a 8 MB'))
                + sec('Intensità', range('op', 10, 100, d.op ?? 60, (v) => `${v}%`));
        }
        const sp = (d.sp || []).slice(0, 3);
        out += sec('Le immagini (fino a 3)', `<div class="cst-sprites">${sp.map((u, i) => `<span class="cst-sprite"><img src="${e(u)}" alt=""><button type="button" class="cst-x" data-sprm="${i}" aria-label="Togli"><i class="fa-solid fa-xmark"></i></button></span>`).join('')}
            ${sp.length < 3 ? `<label class="admin-btn"><i class="fa-solid fa-plus"></i> Aggiungi<input type="file" hidden accept="${accept('img')}" data-up="sp" data-kind="img"></label>` : ''}</div><small class="cst-help">PNG, GIF, WebP o SVG piccoli (anche 128 × 128) · fino a 2 MB</small>`);
        return out + sec('Come si muovono', chips('mv', [['fall', 'Cadono'], ['rise', 'Salgono'], ['side', 'Volano di lato'], ['float', 'Galleggiano']], d.mv || 'fall'))
            + grid(sec('Quante', range('n', 5, 80, d.n ?? 40)), sec('Grandezza', range('sz', 8, 64, d.sz ?? 28, (v) => `${v} px`)),
                sec('Velocità', range('ve', 1, 10, d.ve ?? 5)), sec('Rotazione', range('ro', 0, 10, d.ro ?? 3, (v) => (v ? v : 'nessuna'))));
    };
    // GODO!: il retro delle carte (cosm_design_clean card_sleeve). Anteprima: carta grande, ventaglio, misure del tavolo.
    B.card_sleeve = (d) => {
        let out = sec('Sfondo', chips('bg', [['solid', 'Tinta unita'], ['grad', 'Sfumatura'], ['img', 'Immagine o GIF']], d.bg || 'grad'));
        if (d.bg === 'img') {
            out += sec('L\'immagine', file('src', 'img', d.src, 'PNG, GIF, WebP o SVG · ' + LIMITS))
                + grid(sec('Come sta', chips('fit', [['cover', 'Copre la carta'], ['contain', 'Intera']], d.fit || 'cover')), sec('Zoom', range('sc', 50, 200, d.sc ?? 100, (v) => `${v}%`)),
                    sec('Velo scuro', range('op', 0, 90, d.op ?? 0, (v) => `${v}%`)));
        } else {
            out += sec('Colori', colors('c', d.c, d.bg === 'grad' ? 2 : 1, 3));
            if (d.bg === 'grad') out += sec('Angolo della sfumatura', range('an', 0, 360, d.an ?? 135, (v) => `${v}°`));
        }
        out += sec('Trama', chips('pt', [['none', 'Nessuna'], ['dots', 'Pois'], ['grid', 'Griglia'], ['diamonds', 'Rombi'], ['stripes', 'Righe'], ['waves', 'Onde'], ['stars', 'Stelle']], d.pt || 'none'));
        if (d.pt && d.pt !== 'none') out += grid(sec('Colore della trama', color('pc', d.pc || '#ffffff')), sec('Intensità', range('po', 4, 70, d.po ?? 18, (v) => `${v}%`)));
        out += sec('Bordo', chips('bd', [['solid', 'Pieno'], ['double', 'Doppio'], ['glow', 'Luminoso'], ['dashed', 'Tratteggiato'], ['none', 'Nessuno']], d.bd || 'solid'));
        if (d.bd !== 'none') out += grid(sec('Colore del bordo', color('bc', d.bc || '#f5f5f7')), sec('Spessore', range('bw', 1, 10, d.bw ?? 4)));
        out += sec('Emblema', chips('em', [['godo', 'Sigillo GODO!'], ['img', 'Immagine tua'], ['none', 'Nessuno']], d.em || 'godo'));
        if (d.em === 'img') out += sec('L\'immagine dell\'emblema', file('emi', 'img', d.emi, 'PNG, GIF, WebP o SVG col fondo trasparente · ' + LIMITS));
        if (d.em !== 'none') out += sec('Grandezza dell\'emblema', range('es', 40, 160, d.es ?? 100, (v) => `${v}%`));
        out += sec('Effetto', chips('mo', [['none', 'Fermo'], ['shine', 'Riflesso'], ['holo', 'Olografico'], ['pulse', 'Pulsa'], ['glitch', 'Glitch'], ['sparkle', 'Scintille']], d.mo || 'none'));
        return out + note('fa-solid fa-circle-info', 'Si vede al tavolo di GODO!: nel ventaglio di chi la indossa (carte piccole, anche 24 px) e quando le sue carte volano. Le misure del tavolo sono nell\'anteprima, sotto il ventaglio.');
    };
    B.entrance = (d) => sec('Il file (fino a 4 s)', file('src', 'any', d.src, 'Immagine, GIF o video breve · ' + LIMITS))
        + sec('Come si scopre il profilo', chips('rv', [['fade', 'Dissolvenza'], ['zoom', 'Zoom'], ['wipe', 'Tendina']], d.rv || 'fade'))
        + grid(sec('Colore', color('c0', (d.c || [])[0] || '#f5f5f7')), sec('Durata', range('du', 1, 4, d.du ?? 3, (v) => `${v} s`)))
        + note('fa-solid fa-circle-info', 'Parte una volta quando qualcuno apre il profilo; un clic lo salta. Con «movimento ridotto» si vede solo il profilo. Nell\'anteprima: «Riproduci ingresso».');

    /* ── Badge: aspetto (il badge del sito che il pezzo vende) ────────── */

    // Il disegno al posto del simbolo di Font Awesome, come sul sito (includes/badge_art.php).
    const artOfIcon = (icon, id) => {
        const map = (S.meta() || {}).badge_art || {};
        const name = String(icon || '').split(' ').find((c) => c.startsWith('fa-') && !/^fa-(solid|regular|brands)$/.test(c));
        return (map.ids || {})[id] || (map.icons || {})[name ? name.slice(3) : ''] || '';
    };
    const badgeArt = (b, size = 40) => {
        const glow = b.glow ? ` filter: drop-shadow(0 0 ${Math.round(size / 6)}px ${e(b.color)});` : '';
        const anim = b.animation && b.animation !== 'none' ? ` cst-anim-${e(b.animation)}` : '';
        if (b.look === 'img' || (!b.look && b.img)) {
            const src = b.img || (b.image_url ? (b.image_url.startsWith('/') || /^https?:/.test(b.image_url) ? b.image_url : '/img/' + b.image_url) : '');
            return src ? `<img class="cst-bart${anim}" src="${e(src)}" alt="" width="${size}" height="${size}" style="${glow}">` : `<i class="fa-regular fa-image cst-bart" style="font-size:${size * .6}px"></i>`;
        }
        const drawn = artOfIcon(b.icon, b.id);
        if (drawn) return `<img class="cst-bart${anim}" src="${e(drawn)}" alt="" width="${size}" height="${size}" style="${glow}">`;
        return `<i class="${e(ICON.test(b.icon || '') ? b.icon : 'fa-solid fa-certificate')} cst-bart${anim}" style="font-size:${Math.round(size * .72)}px; color:${e(HEX.test(b.color) ? b.color : '#f5f5f7')};${glow}"></i>`;
    };
    const badgeFields = (b, opts = {}) => `${opts.names ? grid(
            S.field('b-name', 'Nome IT *', `<input id="cadm-b-name" data-bf="name" maxlength="80" value="${e(b.name)}">`),
            S.field('b-name_en', 'Nome EN', `<input id="cadm-b-name_en" data-bf="name_en" maxlength="80" value="${e(b.name_en)}">`)) : ''}
        ${grid(S.field('b-tooltip', 'Tooltip IT', `<input id="cadm-b-tooltip" data-bf="tooltip" maxlength="160" value="${e(b.tooltip)}">`),
            S.field('b-tooltip_en', 'Tooltip EN', `<input id="cadm-b-tooltip_en" data-bf="tooltip_en" maxlength="160" value="${e(b.tooltip_en)}">`))}
        ${sec('Aspetto', chips('look', [['img', 'Immagine o GIF'], ['icon', 'Icona']], b.look, { f: true }))}
        ${b.look === 'img' ? sec('Il file', `<div class="cst-file" data-file="badge">
                <span class="cst-thumb">${b.img || b.image_url ? badgeArt(Object.assign({}, b, { animation: 'none', glow: false }), 44) : '<i class="fa-regular fa-image"></i>'}</span>
                <div><b>${b.image_url ? e(b.image_url.split('/').pop()) : 'Nessun file'}</b><small>PNG, GIF, WebP o SVG quadrato · fino a 2 MB (GIF 4 MB, SVG 1 MB)</small></div>
                <label class="admin-btn admin-btn--small"><i class="fa-solid fa-arrow-up-from-bracket"></i> ${b.image_url ? 'Sostituisci' : 'Carica'}<input type="file" hidden accept="${accept('img')}" data-bup></label></div>`)
            : `<div class="cst-icons">${ICONS.map((i) => `<button type="button" class="cst-icon${i === b.icon ? ' is-on' : ''}" data-bicn="${e(i)}" title="${e(i)}" aria-label="${e(i)}" aria-pressed="${i === b.icon}">${artOfIcon(i) ? `<img src="${e(artOfIcon(i))}" alt="" width="24" height="24">` : `<i class="${e(i)}"></i>`}</button>`).join('')}
                <input class="admin-input" data-bf="icon" value="${e(b.icon || '')}" placeholder="fa-solid fa-crown" maxlength="60" aria-label="Nome dell'icona"></div>`}
        ${grid(sec('Colore', `<label class="cst-color"><input type="color" value="${e(HEX.test(b.color) ? b.color : '#f5f5f7')}" data-bc></label>`),
            sec('Bagliore', chips('glow', [[0, 'Spento'], [1, 'Acceso']], b.glow ? 1 : 0, { num: true, f: true })))}
        ${sec('Animazione', chips('animation', BADGE_ANIM, b.animation || 'none', { f: true }))}
        ${grid(S.field('b-desc', 'Descrizione IT', `<textarea id="cadm-b-desc" data-bf="desc" maxlength="500" rows="2">${e(b.desc)}</textarea>`, { full: true }),
            S.field('b-desc_en', 'Descrizione EN', `<textarea id="cadm-b-desc_en" data-bf="desc_en" maxlength="500" rows="2">${e(b.desc_en)}</textarea>`, { full: true }))}`;
    const badgePreview = (b, name) => `<div class="cst-bigbadge">${badgeArt(b, 92)}</div>
        <div class="cst-lab">Accanto al nome</div><div class="cst-mini"><b class="cst-mini-name">${e(name)}</b>${badgeArt(b, 20)}</div>
        <div class="cst-lab">Nella sezione Badge</div><div class="cst-badge is-static"><span class="cst-badge-art">${badgeArt(b, 38)}</span><div><b>${e(b.name || 'Senza nome')}</b><small>${e(b.tooltip || 'il tooltip')}</small></div></div>`;
    const KIND = { shop: 'Shop', set: 'Set', premium: 'Premium', duelli: 'Duelli', staff: 'Staff' };
    const specialNote = (b) => {
        if (!b) return '';
        if (b.kind === 'premium') return note('fa-solid fa-triangle-exclamation', `<b>Badge Premium.</b> Le modifiche si vedono subito su ${S.num(b.holders)} profili e in chat. Chi lo riceve lo decide l'account Premium, dov'è oggi: non si mette in vendita.`);
        if (b.kind === 'duelli') return note('fa-solid fa-triangle-exclamation', `<b>Badge dei Duelli.</b> Lo assegna la stagione dei Duelli: qui cambi solo come si vede (${S.num(b.holders)} persone lo hanno).`);
        if (b.kind === 'staff') return note('fa-solid fa-triangle-exclamation', `<b>Badge speciale dello staff.</b> Le modifiche si vedono subito su ${S.num(b.holders)} profili e in chat.`);
        if (b.kind === 'set') return note('fa-solid fa-circle-info', `Si guadagna completando il Set «${e(b.set || '')}»: qui cambi solo come si vede.`);
        return b.holders ? note('fa-solid fa-circle-info', `Lo hanno ${S.num(b.holders)} persone: lo vedono cambiato subito.`) : '';
    };

    /* ── I passi ──────────────────────────────────────────────────────── */

    const stepsBar = () => {
        const list = W.isNew ? [['tipo', 'Tipo'], ['aspetto', 'Aspetto'], ['vendita', 'Vendita']] : [['aspetto', 'Aspetto'], ['vendita', 'Vendita']];
        const at = list.findIndex(([k]) => k === W.step);
        return `<div class="cst-steps" role="tablist">${list.map(([k, label], i) => {
            const can = !W.isNew || i <= at || (k === 'vendita' && W.st.slot);
            return `<button type="button" role="tab" class="cst-step${i === at ? ' is-on' : i < at ? ' is-done' : ''}" data-cst-go="${k}"${can ? '' : ' disabled'} aria-selected="${i === at}"><b>${i < at ? '<i class="fa-solid fa-check"></i>' : i + 1}</b>${label}</button>`;
        }).join('')}</div>`;
    };
    const typeArt = (slot) => {
        const me = S.meta().me;
        const p = (s) => ({ t: SM, r: 'epico', d: designFor(s) });
        switch (slot) {
            case 'badge': return '<i class="fa-solid fa-certificate" style="font-size:2.2rem;color:#fbbf24"></i>';
            case 'frame': return C() ? C().avatar(me.avatar_s, 52, p('frame'), { lod: 'm' }) : '';
            case 'name_style': return C() ? `<span style="font-size:1.6rem">${C().name('Nome', p('name_style'))}</span>` : '';
            case 'title': return C() ? C().title(Object.assign(p('title'), { it: 'Leggenda', en: 'Legend' }), 'it') : '';
            case 'card_theme': return '<span class="cst-art-card"></span>';
            case 'chat_flair': return C() ? `<span class="cadm-flair"${C().flairAttrs(p('chat_flair'))}><span class="cosm-fl-bubble">ciao a tutti!</span></span>` : '';
            case 'profile_fx': return '<span class="cst-art-fx">' + [[14, 18, 20, 10], [52, 46, 15, -20], [92, 22, 24, 30], [128, 54, 17, 5], [74, 6, 13, -40]].map(([x, y, s, r]) => `<img src="/img/godos.png" alt="" style="left:${x}px;top:${y}px;width:${s}px;transform:rotate(${r}deg)">`).join('') + '</span>';
            case 'entrance': return '<i class="fa-solid fa-door-open" style="font-size:2rem;color:var(--admin-muted)"></i>';
            case 'card_sleeve': return C() ? `<span style="--slw:40px">${C().sleeveCard(p('card_sleeve'))}</span>` : '';
            default: return '';
        }
    };

    const renderTipo = () => {
        const body = `${stepsBar()}<div class="cst-types">${Object.entries(TYPES).filter(([slot]) => slot !== 'card_sleeve' || S.meta().sleeve_ready).map(([slot, [label, desc, tags]]) => `<button type="button" class="cst-type${W.st.slot === slot ? ' is-on' : ''}" data-cst-type="${slot}">
                <span class="cst-type-art">${typeArt(slot)}</span><b>${e(label)}</b><small>${e(desc)}</small>
                <span class="cst-tags">${tags.map((t) => `<span>${e(t)}</span>`).join('')}</span></button>`).join('')}</div>
            ${note('fa-solid fa-code', 'I cosmetici animati fatti a mano (come <b>Buco Nero</b> o <b>Hanami</b>) restano nel codice: qui si fanno quelli <b>su misura</b>, con foto, GIF, video, colori e forme. Nel passo Aspetto puoi anche partire da un modello del codice e cambiarne i colori.')}`;
        A.openModal('Crea cosmetico', 'Passo 1 di 3 · che cosa vuoi fare?', `<div class="cst" data-cst>${body}</div>`,
            `<button type="button" class="admin-btn" data-admin-close="1">Annulla</button><button type="button" class="admin-btn admin-btn--primary" data-cst-go="aspetto"${W.st.slot ? '' : ' disabled'}>Avanti: Aspetto <i class="fa-solid fa-arrow-right"></i></button>`);
        C()?.observe($('#adminModalBody'));
    };

    const lookBody = () => {
        const st = W.st;
        if (st.slot === 'badge') {
            if (st.badgeMode === 'existing') {
                const opts = (badgeList || []).filter((b) => b.kind !== 'premium' && b.kind !== 'duelli').map((b) => `<option value="${b.id}"${b.id === st.badge_id ? ' selected' : ''}>${e(b.name)}${b.item ? ' · già nello shop' : ''}</option>`).join('');
                return sec('Il badge', `<select data-bsel><option value="">— scegli —</option>${opts}</select>`) + note('fa-solid fa-circle-info', 'Il pezzo vende un badge che c\'è già. Per cambiarne l\'aspetto usa la scheda <b>Badge</b>.');
            }
            return badgeFields(st.badge) + specialNote(st.badge_id ? badgeById(st.badge_id) : null);
        }
        if (st.template === SM) return (B[st.slot] || (() => ''))(st.design || {});
        const tpl = codeTemplates(st.slot);
        return sec('Modello', `<select data-f="template">${tpl.map((t) => `<option value="${e(t)}"${t === st.template ? ' selected' : ''}>${e(t)}</option>`).join('')}</select>`)
            + S.field('palette', 'Tavolozza', S.paletteControl(st.palette))
            + note('fa-solid fa-code', 'Un modello del codice: cambi i colori, non la forma o il movimento.');
    };

    const renderAspetto = () => {
        const st = W.st;
        const isTitle = st.slot === 'title';
        const madeChips = st.slot === 'badge'
            ? (st.id && st.badge_id && st.badgeMode !== 'existing' ? '' : sec('Il badge', chips('badgeMode', [['new', 'Nuovo, fatto qui'], ['existing', 'Uno che c\'è già']], st.badgeMode, { f: true })))
            : sec('Come è fatto', chips('made', [[SM, 'Su misura'], ['code', 'Un modello del codice']], st.template === SM ? SM : 'code', { f: true }));
        const body = `${stepsBar()}
            ${grid(S.field('name_it', isTitle ? 'Testo IT *' : 'Nome IT *', `<input id="cadm-name_it" data-f="name_it" maxlength="80" value="${e(st.name_it)}" required>`),
                S.field('name_en', isTitle ? 'Testo EN' : 'Nome EN', `<input id="cadm-name_en" data-f="name_en" maxlength="80" value="${e(st.name_en)}">`))}
            ${madeChips}
            <div data-cst-look>${lookBody()}</div>
            <details class="cst-more"${st.desc_it || st.desc_en ? ' open' : ''}><summary>Descrizione nello shop</summary>
                ${grid(S.field('desc_it', 'Descrizione IT', `<textarea id="cadm-desc_it" data-f="desc_it" maxlength="240" rows="2">${e(st.desc_it)}</textarea>`, { full: true }),
                    S.field('desc_en', 'Descrizione EN', `<textarea id="cadm-desc_en" data-f="desc_en" maxlength="240" rows="2">${e(st.desc_en)}</textarea>`, { full: true }))}
            </details>`;
        const owner = S.meta().owner;
        const foot = [];
        if (!W.isNew) {
            foot.push('<button type="button" class="admin-btn" data-cst-dup><i class="fa-regular fa-copy"></i> Duplica</button>');
            if (owner) foot.push(`<button type="button" class="admin-btn${st.archived ? '' : ' admin-btn--danger'}" data-cst-arch>${st.archived ? '<i class="fa-solid fa-box-open"></i> Ripristina' : '<i class="fa-solid fa-box-archive"></i> Archivia'}</button>`);
        } else {
            foot.push(`<span class="cadm-foot-note"><i class="fa-solid fa-circle-info"></i> Niente è in vendita finché non lo decidi nel passo 3</span>`);
            foot.push('<button type="button" class="admin-btn" data-cst-go="tipo"><i class="fa-solid fa-arrow-left"></i> Indietro</button>');
        }
        foot.push(W.isNew ? '<button type="button" class="admin-btn" data-cst-save="draft">Salva bozza</button>' : '<button type="button" class="admin-btn" data-cst-save="look"><i class="fa-solid fa-floppy-disk"></i> Salva</button>');
        foot.push('<button type="button" class="admin-btn admin-btn--primary" data-cst-go="vendita">Avanti: Vendita <i class="fa-solid fa-arrow-right"></i></button>');
        const label = TYPES[st.slot] ? TYPES[st.slot][0] : st.slot;
        A.openModal(W.isNew ? `Crea cosmetico · ${label}` : `Modifica · ${st.name_it}`,
            W.isNew ? 'Passo 2 di 3 · aspetto' : `${label}${st.template === SM ? ' su misura' : ''} · aspetto${W.it && W.it.set ? ` · nel Set ${W.it.set.name}` : ''}`,
            `<form class="cadm-edit cst" data-cst novalidate><div class="cst-main">${body}</div><div class="cadm-preview" data-cst-prev aria-label="Anteprima"></div></form>`, foot.join(''));
        const form = $('#adminModalBody [data-cst]');
        if (form && st.template !== SM && st.slot !== 'badge' && form.elements.palette) S.wirePalette(form, () => { st.palette = parsePalette(form.elements.palette.value); preview(); });
        preview();
    };
    const parsePalette = (v) => String(v || '').split(',').map((c) => c.trim().toLowerCase()).filter((c) => HEX.test(c)).slice(0, 3);
    const relook = () => {
        const host = $('#adminModalBody [data-cst-look]');
        if (!host) return renderAspetto();
        host.innerHTML = lookBody();
        const form = $('#adminModalBody [data-cst]');
        if (form && W.st.template !== SM && W.st.slot !== 'badge' && form.elements.palette) S.wirePalette(form, () => { W.st.palette = parsePalette(form.elements.palette.value); preview(); });
        preview();
    };

    /* Vendita */
    const fmtDay = (v) => (v ? new Date(v).toLocaleString('it-IT', { day: 'numeric', month: 'long', hour: '2-digit', minute: '2-digit' }) : '');
    const future = (v) => !!v && new Date(v).getTime() > Date.now();
    const summary = () => {
        const st = W.st;
        const name = `«${e(st.name_it || 'Senza nome')}», ${e(kindRar(st.slot, st.rarity))}`;
        if (st.way === 'nascosto') return `<span><i class="fa-solid fa-eye-slash"></i> <b>Nascosto:</b> ${name} non appare nello shop e non è acquistabile. Lo vede solo chi lo riceve a mano (nell'editor del profilo).</span>`;
        if (st.way === 'esclusivo') return `<span><i class="fa-solid fa-gem"></i> <b>Esclusivo:</b> ${name} è visibile nello shop ma non si può comprare: si assegna manualmente.</span>`;
        if (st.way === 'premio') {
            const rule = (S.meta().rules || []).find((r) => r.key === st.unlock_rule);
            return `<span><i class="fa-solid fa-trophy"></i> <b>Premio:</b> ${name} non si compra: ${rule ? e(rule.how.charAt(0).toLowerCase() + rule.how.slice(1)) : '<b>scegli la regola</b>'}.</span>`;
        }
        const where = st.way === 'rotazione' ? 'quando esce nella vetrina del lunedì' : 'nel catalogo';
        const parts = [`<b>${S.num(st.price)} Godos</b>`, where];
        if (st.available_from) parts.push(`dal ${e(fmtDay(st.available_from))}`);
        if (st.available_until) parts.push(`fino al ${e(fmtDay(st.available_until))}`);
        if (st.stock_total) parts.push(`<b>${S.num(st.stock_total)} pezzi</b> (poi esaurito)`);
        const later = future(st.available_from) ? `<span class="cst-sum-sub">Fino al ${e(fmtDay(st.available_from))} resta «Programmato»: lo vedi solo nel pannello.</span>` : '';
        return `<span><i class="fa-solid fa-eye"></i> <b>Chi entra nello shop vede:</b> ${name}, ${parts.join(', ')}.</span>${later}`;
    };
    const renderVendita = () => {
        const st = W.st;
        const m = S.meta();
        const owner = m.owner;
        const dis = owner ? '' : ' disabled';
        const sug = suggested(st);
        const round = (n) => Math.max(0, Math.round(n / 500) * 500);
        const showLimit = st.way === 'limitato' || !!st.available_until || !!st.stock_total;
        const sale = !['esclusivo', 'premio', 'nascosto'].includes(st.way);
        const ways = `<div class="cst-ways">${WAYS.map(([k, icon, t, d]) => `<button type="button" class="cst-way${st.way === k ? ' is-on' : ''}" data-way="${k}"${dis}><i class="${icon}"></i><b>${t}</b><small>${d}</small></button>`).join('')}</div>`;
        const body = `${stepsBar()}
            ${sec('Come si ottiene', ways)}
            ${grid(
                st.way === 'premio' ? S.field('unlock_rule', 'La regola che lo fa guadagnare', `<select id="cadm-unlock_rule" data-f="unlock_rule"${dis}><option value="">— scegli —</option>${(m.rules || []).map((r) => `<option value="${e(r.key)}"${r.key === st.unlock_rule ? ' selected' : ''}>${e(r.how)}</option>`).join('')}</select>`, { full: true }) : '',
                sale ? S.field('available_from', 'In vendita dal', `<input id="cadm-available_from" type="datetime-local" data-f="available_from" value="${e(st.available_from || '')}"${dis}>`, { hint: '· vuoto = da subito' }) : '',
                sale && showLimit ? S.field('available_until', 'Fino al', `<input id="cadm-available_until" type="datetime-local" data-f="available_until" value="${e(st.available_until || '')}"${dis}>`) : '',
                sale && showLimit ? S.field('stock_total', 'Pezzi contati', `<input id="cadm-stock_total" type="number" min="1" placeholder="nessun limite" data-f="stock_total" value="${st.stock_total ?? ''}"${dis}>`, { hint: st.stock_total !== null && st.id ? `${S.num(st.stock_left)} rimasti` : '' }) : '',
            )}
            ${sec('Rarità', chips('rarity', m.rarities.map((r) => [r, (S.RARITY[r] || [r])[0]]), st.rarity, { f: true }))}
            ${sale && st.slot ? sec(`Prezzo (Godos)${sug ? ` <small class="cadm-hint">· consigliato per ${/^[aeiou]/.test(kindRar(st.slot, st.rarity)) ? 'un ' : FEM.has(st.slot) ? 'una ' : 'un '}${e(kindRar(st.slot, st.rarity))}: ${S.num(sug)}</small>` : ''}`,
                `<div class="cst-row"><input class="cst-price" type="number" min="0" max="1000000" step="50" data-f="price" value="${Number(st.price) || 0}"${dis}>${sug && owner ? chips('price', [round(sug * .75), sug, round(sug * 1.33)].map((v) => [v, S.num(v)]), st.price, { num: true, f: true }) : ''}</div>`) : ''}
            <div class="cst-sum" data-cst-sum>${summary()}</div>
            ${owner ? '' : note('fa-solid fa-shield-halved', 'Mettere in vendita e decidere il prezzo è dell\'owner: tu salvi la bozza con l\'aspetto e la rarità.')}`;
        const foot = ['<button type="button" class="admin-btn" data-cst-go="aspetto"><i class="fa-solid fa-arrow-left"></i> Indietro: Aspetto</button>'];
        if ((W.isNew || !st.active || !owner) && !(owner && st.way === 'nascosto')) foot.push(`<button type="button" class="admin-btn${owner ? '' : ' admin-btn--primary'}" data-cst-save="draft">${W.isNew || !st.active ? 'Salva bozza' : '<i class="fa-solid fa-floppy-disk"></i> Salva'}</button>`);
        if (owner) foot.push(`<button type="button" class="admin-btn admin-btn--primary" data-cst-save="publish">${primaryLabel()}</button>`);
        const label = TYPES[st.slot] ? TYPES[st.slot][0] : st.slot;
        A.openModal(W.isNew ? `Crea cosmetico · ${st.name_it || label}` : `Modifica · ${st.name_it}`, W.isNew ? 'Passo 3 di 3 · vendita' : `${label} · vendita`,
            `<form class="cadm-edit cst" data-cst novalidate><div class="cst-main">${body}</div><div class="cadm-preview" data-cst-prev aria-label="Anteprima"></div></form>`, foot.join(''));
        preview();
    };
    const primaryLabel = () => {
        const st = W.st;
        if (st.way === 'nascosto') return '<i class="fa-solid fa-eye-slash"></i> Salva nascosto';
        if (st.way === 'esclusivo') return st.active && !W.isNew ? '<i class="fa-solid fa-floppy-disk"></i> Salva' : '<i class="fa-solid fa-gem"></i> Mostra come esclusivo';
        if (st.way === 'premio') return st.active && !W.isNew ? '<i class="fa-solid fa-floppy-disk"></i> Salva' : '<i class="fa-solid fa-trophy"></i> Attiva il premio';
        if (future(st.available_from)) return `<i class="fa-solid fa-calendar-check"></i> Programma per il ${e(new Date(st.available_from).toLocaleDateString('it-IT', { day: 'numeric', month: 'long' }))}`;
        return st.active && !W.isNew ? '<i class="fa-solid fa-floppy-disk"></i> Salva' : '<i class="fa-solid fa-store"></i> Metti in vendita';
    };
    const refreshSale = () => {
        const sum = $('#adminModalBody [data-cst-sum]');
        if (sum) sum.innerHTML = summary();
        const btn = $('#adminModalFooter [data-cst-save="publish"]');
        if (btn) btn.innerHTML = primaryLabel();
    };

    const render = () => {
        S.stopTry();
        if (W.step === 'tipo') renderTipo();
        else if (W.step === 'vendita') renderVendita();
        else renderAspetto();
    };

    /* ── Anteprima ────────────────────────────────────────────────────── */

    const pieceOf = () => {
        const st = W.st;
        const p = { i: st.id || 0, t: st.template, r: st.rarity };
        if (st.template === SM) p.d = st.design;
        else if (st.palette.length) p.p = st.palette.join(',');
        if (st.slot === 'title') { p.it = st.name_it || 'Titolo'; p.en = st.name_en || p.it; }
        return p;
    };
    let previewTimer = 0;
    const preview = (soon = false) => {
        clearTimeout(previewTimer);
        if (soon) { previewTimer = setTimeout(preview, 140); return; }
        const host = $('#adminModalBody [data-cst-prev]');
        if (!host || !W) return;
        const st = W.st;
        const me = S.meta().me;
        const myName = me.name || me.username;
        if (st.slot === 'badge') {
            S.stopTry();
            const b = st.badgeMode === 'existing' ? (badgeById(st.badge_id) ? Object.assign({}, badgeById(st.badge_id), { look: badgeById(st.badge_id).img ? 'img' : 'icon' }) : null) : st.badge;
            host.innerHTML = b ? badgePreview(b, myName) : A.emptyState('fa-solid fa-certificate', 'Scegli il badge', 'Il pezzo mostra il badge collegato.');
            return;
        }
        const p = pieceOf();
        const Cs = C();
        if (st.slot === 'card_sleeve') {
            // GODO!: la sleeve non sta sul profilo: carta grande, ventaglio inclinabile e le misure del tavolo.
            S.stopTry();
            host.innerHTML = Cs ? `<div class="cst-sleeve"><div class="cst-lab">La carta</div><span class="cst-sleeve-big">${Cs.sleeveCard(p)}</span>
                <div class="cst-lab">Il ventaglio (muovi il mouse)</div>${Cs.sleeveFan(p)}
                <div class="cst-lab">Al tavolo: ventaglio degli avversari e carte in volo</div><div class="cst-sleeve-sizes">${[24, 34, 56].map((w) => `<span style="--slw:${w}px">${Cs.sleeveCard(p)}</span>`).join('')}</div></div>` : '';
            if (Cs) Cs.sleeveTilt(host);
            return;
        }
        let extra = '';
        if (Cs && st.slot === 'frame') {
            extra = `<div class="cst-lab">Le misure</div><div class="cadm-sizes">${Cs.avatar(me.avatar, 64, p, { lod: 'm' })}${Cs.avatar(me.avatar_s, 40, p, { lod: 's' })}${Cs.avatar(me.avatar_s, 28, p, { lod: 's' })}<small>L · M · S sulla tua foto</small></div>
                <div class="cst-lab">In chat e in classifica</div><div class="cst-mini">${Cs.avatar(me.avatar_s, 36, p, { lod: 's' })}<div><b>${e(myName)}</b><small>la cornice in piccolo</small></div></div>`;
        } else if (Cs && st.slot === 'name_style') {
            extra = `<div class="cst-lab">In chat e in classifica</div><div class="cst-mini">${Cs.avatar(me.avatar_s, 30, null, { lod: 's' })}<b>${Cs.name(myName, p, { lite: true })}</b><small>i colori, senza GIF</small></div>`;
        } else if (Cs && st.slot === 'title') {
            extra = `<div class="cst-lab">In chat, piccolo</div><div class="cst-mini">${Cs.avatar(me.avatar_s, 30, null, { lod: 's' })}<b>${e(myName)}</b>${Cs.title(p, 'it', { small: true })}</div>`;
        }
        S.drawTry(host, { [S.KEYS[st.slot]]: p }, st.slot === 'chat_flair' ? 'chat' : 'profile', extra);
    };

    /* ── Caricamenti ──────────────────────────────────────────────────── */

    const isApngFile = async (f) => {
        if (/apng/i.test(f.type) || /\.apng$/i.test(f.name)) return true;
        if (!(/png/i.test(f.type) || /\.png$/i.test(f.name))) return false;
        try {
            const buf = new Uint8Array(await f.slice(0, 4096).arrayBuffer());
            if (buf.length < 16 || buf[0] !== 0x89 || buf[1] !== 0x50 || buf[2] !== 0x4e || buf[3] !== 0x47) return false;
            const dv = new DataView(buf.buffer, buf.byteOffset, buf.byteLength);
            let off = 8;
            for (let i = 0; i < 64 && off + 8 <= buf.length; i++) {
                const len = dv.getUint32(off);
                const chunk = String.fromCharCode(buf[off + 4], buf[off + 5], buf[off + 6], buf[off + 7]);
                if (chunk === 'acTL') return true;
                if (chunk === 'IDAT' || chunk === 'IEND') return false;
                off += 12 + len;
            }
        } catch (_) { /* niente */ }
        return false;
    };

    const uploadFile = async (f, kind) => {
        const video = /^video\//.test(f.type) || /\.(mp4|webm)$/i.test(f.name);
        if (kind === 'img' && video) throw new Error('Qui serve un\'immagine (PNG, APNG, GIF, WebP, SVG o JPG).');
        if (kind === 'vid' && !video) throw new Error('Qui serve un video (MP4 o WebM).');
        const gif = /gif$/i.test(f.type) || /\.gif$/i.test(f.name);
        const apng = !video && !gif && await isApngFile(f);
        const animImg = gif || apng;
        const svg = /svg/i.test(f.type) || /\.svg$/i.test(f.name);
        const max = video ? 8 : animImg ? 4 : svg ? 1 : 2;
        if (f.size > max * 1024 * 1024) throw new Error(video ? 'Il video supera 8 MB.' : animImg ? 'La GIF/APNG supera 4 MB.' : svg ? 'L\'SVG supera 1 MB.' : 'L\'immagine supera 2 MB.');
        if (video) {
            A.showToast('Caricamento del video…');
            return A.uploadVideo(f, 'cosmetici');
        }
        const fd = new FormData();
        fd.append('file', f);
        fd.append('type', 'image');
        fd.append('folder', 'cosmetici');
        const res = await A.api('upload_media.php', { method: 'POST', body: fd });
        A.trackUpload?.(res.url);
        return res.url;
    };

    /* ── Eventi della finestra ────────────────────────────────────────── */

    const inModal = (ev) => W && ev.target.closest('#adminModal');
    const D = () => W.st.design || (W.st.design = designFor(W.st.slot, W.st.palette));
    const STRUCT = new Set(['m', 'fl', 'bg', 'ic', 'k', 'bo', 'look', 'pt', 'bd', 'em']);

    document.addEventListener('click', async (ev) => {
        if (!inModal(ev)) return;
        const st = W.st;
        const t = ev.target;

        const go = t.closest('[data-cst-go]');
        if (go && !go.disabled) {
            ev.preventDefault();
            const to = go.dataset.cstGo;
            if (to !== 'tipo' && !st.slot) return;
            if (to === 'vendita' && !String(st.name_it || '').trim()) { A.showToast('Prima scrivi il nome.', true); $('#cadm-name_it')?.focus(); return; }
            W.step = to;
            if (to === 'aspetto' && st.slot === 'badge') await prepBadge();
            render();
            return;
        }
        const type = t.closest('[data-cst-type]');
        if (type) {
            const slot = type.dataset.cstType;
            if (st.slot !== slot) {
                st.slot = slot;
                st.template = slot === 'badge' ? 'badge' : SM;
                st.design = slot === 'badge' ? null : designFor(slot);
                st.rarity = 'epico';
                st.price = suggested(st);
            }
            $$('[data-cst-type]').forEach((b) => b.classList.toggle('is-on', b === type));
            const next = $('#adminModalFooter [data-cst-go="aspetto"]');
            if (next) next.disabled = false;
            if (ev.detail >= 2) { W.step = 'aspetto'; if (slot === 'badge') await prepBadge(); render(); }
            return;
        }
        const chip = t.closest('[data-chips] [data-v]');
        if (chip) {
            ev.preventDefault();
            const box = chip.closest('[data-chips]');
            const k = box.dataset.chips;
            const raw = chip.dataset.v;
            const v = box.hasAttribute('data-num') ? Number(raw) : raw;
            $$('[data-v]', box).forEach((b) => b.classList.toggle('is-on', b === chip));
            if (box.hasAttribute('data-chips-f')) return chipField(k, v);
            const d = D();
            d[k] = k === 'wt' ? String(v) : v;
            if (k === 'bg' && v === 'grad' && (d.c || []).length < 2) d.c = [...(d.c || ['#ffffff']), '#888888'].slice(0, 2);
            if (k === 'fl' && v !== 'solid' && (d.c || []).length < 2) d.c = [...(d.c || ['#ffffff']), '#888888'].slice(0, 2);
            if (k === 'bo' && v === 'grad' && (d.c || []).length < 2) d.c = [...(d.c || []), '#7fd8ff', '#ff7ad9'].slice(0, 2);
            if (k === 'bo' && v === 'solid' && !(d.c || []).length) d.c = ['#f5f5f7'];
            if (k === 'ic' && v === 'icon' && !d.icn) d.icn = 'fa-solid fa-crown';
            if (STRUCT.has(k)) relook(); else preview();
            return;
        }
        const icn = t.closest('[data-icn]');
        if (icn) { D().icn = icn.dataset.icn; relook(); return; }
        const bicn = t.closest('[data-bicn]');
        if (bicn) { st.badge.icon = bicn.dataset.bicn; relook(); return; }
        const add = t.closest('[data-cadd]');
        if (add) {
            const k = add.closest('[data-cl]').dataset.cl;
            const d = D();
            const list = (d[k] || []).slice();
            list.push(list[list.length - 1] || '#ffffff');
            d[k] = list;
            relook();
            return;
        }
        const crm = t.closest('[data-crm]');
        if (crm) {
            const k = crm.closest('[data-cl]').dataset.cl;
            D()[k].splice(Number(crm.dataset.crm), 1);
            relook();
            return;
        }
        const sprm = t.closest('[data-sprm]');
        if (sprm) { D().sp.splice(Number(sprm.dataset.sprm), 1); relook(); return; }
        const way = t.closest('[data-way]');
        if (way && !way.disabled) {
            st.way = way.dataset.way;
            if (st.way === 'esclusivo') { st.pool = 'esclusivo'; st.unlock_rule = ''; }
            else if (st.way === 'premio') st.pool = 'esclusivo';
            else if (st.way !== 'nascosto') {
                st.pool = st.way;
                if (!Number(st.price)) st.price = suggested(st);
            }
            renderVendita();
            return;
        }
        const save = t.closest('[data-cst-save]');
        if (save) { ev.preventDefault(); doSave(save.dataset.cstSave, save); return; }
        if (t.closest('[data-cst-dup]')) { dup(); return; }
        if (t.closest('[data-cst-arch]')) archive();
    });

    /** I gruppi di pulsanti che non sono aspetto su misura: come è fatto, badge, rarità, prezzo. */
    const chipField = (k, v) => {
        const st = W.st;
        if (k === 'made') {
            if (v === SM && st.template !== SM) { st.codeTemplate = st.template; st.template = SM; st.design = st.design || designFor(st.slot, st.palette); }
            else if (v === 'code' && st.template === SM) st.template = st.codeTemplate || codeTemplates(st.slot)[0] || st.template;
            relook();
        } else if (k === 'badgeMode') {
            st.badgeMode = v;
            if (v === 'new' && !st.badge) st.badge = badgeDraft(null);
            relook();
        } else if (k === 'rarity') {
            const old = suggested(st);
            st.rarity = v;
            if (!st.priceTouched || Number(st.price) === old) st.price = suggested(st);
            if (W.step === 'vendita') { renderVendita(); return; }
            preview();
        } else if (k === 'price') {
            st.price = v;
            st.priceTouched = true;
            const inp = $('#adminModalBody [data-f="price"]');
            if (inp) inp.value = v;
            refreshSale();
        } else if (st.badge && ['look', 'glow', 'animation'].includes(k)) {
            st.badge[k] = k === 'glow' ? !!v : v;
            if (k === 'look') relook(); else preview();
        }
    };

    document.addEventListener('input', (ev) => {
        if (!inModal(ev)) return;
        const st = W.st;
        const t = ev.target;
        if (t.matches('[data-f]')) {
            const f = t.dataset.f;
            st[f] = f === 'price' ? Number(t.value) || 0 : f === 'stock_total' ? (t.value === '' ? null : Number(t.value)) : t.value;
            if (f === 'price') st.priceTouched = true;
            if (st.slot === 'badge' && st.badge && st.badgeMode === 'new' && (f === 'name_it' || f === 'name_en')) st.badge[f === 'name_it' ? 'name' : 'name_en'] = t.value;
            if (W.step === 'vendita') refreshSale();
            if (f === 'name_it' || f === 'name_en' || f === 'template') preview(true);
            return;
        }
        if (t.matches('[data-k]')) {
            const k = t.dataset.k;
            const v = Number(t.value);
            D()[k] = v;
            const out = t.parentElement.querySelector(`[data-out="${k}"]`);
            if (out) out.textContent = String((FMT[k] || String)(v));
            const numInp = t.parentElement.querySelector(`[data-knum="${k}"]`);
            if (numInp) numInp.value = String(v);
            preview(true);
            return;
        }
        if (t.matches('[data-knum]')) {
            const k = t.dataset.knum;
            if (t.value === '' || t.value === '-') return;
            const raw = Number(t.value);
            if (!Number.isFinite(raw)) return;
            const min = t.min !== '' ? Number(t.min) : -Infinity;
            const max = t.max !== '' ? Number(t.max) : Infinity;
            const v = Math.max(min, Math.min(max, Math.round(raw)));
            D()[k] = v;
            const sl = t.closest('.cst-range')?.querySelector(`[data-k="${k}"]`);
            if (sl) sl.value = String(v);
            preview(true);
            return;
        }
        if (t.matches('[data-kc]')) {
            const k = t.dataset.kc;
            if (k === 'c0') D().c = [t.value]; else D()[k] = t.value;
            preview(true);
            return;
        }
        if (t.matches('[data-ci]')) {
            const k = t.closest('[data-cl]').dataset.cl;
            D()[k][Number(t.dataset.ci)] = t.value;
            preview(true);
            return;
        }
        if (t.matches('[data-kx]')) { D()[t.dataset.kx] = t.value.trim(); if (ICON.test(t.value.trim())) preview(true); return; }
        if (t.matches('[data-bf]')) { st.badge[t.dataset.bf] = t.value; preview(true); return; }
        if (t.matches('[data-bc]')) { st.badge.color = t.value; preview(true); }
    });

    document.addEventListener('change', async (ev) => {
        if (!inModal(ev)) return;
        const st = W.st;
        const t = ev.target;
        if (t.matches('[data-kt]')) { D()[t.dataset.kt] = t.checked ? 1 : 0; preview(); return; }
        if (t.matches('[data-bsel]')) { st.badge_id = Number(t.value) || null; preview(); return; }
        if (t.matches('[data-f="template"]')) { st.template = t.value; st.codeTemplate = t.value; preview(); return; }
        if (t.matches('[data-up]') || t.matches('[data-bup]')) {
            const f = t.files && t.files[0];
            if (!f) return;
            const box = t.closest('.cst-file, .cst-sprites');
            box?.classList.add('is-busy');
            try {
                const url = await uploadFile(f, t.matches('[data-bup]') ? 'img' : t.dataset.kind);
                if (t.matches('[data-bup]')) {
                    st.badge.image_url = url;
                    st.badge.img = url;
                } else if (t.dataset.up === 'sp') {
                    const d = D();
                    d.sp = [...(d.sp || []), url].slice(0, 3);
                } else {
                    D()[t.dataset.up] = url;
                }
                if (st.slot === 'entrance' && /\.(mp4|webm)$/i.test(url)) warnLong(f);
                relook();
                A.showToast('File caricato: vale quando salvi.');
            } catch (error) {
                A.showToast(error.message, true);
            } finally {
                box?.classList.remove('is-busy');
                t.value = '';
            }
        }
    });
    const warnLong = (f) => {
        const v = document.createElement('video');
        v.preload = 'metadata';
        v.onloadedmetadata = () => { if (v.duration > 4.5) A.showToast(`Il video dura ${Math.round(v.duration)} s: l'ingresso ne mostra al massimo 4.`); URL.revokeObjectURL(v.src); };
        v.src = URL.createObjectURL(f);
    };

    /* ── Salvataggio ──────────────────────────────────────────────────── */

    const badgePayload = () => {
        const b = W.st.badge;
        return { name: W.st.name_it, name_en: W.st.name_en, tooltip: b.tooltip, tooltip_en: b.tooltip_en, desc: b.desc, desc_en: b.desc_en,
            look: b.look, image_url: b.look === 'img' ? b.image_url : '', icon: b.look === 'icon' ? b.icon : '', color: b.color, glow: b.glow ? 1 : 0, animation: b.animation };
    };
    const bodyOf = (withSale, active) => {
        const st = W.st;
        const b = { id: st.id || 0, template: st.template, rarity: st.rarity, name_it: st.name_it, name_en: st.name_en, desc_it: st.desc_it, desc_en: st.desc_en };
        if (W.isNew) b.slot = st.slot;
        if (st.template === SM) b.design = st.design; else if (st.slot !== 'badge') b.palette = st.palette.join(',');
        if (st.slot === 'badge') {
            if (st.badgeMode === 'existing') b.badge_id = st.badge_id || '';
            else b.badge = badgePayload();
        }
        if (withSale && S.meta().owner) {
            const isExcl = st.way === 'esclusivo' || st.way === 'premio';
            const pool = isExcl
                ? 'esclusivo'
                : st.way === 'nascosto'
                    ? (W.isNew ? 'esclusivo' : st.pool)
                    : st.way;
            const unlockRule = st.way === 'premio' ? (st.unlock_rule || '') : (st.way === 'nascosto' && pool === 'esclusivo' ? (st.unlock_rule || '') : '');
            const price = pool === 'esclusivo' ? 0 : (Number(st.price) || 0);
            Object.assign(b, {
                price, pool, unlock_rule: unlockRule,
                stock_total: isExcl ? '' : (st.stock_total ?? ''),
                available_from: isExcl ? '' : (st.available_from || ''),
                available_until: isExcl ? '' : (st.available_until || ''),
                active: active ? 1 : 0,
            });
        }
        return b;
    };
    const doSave = async (kind, btn) => {
        const st = W.st;
        if (!String(st.name_it || '').trim()) { A.showToast('Scrivi il nome.', true); if (W.step !== 'aspetto') { W.step = 'aspetto'; render(); } $('#cadm-name_it')?.focus(); return; }
        if (kind === 'publish' && S.meta().owner && st.way === 'premio' && !st.unlock_rule) { A.showToast('Scegli la regola che fa guadagnare il premio (oppure usa «Esclusivo» per assegnarlo a mano).', true); return; }
        // look: solo l'aspetto (pezzo che c'e' gia'); draft: tutto, spento; publish: tutto, acceso se non e' «Nascosto».
        const body = kind === 'look' ? bodyOf(false) : bodyOf(true, kind === 'publish' && st.way !== 'nascosto');
        if (kind === 'draft' && !S.meta().owner && !W.isNew) delete body.active;
        btn.disabled = true;
        const old = btn.innerHTML;
        btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Salvo…';
        try {
            const res = await S.post('item_save', body);
            A.markModalClean?.();
            A.closeModal();
            const msg = kind === 'publish' ? (st.way === 'nascosto' ? 'Salvato come nascosto.' : st.way === 'esclusivo' ? 'Visibile nello shop come esclusivo.' : st.way === 'premio' ? 'Premio attivo.' : future(st.available_from) ? 'Programmato.' : 'In vendita.') : (res.message || 'Salvato.');
            A.showToast(msg);
            if (st.slot === 'badge') { S.resetBadges(); badgeList = null; }
            await S.refreshCatalog();
            if (badgeTabOpen()) loadBadgeTab();
        } catch (error) {
            A.showToast(error.message, true);
            btn.disabled = false;
            btn.innerHTML = old;
        }
    };
    const dup = async () => {
        try {
            const res = await S.post('item_duplicate', { id: W.st.id });
            A.showToast(res.message);
            await S.refreshCatalog();
            open(S.itemById(res.id));
        } catch (error) {
            A.showToast(error.message, true);
        }
    };
    const archive = () => {
        const st = W.st;
        const archiving = !st.archived;
        const owners = W.it ? W.it.owners : 0;
        A.confirmBox(archiving ? 'Archiviare il pezzo?' : 'Ripristinare il pezzo?',
            archiving ? `<p class="admin-muted">«${e(st.name_it)}» non si vende più e sparisce dal catalogo. Chi ce l'ha lo tiene e lo usa (${S.num(owners)} persone).</p>`
                : `<p class="admin-muted">«${e(st.name_it)}» torna nel catalogo come prima.</p>`,
            async () => {
                const res = await S.post('item_archive', { id: st.id, archived: archiving ? 1 : 0 });
                A.closeModal();
                A.showToast(res.message);
                await S.refreshCatalog();
            });
    };

    /* ── Aprire ───────────────────────────────────────────────────────── */

    const prepBadge = async () => {
        const st = W.st;
        await loadBadgeList();
        if (!st.badge) {
            const linked = st.badge_id ? badgeById(st.badge_id) : null;
            st.badge = badgeDraft(linked);
            if (!linked) { st.badge.name = st.name_it; st.badge.name_en = st.name_en; }
        }
    };
    const open = async (it, opts = {}) => {
        if (!(await S.ensureMeta())) return;
        if (!it) return create();
        W = { isNew: false, it, st: draftOf(it), step: opts.step === 'vendita' ? 'vendita' : 'aspetto' };
        if (W.st.slot === 'badge') { W.st.badgeMode = 'linked'; await prepBadge(); }
        render();
    };
    /** preset: { slot, badge_id, step } — «Metti in vendita» dalla scheda Badge. */
    const create = async (preset = {}) => {
        if (!(await S.ensureMeta())) return;
        W = { isNew: true, it: null, st: draftOf(null), step: 'tipo' };
        if (preset.slot) {
            const st = W.st;
            st.slot = preset.slot;
            st.template = preset.slot === 'badge' ? 'badge' : SM;
            st.design = preset.slot === 'badge' ? null : designFor(preset.slot);
            st.price = suggested(st);
            if (preset.badge_id) {
                await loadBadgeList();
                const b = badgeById(preset.badge_id);
                st.badge_id = preset.badge_id;
                st.badgeMode = 'existing';
                if (b) { st.name_it = b.name; st.name_en = b.name_en; st.desc_it = (b.desc || '').slice(0, 240); st.desc_en = (b.desc_en || '').slice(0, 240); }
            }
            W.step = preset.step || 'aspetto';
            if (st.slot === 'badge') await prepBadge();
        }
        render();
    };

    /* ── Scheda Badge ─────────────────────────────────────────────────── */

    const BF = { kind: 'all', q: '' };
    const badgeTabOpen = () => !!S.box('badge') && !!S.box('badge').offsetParent;
    const badgeStatus = (b) => {
        if (!b.item) return '<span class="admin-muted">non in vendita</span>';
        if (b.item.archived) return '<span class="cadm-st cadm-st--arch">archiviato</span>';
        if (!b.item.active) return '<span class="cadm-st cadm-st--draft">nascosto</span>';
        if (b.item.pool === 'esclusivo') return '<span class="cadm-st cadm-st--excl">esclusivo</span>';
        return '<span class="cadm-st cadm-st--sale">nello shop</span>';
    };
    const renderBadgeTab = () => {
        const target = S.box('badge');
        if (!target) return;
        const list = badgeList || [];
        const q = BF.q.trim().toLowerCase();
        const special = (b) => ['premium', 'duelli', 'staff'].includes(b.kind);
        const shown = list.filter((b) => (BF.kind === 'all' || (BF.kind === 'shop' && b.item && !b.item.archived) || (BF.kind === 'special' && special(b)) || (BF.kind === 'set' && b.kind === 'set'))
            && (!q || `${b.name} ${b.name_en} ${b.slug}`.toLowerCase().includes(q)));
        const count = (f) => list.filter(f).length;
        const chip = (k, label, n) => `<button type="button" class="cadm-chip${BF.kind === k ? ' is-on' : ''}" data-bkind="${k}">${label} <small>${S.num(n)}</small></button>`;
        target.innerHTML = `<div class="cadm-bar">
                <div class="cadm-chips" role="group" aria-label="Quali badge">${chip('all', 'Tutti', list.length)}${chip('shop', 'Nello shop', count((b) => b.item && !b.item.archived))}${chip('special', 'Speciali', count(special))}${chip('set', 'Dei Set', count((b) => b.kind === 'set'))}</div>
                <div class="cadm-bar-end"><input type="search" data-bq placeholder="Cerca un badge…" value="${e(BF.q)}" aria-label="Cerca un badge"></div>
            </div>
            <p class="cadm-count">${S.num(shown.length)} badge · le modifiche si vedono subito su chi li ha</p>
            ${shown.length ? `<div class="cst-badges">${shown.map((b) => `<button type="button" class="cst-badge" data-cst-badge="${b.id}">
                    <span class="cst-badge-art">${badgeArt(Object.assign({}, b, { look: b.img ? 'img' : 'icon' }), 38)}</span>
                    <span><b>${e(b.name)}</b><small>${S.num(b.holders)} ${b.holders === 1 ? 'persona' : 'persone'} · ${badgeStatus(b)}</small></span>
                    ${b.kind !== 'shop' ? `<span class="cst-kind cst-kind--${b.kind}">${e(KIND[b.kind] || b.kind)}</span>` : ''}
                </button>`).join('')}</div>` : A.emptyState('fa-solid fa-magnifying-glass', 'Nessun badge', 'Cambia il filtro o la ricerca.')}`;
    };
    const loadBadgeTab = async () => {
        const target = S.box('badge');
        if (!target) return;
        A.setLoading(target);
        try {
            if (!(await S.ensureMeta(target))) return;
            await loadBadgeList(true);
            renderBadgeTab();
        } catch (error) {
            target.innerHTML = A.emptyState('fa-solid fa-triangle-exclamation', 'Errore dei badge', error.message);
        }
    };

    /** La finestra di un badge (scheda Badge): tutto modificabile, gli speciali con l'avviso. */
    let BW = null;
    const openBadge = async (b) => {
        if (!(await S.ensureMeta())) return;
        W = null;
        BW = { b, d: badgeDraft(b) };
        renderBadge();
    };
    const renderBadge = () => {
        const { b, d } = BW;
        const sellable = !b || !['premium', 'duelli', 'set'].includes(b.kind);
        const left = `${badgeFields(d, { names: true })}${specialNote(b)}`;
        const foot = `${b && sellable ? `<button type="button" class="admin-btn" data-bsell><i class="fa-solid fa-store"></i> ${b.item ? 'Vendita nello shop…' : 'Metti in vendita…'}</button>` : ''}
            <button type="button" class="admin-btn" data-admin-close="1">Annulla</button>
            <button type="button" class="admin-btn admin-btn--primary" data-bsave><i class="fa-solid fa-floppy-disk"></i> Salva</button>`;
        A.openModal(b ? `Modifica badge · ${b.name}` : 'Nuovo badge', b ? `Lo ${b.holders === 1 ? 'ha 1 persona' : `hanno ${S.num(b.holders)} persone`} · ${b.item ? (b.item.active ? 'nello shop' : 'bozza nello shop') : 'non in vendita'}${b.kind !== 'shop' ? ` · ${KIND[b.kind]}` : ''}` : 'Lo assegni dalla scheda di una persona o lo metti in vendita',
            `<form class="cadm-edit cst" data-cstb novalidate><div class="cst-main">${left}</div><div class="cadm-preview" data-cstb-prev aria-label="Anteprima"></div></form>`, foot);
        badgePrev();
    };
    const badgePrev = () => {
        const host = $('#adminModalBody [data-cstb-prev]');
        if (host && BW) host.innerHTML = badgePreview(BW.d, S.meta().me.name || S.meta().me.username);
    };
    const inBadge = (ev) => BW && !W && ev.target.closest('#adminModal');

    document.addEventListener('click', async (ev) => {
        const card = ev.target.closest('[data-cst-badge]');
        if (card) { openBadge(badgeById(card.dataset.cstBadge)); return; }
        const kind = ev.target.closest('[data-bkind]');
        if (kind) { BF.kind = kind.dataset.bkind; renderBadgeTab(); return; }
        if (!inBadge(ev)) return;
        const d = BW.d;
        const chip = ev.target.closest('[data-chips] [data-v]');
        if (chip) {
            const box = chip.closest('[data-chips]');
            const k = box.dataset.chips;
            const v = box.hasAttribute('data-num') ? Number(chip.dataset.v) : chip.dataset.v;
            $$('[data-v]', box).forEach((x) => x.classList.toggle('is-on', x === chip));
            d[k] = k === 'glow' ? !!v : v;
            if (k === 'look') renderBadgeKeep(); else badgePrev();
            return;
        }
        const bicn = ev.target.closest('[data-bicn]');
        if (bicn) { d.icon = bicn.dataset.bicn; renderBadgeKeep(); return; }
        if (ev.target.closest('[data-bsell]')) {
            const b = BW.b;
            BW = null;
            if (b.item) { await S.loadItems(true); open(S.itemById(b.item.id), { step: 'vendita' }); }
            else create({ slot: 'badge', badge_id: b.id, step: 'vendita' });
            return;
        }
        const save = ev.target.closest('[data-bsave]');
        if (save) {
            save.disabled = true;
            try {
                const res = await S.post('badge_save', { id: BW.b ? BW.b.id : 0, name: d.name, name_en: d.name_en, tooltip: d.tooltip, tooltip_en: d.tooltip_en, desc: d.desc, desc_en: d.desc_en,
                    look: d.look, image_url: d.look === 'img' ? d.image_url : '', icon: d.look === 'icon' ? d.icon : '', color: d.color, glow: d.glow ? 1 : 0, animation: d.animation });
                A.markModalClean?.();
                A.closeModal();
                A.showToast(res.message || 'Badge salvato.');
                BW = null;
                S.resetBadges();
                await S.loadItems(true).catch(() => {});
                await loadBadgeTab();
            } catch (error) {
                A.showToast(error.message, true);
                save.disabled = false;
            }
        }
    });
    /** Ridisegna la finestra del badge tenendo i campi scritti (sono gia' in BW.d). */
    const renderBadgeKeep = () => {
        const main = $('#adminModalBody [data-cstb] .cst-main');
        if (!main) return renderBadge();
        main.innerHTML = `${badgeFields(BW.d, { names: true })}${specialNote(BW.b)}`;
        badgePrev();
    };
    document.addEventListener('input', (ev) => {
        if (ev.target.matches('[data-bq]')) {
            BF.q = ev.target.value;
            const pos = ev.target.selectionStart;
            renderBadgeTab();
            const again = $('[data-bq]');
            if (again) { again.focus(); again.setSelectionRange(pos, pos); }
            return;
        }
        if (!inBadge(ev)) return;
        const t = ev.target;
        if (t.matches('[data-bf]')) { BW.d[t.dataset.bf] = t.value; badgePrev(); return; }
        if (t.matches('[data-bc]')) { BW.d.color = t.value; badgePrev(); }
    });
    document.addEventListener('change', async (ev) => {
        if (!inBadge(ev) || !ev.target.matches('[data-bup]')) return;
        const t = ev.target;
        const f = t.files && t.files[0];
        if (!f) return;
        try {
            const url = await uploadFile(f, 'img');
            BW.d.image_url = url;
            BW.d.img = url;
            renderBadgeKeep();
            A.showToast('Immagine caricata: vale quando salvi.');
        } catch (error) {
            A.showToast(error.message, true);
        } finally {
            t.value = '';
        }
    });
    // Alla chiusura della finestra si dimenticano le bozze aperte.
    // (Se nel frattempo si e' gia' riaperta, la bozza nuova resta.)
    document.getElementById('adminModal')?.addEventListener('hidden.bs.modal', (ev) => { if (!ev.target.classList.contains('show')) { W = null; BW = null; } });

    /* ── Immagini attorno alla foto: comandi e trascinamento nell'anteprima ── */
    const decorOf = (i) => (Array.isArray(D().dc) ? D().dc[i] : null);
    document.addEventListener('click', (ev) => {
        if (!inModal(ev)) return;
        const chip = ev.target.closest('[data-dcchips] [data-v]');
        if (chip) {
            ev.preventDefault();
            const box = chip.closest('[data-dcchips]');
            const x = decorOf(Number(box.dataset.dci));
            if (!x) return;
            x[box.dataset.dcchips] = chip.dataset.v;
            $$('[data-v]', box).forEach((b) => b.classList.toggle('is-on', b === chip));
            preview();
            return;
        }
        const rm = ev.target.closest('[data-dcrm]');
        if (rm) { ev.preventDefault(); D().dc.splice(Number(rm.dataset.dcrm), 1); if (!D().dc.length) delete D().dc; relook(); }
    });
    document.addEventListener('input', (ev) => {
        if (!inModal(ev)) return;
        const t = ev.target;
        if (t.matches('[data-dck]')) {
            const k = t.dataset.dck, i = Number(t.dataset.dci), x = decorOf(i);
            if (!x) return;
            const v = Number(t.value);
            x[k] = v;
            const out = $(`#adminModalBody [data-dcout="${k}-${i}"]`);
            if (out) out.textContent = DC_FMT[k](v);
            const numInp = $(`#adminModalBody [data-dcnum="${k}"][data-dci="${i}"]`);
            if (numInp) numInp.value = String(v);
            preview(true);
            return;
        }
        if (t.matches('[data-dcnum]')) {
            const k = t.dataset.dcnum, i = Number(t.dataset.dci), x = decorOf(i);
            if (!x || t.value === '' || t.value === '-') return;
            const raw = Number(t.value);
            if (!Number.isFinite(raw)) return;
            const min = t.min !== '' ? Number(t.min) : -Infinity;
            const max = t.max !== '' ? Number(t.max) : Infinity;
            const v = Math.max(min, Math.min(max, Math.round(raw)));
            x[k] = v;
            const sl = $(`#adminModalBody [data-dck="${k}"][data-dci="${i}"]`);
            if (sl) sl.value = String(v);
            preview(true);
        }
    });
    document.addEventListener('change', (ev) => {
        if (!inModal(ev)) return;
        const t = ev.target;
        if (t.matches('[data-knum]')) {
            const k = t.dataset.knum;
            const min = t.min !== '' ? Number(t.min) : -Infinity;
            const max = t.max !== '' ? Number(t.max) : Infinity;
            const raw = Number(t.value);
            const v = Number.isFinite(raw) ? Math.max(min, Math.min(max, Math.round(raw))) : (D()[k] ?? min);
            D()[k] = v;
            t.value = String(v);
            const sl = t.closest('.cst-range')?.querySelector(`[data-k="${k}"]`);
            if (sl) sl.value = String(v);
            preview(true);
            return;
        }
        if (t.matches('[data-dcnum]')) {
            const k = t.dataset.dcnum, i = Number(t.dataset.dci), x = decorOf(i);
            if (!x) return;
            const min = t.min !== '' ? Number(t.min) : -Infinity;
            const max = t.max !== '' ? Number(t.max) : Infinity;
            const raw = Number(t.value);
            const v = Number.isFinite(raw) ? Math.max(min, Math.min(max, Math.round(raw))) : (x[k] ?? min);
            x[k] = v;
            t.value = String(v);
            const sl = $(`#adminModalBody [data-dck="${k}"][data-dci="${i}"]`);
            if (sl) sl.value = String(v);
            preview(true);
        }
    });
    document.addEventListener('change', async (ev) => {
        if (!inModal(ev)) return;
        const t = ev.target;
        if (t.matches('[data-dcflip]')) { const x = decorOf(Number(t.dataset.dcflip)); if (x) { x.f = t.checked ? 1 : 0; preview(); } return; }
        if (!t.matches('[data-dcup]')) return;
        const f = t.files && t.files[0];
        if (!f) return;
        const box = t.closest('.cst-dc-add');
        box?.classList.add('is-busy');
        try {
            const url = await uploadFile(f, 'img');
            const d = D();
            d.dc = [...(Array.isArray(d.dc) ? d.dc : []), { src: url, x: 60, y: -60, s: 55, r: 0, f: 0, z: 'front', mo: 'none' }].slice(0, DC_MAX);
            relook();
            A.showToast('Immagine aggiunta: trascinala nell\'anteprima dove vuoi. Vale quando salvi.');
        } catch (error) {
            A.showToast(error.message, true);
        } finally {
            box?.classList.remove('is-busy');
            t.value = '';
        }
    });
    // Trascinare un'immagine nell'anteprima: la posizione segue il puntatore (in % del diametro della foto).
    let drag = null;
    document.addEventListener('pointerdown', (ev) => {
        const el = ev.target.closest('#adminModalBody [data-cst-prev] .cosm-fd');
        if (!el || !W || W.st.slot !== 'frame') return;
        const frame = el.closest('.cosm-f');
        const host = frame && frame.parentElement;
        if (!host) return;
        const i = [...frame.querySelectorAll(':scope > .cosm-fd')].indexOf(el);
        if (!decorOf(i)) return;
        ev.preventDefault();
        el.setPointerCapture?.(ev.pointerId);
        drag = { el, i, host, id: ev.pointerId };
        document.body.classList.add('cst-dragging');
    });
    document.addEventListener('pointermove', (ev) => {
        if (!drag || ev.pointerId !== drag.id) return;
        const b = drag.host.getBoundingClientRect();
        if (!b.width) return;
        const x = Math.max(-130, Math.min(130, Math.round(((ev.clientX - (b.left + b.width / 2)) / b.width) * 100)));
        const y = Math.max(-130, Math.min(130, Math.round(((ev.clientY - (b.top + b.height / 2)) / b.height) * 100)));
        const dc = decorOf(drag.i);
        dc.x = x; dc.y = y;
        // Tutte le copie di quell'immagine nell'anteprima (profilo, misure, chat) si spostano insieme.
        $$('#adminModalBody [data-cst-prev] .cosm-f').forEach((f) => { const t = f.querySelectorAll(':scope > .cosm-fd')[drag.i]; if (t) { t.style.setProperty('--dx', x); t.style.setProperty('--dy', y); } });
        for (const k of ['x', 'y']) {
            const r = $(`#adminModalBody [data-dck="${k}"][data-dci="${drag.i}"]`);
            if (r) r.value = dc[k];
            const n = $(`#adminModalBody [data-dcnum="${k}"][data-dci="${drag.i}"]`);
            if (n) n.value = String(dc[k]);
            const o = $(`#adminModalBody [data-dcout="${k}-${drag.i}"]`);
            if (o) o.textContent = DC_FMT[k](dc[k]);
        }
    });
    const dragEnd = (ev) => {
        if (!drag || (ev && ev.pointerId !== drag.id)) return;
        drag = null;
        document.body.classList.remove('cst-dragging');
        preview();
    };
    document.addEventListener('pointerup', dragEnd);
    document.addEventListener('pointercancel', dragEnd);

    document.addEventListener('DOMContentLoaded', () => {
        $('#cosmNewBadgeBtn')?.addEventListener('click', () => openBadge(null));
    });
    A.registerSection('cosm-badge', loadBadgeTab);
    A.cosmStudio = { open, create, openBadge };
})();
