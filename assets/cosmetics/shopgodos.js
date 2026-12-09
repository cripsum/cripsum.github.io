/* Shop Godos — la pagina /it/shop (includes/cosmetics/pages/shop.php).
 *
 * Schede Vetrina, Catalogo, Set e Godo Shards (il guardaroba sta nell'editor del profilo, sezione Cosmetici)
 * (quella di sempre, la guida assets/shop/shards-shop.js). Lo stato arriva
 * gia' nell'HTML (#sgState, lo stesso di api/cosmetics/state.php) e si
 * rilegge da li' dopo un acquisto e quando cambia la vetrina.
 *
 * Ogni tessera mostra il pezzo addosso a te (la tua foto, il tuo nome); un
 * clic apre la finestra del pezzo o del Set con «Prova» (CripsumTryOn) e
 * l'acquisto: conferma → POST api/cosmetics/buy.php con una chiave nuova
 * (nonce) → sblocco (CripsumReveal) → «Equipaggia subito».
 */
(function () {
    'use strict';

    const root = document.getElementById('sg');
    const stateNode = document.getElementById('sgState');
    if (!root || !stateNode || !window.CripsumCosm || !window.CripsumTryOn) return;

    const lang = document.body.dataset.lang === 'en' ? 'en' : 'it';
    const en = lang === 'en';
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const C = window.CripsumCosm;
    const Try = window.CripsumTryOn;
    const HOVER = window.matchMedia('(hover: hover)').matches;

    let S = JSON.parse(stateNode.textContent);
    const ME = S.me;

    /* ── Testi ─────────────────────────────────────────────────────────── */
    const L = en ? {
        rar: { comune: 'Common', raro: 'Rare', epico: 'Epic', leggendario: 'Legendary', mitico: 'Mythic' },
        slot: { frame: ['Frame', 'Frames'], profile_fx: ['Profile effect', 'Effects'], name_style: ['Name style', 'Names'], title: ['Title', 'Titles'], card_theme: ['Card theme', 'Cards'], chat_flair: ['Chat effect', 'Chat'], entrance: ['Entrance', 'Entrances'], card_sleeve: ['GODO! sleeve', 'Sleeves'], badge: ['Badge', 'Badges'] },
        yours: 'Yours', short: (n) => `${n} short`, deal: (p) => `Deal −${p}%`, backSoon: 'Back soon', lastTime: (d) => `last seen ${d}`, soldOut: 'Sold out', soon: 'Coming soon', ended: 'Ended', earned: 'Earned, not sold', exclusive: 'Exclusive', off: 'Not for sale',
        setOfWeek: 'Set of the week', alsoShowcase: 'Also in the showcase', limited: 'Limited edition', inShowcase: 'In the showcase this week', showcaseCount: (n) => `${n} items · back in a few weeks`,
        tryOn: 'Try on', buySet: 'Buy the Set', openSet: 'Open the Set', equipSet: 'Equip the whole Set', wearingSet: 'You are wearing it', youHave: 'You have it',
        noteHave: (h, m) => `You already have ${h} ${h === 1 ? 'piece' : 'pieces'}: you pay for the ${m} missing.`, noteBadge: (b) => `Includes the «${b}» badge and the Resonance.`, noteNone: 'Includes the Set badge and the Resonance.',
        setDone: 'Set complete', piecesOf: (h, n) => `${h}/${n}`, nowIn: 'In the showcase now',
        views: { profile: 'Profile', chat: 'Global chat', board: 'Leaderboard' },
        earnHow: 'How to get it', earnDone: 'It is yours: you earned it.',
        realTry: 'See it on my real profile', realTryNote: 'Opens in a new tab, nothing gets saved',
        close: 'Close', buy: 'Buy', equip: 'Equip', unequip: 'Take off', equipped: 'Equipped', removed: 'Taken off', confirm: 'Confirm', cancel: 'Cancel',
        spend: (n, what) => `Spend <b>${n}</b> Godos on <b>${what}</b>?`, need: (n) => `You need ${n} more Godos`, price: 'Price', setPrice: (p) => `The whole Set, −${p}%`, setYou: 'Price for you',
        stShowcase: (d) => `In the showcase until ${d}`, stAlways: 'Always on sale', stBack: 'Back soon', stLast: (d) => `last time in the showcase ${d}`, stUntil: (d) => `Only until ${d}`, stLeft: (l, t) => `${l} of ${t} left`,
        stEarned: 'Not for sale: it has to be earned', stExclusive: 'Exclusive · not for sale', stOwned: 'It is yours: change your look from the profile editor', partOf: (s) => `Part of the ${s} Set`, openIt: 'Open the Set',
        all: 'All', allRar: 'All rarities', sortRar: 'Rarest first', sortNew: 'Newest first', sortOld: 'Oldest first', sortLow: 'Price: low to high', sortHigh: 'Price: high to low', sortName: 'Name', onlyShow: 'Only in the showcase', notMine: 'Not owned', count: (n) => n === 1 ? '1 item' : `${n} items`, noMatch: 'Nothing with these filters.', filters: 'Filters', type: 'Type', rarity: 'Rarity', sort: 'Sort',
        watch: 'Watch', added: 'is now yours', setSub: (n) => `${n} pieces · Set badge included`, setDoneLabel: 'Set complete', equipNow: 'Equip now', keepLooking: 'Keep browsing', skip: 'Click to skip',
        badgeShow: 'Show next to my name', badgeHide: 'Remove from my name', badgeFull: (n) => `You already show ${n} badges next to your name: change them in the profile editor.`,
        newWeek: 'The new showcase is here', bought: 'Purchase done', network: 'Connection problem. Try again.', empty: 'The showcase is empty this week.', worn: 'You are wearing it', notMineDlg: 'Not yours yet',
        days: 'd', setCount: (n) => `Set · ${n} pieces`,
        alsoSub: 'Other Sets this week', limitedPl: 'Limited editions', limitedSub: 'Few pieces, then never again', endsIn: 'Ends in',
        stLeftB: (l, t) => `<b>${l}</b> of ${t} left`, untilDay: (d) => `until ${d}`, stOn: 'on', stOff: 'off',
        prem: (p) => `Premium discount −${p}%`, premTease: (n, p) => `With Premium it costs <b>${n}</b> (−${p}%)`, premGo: 'Discover Premium',
        color: 'Colour', colors: (n) => `${n} colours`, colorOwned: 'yours',
    } : {
        rar: { comune: 'Comune', raro: 'Raro', epico: 'Epico', leggendario: 'Leggendario', mitico: 'Mitico' },
        slot: { frame: ['Cornice', 'Cornici'], profile_fx: ['Effetto profilo', 'Effetti'], name_style: ['Stile nome', 'Nomi'], title: ['Titolo', 'Titoli'], card_theme: ['Tema card', 'Card'], chat_flair: ['Effetto chat', 'Chat'], entrance: ['Ingresso', 'Ingressi'], card_sleeve: ['Sleeve GODO!', 'Sleeve'], badge: ['Badge', 'Badge'] },
        yours: 'Tuo', short: (n) => `ti mancano ${n}`, deal: (p) => `Affare −${p}%`, backSoon: 'Torna presto', lastTime: (d) => `ultima volta il ${d}`, soldOut: 'Esaurito', soon: 'In arrivo', ended: 'Finito', earned: 'Si guadagna', exclusive: 'Esclusivo', off: 'Non in vendita',
        setOfWeek: 'Set della settimana', alsoShowcase: 'Anche in vetrina', limited: 'Edizione limitata', inShowcase: 'In vetrina questa settimana', showcaseCount: (n) => `${n} pezzi · tornano fra qualche settimana`,
        tryOn: 'Prova', buySet: 'Compra il Set', openSet: 'Apri il Set', equipSet: 'Equipaggia intero Set', wearingSet: 'Lo stai indossando', youHave: "Ce l'hai",
        noteHave: (h, m) => `Hai già ${h} ${h === 1 ? 'pezzo' : 'pezzi'}: paghi i ${m} che mancano.`, noteBadge: (b) => `Inclusi il badge «${b}» e la Risonanza.`, noteNone: 'Inclusi il badge del Set e la Risonanza.',
        setDone: 'Set completo', piecesOf: (h, n) => `${h}/${n}`, nowIn: 'In vetrina ora',
        views: { profile: 'Profilo', chat: 'Chat globale', board: 'Classifica' },
        earnHow: 'Come si ottiene', earnDone: 'È tuo: te lo sei guadagnato.',
        realTry: 'Vedilo sul mio profilo vero', realTryNote: 'Si apre in un\'altra scheda, non salva niente',
        close: 'Chiudi', buy: 'Compra', equip: 'Equipaggia', unequip: 'Togli', equipped: 'Equipaggiato', removed: 'Tolto', confirm: 'Conferma', cancel: 'Annulla',
        spend: (n, what) => `Spendi <b>${n}</b> Godos per <b>${what}</b>?`, need: (n) => `Ti mancano ${n} Godos`, price: 'Prezzo', setPrice: (p) => `Il Set completo, −${p}%`, setYou: 'Prezzo per te',
        stShowcase: (d) => `In vetrina fino a ${d}`, stAlways: 'Sempre in vendita', stBack: 'Torna presto', stLast: (d) => `ultima volta in vetrina il ${d}`, stUntil: (d) => `Solo fino al ${d}`, stLeft: (l, t) => `${l} su ${t} rimasti`,
        stEarned: 'Non si compra: si guadagna', stExclusive: 'Esclusivo · non in vendita', stOwned: 'È tuo: il look lo cambi dall\'editor del profilo', partOf: (s) => `Fa parte del Set ${s}`, openIt: 'Apri il Set',
        all: 'Tutti', allRar: 'Tutte le rarità', sortRar: 'Prima i più rari', sortNew: 'Più recenti', sortOld: 'Meno recenti', sortLow: 'Prezzo: dal più basso', sortHigh: 'Prezzo: dal più alto', sortName: 'Nome', onlyShow: 'Solo in vetrina', notMine: 'Non li ho', count: (n) => n === 1 ? '1 pezzo' : `${n} pezzi`, noMatch: 'Niente con questi filtri.', filters: 'Filtri', type: 'Tipo', rarity: 'Rarità', sort: 'Ordina',
        watch: 'Guarda', added: 'ora è tuo', setSub: (n) => `${n} pezzi · badge del Set incluso`, setDoneLabel: 'Set completo', equipNow: 'Equipaggia subito', keepLooking: 'Continua a guardare', skip: 'Clic per saltare',
        badgeShow: 'Mostralo accanto al nome', badgeHide: 'Toglilo dal nome', badgeFull: (n) => `Hai già ${n} badge accanto al nome: cambiali nell\'editor del profilo.`,
        newWeek: 'È arrivata la nuova vetrina', bought: 'Acquisto fatto', network: 'Problema di connessione. Riprova.', empty: 'Questa settimana la vetrina è vuota.', worn: 'Lo stai indossando', notMineDlg: 'Non è ancora tuo',
        days: 'g', setCount: (n) => `Set · ${n} pezzi`,
        alsoSub: 'altri Set questa settimana', limitedPl: 'Edizioni limitate', limitedSub: 'pochi pezzi, poi non tornano', endsIn: 'Finisce tra',
        stLeftB: (l, t) => `<b>${l}</b> su ${t} rimasti`, untilDay: (d) => `fino a ${d}`, stOn: 'sì', stOff: 'no',
        prem: (p) => `Sconto Premium −${p}%`, premTease: (n, p) => `Con Premium costa <b>${n}</b> (−${p}%)`, premGo: 'Scopri Premium',
        color: 'Colore', colors: (n) => `${n} colori`, colorOwned: 'tuo',
    };
    const RANK = { comune: 0, raro: 1, epico: 2, leggendario: 3, mitico: 4 };
    const SLOTS = ['frame', 'profile_fx', 'name_style', 'title', 'card_theme', 'chat_flair', 'entrance', 'card_sleeve', 'badge'];
    const ICON = { frame: 'fa-regular fa-circle', profile_fx: 'fa-solid fa-wand-magic-sparkles', name_style: 'fa-solid fa-font', title: 'fa-solid fa-tag', card_theme: 'fa-regular fa-id-card', chat_flair: 'fa-regular fa-message', entrance: 'fa-solid fa-door-open', card_sleeve: 'fa-solid fa-clone', badge: 'fa-solid fa-certificate' };

    /* ── Utilita' ──────────────────────────────────────────────────────── */
    const esc = C.esc;
    const num = (n) => { const v = Math.round(Number(n) || 0); return (v < 0 ? '-' : '') + String(Math.abs(v)).replace(/\B(?=(\d{3})+(?!\d))/g, en ? ',' : '.'); };
    const coin = (n) => `<span class="sg-coin"><img src="/img/godos.png" alt="" width="16" height="16">${num(n)}</span>`;
    const dateShort = (iso) => { const d = new Date(String(iso).length === 10 ? iso + 'T12:00:00' : iso); return isNaN(d) ? '' : d.toLocaleDateString(en ? 'en-GB' : 'it-IT', { day: 'numeric', month: 'short' }); };
    const dateLong = (ts) => new Date(ts * 1000).toLocaleDateString(en ? 'en-GB' : 'it-IT', { weekday: 'long', day: 'numeric', month: 'long' });
    const pad = (n) => String(n).padStart(2, '0');
    const clock = (sec) => { sec = Math.max(0, Math.floor(sec)); const d = Math.floor(sec / 86400); return (d ? d + L.days + ' ' : '') + `${pad(Math.floor(sec / 3600) % 24)}:${pad(Math.floor(sec / 60) % 60)}:${pad(sec % 60)}`; };
    const nonce = () => { const b = new Uint8Array(16); crypto.getRandomValues(b); return Array.from(b, (x) => x.toString(16).padStart(2, '0')).join(''); };
    // Premium (S.premium): lo sconto in piu' e' gia' dentro offer.price (includes/cosmetics/catalog.php,
    // cosm_offer_premium); qui solo il segno accanto al prezzo e, a chi non ce l'ha, quanto costerebbe.
    const floor50 = (v) => Math.max(0, Math.floor(Math.floor(v) / 50) * 50);
    const premGem = '<img src="/img/premium.svg" alt="" width="12" height="12">';
    const premChip = (o) => (o && o.premium > 0 ? `<span class="sg-prem" title="${esc(L.prem(o.premium))}">${premGem}−${o.premium}%</span>` : '');
    function premTease(o) {
        const P = S.premium || {};
        if (P.on || !(P.pct > 0) || !o || !o.buyable || !(o.price > 0)) return '';
        return `<a class="sg-prem-tease" href="/${lang}/checkout-premium" title="${esc(L.premGo)}">${premGem}<span>${L.premTease(num(floor50(o.price * (100 - P.pct) / 100)), P.pct)}</span></a>`;
    }
    // Il saldo vero sta sul body (data-user-godos): lo aggiornano anche la
    // conversione in Shards (shards-shop.js) e gli acquisti di questa pagina.
    const balance = () => Number(document.body.dataset.userGodos) || 0;

    let byId = {}, setById = {}, rotItems = [], rotSets = [], groupItems = {}, groupSets = {};
    function index() {
        byId = Object.fromEntries(S.items.map((i) => [i.id, i]));
        setById = Object.fromEntries(S.sets.map((s) => [s.id, s]));
        // Varianti di colore: i colori di un pezzo (o di un Set) insieme, nell'ordine del catalogo; group = id del principale.
        groupItems = {}; groupSets = {};
        S.items.forEach((it) => { (groupItems[it.group || it.id] ||= []).push(it); });
        S.sets.forEach((s) => { (groupSets[s.group || s.id] ||= []).push(s); });
        rotItems = S.rotation.items.map((r) => ({ item: byId[r.id], discount: r.discount })).filter((r) => r.item);
        rotSets = S.rotation.sets.map((r) => setById[r.id]).filter(Boolean).sort((a, b) => RANK[b.rarity] - RANK[a.rarity]);
    }
    index();

    async function post(url, body) {
        try {
            const res = await fetch(url, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-Token': csrf }, body: JSON.stringify(Object.assign({ lang }, body)) });
            const data = await res.json().catch(() => ({}));
            return { ok: res.ok && data.ok !== false, status: res.status, data };
        } catch (e) {
            return { ok: false, status: 0, data: { error: L.network } };
        }
    }

    const toastNode = document.getElementById('sgToast');
    let toastTimer = 0;
    function toast(text, isError) {
        toastNode.textContent = text;
        toastNode.classList.toggle('is-error', !!isError);
        toastNode.hidden = false;
        clearTimeout(toastTimer);
        toastTimer = setTimeout(() => { toastNode.hidden = true; }, isError ? 6000 : 3200);
    }

    function setBalance(godos) {
        S.balance.godos = godos;
        document.body.dataset.userGodos = String(godos);
        document.querySelectorAll('[data-shop-balance="godos"]').forEach((n) => { n.textContent = num(godos); });
        // shards-shop.js tiene il suo saldo per il convertitore: lo si avvisa.
        document.dispatchEvent(new CustomEvent('cripsum:wallet', { detail: { soldi_rimasti: godos } }));
    }

    /* ── Anteprime: il pezzo addosso a te ──────────────────────────────── */
    const fxHandles = new Map(); // contenitore → [handle]
    function trackFx(container, handle) { if (!handle) return; if (!fxHandles.has(container)) fxHandles.set(container, []); fxHandles.get(container).push(handle); }
    function clearFx(container) { (fxHandles.get(container) || []).forEach((h) => h.destroy()); fxHandles.delete(container); }

    // R8: i pezzi su misura portano la loro descrizione al canvas (data-fxd) e al pulsante dell'ingresso.
    const fxd = (p) => (p && p.t === 'su_misura' && p.d ? ` data-fxd="${esc(JSON.stringify(p.d))}"` : '');

    if (C.sleeveTilt) C.sleeveTilt(document.body); // GODO!: i ventagli delle sleeve seguono il puntatore

    function preview(it) {
        const p = Try.piece(it);
        const look = S.loadout.render || {};
        switch (it.slot) {
            case 'frame': return `<span class="sg-pv sg-pv-frame">${C.avatar(ME.avatar, 92, p, { lod: 'm' })}</span>`;
            case 'profile_fx': return `<canvas class="sg-pv-fx" data-fx="${esc(p.t)}"${fxd(p)}${p.h ? ` data-tint="${esc(p.h)}"` : ''} data-seed="${it.id % 97}" aria-hidden="true"></canvas><span class="sg-pv sg-pv-fxav">${C.avatar(ME.avatar_s, 54, look.f, { lod: 'm' })}</span>`;
            case 'name_style': return `<span class="sg-pv sg-pv-name">${C.name(ME.name, p)}</span>`;
            case 'title': return `<span class="sg-pv sg-pv-title"><span class="sg-pv-plain">${esc(ME.name)}</span>${C.title(p, lang)}</span>`;
            case 'card_theme': return `<span class="sg-pv sg-mini cosm-k"${C.cardAttrs(p, true)}>${C.cardLayer(p, false)}${C.avatar(ME.avatar_s, 40, look.f, { lod: 's' })}<b>${esc(ME.name)}</b><small>@${esc(ME.username)}</small></span>`;
            case 'chat_flair': return `<span class="sg-pv sg-pv-chat"${C.flairAttrs(p)}><span class="cosm-fl-avatar">${C.avatar(ME.avatar_s, 30, look.f, { lod: 's' })}</span><span class="sg-pv-chat-body"><span class="sg-pv-chat-who"><span class="cosm-fl-name">${esc(ME.name)}</span><span class="cosm-fl-time">${en ? 'now' : 'ora'}</span></span><span class="cosm-fl-bubble">${esc(en ? 'anyone up for a duel?' : 'qualcuno per un duello?')}</span></span></span>`;
            case 'entrance': return `<span class="sg-pv sg-mini sg-pv-ent" data-ent="${esc(p.t)}">${C.avatar(ME.avatar_s, 44, look.f, { lod: 's' })}<b>${esc(ME.name)}</b><small>@${esc(ME.username)}</small></span><button type="button" class="sg-watch" data-sg-watch="${esc(p.t)}"${p.t === 'su_misura' && p.d ? ` data-sg-watchd="${esc(JSON.stringify(p.d))}"` : ''}${p.h ? ` data-sg-watcht="${esc(p.h)}"` : ''}><i class="fa-solid fa-play" aria-hidden="true"></i> ${esc(L.watch)}</button>`;
            // GODO!: il retro delle carte, a ventaglio (si inclina col puntatore: C.sleeveTilt).
            case 'card_sleeve': return `<span class="sg-pv sg-pv-sleeve">${C.sleeveFan(p)}</span>`;
            case 'badge': {
                const art = it.badge_id && S.badge_art[it.badge_id] ? S.badge_art[it.badge_id] : null;
                return `<span class="sg-pv sg-pv-badge"${art && art.color ? ` style="--bc:${esc(art.color)}"` : ''}>${art && art.img ? `<img src="${esc(art.img)}" alt="" loading="lazy">` : `<i class="${ICON.badge}" aria-hidden="true"></i>`}</span>`;
            }
            default: return '';
        }
    }

    /* ── Varianti di colore ───────────────────────────────────────────── */
    const colorsOf = (it) => (groupItems[it.group || it.id] || [it]).filter((m) => m.offer.reason !== 'inattivo');
    const setColorsOf = (set) => (groupSets[set.group || set.id] || [set]).filter((m) => m.offer.reason !== 'inattivo');
/** Il colore del pallino: il piu' vivo della tavolozza (il primo colore e' spesso lo sfondo scuro). */
    const vivid = (list) => { let out = null, top = -1; (list || []).forEach((c) => { if (!/^#[0-9a-f]{6}$/i.test(c)) return; const [r, g, b] = [1, 3, 5].map((i) => parseInt(c.slice(i, i + 2), 16) / 255); const mx = Math.max(r, g, b), sc = (mx - Math.min(r, g, b)) * (0.35 + mx) + mx * 0.05; if (sc > top) { top = sc; out = c; } }); return out; };
    const swatch = (x) => vivid(x.palette) || '#8e8e93';
    /** I pallini dei colori sulla tessera (al massimo 7, poi «+n»). */
    function swatches(list) {
        if (list.length < 2) return '';
        const shown = list.slice(0, 7);
        return `<span class="sg-swatches" title="${esc(L.colors(list.length))}" aria-label="${esc(L.colors(list.length))}">${shown.map((m) => `<i style="--sw:${esc(swatch(m))}"${m.owned || (m.offer && !m.offer.missing?.length && m.pieces) ? ' class="is-own"' : ''}></i>`).join('')}${list.length > shown.length ? `<b>+${list.length - shown.length}</b>` : ''}</span>`;
    }
    /** La scelta del colore nella scheda: un pallino per colore, quello scelto segnato, i tuoi con la spunta. */
    function colorPicker(list, current, kind) {
        if (list.length < 2) return '';
        return `<div class="sg-colors"><small>${esc(L.color)}</small><div class="sg-colors-row" role="radiogroup" aria-label="${esc(L.color)}">${list.map((m) => {
            const own = kind === 'set' ? m.owned_count > 0 && m.owned_count === m.pieces.length : m.owned;
            return `<button type="button" class="sg-color${own ? ' is-own' : ''}" role="radio" aria-checked="${m.id === current}" data-sg-color="${kind}:${m.id}" title="${esc(m.name + (own ? ' · ' + L.colorOwned : ''))}" style="--sw:${esc(swatch(m))}"><span class="sr-only">${esc(m.name)}</span></button>`;
        }).join('')}</div></div>`;
    }

    /** Prezzo e stato in fondo alla tessera. */
    function priceLine(it, discountOverride) {
        const o = it.offer;
        if (it.owned) return `${o.buyable || o.reason === 'posseduto' ? `<span class="sg-muted">${coin(o.price)}</span>` : ''}<span class="sg-own"><i class="fa-solid fa-check" aria-hidden="true"></i> ${esc(L.yours)}</span>`;
        if (o.buyable) {
            const disc = discountOverride ?? o.discount;
            return `${disc > 0 || o.premium > 0 ? `<s class="sg-muted">${num(o.list)}</s>` : ''}${coin(o.price)}${premChip(o)}${o.price > balance() ? `<small class="sg-short">${esc(L.short(num(o.price - balance())))}</small>` : ''}`;
        }
        const earn = earnOf(it);
        const reasons = { fuori_vetrina: L.backSoon, esaurito: L.soldOut, presto: L.soon, finito: L.ended, esclusivo: earn ? L.earned : L.exclusive };
        const why = reasons[o.reason] || L.off;
        const last = o.reason === 'fuori_vetrina' && it.last_seen ? ` · ${L.lastTime(dateShort(it.last_seen))}` : earn ? ` · ${earn.short}` : '';
        return `<span class="sg-why">${o.reason === 'esclusivo' ? '<i class="fa-solid fa-lock" aria-hidden="true"></i> ' : ''}${esc(why + last)}</span>`;
    }

    function tile(it, opts = {}) {
        const deal = opts.deal ? `<span class="sg-deal">${esc(L.deal(opts.deal))}</span>` : '';
        return `<article class="sg-tile" data-r="${esc(it.rarity)}" data-slot="${esc(it.slot)}">
            <button type="button" class="sg-hit" data-sg-open="item:${it.id}" aria-label="${esc(`${it.name} · ${L.slot[it.slot][0]} · ${L.rar[it.rarity]}`)}"></button>
            ${deal}<div class="sg-tile-stage">${preview(it)}</div>
            <div class="sg-tile-info"><h3>${esc(it.name)}</h3><p class="sg-meta"><span class="sg-dot" aria-hidden="true"></span>${esc(L.slot[it.slot][0])} · ${esc(L.rar[it.rarity])}</p>${swatches(colorsOf(it))}<p class="sg-price">${priceLine(it, opts.deal)}</p></div>
        </article>`;
    }

    /* Effetti profilo nelle tessere: un fotogramma fermo quando la tessera
       arriva vicino allo schermo; si animano sotto il puntatore (computer) o
       quando la tessera e' al centro dello schermo (telefono), una alla volta. */
    const stillIO = 'IntersectionObserver' in window ? new IntersectionObserver((entries) => {
        entries.forEach((e) => {
            if (!e.isIntersecting) return;
            const c = e.target;
            stillIO.unobserve(c);
            const h = window.CripsumFx && window.CripsumFx.mount(c, c.dataset.fx, { seed: +c.dataset.seed || 7, still: 4, density: .7 });
            trackFx(c.closest('.sg-panel') || root, h);
        });
    }, { rootMargin: '300px' }) : null;
    let liveCanvas = null, liveHandle = null;
    function animateCanvas(c) {
        if (liveCanvas === c) return;
        stopLive();
        if (!window.CripsumFx) return;
        liveCanvas = c;
        liveHandle = window.CripsumFx.mount(c, c.dataset.fx, { seed: +c.dataset.seed || 7, density: .7 });
    }
    function stopLive() {
        if (!liveCanvas) return;
        if (liveHandle) liveHandle.destroy();
        if (liveCanvas.isConnected) trackFx(liveCanvas.closest('.sg-panel') || root, window.CripsumFx.mount(liveCanvas, liveCanvas.dataset.fx, { seed: +liveCanvas.dataset.seed || 7, still: 4, density: .7 }));
        liveCanvas = null; liveHandle = null;
    }
    const centerIO = !HOVER && 'IntersectionObserver' in window ? new IntersectionObserver((entries) => {
        entries.forEach((e) => { if (e.isIntersecting) animateCanvas(e.target); else if (liveCanvas === e.target) stopLive(); });
    }, { rootMargin: '-40% 0px -40% 0px' }) : null;

    function wire(container) {
        container.querySelectorAll('canvas.sg-pv-fx').forEach((c) => {
            if (stillIO) stillIO.observe(c); else trackFx(container, window.CripsumFx && window.CripsumFx.mount(c, c.dataset.fx, { seed: 7, still: 4 }));
            if (centerIO) centerIO.observe(c);
        });
        C.observe(container);
    }
    if (HOVER) {
        root.addEventListener('pointerover', (e) => { const t = e.target.closest('.sg-tile[data-slot="profile_fx"], .sg-settile'); const c = t && t.querySelector('canvas.sg-pv-fx'); if (c) animateCanvas(c); });
        root.addEventListener('pointerout', (e) => { const t = e.target.closest('.sg-tile, .sg-settile'); if (t && liveCanvas && t.contains(liveCanvas) && !t.contains(e.relatedTarget)) stopLive(); });
    }

    /* ── Vetrina ───────────────────────────────────────────────────────── */
    let stageView = null;
    const setPieces = (set) => set.pieces.map((id) => byId[id]).filter(Boolean);
    const lookWith = (items) => Try.wear(S.loadout.render || {}, items, S.sets, byId);

    function setPriceBlock(set, big) {
        const o = set.offer;
        const have = set.owned_count;
        if (!o.missing.length) return `<div class="sg-buy-price"><strong class="sg-own"><i class="fa-solid fa-check" aria-hidden="true"></i> ${esc(L.setDone)}</strong></div>`;
        const full = o.full > o.price ? `<s class="sg-muted">${num(o.full)}</s> ${o.discount > 0 ? `<span class="sg-off">−${o.discount}%</span>` : ''}${premChip(o)}` : '';
        let note = have > 0 ? L.noteHave(have, o.missing.length) + ' ' : '';
        note += L.noteNone;
        return `<div class="sg-buy-price"><p class="sg-was">${full}</p><strong class="${big ? 'sg-big' : ''}">${coin(o.price)}</strong>${big ? premTease(o) : ''}${big ? `<p class="sg-note">${esc(note)}</p>` : ''}
            ${o.buyable && o.price > balance() ? `<small class="sg-short">${esc(L.short(num(o.price - balance())))}</small>` : ''}</div>`;
    }

    function setAction(set) {
        const o = set.offer;
        if (!o.missing.length) {
            const on = S.loadout.set_id === set.id;
            return `<button type="button" class="nx-btn ${on ? 'nx-btn--soft' : 'nx-btn--primary'}" data-sg-equipset="${set.id}"${on ? ' disabled' : ''}>${esc(on ? L.wearingSet : L.equipSet)}</button>`;
        }
        return `<button type="button" class="nx-btn nx-btn--primary" data-sg-open="set:${set.id}" data-sg-buy="1"${o.buyable ? '' : ' disabled'}>${esc(L.buySet)}</button>`;
    }

    function pieceRow(it) {
        const state = it.owned ? `<span class="sg-own"><i class="fa-solid fa-check" aria-hidden="true"></i> ${esc(L.youHave)}</span>` : `<span class="sg-muted">${num(it.offer.list)}</span>`;
        return `<li><button type="button" class="sg-piece" data-sg-open="item:${it.id}"><span class="sg-piece-ico">${it.slot === 'frame' ? C.avatar(ME.avatar_s, 30, Try.piece(it), { lod: 's' }) : `<i class="${ICON[it.slot]}" aria-hidden="true"></i>`}</span>
            <span class="sg-piece-name"><b>${esc(it.name)}</b><small>${esc(L.slot[it.slot][0])}</small></span><span class="sg-rchip" data-r="${esc(it.rarity)}">${esc(L.rar[it.rarity])}</span>${state}</button></li>`;
    }

    /** Il pezzo in piccolo (tessere dei Set «Anche in vetrina»). */
    function miniPreview(it) {
        const p = Try.piece(it);
        const look = S.loadout.render || {};
        switch (it.slot) {
            case 'frame': return C.avatar(ME.avatar_s || ME.avatar, 58, p, { lod: 's' });
            case 'profile_fx': return `<canvas class="sg-pv-fx" data-fx="${esc(p.t)}"${fxd(p)} data-seed="${it.id % 97}" aria-hidden="true"></canvas>`;
            case 'name_style': return C.name(ME.name, p);
            case 'title': return C.title(p, lang, { small: true });
            case 'card_theme': return `<span class="sg-pc-card cosm-k"${C.cardAttrs(p, true)}>${C.cardLayer(p, false)}${C.avatar(ME.avatar_s || ME.avatar, 26, look.f, { lod: 's' })}</span>`;
            case 'chat_flair': return `<span class="sg-pc-chat"${C.flairAttrs(p)}><span class="cosm-fl-bubble">${esc(en ? 'hi all' : 'ciao a tutti')}</span></span>`;
            case 'entrance': return '<span class="sg-pc-ent"><i class="fa-solid fa-play" aria-hidden="true"></i></span>';
            case 'card_sleeve': return `<span class="sg-pc-sleeve">${C.sleeveCard(p)}</span>`;
            default: return `<i class="${ICON[it.slot]}" aria-hidden="true"></i>`;
        }
    }

    function miniTile(it) {
        const state = it.owned ? `<span class="sg-own"><i class="fa-solid fa-check" aria-hidden="true"></i> ${esc(L.youHave)}</span>` : `<small class="sg-pc-price">${num(it.offer.list)}</small>`;
        return `<li class="sg-pc" data-r="${esc(it.rarity)}" data-slot="${esc(it.slot)}"><button type="button" class="sg-hit" data-sg-open="item:${it.id}" aria-label="${esc(`${it.name} · ${L.slot[it.slot][0]}`)}"></button>
            <span class="sg-pc-pv">${miniPreview(it)}</span><span class="sg-pc-txt"><b>${esc(it.name)}</b><small>${esc(L.slot[it.slot][0])}</small>${state}</span></li>`;
    }

    /** Un Set «Anche in vetrina»: un piccolo palco col profilo vestito e i pezzi in tessere. */
    function setCard(set) {
        const until = S.week && S.week.ends_at_iso ? ` <span class="sg-kicker-note">${esc(L.untilDay(dateShort(S.week.ends_at_iso)))}</span>` : '';
        return `<section class="sg-also" data-r="${esc(set.rarity)}">
            <div class="sg-also-look" data-sg-look="${set.id}"></div>
            <div class="sg-also-info">
                <p class="sg-kicker">${esc(L.alsoShowcase)} <span class="sg-rchip" data-r="${esc(set.rarity)}">${esc(L.rar[set.rarity])}</span>${until}</p>
                <h2>${C.emblem(set.emblem)}${esc(set.name)}</h2>
                ${set.desc ? `<p class="sg-desc">${esc(set.desc)}</p>` : ''}
                <ul class="sg-also-pieces">${setPieces(set).map(miniTile).join('')}</ul>
                <div class="sg-buy">${setPriceBlock(set, true)}
                    <div class="sg-buy-btns"><button type="button" class="nx-btn nx-btn--outline" data-sg-open="set:${set.id}"><i class="fa-regular fa-eye" aria-hidden="true"></i> ${esc(L.tryOn)}</button>${setAction(set)}</div></div>
            </div></section>`;
    }

    /** Un'edizione limitata: il pezzo in grande, a cosa serve e una tacca per ogni pezzo. */
    function limCard(it) {
        const st = it.stock;
        const o = it.offer;
        const bar = !st ? '' : st.total > 0 && st.total <= 40
            ? `<span class="sg-seg-bar">${Array.from({ length: st.total }, (_, i) => `<i${i >= st.left ? ' class="is-sold"' : ''}></i>`).join('')}</span>`
            : `<span class="sg-seg-bar is-solid"><i style="width:${Math.round(st.left / Math.max(1, st.total) * 100)}%"></i></span>`;
        const until = o.ends_at ? `<span>${esc(L.endsIn)} <b data-sg-until="${o.ends_at}"></b></span>` : '';
        const foot = it.owned ? `<span class="sg-own"><i class="fa-solid fa-check" aria-hidden="true"></i> ${esc(L.yours)}</span>`
            : o.buyable ? `<button type="button" class="nx-btn nx-btn--primary nx-btn--sm" data-sg-open="item:${it.id}" data-sg-buy="1">${esc(L.buy)}</button>`
                : `<span class="sg-why">${esc(o.reason === 'esaurito' ? L.soldOut : o.reason === 'presto' ? L.soon : L.off)}</span>`;
        const stock = st ? `<div class="sg-seg" role="img" aria-label="${esc(L.stLeft(st.left, st.total))}">${bar}<span class="sg-seg-txt"><span>${L.stLeftB(st.left, st.total)}</span>${until}</span></div>`
            : until ? `<div class="sg-seg"><span class="sg-seg-txt">${until}</span></div>` : '';
        return `<article class="sg-limcard${o.reason === 'esaurito' ? ' is-out' : ''}" data-r="${esc(it.rarity)}" data-slot="${esc(it.slot)}">
            <button type="button" class="sg-hit" data-sg-open="item:${it.id}" aria-label="${esc(it.name)}"></button>
            <div class="sg-limcard-pv">${preview(it)}</div>
            <div class="sg-limcard-body">
                <p class="sg-kicker">${esc(L.limited)} <span class="sg-rchip" data-r="${esc(it.rarity)}">${esc(L.rar[it.rarity])}</span></p>
                <h3>${esc(it.name)}</h3><p class="sg-meta">${esc(L.slot[it.slot][0])}</p>
                ${it.desc ? `<p class="sg-desc">${esc(it.desc)}</p>` : ''}
                ${stock}
                <div class="sg-limcard-foot"><strong>${coin(o.price)}</strong>${foot}</div>
            </div></article>`;
    }

    let setViews = [];
    function renderVetrina() {
        const panel = document.getElementById('sg-vetrina');
        if (stageView) { stageView.destroy(); stageView = null; }
        setViews.forEach((v) => v && v.destroy && v.destroy());
        setViews = [];
        stopLive();
        clearFx(panel);
        const [main, ...others] = rotSets;
        if (!main && !rotItems.length) { panel.innerHTML = `<p class="sg-empty">${esc(L.empty)}</p>`; return; }

        let html = '';
        if (main) {
            html += `<section class="sg-stage" data-r="${esc(main.rarity)}" aria-labelledby="sgStageTitle">
                <div class="sg-stage-look" id="sgStageLook"></div>
                <div class="sg-stage-info">
                    <p class="sg-kicker">${esc(L.setOfWeek)} <span class="sg-rchip" data-r="${esc(main.rarity)}">${esc(L.rar[main.rarity])}</span></p>
                    <h2 id="sgStageTitle">${C.emblem(main.emblem)}${esc(main.name)}</h2>
                    <p class="sg-desc">${esc(main.desc)}</p>${swatches(setColorsOf(main))}
                    <ul class="sg-pieces">${setPieces(main).map(pieceRow).join('')}</ul>
                    <div class="sg-buy">${setPriceBlock(main, true)}
                        <div class="sg-buy-btns"><button type="button" class="nx-btn nx-btn--outline" data-sg-open="set:${main.id}"><i class="fa-regular fa-eye" aria-hidden="true"></i> ${esc(L.tryOn)}</button>${setAction(main)}</div></div>
                </div></section>`;
        }
        if (rotItems.length) {
            html += `<div class="sg-sec-head"><h2>${esc(L.inShowcase)}</h2><p>${esc(L.showcaseCount(rotItems.length))}</p></div>
                <div class="sg-grid">${rotItems.map((r) => tile(r.item, { deal: r.discount > 0 ? r.discount : 0 })).join('')}</div>`;
        }
        if (others.length) {
            html += `<div class="sg-sec-head sg-sec-gap"><h2>${esc(L.alsoShowcase)}</h2><p>${esc(L.alsoSub)}</p></div>${others.map(setCard).join('')}`;
        }
        const limited = S.items.filter((it) => it.pool === 'limitato' && it.offer.reason !== 'inattivo' && (it.offer.buyable || it.owned || it.offer.reason === 'presto' || it.offer.reason === 'esaurito'));
        if (limited.length) {
            html += `<div class="sg-sec-head sg-sec-gap"><h2>${esc(L.limitedPl)}</h2><p>${esc(L.limitedSub)}</p></div><div class="sg-limgrid">${limited.map(limCard).join('')}</div>`;
        }
        panel.innerHTML = html;

        if (main) {
            const look = document.getElementById('sgStageLook');
            stageView = Try.render(look, { view: 'profile', me: ME, look: lookWith(setPieces(main)), lang });
        }
        panel.querySelectorAll('[data-sg-look]').forEach((el) => {
            const set = others.find((x) => x.id === +el.dataset.sgLook);
            if (set) setViews.push(Try.render(el, { view: 'profile', me: ME, look: lookWith(setPieces(set)), lang }));
        });
        wire(panel);
        tickLimited();
    }

    /* ── Catalogo ──────────────────────────────────────────────────────── */
    const F = { slot: 'all', rarity: 'all', sort: 'rar', show: false, mine: false };
    const dropdowns = [];
    const closeDropdowns = (except) => dropdowns.forEach((d) => { if (d !== except) d.close(); });
    function makeDropdown(host, { label, options, value, onChange }) {
        const id = 'sgdd-' + Math.random().toString(36).slice(2, 8);
        const leadOf = (o) => (o.rarity ? `<span class="sg-dot" data-r="${esc(o.rarity)}" aria-hidden="true"></span>` : `<i class="sg-dd-ico ${esc(o.icon || 'fa-solid fa-sliders')}" aria-hidden="true"></i>`);
        host.classList.add('sg-dd');
        host.innerHTML = `<button type="button" class="sg-dd-btn" aria-haspopup="listbox" aria-expanded="false" aria-label="${esc(label)}">
                <span class="sg-dd-lead" aria-hidden="true"></span><span class="sg-dd-val" id="${id}-v"></span><i class="fa-solid fa-chevron-down sg-dd-chev" aria-hidden="true"></i>
            </button>
            <ul class="sg-dd-menu" role="listbox" tabindex="-1" aria-label="${esc(label)}">
                ${options.map((o, i) => `<li role="option" class="sg-dd-opt" data-value="${esc(o.value)}" style="--i:${i}" tabindex="-1">${leadOf(o)}<span class="sg-dd-txt">${esc(o.label)}</span><i class="fa-solid fa-check sg-dd-check" aria-hidden="true"></i></li>`).join('')}
            </ul>`;
        const btn = host.querySelector('.sg-dd-btn');
        const lead = host.querySelector('.sg-dd-lead');
        const valNode = host.querySelector('.sg-dd-val');
        const menu = host.querySelector('.sg-dd-menu');
        const opts = [...host.querySelectorAll('.sg-dd-opt')];
        let cur = value;
        const set = (v, emit) => {
            cur = v;
            const o = options.find((x) => x.value === v) || options[0];
            lead.innerHTML = leadOf(o);
            valNode.textContent = o.label;
            opts.forEach((el) => el.setAttribute('aria-selected', String(el.dataset.value === o.value)));
            if (emit) onChange(o.value);
        };
        const open = () => {
            closeDropdowns(api);
            host.classList.add('is-open');
            btn.setAttribute('aria-expanded', 'true');
            (opts.find((el) => el.dataset.value === cur) || opts[0])?.focus({ preventScroll: true });
        };
        const close = (focusBtn) => {
            if (!host.classList.contains('is-open')) return;
            host.classList.remove('is-open');
            btn.setAttribute('aria-expanded', 'false');
            if (focusBtn) btn.focus({ preventScroll: true });
        };
        const api = { host, set, open, close };
        btn.addEventListener('click', () => (host.classList.contains('is-open') ? close(false) : open()));
        btn.addEventListener('keydown', (e) => {
            if (['ArrowDown', 'ArrowUp', 'Enter', ' '].includes(e.key)) { e.preventDefault(); open(); }
        });
        menu.addEventListener('click', (e) => {
            const opt = e.target.closest('.sg-dd-opt');
            if (!opt) return;
            set(opt.dataset.value, true);
            close(true);
        });
        menu.addEventListener('keydown', (e) => {
            const idx = opts.indexOf(document.activeElement);
            if (e.key === 'ArrowDown') { e.preventDefault(); opts[Math.min(opts.length - 1, idx + 1)]?.focus(); }
            else if (e.key === 'ArrowUp') { e.preventDefault(); opts[Math.max(0, idx - 1)]?.focus(); }
            else if (e.key === 'Home') { e.preventDefault(); opts[0]?.focus(); }
            else if (e.key === 'End') { e.preventDefault(); opts[opts.length - 1]?.focus(); }
            else if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); if (idx >= 0) { set(opts[idx].dataset.value, true); close(true); } }
            else if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); close(true); }
            else if (e.key === 'Tab') close(false);
        });
        set(value, false);
        dropdowns.push(api);
        return api;
    }
    document.addEventListener('click', (e) => {
        dropdowns.forEach((d) => { if (!d.host.contains(e.target)) d.close(false); });
    });

    function inShowcase(it) { return it.offer.via === 'vetrina' || it.offer.via === 'set'; }
    function renderCatalog() {
        const panel = document.getElementById('sg-catalogo');
        if (!panel.dataset.ready) {
            panel.dataset.ready = '1';
            panel.innerHTML = `<div class="sg-filters" role="group" aria-label="${esc(L.filters)}">
                <div class="sg-chipbar" role="radiogroup" aria-label="${esc(L.type)}">${['all', ...SLOTS].map((s) => `<button type="button" class="sg-fchip" data-sg-fslot="${s}" role="radio" aria-checked="${F.slot === s}">${s === 'all' ? esc(L.all) : `<i class="${ICON[s]}" aria-hidden="true"></i>${esc(L.slot[s][1])}`}</button>`).join('')}</div>
                <div class="sg-frow">
                    <div data-sg-frar></div>
                    <div data-sg-fsort></div>
                    <label class="nx-switch"><input type="checkbox" data-sg-fshow><i></i>${esc(L.onlyShow)}</label>
                    <label class="nx-switch"><input type="checkbox" data-sg-fmine><i></i>${esc(L.notMine)}</label>
                    <span class="sg-fcount" id="sgCatCount" aria-live="polite"></span>
                </div></div><div class="sg-grid" id="sgCatGrid"></div>`;
            makeDropdown(panel.querySelector('[data-sg-frar]'), {
                label: L.rarity,
                value: F.rarity,
                options: [{ value: 'all', label: L.allRar, icon: 'fa-solid fa-layer-group' }, ...Object.keys(RANK).map((r) => ({ value: r, label: L.rar[r], rarity: r }))],
                onChange: (v) => { F.rarity = v; renderCatalog(); },
            });
            makeDropdown(panel.querySelector('[data-sg-fsort]'), {
                label: L.sort,
                value: F.sort,
                options: [
                    { value: 'rar', label: L.sortRar, icon: 'fa-solid fa-gem' },
                    { value: 'new', label: L.sortNew, icon: 'fa-regular fa-clock' },
                    { value: 'old', label: L.sortOld, icon: 'fa-solid fa-clock-rotate-left' },
                    { value: 'low', label: L.sortLow, icon: 'fa-solid fa-arrow-up-short-wide' },
                    { value: 'high', label: L.sortHigh, icon: 'fa-solid fa-arrow-down-wide-short' },
                    { value: 'name', label: L.sortName, icon: 'fa-solid fa-arrow-down-a-z' },
                ],
                onChange: (v) => { F.sort = v; renderCatalog(); },
            });
        }
        stopLive();
        clearFx(panel);
        panel.querySelectorAll('[data-sg-fslot]').forEach((b) => b.setAttribute('aria-checked', String(b.dataset.sgFslot === F.slot)));
        let list = S.items.filter((it) => it.offer.reason !== 'inattivo')
            .filter((it) => F.slot === 'all' || it.slot === F.slot)
            .filter((it) => F.rarity === 'all' || it.rarity === F.rarity)
            .filter((it) => !F.show || inShowcase(it))
            .filter((it) => !F.mine || !it.owned);
        const cmp = {
            rar: (a, b) => (RANK[b.rarity] - RANK[a.rarity]) || (b.offer.list - a.offer.list) || a.name.localeCompare(b.name),
            new: (a, b) => ((b.created_at || 0) - (a.created_at || 0)) || (b.id - a.id),
            old: (a, b) => ((a.created_at || 0) - (b.created_at || 0)) || (a.id - b.id),
            low: (a, b) => (a.offer.price - b.offer.price) || a.name.localeCompare(b.name),
            high: (a, b) => (b.offer.price - a.offer.price) || a.name.localeCompare(b.name),
            name: (a, b) => a.name.localeCompare(b.name),
        }[F.sort];
        // Varianti di colore: una tessera per gruppo; la tessera mostra il principale (o il primo colore rimasto dopo i filtri).
        const byGroup = new Map();
        list.forEach((it) => { const g = it.group || it.id; const cur = byGroup.get(g); if (!cur || (it.id === g && cur.id !== g)) byGroup.set(g, it); });
        list = [...byGroup.values()].sort(cmp);
        const grid = document.getElementById('sgCatGrid');
        const deals = Object.fromEntries(rotItems.map((r) => [r.item.id, r.discount]));
        grid.innerHTML = list.length ? list.map((it) => tile(it, { deal: deals[it.id] || 0 })).join('') : `<p class="sg-empty">${esc(L.noMatch)}</p>`;
        document.getElementById('sgCatCount').textContent = L.count(list.length);
        wire(grid);
    }

    /* ── Set ───────────────────────────────────────────────────────────── */
    function renderSets() {
        const panel = document.getElementById('sg-set');
        stopLive();
        clearFx(panel);
        const sets = S.sets.filter((s) => s.offer.reason !== 'inattivo' && ((s.group || s.id) === s.id || !setById[s.group])).sort((a, b) => (Number(b.offer.in_vetrina) - Number(a.offer.in_vetrina)) || (RANK[b.rarity] - RANK[a.rarity]));
        panel.innerHTML = `<div class="sg-setgrid">${sets.map((set) => {
            const items = setPieces(set);
            const look = lookWith(items);
            const o = set.offer;
            let status;
            if (!o.missing.length) status = `<span class="sg-own"><i class="fa-solid fa-check" aria-hidden="true"></i> ${esc(L.setDone)}</span>`;
            else if (o.buyable) status = `${o.full > o.price ? `<s class="sg-muted">${num(o.full)}</s> ` : ''}${coin(o.price)}`;
            else status = `<span class="sg-why">${esc(L.backSoon)}${set.last_seen ? ' · ' + esc(L.lastTime(dateShort(set.last_seen))) : ''}</span>`;
            return `<article class="sg-settile" data-r="${esc(set.rarity)}">
                <button type="button" class="sg-hit" data-sg-open="set:${set.id}" aria-label="${esc(`${set.name} · ${L.rar[set.rarity]}`)}"></button>
                <div class="sg-settile-stage">${look.x ? `<canvas class="sg-pv-fx" data-fx="${esc(look.x.t)}"${fxd(look.x)}${look.x.h ? ` data-tint="${esc(look.x.h)}"` : ''} data-seed="${set.id * 13}" aria-hidden="true"></canvas>` : ''}
                    <span class="sg-setcard${look.k ? ' cosm-k' : ''}"${look.k ? C.cardAttrs(look.k, true) : ''}${look.s ? ` data-cosm-set="${esc(look.s)}"` : ''}>${look.k ? C.cardLayer(look.k, false) : ''}${C.avatar(ME.avatar, 84, look.f, { lod: 'm' })}${C.name(ME.name, look.n)}${look.ti ? `<span class="sg-settitle">${look.m ? C.emblem(look.m) : ''}${C.title(look.ti, lang, { small: true })}</span>` : ''}</span>
                    ${o.in_vetrina ? `<span class="sg-now">${esc(L.nowIn)}</span>` : ''}</div>
                <div class="sg-settile-info"><h3>${C.emblem(set.emblem)}${esc(set.name)}<span class="sg-rchip" data-r="${esc(set.rarity)}">${esc(L.rar[set.rarity])}</span></h3>
                    <ul class="sg-chips">${items.map((it) => `<li${it.owned ? ' class="is-own"' : ''}><i class="${ICON[it.slot]}" aria-hidden="true"></i>${esc(it.name)}</li>`).join('')}</ul>
                    ${swatches(setColorsOf(set))}<p class="sg-settile-foot"><span class="sg-count">${esc(L.piecesOf(set.owned_count, set.pieces.length))}</span><span class="sg-price">${status}</span></p></div>
            </article>`;
        }).join('')}</div>`;
        wire(panel);
    }

    /* ── Schede ────────────────────────────────────────────────────────── */
    const TABS = ['vetrina', 'catalogo', 'set', 'shards'];
    const dirty = { vetrina: true, catalogo: true, set: true };
    const renderers = { vetrina: renderVetrina, catalogo: renderCatalog, set: renderSets };
    let current = null;
    function showTab(id, focusPanel) {
        if (!TABS.includes(id)) id = 'vetrina';
        if (current !== id) { stopLive(); closeDropdowns(); }
        current = id;
        TABS.forEach((t) => {
            const btn = document.getElementById('sgTab-' + t);
            const on = t === id;
            btn.setAttribute('aria-selected', String(on));
            btn.tabIndex = on ? 0 : -1;
            document.getElementById('sg-' + t).hidden = !on;
        });
        if (renderers[id] && dirty[id]) { dirty[id] = false; renderers[id](); }
        if (window.history && history.replaceState) history.replaceState(null, '', location.pathname + location.search + (id === 'vetrina' ? '' : '#' + id));
        document.getElementById('sgClockWrap').hidden = id === 'shards';
        if (focusPanel) document.getElementById('sg-' + id).focus({ preventScroll: true });
    }
    function rerender() {
        index();
        Object.keys(dirty).forEach((k) => { dirty[k] = true; });
        if (renderers[current]) { dirty[current] = false; renderers[current](); }
    }

    root.querySelector('.sg-tabs').addEventListener('click', (e) => { const b = e.target.closest('[data-sg-tab]'); if (b) showTab(b.dataset.sgTab, false); });
    root.querySelector('.sg-tabs').addEventListener('keydown', (e) => {
        if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(e.key)) return;
        e.preventDefault();
        let i = TABS.indexOf(current);
        i = e.key === 'Home' ? 0 : e.key === 'End' ? TABS.length - 1 : (i + (e.key === 'ArrowRight' ? 1 : -1) + TABS.length) % TABS.length;
        showTab(TABS[i], false);
        document.getElementById('sgTab-' + TABS[i]).focus();
    });

    /* Filtri del catalogo. */
    root.addEventListener('click', (e) => {
        const chip = e.target.closest('[data-sg-fslot]');
        if (chip) { F.slot = chip.dataset.sgFslot; renderCatalog(); }
    });
    root.addEventListener('change', (e) => {
        const t = e.target;
        if (t.matches('[data-sg-fshow]')) F.show = t.checked;
        else if (t.matches('[data-sg-fmine]')) F.mine = t.checked;
        else return;
        renderCatalog();
    });

    /* Entrate nelle tessere. */
    root.addEventListener('click', (e) => {
        const w = e.target.closest('[data-sg-watch]');
        if (!w || !window.CripsumEntrance) return;
        const stage = w.closest('.sg-tile-stage');
        const card = stage.querySelector('.sg-mini');
        let design = null;
        try { design = w.dataset.sgWatchd ? JSON.parse(w.dataset.sgWatchd) : null; } catch (err) { design = null; }
        window.CripsumEntrance.play(w.dataset.sgWatch, { host: stage, card, avatar: card.querySelector('.cosm-av'), lang, design, tint: w.dataset.sgWatcht || '' });
    });

    /* ── Finestra del pezzo / del Set ──────────────────────────────────── */
    const dlg = document.getElementById('sgDialog');
    const panelNode = dlg.querySelector('.sg-dialog-panel');
    let D = null; // { kind, id, view, on: Set di id provati, confirm, busy, trigger, tryView }
    let lastView = 'profile';

    /** Il proprio profilo con i pezzi della prova addosso (profile.php, ?cosm_try=): non salva niente. */
    function realTryUrl() {
        const ids = D.kind === 'item' ? [D.id] : setPieces(setById[D.id]).filter((it) => D.on.has(it.id)).map((it) => it.id);
        return ME.profile + (ids.length ? '?cosm_try=' + ids.join(',') : '');
    }

    function dlgLook() {
        if (D.kind === 'item') return lookWith([byId[D.id]]);
        return lookWith(setPieces(setById[D.id]).filter((it) => D.on.has(it.id)));
    }

    function statusText() {
        if (D.kind === 'set') {
            const set = setById[D.id], o = set.offer;
            if (o.in_vetrina && o.ends_at) return L.stShowcase(dateLong(o.ends_at - 1));
            if (set.pool === 'permanente') return L.stAlways;
            return L.stBack + (set.last_seen ? ' · ' + L.stLast(dateShort(set.last_seen)) : '');
        }
        const it = byId[D.id], o = it.offer;
        const parts = [];
        if (it.owned) parts.push(L.stOwned);
        if (o.reason === 'esclusivo') parts.push(earnOf(it) ? L.stEarned : L.stExclusive);
        else if (o.via === 'vetrina' || o.via === 'set') parts.push(L.stShowcase(dateLong(o.ends_at - 1)));
        else if (o.via === 'permanente') parts.push(L.stAlways);
        else if (o.via === 'limitato' && o.ends_at) parts.push(L.stUntil(dateLong(o.ends_at)));
        else if (o.reason === 'fuori_vetrina') parts.push(L.stBack + (it.last_seen ? ' · ' + L.stLast(dateShort(it.last_seen)) : ''));
        else if (o.reason === 'esaurito') parts.push(L.soldOut);
        else if (o.reason === 'presto') parts.push(L.soon);
        else if (o.reason === 'finito') parts.push(L.ended);
        if (it.stock && o.reason !== 'esaurito') parts.push(L.stLeft(it.stock.left, it.stock.total));
        return parts.join(' · ');
    }

    function footHtml() {
        if (D.confirm) {
            const what = D.kind === 'set' ? setById[D.id].name : byId[D.id].name;
            return `<p class="sg-confirm">${L.spend(num(D.confirm.price), esc(what))}</p>
                <div class="sg-dlg-btns"><button type="button" class="nx-btn nx-btn--outline" data-sg-cancel${D.busy ? ' disabled' : ''}>${esc(L.cancel)}</button>
                <button type="button" class="nx-btn nx-btn--primary sg-go${D.busy ? ' is-busy' : ''}" data-sg-confirm${D.busy ? ' disabled aria-busy="true"' : ''}><span>${esc(L.confirm)}</span></button></div>`;
        }
        let label, price, action;
        if (D.kind === 'set') {
            const set = setById[D.id], o = set.offer;
            label = o.missing.length < set.pieces.length && o.missing.length ? L.setYou : L.setPrice(o.discount);
            price = o.missing.length ? `${o.full > o.price ? `<s class="sg-muted">${num(o.full)}</s> ` : ''}${coin(o.price)}${premChip(o)}` : `<span class="sg-own"><i class="fa-solid fa-check" aria-hidden="true"></i> ${esc(L.setDone)}</span>`;
            if (!o.missing.length) action = setAction(set);
            else if (!o.buyable) action = `<button type="button" class="nx-btn nx-btn--primary" disabled>${esc(L.backSoon)}</button>`;
            else if (o.price > balance()) action = `<button type="button" class="nx-btn nx-btn--primary" disabled>${esc(L.need(num(o.price - balance())))}</button>`;
            else action = `<button type="button" class="nx-btn nx-btn--primary" data-sg-buynow>${esc(L.buySet)}</button>`;
        } else {
            const it = byId[D.id], o = it.offer;
            label = L.price;
            price = it.owned ? `<span class="sg-own"><i class="fa-solid fa-check" aria-hidden="true"></i> ${esc(L.yours)}</span>` : (o.buyable ? `${o.discount > 0 || o.premium > 0 ? `<s class="sg-muted">${num(o.list)}</s> ` : ''}${coin(o.price)}${premChip(o)}` : `<span class="sg-why">${esc(priceWhy(it))}</span>`);
            if (it.owned) action = ownedAction(it);
            else if (!o.buyable) action = `<button type="button" class="nx-btn nx-btn--primary" disabled>${esc(priceWhy(it))}</button>`;
            else if (o.price > balance()) action = `<button type="button" class="nx-btn nx-btn--primary" disabled>${esc(L.need(num(o.price - balance())))}</button>`;
            else action = `<button type="button" class="nx-btn nx-btn--primary" data-sg-buynow>${esc(L.buy)}</button>`;
        }
        const tease = D.kind === 'set' ? (setById[D.id].offer.missing.length ? premTease(setById[D.id].offer) : '') : (byId[D.id].owned ? '' : premTease(byId[D.id].offer));
        return `<div class="sg-dlg-price"><small>${esc(label)}</small><strong>${price}</strong>${tease}</div>
            <div class="sg-dlg-btns"><button type="button" class="nx-btn nx-btn--outline sg-dlg-close2" data-sg-close>${esc(L.close)}</button>${action}</div>`;
    }
    function priceWhy(it) {
        return { fuori_vetrina: L.backSoon, esaurito: L.soldOut, presto: L.soon, finito: L.ended, esclusivo: earnOf(it) ? L.earned : L.exclusive }[it.offer.reason] || L.off;
    }
    function ownedAction(it) {
        if (it.slot === 'badge') {
            const ref = 'c:' + it.badge_id;
            if (!S.badges.some((b) => b.ref === ref)) return '';
            const on = (S.loadout.badges || []).includes(ref);
            return `<button type="button" class="nx-btn ${on ? 'nx-btn--outline' : 'nx-btn--primary'}" data-sg-badge="${esc(ref)}">${esc(on ? L.badgeHide : L.badgeShow)}</button>`;
        }
        const on = S.loadout.slots[it.slot] === it.id;
        return `<button type="button" class="nx-btn ${on ? 'nx-btn--outline' : 'nx-btn--primary'}" data-sg-equip="${on ? 0 : it.id}" data-slot="${esc(it.slot)}">${esc(on ? L.unequip : L.equip)}</button>`;
    }

    /** Titolo-impresa: come si ottiene e quanto manca (S.earn, da includes/cosmetics/rewards.php). */
    function earnOf(it) {
        return it && it.offer && it.offer.reason === 'esclusivo' && S.earn ? S.earn[it.id] || null : null;
    }
    function earnHtml(it) {
        const e = earnOf(it) || (it.owned && it.pool === 'esclusivo' && S.earn ? S.earn[it.id] : null);
        if (!e) return '';
        if (it.owned) return `<div class="sg-earn is-done"><b>${esc(L.earnHow)}</b><p>${esc(e.how)}</p><small><i class="fa-solid fa-check" aria-hidden="true"></i> ${esc(L.earnDone)}</small></div>`;
        const pct = e.need > 0 ? Math.max(0, Math.min(100, Math.round((e.have / e.need) * 100))) : 0;
        const link = /^\/(it|en)\/[a-z/]+$/.test(e.link || '') ? `<a class="sg-earn-go" href="${esc(e.link)}">${esc(e.cta)} <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>` : '';
        return `<div class="sg-earn"><b>${esc(L.earnHow)}</b><p>${esc(e.how)}</p>
            <div class="sg-earn-bar" role="progressbar" aria-valuemin="0" aria-valuemax="${e.need}" aria-valuenow="${e.have}" aria-label="${esc(e.text)}"><i style="width:${pct}%"></i></div>
            <div class="sg-earn-foot"><small>${esc(e.text)}</small>${link}</div></div>`;
    }

    function drawDialog() {
        const isSet = D.kind === 'set';
        const it = isSet ? null : byId[D.id];
        const set = isSet ? setById[D.id] : (it.set ? S.sets.find((s) => s.slug === it.set) : null);
        const look = dlgLook();
        const thumb = C.avatar(ME.avatar_s, 44, look.f, { lod: 's' });
        const sub = isSet ? `${L.setCount(set.pieces.length)} · ${L.rar[set.rarity]}` : `${L.slot[it.slot][0]} · ${L.rar[it.rarity]}`;
        const desc = isSet ? set.desc : it.desc;
        const earn = isSet ? '' : earnHtml(it); // titoli-impresa: il blocco dice gia' come si ottengono
        const toggles = isSet ? `<div class="sg-toggles">${setPieces(set).map((p) => `<label class="nx-switch"><input type="checkbox" data-sg-piece="${p.id}"${D.on.has(p.id) ? ' checked' : ''}><i></i>${esc(p.name)}</label>`).join('')}</div>` : '';
        const partOf = !isSet && set ? `<button type="button" class="nx-link sg-partof" data-sg-open="set:${set.id}">${C.emblem(set.emblem)}${esc(L.partOf(set.name))}</button>` : '';
        // Badge e sleeve di GODO! non si provano sul profilo: si vede il pezzo (la sleeve a ventaglio, inclinabile).
        const showViews = isSet || (it.slot !== 'badge' && it.slot !== 'card_sleeve');
        panelNode.dataset.r = isSet ? set.rarity : it.rarity;
        panelNode.innerHTML = `<header class="sg-dlg-head"><span class="sg-dlg-thumb">${thumb}</span><div><h2 id="sgDialogTitle">${isSet ? C.emblem(set.emblem) : ''}${esc(isSet ? set.name : it.name)}</h2><p>${esc(sub)}</p></div>
                <button type="button" class="nx-icon-btn sg-dlg-x" data-sg-close aria-label="${esc(L.close)}"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button></header>
            <div class="sg-dlg-body">
                ${desc && !earn ? `<p class="sg-dlg-desc">${esc(desc)}</p>` : ''}${isSet ? colorPicker(setColorsOf(set), set.id, 'set') : colorPicker(colorsOf(it), it.id, 'item')}${partOf}${earn}
                ${showViews ? `<div class="sg-views" role="tablist">${['profile', 'chat', 'board'].map((v) => `<button type="button" role="tab" class="sg-view" data-sg-view="${v}" aria-selected="${D.view === v}"><i class="${{ profile: 'fa-regular fa-user', chat: 'fa-regular fa-comments', board: 'fa-solid fa-ranking-star' }[v]}" aria-hidden="true"></i>${esc(L.views[v])}</button>`).join('')}</div>
                <div class="sg-try" id="sgTry"></div>` : `<div class="sg-try sg-try-badge${it.slot === 'card_sleeve' ? ' sg-try-sleeve' : ''}">${preview(it)}</div>`}
                ${toggles}
                ${showViews && ME.profile ? `<a class="sg-realtry" id="sgRealTry" href="${esc(realTryUrl())}" target="_blank" rel="noopener" title="${esc(L.realTryNote)}"><i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i>${esc(L.realTry)}</a>` : ''}
                <p class="sg-dlg-status"><i class="fa-regular fa-clock" aria-hidden="true"></i> ${esc(statusText())}</p>
            </div>
            <footer class="sg-dlg-foot">${footHtml()}</footer>`;
        drawTry(false);
    }

    function drawTry(playEntrance) {
        const box = document.getElementById('sgTry');
        if (D.tryView) { D.tryView.destroy(); D.tryView = null; }
        if (!box || box.classList.contains('sg-try-badge')) return;
        const isEntrance = D.kind === 'item' && byId[D.id].slot === 'entrance';
        D.tryView = Try.render(box, { view: D.view, me: ME, look: dlgLook(), lang, playEntrance: playEntrance && isEntrance });
    }

    function redrawFoot() { const f = panelNode.querySelector('.sg-dlg-foot'); if (f) f.innerHTML = footHtml(); }

    function openDialog(kind, id, trigger, buyNow) {
        const isSet = kind === 'set';
        const target = isSet ? setById[id] : byId[id];
        if (!target || target.offer?.reason === 'inattivo') return;
        stopLive();
        if (D && D.tryView) D.tryView.destroy();
        D = { kind, id, view: lastView, on: new Set(isSet ? setById[id].pieces : []), confirm: null, busy: false, trigger: trigger || D?.trigger || null, tryView: null };
        dlg.hidden = false;
        document.body.classList.add('sg-lock');
        drawDialog();
        if (D.kind === 'item' && byId[id].slot === 'entrance' && D.view === 'profile') drawTry(true);
        panelNode.focus({ preventScroll: true });
        panelNode.scrollTop = 0;
        if (buyNow) startConfirm();
    }

    function closeDialog() {
        if (!D) return;
        if (D.tryView) D.tryView.destroy();
        const trigger = D.trigger;
        D = null;
        dlg.hidden = true;
        panelNode.innerHTML = '';
        document.body.classList.remove('sg-lock');
        if (trigger && trigger.isConnected) trigger.focus({ preventScroll: true });
    }

    function startConfirm() {
        const price = D.kind === 'set' ? setById[D.id].offer.price : byId[D.id].offer.price;
        const buyable = D.kind === 'set' ? setById[D.id].offer.buyable : byId[D.id].offer.buyable;
        if (!buyable || price > balance()) return;
        D.confirm = { price, nonce: nonce() };
        redrawFoot();
        panelNode.querySelector('[data-sg-confirm]')?.focus();
    }

    async function confirmBuy() {
        if (!D || !D.confirm || D.busy) return;
        D.busy = true;
        redrawFoot();
        const { kind, id } = D;
        const res = await post('/api/cosmetics/buy.php', { kind, id, expected_price: D.confirm.price, nonce: D.confirm.nonce });
        if (!D || D.kind !== kind || D.id !== id) return;
        D.busy = false;
        if (!res.ok) {
            const d = res.data || {};
            if (d.code === 'prezzo_cambiato' && typeof d.price === 'number') {
                // Il prezzo nuovo: si chiede di nuovo, con una chiave nuova.
                if (kind === 'set') setById[id].offer.price = d.price; else byId[id].offer.price = d.price;
                D.confirm = { price: d.price, nonce: nonce() };
                redrawFoot();
            } else {
                D.confirm = null;
                redrawFoot();
                refresh();
            }
            toast(d.error || L.network, true);
            return;
        }
        afterPurchase(kind, id, res.data);
    }

    function afterPurchase(kind, id, data) {
        setBalance(data.balance);
        const ownedIds = new Set(data.owned || []);
        S.items.forEach((it) => { it.owned = ownedIds.has(it.id); });
        if (data.loadout) S.loadout = data.loadout;
        closeDialog();

        const set = kind === 'set' ? setById[id] : null;
        const it = kind === 'item' ? byId[id] : null;
        const look = S.loadout.render || {};
        const opts = {
            rarity: set ? set.rarity : it.rarity,
            avatar: ME.avatar,
            frame: it && it.slot === 'frame' ? Try.piece(it) : (set ? Try.piece(setPieces(set).find((p) => p.slot === 'frame')) || look.f : look.f),
            name: set ? set.name : it.name,
            label: set ? L.setDoneLabel : L.rar[it.rarity],
            sub: set ? L.setSub(set.pieces.length) : `${L.slot[it.slot][0]} · ${L.added}`,
            pieces: set ? setPieces(set).map((p) => ({ icon: ICON[p.slot] })) : [],
            equipLabel: set ? L.equipSet : (it.slot === 'badge' ? L.badgeShow : L.equipNow),
            closeLabel: L.keepLooking,
            skipLabel: L.skip,
            onEquip: () => equipAfter(kind, id),
            onClose: () => {},
        };
        musicDuck();
        if (window.CripsumReveal) window.CripsumReveal.play(opts); else toast(L.bought, false);
        refresh();
    }

    async function equipAfter(kind, id) {
        let body;
        if (kind === 'set') body = { set_id: id };
        else {
            const it = byId[id];
            if (it.slot === 'badge') {
                const refs = (S.loadout.badges || []).slice();
                const ref = 'c:' + it.badge_id;
                if (!refs.includes(ref)) {
                    if (refs.length >= S.badges_max) { toast(L.badgeFull(S.badges_max), true); return; }
                    refs.push(ref);
                }
                body = { badges: refs };
            } else body = { slot: it.slot, item_id: it.id };
        }
        const res = await post('/api/cosmetics/equip.php', body);
        if (!res.ok) { toast(res.data.error || L.network, true); return; }
        S.loadout = res.data.loadout;
        toast(L.equipped, false);
        rerender();
    }

    dlg.addEventListener('click', async (e) => {
        if (e.target.closest('[data-sg-close]')) { closeDialog(); return; }
        const t = e.target.closest('button');
        if (!t || !D) return;
        if (t.dataset.sgView) { D.view = lastView = t.dataset.sgView; panelNode.querySelectorAll('[data-sg-view]').forEach((b) => b.setAttribute('aria-selected', String(b === t))); drawTry(false); return; }
        if (t.dataset.sgColor) { // varianti di colore: un altro colore dello stesso pezzo (o Set), stessa vista
            const [kind, id] = t.dataset.sgColor.split(':'); const n = +id;
            if (D.busy || (kind === 'set' ? !setById[n] : !byId[n])) return;
            D.id = n; D.confirm = null; if (kind === 'set') D.on = new Set(setById[n].pieces);
            drawDialog(); if (kind === 'item' && byId[n].slot === 'entrance' && D.view === 'profile') drawTry(true);
            panelNode.querySelector('[data-sg-color="' + kind + ':' + n + '"]')?.focus(); return;
        }
        if (t.dataset.sgBuynow !== undefined) { startConfirm(); return; }
        if (t.dataset.sgCancel !== undefined) { D.confirm = null; redrawFoot(); return; }
        if (t.dataset.sgConfirm !== undefined) { confirmBuy(); return; }
        if (t.dataset.sgOpen) { const [k, v] = t.dataset.sgOpen.split(':'); openDialog(k, +v, D.trigger); return; }
        if (t.dataset.sgEquip !== undefined || t.dataset.sgEquipset || t.dataset.sgBadge) {
            let body;
            if (t.dataset.sgEquipset) body = { set_id: +t.dataset.sgEquipset };
            else if (t.dataset.sgBadge) {
                const refs = (S.loadout.badges || []).slice(); const i = refs.indexOf(t.dataset.sgBadge);
                if (i >= 0) refs.splice(i, 1); else { if (refs.length >= S.badges_max) { toast(L.badgeFull(S.badges_max), true); return; } refs.push(t.dataset.sgBadge); }
                body = { badges: refs };
            } else body = { slot: t.dataset.slot, item_id: +t.dataset.sgEquip || null };
            t.disabled = true;
            const res = await post('/api/cosmetics/equip.php', body);
            if (!res.ok) { toast(res.data.error || L.network, true); t.disabled = false; return; }
            S.loadout = res.data.loadout;
            toast(body.item_id === null ? L.removed : L.equipped, false);
            Object.keys(dirty).forEach((k) => { dirty[k] = true; });
            if (D) drawDialog();
        }
    });
    dlg.addEventListener('change', (e) => {
        const box = e.target.closest('[data-sg-piece]');
        if (!box || !D) return;
        if (box.checked) D.on.add(+box.dataset.sgPiece); else D.on.delete(+box.dataset.sgPiece);
        drawTry(false);
        const real = document.getElementById('sgRealTry');
        if (real) real.href = realTryUrl();
        const thumb = panelNode.querySelector('.sg-dlg-thumb');
        if (thumb) thumb.innerHTML = C.avatar(ME.avatar_s, 44, dlgLook().f, { lod: 's' });
    });
    document.addEventListener('keydown', (e) => {
        if (dlg.hidden || document.querySelector('.cosm-rv')) return;
        if (e.key === 'Escape') { e.preventDefault(); closeDialog(); return; }
        if (e.key === 'Tab') {
            const f = [...panelNode.querySelectorAll('button:not([disabled]), input, select, a[href], [tabindex="0"]')].filter((n) => n.offsetParent !== null);
            if (!f.length) return;
            const first = f[0], last = f[f.length - 1];
            if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
            else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
        }
    });

    /* Aperture dalla pagina (tessere, righe dei pezzi, pulsanti dei Set). */
    root.addEventListener('click', async (e) => {
        const open = e.target.closest('[data-sg-open]');
        if (open && root.contains(open) && !e.target.closest('[data-sg-watch]')) {
            const [k, v] = open.dataset.sgOpen.split(':');
            openDialog(k, +v, open, open.dataset.sgBuy === '1');
            return;
        }
        const eq = e.target.closest('[data-sg-equipset]');
        if (eq && root.contains(eq)) {
            eq.disabled = true;
            const res = await post('/api/cosmetics/equip.php', { set_id: +eq.dataset.sgEquipset });
            if (!res.ok) { toast(res.data.error || L.network, true); eq.disabled = false; return; }
            S.loadout = res.data.loadout;
            toast(L.equipped, false);
            rerender();
        }
    });

    /* ── Stato fresco dal server (dopo un acquisto, a vetrina nuova) ───── */
    let refreshing = null;
    function refresh() {
        if (refreshing) return refreshing;
        refreshing = fetch('/api/cosmetics/state.php?lang=' + lang, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
            .then((r) => r.json())
            .then((data) => {
                if (!data || data.ok === false) return;
                delete data.ok;
                S = Object.assign(data, { me: ME });
                setBalance(S.balance.godos);
                if (D) { index(); drawDialog(); }
                rerender();
            })
            .catch(() => {})
            .finally(() => { refreshing = null; });
        return refreshing;
    }

    /* ── Conto alla rovescia della vetrina ─────────────────────────────── */
    const clockNode = document.getElementById('sgClock');
    const offset = (S.now || Math.floor(Date.now() / 1000)) - Math.floor(Date.now() / 1000);
    const nowSec = () => Math.floor(Date.now() / 1000) + offset;
    let changing = false, retryAt = 0;
    function tickLimited() {
        root.querySelectorAll('[data-sg-until]').forEach((n) => { n.textContent = clock(+n.dataset.sgUntil - nowSec()); });
    }
    function tick() {
        const left = S.week.ends_at - nowSec();
        clockNode.textContent = clock(left);
        tickLimited();
        if (left <= 0 && !changing && nowSec() >= retryAt) {
            changing = true;
            // Il server genera la vetrina nuova alla prima richiesta della settimana.
            // Se risponde ancora con la vecchia (orologi un po' diversi) si riprova fra 30 s.
            setTimeout(() => refresh().then(() => {
                changing = false;
                if (S.week.ends_at - nowSec() > 0) toast(L.newWeek, false); else retryAt = nowSec() + 30;
            }), 1500);
        }
    }
    tick();
    setInterval(tick, 1000);

    /* ── Suono dello sblocco e musica dello shop ───────────────────────── */
    const pillState = (btn) => { let b = btn.querySelector('b'); if (!b) { b = document.createElement('b'); btn.appendChild(b); } return b; };
    const soundBtn = document.getElementById('sgSound');
    function drawSound() {
        const on = window.CripsumReveal ? window.CripsumReveal.sound() : false;
        soundBtn.setAttribute('aria-pressed', String(on));
        soundBtn.querySelector('i').className = `fa-solid ${on ? 'fa-volume-low' : 'fa-volume-xmark'}`;
        pillState(soundBtn).textContent = on ? L.stOn : L.stOff;
    }
    soundBtn.addEventListener('click', () => { if (window.CripsumReveal) window.CripsumReveal.sound(!window.CripsumReveal.sound()); drawSound(); });
    drawSound();

    // La musica (pannello › Impostazioni): parte in automatico entrando nello shop (salvo se l'utente
    // l'ha spenta dal pulsante). Se il browser blocca l'autoplay prima di un tocco, parte subito al
    // primo clic o tasto sulla pagina; si ferma se cambi scheda e si abbassa quando suona lo sblocco.
    const musicBtn = document.getElementById('sgMusic');
    const MUSIC_KEY = 'cripsum.shopMusica';
    let audio = null, musicOn = false, musicUnlock = null;
    const musicStore = (v) => { try { localStorage.setItem(MUSIC_KEY, v); } catch (e) { /* niente */ } };
    const musicWanted = () => { try { return localStorage.getItem(MUSIC_KEY) !== '0'; } catch (e) { return true; } };
    function clearMusicUnlock() {
        if (!musicUnlock) return;
        document.removeEventListener('pointerdown', musicUnlock, true);
        document.removeEventListener('keydown', musicUnlock, true);
        musicUnlock = null;
    }
    function armMusicUnlock() {
        if (musicUnlock || !S.music || !musicWanted()) return;
        musicUnlock = (e) => {
            clearMusicUnlock();
            if (!musicOn && musicWanted() && !(e.target && e.target.closest && e.target.closest('#sgMusic'))) musicPlay(false);
        };
        document.addEventListener('pointerdown', musicUnlock, true);
        document.addEventListener('keydown', musicUnlock, true);
    }
    function drawMusic() {
        if (!musicBtn) return;
        musicBtn.hidden = !S.music;
        if (musicBtn.dataset.hint === undefined) musicBtn.dataset.hint = musicBtn.title;
        musicBtn.title = S.music && S.music.title ? `${S.music.title} · ${musicBtn.dataset.hint}` : musicBtn.dataset.hint;
        musicBtn.setAttribute('aria-pressed', String(musicOn));
        pillState(musicBtn).innerHTML = musicOn ? '<span class="sg-eq" aria-hidden="true"><span></span><span></span><span></span></span>' : esc(L.stOff);
    }
    function musicPlay(auto) {
        if (!S.music) return;
        if (!audio || audio.dataset.src !== S.music.url) {
            if (audio) audio.pause();
            audio = new Audio(S.music.url);
            audio.loop = true;
            audio.dataset.src = S.music.url;
        }
        audio.volume = Math.max(0, Math.min(1, S.music.volume / 100));
        musicOn = true;
        drawMusic();
        const p = audio.play();
        if (p && p.catch) {
            p.then(() => { clearMusicUnlock(); }).catch(() => {
                musicOn = false;
                drawMusic();
                if (auto && musicWanted()) armMusicUnlock();
            });
        } else {
            clearMusicUnlock();
        }
    }
    function musicStop() { clearMusicUnlock(); if (audio) audio.pause(); musicOn = false; drawMusic(); }
    function musicDuck() {
        if (!audio || !musicOn || !S.music) return;
        const v = S.music.volume / 100;
        audio.volume = v * .25;
        clearTimeout(musicDuck.t);
        musicDuck.t = setTimeout(() => { if (audio) audio.volume = v; }, 2600);
    }
    if (musicBtn) {
        musicBtn.addEventListener('click', () => { if (musicOn) { musicStop(); musicStore('0'); } else { musicStore('1'); musicPlay(false); } });
        drawMusic();
        if (S.music && musicWanted()) musicPlay(true);
        document.addEventListener('visibilitychange', () => {
            if (!audio) return;
            if (document.hidden) { if (musicOn) { audio.pause(); audio.resumeLater = true; } }
            else if (audio.resumeLater) { audio.resumeLater = false; if (musicOn) audio.play().catch(() => {}); }
        });
    }

    /* Una conversione Godos <-> Shards cambia il saldo: tessere e prezzi da ridisegnare. */
    new MutationObserver(() => {
        S.balance.godos = balance();
        S.balance.shards = parseInt(document.body.dataset.userShards || '0', 10) || 0;
        Object.keys(dirty).forEach((k) => { if (k !== current) dirty[k] = true; });
    }).observe(document.body, { attributes: true, attributeFilter: ['data-user-godos', 'data-user-shards'] });

    /* ── Avvio ─────────────────────────────────────────────────────────── */
    const hashTab = { godos: 'shards', converti: 'shards', 'converti-shards': 'shards', godosConversionModal: 'shards' };
    // Il guardaroba e' nell'editor del profilo: i vecchi indirizzi #guardaroba portano li'.
    if (location.hash === '#guardaroba') { location.replace('/' + lang + '/edit-profile#cosmetics'); return; }
    const start = () => {
        const h = location.hash.replace('#', '');
        // #catalogo-frame ecc.: il catalogo gia' filtrato (dall'editor profilo, «Guarda nel catalogo»).
        const typed = /^catalogo-([a-z_]+)$/.exec(h);
        if (typed && !document.body.dataset.sgStart && SLOTS.includes(typed[1])) { F.slot = typed[1]; return 'catalogo'; }
        return document.body.dataset.sgStart || hashTab[h] || (TABS.includes(h) ? h : 'vetrina');
    };
    showTab(start(), false);
    window.addEventListener('hashchange', () => { const h = location.hash.replace('#', ''); if (h === 'guardaroba') { location.replace('/' + lang + '/edit-profile#cosmetics'); return; } const t = hashTab[h] || (TABS.includes(h) ? h : null); if (t && t !== current) showTab(t, false); });
})();
