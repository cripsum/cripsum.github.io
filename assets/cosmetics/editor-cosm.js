/* Shop Godos — la regia dell'area «Cosmetici» dell'editor profilo (R9).
 *
 * Gli effetti gratuiti (campi veri del form) e i pezzi dello Shop stanno nella
 * stessa griglia per posto: nome, foto, effetto della pagina. Titolo, card,
 * chat e ingresso esistono solo nello Shop. Sotto, i badge accanto al nome
 * (fino a 8 sul profilo, fino a 3 col globo nel resto del sito) e i look salvati.
 *
 * Niente si salva subito: le scelte dello Shop e dei badge vivono in tre campi
 * nascosti del form (#peCosmSlots, #peCosmNames, #peCosmSite). Ogni cambio li
 * riscrive e chiama PE.changed({ structural: true }): bozza, anteprima,
 * annulla/ripeti e «Salva» funzionano come per il resto dell'editor.
 * Le tessere non hanno name: per l'editor non sono campi. «Su tutte le card»
 * (cosm_card_all) invece e' un campo vero: lo segue l'editor, qui si mostra
 * solo quando c'e' un tema della card e si riprende con i look salvati.
 *
 * Stato iniziale: #peCosmState (includes/cosmetics/editor.php, page.php).
 * Dopo «Salva» l'editor manda l'evento 'pe:saved' con il look salvato.
 */
(function () {
    'use strict';

    const dataEl = document.getElementById('peCosmState');
    const inSlots = document.getElementById('peCosmSlots');
    const inNames = document.getElementById('peCosmNames');
    const inSite = document.getElementById('peCosmSite');
    if (!dataEl || !inSlots || !inNames || !inSite || !window.CripsumCosm) return;
    let cfg;
    try { cfg = JSON.parse(dataEl.textContent); } catch (e) { return; }

    const C = window.CripsumCosm;
    const esc = C.esc;
    const lang = cfg.lang === 'en' ? 'en' : 'it';
    const S = cfg.state;
    const light = !!S.light;
    const items = S.items || [];
    const byId = Object.fromEntries(items.map((it) => [it.id, it]));
    const NAMES_MAX = S.badges_max || 8;
    const SITE_MAX = S.site_badges_max || 3;
    const RANK = { comune: 0, raro: 1, epico: 2, leggendario: 3, mitico: 4 };
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const $ = (s, r = document) => r.querySelector(s);
    const $$ = (s, r = document) => [...r.querySelectorAll(s)];

    const L = lang === 'en' ? {
        shop: 'From the Godos Shop', more: 'More in the Shop', none: 'None', moreLink: 'Find more in the Godos Shop',
        own: { name_style: (n) => `«${n}» has its own colors: to change color and gradient, pick one of the profile effects.`, frame: () => 'With a frame, ring color and border are not needed: they come back when you pick a ring.' },
        slot: { frame: 'Photo', profile_fx: 'Page', name_style: 'Name', title: 'Title', card_theme: 'Card', chat_flair: 'Chat', entrance: 'Entrance', card_sleeve: 'GODO! sleeve', badges: 'Badges' },
        empty: { title: 'No titles yet.', card_theme: 'No card themes yet.', chat_flair: 'No chat effects yet.', entrance: 'No entrances yet.', card_sleeve: 'No sleeves yet: at the table you have the classic GODO! back.' },
        names: (n) => `${n}/${NAMES_MAX} next to your name`, site: (n) => `${n}/${SITE_MAX} across the site`,
        globeOn: 'Also across the site (chat, leaderboards, user card): click to remove', globeOff: 'Show across the site too', siteFull: `Across the site you can show up to ${SITE_MAX}.`,
        namesFull: `Up to ${NAMES_MAX} badges next to your name.`, noBadges: 'You have no badges yet: earn achievements or get them in the Shop.',
        drag: 'Drag to reorder',
        looks: 'Saved looks', looksEmpty: 'Save the look you have saved now to put it back on in one click.', wear: 'Wear', rename: 'Rename', del: 'Delete', sure: 'Sure?',
        savePh: 'Look name', saveLook: 'Save this look', saveFirst: 'Save your profile first: a look stores what is saved.', saved: 'Look saved',
        sets: 'Complete Sets', equipSet: 'Wear the whole Set', wearing: 'Wearing', worn: 'In the preview: press Save to keep it.', skipped: (n) => `${n} pieces you no longer have were skipped.`,
        network: 'No connection: try again.', error: 'Something went wrong',
    } : {
        shop: 'Dallo Shop Godos', more: 'Altri nello Shop', none: 'Nessuno', moreLink: 'Altri nello Shop Godos',
        own: { name_style: (n) => `«${n}» ha i suoi colori: per cambiare colore e sfumatura scegli uno degli effetti del profilo.`, frame: () => 'Con una cornice il colore dell\'anello e il bordo non servono: tornano quando scegli un anello.' },
        slot: { frame: 'Foto', profile_fx: 'Pagina', name_style: 'Nome', title: 'Titolo', card_theme: 'Card', chat_flair: 'Chat', entrance: 'Ingresso', card_sleeve: 'Sleeve GODO!', badges: 'Badge' },
        empty: { title: 'Ancora nessun titolo.', card_theme: 'Ancora nessun tema della card.', chat_flair: 'Ancora nessun effetto chat.', entrance: 'Ancora nessun ingresso.', card_sleeve: 'Ancora nessuna sleeve: al tavolo hai il retro classico GODO!.' },
        names: (n) => `${n}/${NAMES_MAX} accanto al nome`, site: (n) => `${n}/${SITE_MAX} nel resto del sito`,
        globeOn: 'Anche nel resto del sito (chat, classifiche, scheda utente): clicca per toglierlo', globeOff: 'Mostralo anche nel resto del sito', siteFull: `Nel resto del sito se ne possono mostrare al massimo ${SITE_MAX}.`,
        namesFull: `Al massimo ${NAMES_MAX} badge accanto al nome.`, noBadges: 'Non hai ancora badge: si ottengono con gli achievement o nello Shop.',
        drag: 'Trascina per riordinare',
        looks: 'Look salvati', looksEmpty: 'Salva il look che hai salvato adesso per rimetterlo con un clic.', wear: 'Indossa', rename: 'Rinomina', del: 'Elimina', sure: 'Sicuro?',
        savePh: 'Nome del look', saveLook: 'Salva questo look', saveFirst: 'Prima premi Salva: un look conserva quello che è salvato.', saved: 'Look salvato',
        sets: 'Set completi', equipSet: 'Indossa tutto il Set', wearing: 'Addosso', worn: 'Nell\'anteprima: premi Salva per tenerlo.', skipped: (n) => `Saltati ${n} pezzi che non hai più.`,
        network: 'Nessuna connessione: riprova.', error: 'Qualcosa è andato storto',
    };
    const ICONS = { frame: 'fa-regular fa-circle', profile_fx: 'fa-solid fa-wand-magic-sparkles', name_style: 'fa-solid fa-font', title: 'fa-solid fa-tag',
        card_theme: 'fa-regular fa-id-card', chat_flair: 'fa-regular fa-message', entrance: 'fa-solid fa-door-open', card_sleeve: 'fa-solid fa-clone', badges: 'fa-solid fa-certificate' };
    const GROUP = { frame: 'grp-ring', profile_fx: 'grp-page-effect', name_style: 'grp-name', title: 'grp-cosm-title', card_theme: 'grp-cosm-card',
        chat_flair: 'grp-cosm-chat', entrance: 'grp-cosm-entrance', card_sleeve: 'grp-cosm-sleeve', badges: 'grp-cosm-badges' };
    // Le griglie gratuite che dividono il posto con lo Shop.
    const FREE = { name_style: '.pe-name-effects', frame: '.pe-ring-choices', profile_fx: '#grp-page-effect .pe-fx-choices' };
    const COLS = { name_style: 5, frame: 4, profile_fx: 3, title: 2, card_theme: 3, chat_flair: 2, entrance: 3, card_sleeve: 4 };
    // GODO!: la casella delle sleeve c'e' solo se lo slot e' attivo sul server (migrazione delle sleeve).
    const SLOT_LIST = ['name_style', 'frame', 'profile_fx', 'title', 'card_theme', 'chat_flair', 'entrance'].concat(document.querySelector('[data-cosm-grid="card_sleeve"]') ? ['card_sleeve'] : []);

    const toast = (text, isError) => window.PE?.toast?.(text, { type: isError ? 'error' : 'success' });
    const cardScope = $('#peCosmCardScope');
    const cardAll = cardScope && cardScope.querySelector('.pe-switch-input');
    const changed = () => window.PE?.changed?.({ structural: true });
    const avatar = () => (S.me && (S.me.avatar_s || S.me.avatar)) || '';

    /* ── Lo stato dei tre campi nascosti ─────────────────────────────── */
    const parse = (input, fallback) => { try { const v = JSON.parse(input.value || ''); return v ?? fallback; } catch (e) { return fallback; } };
    const read = () => ({ slots: parse(inSlots, {}) || {}, names: parse(inNames, []) || [], site: parse(inSite, []) || [] });
    function write(st) {
        st.site = st.site.filter((r) => st.names.includes(r)).slice(0, SITE_MAX);
        inSlots.value = JSON.stringify(st.slots);
        inNames.value = JSON.stringify(st.names);
        inSite.value = JSON.stringify(st.site);
    }
    function stage(mutate) {
        const st = read();
        mutate(st);
        write(st);
        render();
        changed();
    }

    /* ── Anteprime piccole (come nel guardaroba dello Shop) ──────────── */
    /** La card in miniatura: `cls` chiude l'attributo class e porta gli altri. */
    const mini = (cls, layer) => `<span class="pe-cosm-mini${cls}>${layer}<span class="pe-cosm-mini-av">${C.avatar(avatar(), 24, null, { lod: 's' })}</span><span class="pe-cosm-mini-txt"><b></b><b></b></span></span>`;
    const chat = (attrs) => `<span class="pe-cosm-chat"${attrs}><span class="cosm-fl-avatar">${C.avatar(avatar(), 24, null, { lod: 's' })}</span><span class="cosm-fl-bubble">${lang === 'en' ? 'hi everyone' : 'ciao a tutti'}</span></span>`;
    // Quello che serve ai motori di effetti e ingressi (fx.js, entrance.js): misura e tinta.
    const engineData = (p) => `${p.t === 'su_misura' && p.d ? ` data-fxd="${esc(JSON.stringify(p.d))}"` : ''}${p.h ? ` data-tint="${esc(p.h)}"` : ''}`;

    /** Com'e' un posto vuoto: la scelta gratuita vera, oppure la cosa senza niente addosso. */
    function bare(slot) {
        const on = FREE[slot] && $(`${FREE[slot]} input:checked`)?.closest('.pe-choice')?.querySelector('.pe-choice-art');
        if (slot === 'frame' && on) {
            const from = $('#peRingPicker');
            return `<span class="pe-ring-picker" data-avatar-shape="${esc(from.dataset.avatarShape)}" data-avatar-border="${esc(from.dataset.avatarBorder)}" style="${esc(from.getAttribute('style') || '')}">${on.innerHTML}</span>`;
        }
        if (slot === 'name_style' && on) return `<span class="pe-name-effects" style="${esc($('#peNameFx')?.getAttribute('style') || '')}">${on.innerHTML}</span>`;
        if (slot === 'profile_fx' && on) {
            const effect = $('.pe-fx-art', on)?.dataset.pageFx || 'none';
            return `<span class="pe-fx-picker" style="${esc($('#grp-page-effect .pe-fx-picker').getAttribute('style') || '')}"><span class="pe-fx-choices"><span class="pe-fx-art" data-page-fx="${esc(effect)}"></span></span></span>`;
        }
        switch (slot) {
            case 'title': return '<span class="pe-cosm-none"><i class="fa-solid fa-plus" aria-hidden="true"></i></span>';
            case 'card_theme': return mini('"', '');
            case 'chat_flair': return chat('');
            case 'entrance': return `<span class="pe-cosm-stage is-bare">${mini('"', '')}</span>`;
            case 'card_sleeve': return `<span class="pe-cosm-sleeve">${C.sleeveCard(null)}</span>`;
            default: return `<i class="${ICONS[slot]} cw-ico is-empty" aria-hidden="true"></i>`;
        }
    }

    // I motori degli effetti pesano: si prendono solo quando si apre «Cosmetici».
    let engines = null;
    const loadEngines = () => (engines ||= Promise.all((cfg.engines || []).map((src) => new Promise((done) => {
        const el = document.createElement('script');
        el.src = src;
        el.onload = el.onerror = done;
        document.head.append(el);
    }))));
    const designOf = (el) => { try { return el.dataset.fxd ? JSON.parse(el.dataset.fxd) : null; } catch (e) { return null; } };
    const still = (canvas) => window.CripsumFx?.mount(canvas, canvas.dataset.cosmStill, { seed: +canvas.dataset.seed || 7, still: 4, density: .7 });
    const seen = 'IntersectionObserver' in window ? new IntersectionObserver((entries) => entries.forEach((entry) => {
        if (!entry.isIntersecting) return;
        seen.unobserve(entry.target);
        loadEngines().then(() => { if (entry.target.isConnected) still(entry.target); });
    }), { rootMargin: '160px' }) : null;
    const wake = (host) => {
        $$('canvas[data-cosm-still]', host).forEach((canvas) => seen?.observe(canvas));
        $$('.pe-fx-art', host).forEach((art) => window.PE?.watchFx?.(art));
    };

    // Fermi finche' non ci si passa sopra: l'effetto riparte, l'ingresso si vede.
    let moving = null;
    const rest = () => {
        if (!moving) return;
        if (moving.canvas) { if (moving.canvas.isConnected) still(moving.canvas); else moving.handle?.destroy(); }
        else moving.handle?.cleanup();
        moving = null;
    };
    const move = (tileEl) => {
        const canvas = tileEl?.querySelector('canvas[data-cosm-still]');
        const stageEl = tileEl?.querySelector('[data-cosm-enter]');
        if (!canvas && !stageEl) return;
        loadEngines().then(() => {
            if (hovered !== tileEl) return;
            if (canvas && window.CripsumFx) moving = { canvas, handle: window.CripsumFx.mount(canvas, canvas.dataset.cosmStill, { seed: +canvas.dataset.seed || 7, density: .7 }) };
            if (stageEl && window.CripsumEntrance) {
                const card = stageEl.querySelector('.pe-cosm-mini');
                window.CripsumEntrance.ready().then(() => {
                    if (hovered !== tileEl) return;
                    moving = { handle: window.CripsumEntrance.play(stageEl.dataset.cosmEnter, { host: stageEl, card, avatar: card.querySelector('.cosm-av'), lang, design: designOf(stageEl), tint: stageEl.dataset.tint || '' }) };
                });
            }
        });
    };
    let hovered = null;
    const hover = (event) => {
        const tileEl = event.target.closest?.('.pe-cosm-tile, .cw-slot') || null;
        if (tileEl === hovered) return;
        hovered = tileEl;
        rest();
        move(tileEl);
    };
    document.addEventListener('pointerover', hover);
    document.addEventListener('focusin', hover);

    function art(it) {
        const p = window.CripsumTryOn ? window.CripsumTryOn.piece(it) : { i: it.id, t: it.template, r: it.rarity };
        switch (it.slot) {
            case 'frame': return `<span class="pe-cosm-art-frame">${C.avatar(avatar(), 44, p, { lod: 'm' })}</span>`;
            case 'name_style': return `<span class="pe-name-art">${C.name('Aa', p)}</span>`;
            case 'title': return C.title(p, lang, { small: true });
            case 'card_theme': return mini(` cosm-k"${C.cardAttrs(p, true)}`, C.cardLayer(p, false));
            case 'card_sleeve': return `<span class="pe-cosm-sleeve">${C.sleeveCard(p)}</span>`;
            case 'chat_flair': return chat(C.flairAttrs(p));
            case 'profile_fx': return `<span class="pe-cosm-stage"><canvas data-cosm-still="${esc(p.t)}"${engineData(p)} data-seed="${it.id % 97}"></canvas></span>`;
            case 'entrance': return `<span class="pe-cosm-stage" data-cosm-enter="${esc(p.t)}"${engineData(p)}>${mini('"', '')}<i class="fa-solid fa-play pe-cosm-play" aria-hidden="true"></i></span>`;
            default: return `<span class="pe-cosm-fxart"><i class="${ICONS[it.slot] || 'fa-solid fa-star'}" aria-hidden="true"></i></span>`;
        }
    }
    const owned = (slot) => items.filter((i) => i.owned && i.slot === slot).sort((a, b) => (RANK[b.rarity] - RANK[a.rarity]) || a.name.localeCompare(b.name));
    const tile = (attrs, on, artHtml, label, rarity) => `<label class="pe-choice pe-cosm-tile"${rarity ? ` data-r="${esc(rarity)}"` : ''} ${attrs}>
        <input type="radio" tabindex="0"${on ? ' checked' : ''}><span class="pe-choice-body"><span class="pe-choice-art" aria-hidden="true">${artHtml}</span>
        <span class="pe-choice-label">${esc(label)}</span></span>${rarity ? '<i class="pe-cosm-dot" aria-hidden="true"></i>' : ''}</label>`;
    const moreTile = (slot) => tile(`data-cosm-shop="${slot}"`, false, '<i class="fa-solid fa-store" aria-hidden="true"></i>', L.more, null).replace('pe-cosm-tile', 'pe-cosm-tile pe-cosm-more');
    const shopUrl = (slot) => cfg.shop + (slot ? '#catalogo-' + encodeURIComponent(slot) : '');

    /* ── Le griglie dello Shop ───────────────────────────────────────── */
    function drawGrid(slot, st) {
        const host = $(`[data-cosm-grid="${slot}"]`);
        if (!host) return;
        const list = owned(slot);
        const current = st.slots[slot] || null;
        const merged = !!FREE[slot];
        if (light) { host.hidden = true; return; }
        host.hidden = false;
        // Stessi pezzi di prima: cambia solo quale e' scelto, i disegni restano.
        const sign = `${avatar()}|${list.map((it) => it.id).join()}`;
        if (list.length && host.dataset.sign === sign) {
            $$('[data-cosm-pick]', host).forEach((el) => { el.querySelector('input').checked = (+el.dataset.cosmPick || null) === current; });
            return;
        }
        host.dataset.sign = sign;
        if (!list.length) {
            host.innerHTML = merged
                ? `<p class="pe-cosm-morelink"><a href="${esc(shopUrl(slot))}" target="_blank" rel="noopener"><i class="fa-solid fa-store" aria-hidden="true"></i>${esc(L.moreLink)}</a></p>`
                : `<div class="pe-tiles" style="--pe-cols: ${COLS[slot]}">${tile('data-cosm-pick="0"', true, '<i class="fa-solid fa-ban" aria-hidden="true"></i>', L.none, null)}${moreTile(slot)}</div><p class="pe-help">${esc(L.empty[slot] || '')}</p>`;
            return;
        }
        const tiles = list.map((it) => tile(`data-cosm-pick="${it.id}"`, current === it.id, art(it), it.name, it.rarity)).join('');
        const none = merged ? '' : tile('data-cosm-pick="0"', !current, '<i class="fa-solid fa-ban" aria-hidden="true"></i>', L.none, null);
        host.innerHTML = `${merged ? `<div class="pe-cosm-sub">${esc(L.shop)}</div>` : ''}<div class="pe-tiles${slot === 'title' ? ' pe-cosm-titles' : ''}" style="--pe-cols: ${COLS[slot]}">${none}${tiles}${moreTile(slot)}</div>`;
        wake(host);
    }

    // Il posto condiviso: con un pezzo dello Shop la griglia gratuita resta
    // com'e' (il suo campo non cambia) ma non risulta scelta, e i comandi che
    // valgono solo per i gratuiti si nascondono.
    function drawShared(slot, st) {
        const free = $(FREE[slot]);
        const it = st.slots[slot] ? byId[st.slots[slot]] : null;
        if (free) free.classList.toggle('pe-cosm-over', !!it);
        $$(`[data-cosm-free="${slot}"]`).forEach((el) => { el.hidden = !!it; });
        const own = $(`[data-cosm-own="${slot}"]`);
        if (own) {
            own.hidden = !it || !L.own[slot];
            if (it && L.own[slot]) own.querySelector('span').textContent = L.own[slot](it.name);
        }
        if (slot === 'name_style') {
            const box = $('#peNamePreview');
            const sample = box && box.querySelector('.pe-name-sample:not(.pe-cosm-namepv)');
            let pv = box && box.querySelector('.pe-cosm-namepv');
            if (box && it) {
                if (!pv) { pv = document.createElement('span'); pv.className = 'pe-name-sample pe-cosm-namepv'; box.appendChild(pv); }
                pv.innerHTML = C.name(cfg.display || (S.me && S.me.name) || 'Aa', window.CripsumTryOn ? window.CripsumTryOn.piece(it) : null);
                pv.hidden = false;
                if (sample) sample.hidden = true;
            } else if (box) {
                if (pv) pv.hidden = true;
                if (sample) sample.hidden = false;
            }
        }
    }

    /* ── Addosso ──────────────────────────────────────────────────────── */
    function freeLabel(slot) {
        const free = $(FREE[slot]);
        const on = free && free.querySelector('input:checked');
        return on ? (on.closest('.pe-choice')?.querySelector('.pe-choice-label')?.textContent || '').trim() : '';
    }
    function drawWorn(st) {
        const host = $('#peCosmWorn');
        if (!host) return;
        const cells = SLOT_LIST.map((slot) => {
            const it = st.slots[slot] ? byId[st.slots[slot]] : null;
            const prev = it ? art(it) : bare(slot);
            const val = it ? it.name : (FREE[slot] ? (freeLabel(slot) || L.none) : L.none);
            return `<button type="button" class="cw-slot" data-cosm-go="${slot}"><span class="cw-slot-prev">${prev}</span><span class="cw-slot-label">${esc(L.slot[slot])}</span><span class="cw-slot-val">${esc(val)}</span></button>`;
        }).join('');
        const badges = st.names.map((ref) => (S.badges || []).find((b) => b.ref === ref)).filter(Boolean);
        const bprev = badges.length ? C.badges(badges.slice(0, 3).map((b) => ({ it: b.it, en: b.en, img: b.img, ic: b.icon, c: b.color })), lang) : `<i class="${ICONS.badges} cw-ico is-empty" aria-hidden="true"></i>`;
        host.innerHTML = `<div class="cw"><div class="cw-slots">${cells}<button type="button" class="cw-slot" data-cosm-go="badges"><span class="cw-slot-prev">${bprev}</span><span class="cw-slot-label">${esc(L.slot.badges)}</span><span class="cw-slot-val">${badges.length}/${NAMES_MAX}</span></button></div></div>`;
        wake(host);
    }

    /* ── Badge accanto al nome ───────────────────────────────────────── */
    let sortable = null;
    function drawBadges(st) {
        const host = $('#peCosmBadges');
        if (!host) return;
        const all = S.badges || [];
        if (!all.length) { host.innerHTML = `<p class="pe-help">${esc(L.noBadges)}</p>`; return; }
        const chosen = st.names.map((ref) => all.find((b) => b.ref === ref)).filter(Boolean);
        const rest = all.filter((b) => !st.names.includes(b.ref));
        const row = (b, on) => {
            const pic = b.img ? `<img src="${esc(b.img)}" alt="">` : `<i class="${esc(b.icon || 'fa-solid fa-medal')}" style="color:${esc(b.color || 'var(--pe-accent)')}" aria-hidden="true"></i>`;
            const site = st.site.includes(b.ref);
            return `<div class="pe-badge pe-cosm-badge${on ? ' is-selected' : ''}" data-cosm-badge="${esc(b.ref)}">
                <span class="pe-drag"${on ? ` title="${esc(L.drag)}"` : ' aria-hidden="true"'}><i class="fa-solid fa-grip-vertical" aria-hidden="true"></i></span>
                <input type="checkbox" data-cosm-name="${esc(b.ref)}"${on ? ' checked' : ''} aria-label="${esc(b.name || b.it)}">
                <span class="pe-badge-art">${pic}</span><span class="pe-badge-name">${esc(lang === 'en' ? (b.en || b.it) : (b.it || b.en))}</span>
                ${on ? `<button type="button" class="pe-cosm-globe${site ? ' is-on' : ''}" data-cosm-site="${esc(b.ref)}" aria-pressed="${site}" title="${esc(site ? L.globeOn : L.globeOff)}" aria-label="${esc(site ? L.globeOn : L.globeOff)}"><i class="fa-solid fa-earth-europe" aria-hidden="true"></i></button>` : ''}
            </div>`;
        };
        host.innerHTML = `<p class="pe-help pe-cosm-counts"><span>${esc(L.names(chosen.length))}</span><span><i class="fa-solid fa-earth-europe" aria-hidden="true"></i> ${esc(L.site(st.site.length))}</span></p>
            <div class="pe-badge-list pe-cosm-badge-list">${chosen.map((b) => row(b, true)).join('')}${rest.map((b) => row(b, false)).join('')}</div>`;
        if (window.Sortable) {
            sortable?.destroy?.();
            sortable = window.Sortable.create(host.querySelector('.pe-cosm-badge-list'), {
                handle: '.is-selected .pe-drag', draggable: '.is-selected', animation: 180, ghostClass: 'is-ghost',
                onEnd: () => stage((s) => { s.names = $$('.pe-cosm-badge.is-selected', host).map((el) => el.dataset.cosmBadge); }),
            });
        }
    }

    /* ── Look salvati e Set completi ─────────────────────────────────── */
    let deleting = null;
    let renaming = null;
    const same = (a, b) => JSON.stringify(a) === JSON.stringify(b);
    function publishedNow(st) {
        const lo = S.loadout || {};
        const slots = Object.fromEntries(Object.keys(st.slots).map((k) => [k, (lo.slots || {})[k] || null]));
        const cur = Object.fromEntries(Object.keys(st.slots).map((k) => [k, st.slots[k] || null]));
        // Dove va il tema conta solo se un tema c'e'.
        const scope = !cardAll || !cur.card_theme || cardAll.checked === !!lo.card_all;
        return same(slots, cur) && scope && (!lo.badges_set || same(lo.badges || [], st.names));
    }
    function drawLooks(st) {
        const host = $('#peCosmLooks');
        if (!host) return;
        const presets = S.presets || [];
        const rows = presets.map((p) => {
            const n = Object.values(p.slots || {}).filter(Boolean).length + (p.badges || []).length;
            if (renaming === p.id) {
                return `<li class="cw-preset"><div class="cw-rename"><input class="nx-input" data-cosm-rename-in="${p.id}" maxlength="40" value="${esc(p.name)}" aria-label="${esc(L.rename)}"><button type="button" class="pe-btn pe-btn-secondary" data-cosm-rename="${p.id}"><i class="fa-solid fa-check" aria-hidden="true"></i></button></div></li>`;
            }
            return `<li class="cw-preset"><div><b>${esc(p.name)}</b><small>${n}</small></div>
                <span class="cw-preset-act"><button type="button" class="pe-btn pe-btn-secondary" data-cosm-wear="${p.id}">${esc(L.wear)}</button>
                <button type="button" class="pe-icon-btn" data-cosm-ren="${p.id}" aria-label="${esc(L.rename)}" title="${esc(L.rename)}"><i class="fa-solid fa-pen" aria-hidden="true"></i></button>
                <button type="button" class="pe-icon-btn${deleting === p.id ? ' is-danger' : ''}" data-cosm-del="${p.id}" aria-label="${esc(deleting === p.id ? L.sure : L.del)}" title="${esc(deleting === p.id ? L.sure : L.del)}">${deleting === p.id ? esc(L.sure) : '<i class="fa-solid fa-trash" aria-hidden="true"></i>'}</button></span></li>`;
        }).join('');
        const canSave = presets.length < (S.presets_max || 10);
        const fresh = publishedNow(st);
        const done = (S.sets || []).filter((s) => s.pieces && s.pieces.length && s.owned_count >= s.pieces.length);
        const sets = done.map((s) => {
            const on = s.pieces.every((id) => byId[id] && st.slots[byId[id].slot] === id);
            return `<li>${C.emblem(s.emblem)}<b>${esc(s.name)}</b><button type="button" class="pe-btn ${on ? 'pe-btn-ghost' : 'pe-btn-secondary'}" data-cosm-set="${s.id}"${on ? ' disabled' : ''}>${esc(on ? L.wearing : L.equipSet)}</button></li>`;
        }).join('');
        host.innerHTML = `<div class="cw">${rows ? `<ul class="cw-presets">${rows}</ul>` : `<p class="pe-help">${esc(L.looksEmpty)}</p>`}
            ${canSave ? `<div class="cw-save pe-cosm-save"><input class="nx-input" data-cosm-save-in maxlength="40" placeholder="${esc(L.savePh)}" aria-label="${esc(L.savePh)}"${fresh ? '' : ' disabled'}>
            <button type="button" class="pe-btn pe-btn-secondary" data-cosm-save${fresh ? '' : ' disabled'}><i class="fa-regular fa-bookmark" aria-hidden="true"></i><span>${esc(L.saveLook)}</span></button></div>
            ${fresh ? '' : `<p class="pe-help">${esc(L.saveFirst)}</p>`}` : ''}
            ${sets ? `<div class="cw-side-block"><div class="cw-pick-head"><h3>${esc(L.sets)}</h3><small>${done.length}</small></div><ul class="cw-sets">${sets}</ul></div>` : ''}</div>`;
    }

    async function api(url, body) {
        try {
            const res = await fetch(url, {
                method: 'POST', credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-Token': csrf },
                body: JSON.stringify(Object.assign({ lang }, body)),
            });
            const data = await res.json().catch(() => ({}));
            if (!res.ok || data.ok === false) { toast(data.error || L.error, true); return null; }
            return data;
        } catch (e) {
            toast(L.network, true);
            return null;
        }
    }

    /* ── Note in Aspetto, «Riproduci» ────────────────────────────────── */
    function drawNotes(st) {
        $$('[data-cosm-note]').forEach((note) => { note.hidden = !st.slots[note.dataset.cosmNote]; });
        const replay = $('#peCosmReplay');
        if (replay) replay.hidden = !st.slots.entrance;
        if (cardScope) cardScope.hidden = light || !st.slots.card_theme;
    }

    function render() {
        const st = read();
        SLOT_LIST.forEach((slot) => drawGrid(slot, st));
        Object.keys(FREE).forEach((slot) => drawShared(slot, st));
        drawWorn(st);
        drawBadges(st);
        drawLooks(st);
        drawNotes(st);
    }

    /* ── Clic ─────────────────────────────────────────────────────────── */
    document.addEventListener('click', (event) => {
        const t = event.target;
        // Un gratuito nel posto condiviso toglie il pezzo dello Shop (il campo del gratuito lo gestisce l'editor).
        for (const [slot, sel] of Object.entries(FREE)) {
            if (t.closest(`${sel} .pe-choice`) && read().slots[slot]) { stage((s) => { s.slots[slot] = null; }); return; }
        }
        const pick = t.closest('[data-cosm-pick]');
        if (pick) {
            event.preventDefault();
            const slot = pick.closest('[data-cosm-grid]')?.dataset.cosmGrid;
            const id = +pick.dataset.cosmPick || null;
            if (!slot || read().slots[slot] === id) return;
            stage((s) => { s.slots[slot] = id; });
            return;
        }
        const shop = t.closest('[data-cosm-shop]');
        if (shop) { event.preventDefault(); window.open(shopUrl(shop.dataset.cosmShop), '_blank', 'noopener'); return; }
        const go = t.closest('[data-cosm-go]');
        if (go) {
            const el = document.getElementById(GROUP[go.dataset.cosmGo]);
            if (el) { if (window.PE?.reveal) window.PE.reveal(el); else el.scrollIntoView({ behavior: 'smooth', block: 'start' }); }
            return;
        }
        const off = t.closest('[data-cosm-off]');
        if (off) { stage((s) => { s.slots[off.dataset.cosmOff] = null; }); return; }
        const name = t.closest('[data-cosm-name]');
        if (name) {
            const ref = name.dataset.cosmName;
            const st = read();
            if (name.checked && !st.names.includes(ref) && st.names.length >= NAMES_MAX) { name.checked = false; toast(L.namesFull, true); return; }
            stage((s) => { s.names = name.checked ? s.names.concat(ref) : s.names.filter((r) => r !== ref); });
            return;
        }
        const globe = t.closest('[data-cosm-site]');
        if (globe) {
            const ref = globe.dataset.cosmSite;
            const st = read();
            if (!st.site.includes(ref) && st.site.length >= SITE_MAX) { toast(L.siteFull, true); return; }
            stage((s) => { s.site = s.site.includes(ref) ? s.site.filter((r) => r !== ref) : s.site.concat(ref); });
            return;
        }
        if (t.closest('#peCosmReplay')) {
            try { document.getElementById('profilePreviewIframe')?.contentWindow?.CripsumCosmProfile?.replay(); } catch (e) { /* anteprima non pronta */ }
            return;
        }
        const set = t.closest('[data-cosm-set]');
        if (set) {
            const s0 = (S.sets || []).find((s) => s.id === +set.dataset.cosmSet);
            if (s0) { stage((s) => { s0.pieces.forEach((id) => { if (byId[id]) s.slots[byId[id].slot] = id; }); }); toast(L.worn, false); }
            return;
        }
        const wear = t.closest('[data-cosm-wear]');
        if (wear) {
            const p = (S.presets || []).find((x) => x.id === +wear.dataset.cosmWear);
            if (!p) return;
            let skipped = 0;
            stage((s) => {
                Object.keys(s.slots).forEach((k) => { s.slots[k] = null; });
                Object.entries(p.slots || {}).forEach(([slot, id]) => { if (byId[id] && byId[id].owned && byId[id].slot === slot) s.slots[slot] = id; else skipped++; });
                if (cardAll && typeof p.card_all === 'boolean') cardAll.checked = p.card_all;
                if (p.badges_set) {
                    const mine = new Set((S.badges || []).map((b) => b.ref));
                    s.names = (p.badges || []).filter((r) => mine.has(r) || !++skipped);
                    if (Array.isArray(p.site)) s.site = p.site.filter((r) => s.names.includes(r));
                }
            });
            toast(skipped ? L.skipped(skipped) : L.worn, false);
            return;
        }
        const ren = t.closest('[data-cosm-ren]');
        if (ren) { renaming = +ren.dataset.cosmRen; deleting = null; drawLooks(read()); $('[data-cosm-rename-in]')?.focus(); return; }
        const ok = t.closest('[data-cosm-rename]');
        if (ok) { renameLook(+ok.dataset.cosmRename); return; }
        const del = t.closest('[data-cosm-del]');
        if (del) {
            const id = +del.dataset.cosmDel;
            if (deleting !== id) { deleting = id; drawLooks(read()); return; }
            deleting = null;
            api('/api/cosmetics/preset.php', { action: 'delete', id }).then((d) => { if (d) { S.presets = d.presets; drawLooks(read()); } });
            return;
        }
        if (t.closest('[data-cosm-save]')) saveLook();
    });

    async function saveLook() {
        const input = $('[data-cosm-save-in]');
        const name = (input?.value || '').trim();
        if (!name) { input?.focus(); return; }
        const d = await api('/api/cosmetics/preset.php', { action: 'create', name });
        if (d) { S.presets = d.presets; drawLooks(read()); toast(L.saved, false); }
    }
    async function renameLook(id) {
        const name = ($(`[data-cosm-rename-in="${id}"]`)?.value || '').trim();
        renaming = null;
        if (!name) { drawLooks(read()); return; }
        const d = await api('/api/cosmetics/preset.php', { action: 'rename', id, name });
        if (d) S.presets = d.presets;
        drawLooks(read());
    }
    // Invio nei campi dei look: dentro il form dell'editor non deve partire «Salva».
    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Enter') return;
        if (event.target.matches?.('[data-cosm-save-in]')) { event.preventDefault(); saveLook(); }
        const ren = event.target.closest?.('[data-cosm-rename-in]');
        if (ren) { event.preventDefault(); renameLook(+ren.dataset.cosmRenameIn); }
    });

    // Un effetto gratuito cambiato dall'editor: «Addosso» ne mostra il nome.
    document.addEventListener('change', (event) => {
        if (event.target.closest?.('#grp-name, #grp-ring, #grp-page-effect')) drawWorn(read());
        if (cardAll && event.target === cardAll) drawLooks(read()); // «Salva questo look» vuole il profilo salvato
    });

    // Dopo «Salva»: il look salvato diventa quello di riferimento (look salvati, avvisi).
    document.addEventListener('pe:saved', (event) => {
        const d = event.detail || {};
        if (d.cosm) S.loadout = d.cosm;
        if (d.cosm_warning) toast(d.cosm_warning, true);
        render();
    });

    // Annulla/ripeti riscrivono i campi nascosti: l'editor chiama PE.cosm.sync().
    window.PE = window.PE || {};
    window.PE.cosm = { sync: render };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', render); else render();
})();
