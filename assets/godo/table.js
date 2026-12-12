/* GODO! — il tavolo (includes/godo/pages/table.php).
 *
 * Come funziona:
 *  - lo stato vero sta sul server; la pagina chiede api/godo/rt.php circa una
 *    volta al secondo (zero database) e api/godo/state.php solo quando il
 *    timbro cambia o il tempo del turno e' scaduto;
 *  - ogni risposta porta gli eventi della mano dopo l'ultimo visto: vanno in
 *    una coda sequenziale (una promessa dopo l'altra, timeline GSAP), cosi'
 *    le animazioni non si sovrappongono mai; con troppi eventi in coda la
 *    coda accelera;
 *  - dopo gli eventi, reconcile() allinea il tavolo alla vista del server
 *    (mano, conteggi, cima degli scarti, colore, turno): se un'animazione
 *    salta qualcosa, il tavolo resta comunque giusto;
 *  - la mano: ventaglio curvo con fisarmonica (le vicine si scostano),
 *    inclinazione 3D e riflesso sotto il cursore, trascinamento verso gli
 *    scarti (Draggable), clic o doppio tocco su telefono, ordinamento per
 *    colore/valore (Flip), due righe oltre 16 carte, selezione Multi-Drop.
 *
 * Grafica: DOM + CSS 3D + SVG (le carte sono in assets/godo/cards/), GSAP con
 * Flip, Draggable e MotionPath, canvas 2D solo per particelle (fx.js), suoni
 * sintetizzati (audio.js). «Riduci movimento» accorcia tutto.
 *
 * Il mondo 2.5D (world.js): mazzo, scarti, giro e ventagli stanno su un tavolo in prospettiva dentro una
 * stanza (Bar, Club o Salotto). I nomi dei posti restano 2D e vanno dove il browser proietta i segnaposti
 * del tavolo (placeSeats); gli eventi della mano muovono anche gli oggetti (campanello, clessidra, lampada).
 */
(function () {
    'use strict';
    const G = window.GODO;
    const stateEl = document.getElementById('gdt-state');
    if (!G || !stateEl) return;
    const { C, t, esc } = G;
    const gsap = window.gsap || null;
    if (gsap) {
        try {
            gsap.registerPlugin(...[window.Flip, window.Draggable, window.MotionPathPlugin].filter(Boolean));
        } catch (e) { /* plugin gia' registrati */ }
    }
    const Flip = window.Flip || null;
    const Draggable = window.Draggable || null;
    const SFX = window.GODOSFX || { play() {} };
    const FX = window.GODOFX || { burst() {}, wave() {}, sparks() {}, confetti() {}, crack() {} };
    const W = window.GODOWORLD || null;
    const $ = (s, r = document) => r.querySelector(s);
    const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));
    const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
    const COL = { r: '#E52521', b: '#1E64D8', g: '#229A48', y: '#F2C21A' };
    const touch = !!(window.matchMedia && matchMedia('(hover: none)').matches);
    const L = C.labels;

    // ── Stato della pagina ───────────────────────────────────────────────
    const S = {
        roomId: Number(C.room),
        room: null,
        members: [],
        rv: -1,
        matchId: 0,
        seq: -1,
        match: null,
        view: null,
        shownView: null,
        players: [],
        me: null,
        hand: [],
        sel: [],
        armed: null,
        hover: -1,
        chatId: -1,
        reactId: -1,
        skew: 0,
        stampV: null,
        inflight: false,
        queueLen: 0,
        queue: Promise.resolve(),
        endFor: 0,
        endHidden: 0,
        turnKey: '',
        sort: G.prefs.sort || 'color',
        closed: false,
        lastFetch: 0,
        fanOf: {},
        seatIdx: {},
        rel: {}, // l'amicizia con ogni giocatore (relationship_status.php), per la scheda
    };
    const nowS = () => Date.now() / 1000 + S.skew;

    const D = {
        app: $('#gdt-app'), table: $('#gdt-table'), light: $('#gdt-light'), center: $('#gdt-center'), ring: $('#gdt-ring'), ringRot: $('#gdt-ring-rot'),
        deck: $('#gdt-deck'), deckN: $('#gdt-deck-n'), pile: $('#gdt-pile'), chip: $('#gdt-colorchip'), stack: $('#gdt-stack'),
        seats: $('#gdt-seats'), me: $('#gdt-me'), handzone: $('#gdt-handzone'), hand: $('#gdt-hand'), actions: $('#gdt-actions'),
        banner: $('#gdt-banner'), peek: $('#gdt-peek'), wait: $('#gdt-wait'), end: $('#gdt-end'), layer: $('#gdt-layer'),
        chat: $('#gdt-chat'), chatList: $('#gdt-chat-list'), chatForm: $('#gdt-chat-form'), chatIn: $('#gdt-chat-in'),
        watched: $('#gdt-watched'), code: $('#gdt-code'), rules: $('#gdt-rules'), spect: $('#gdt-spect'), unread: $('#gdt-unread'), say: $('#gdt-say'),
    };

    // ── Animazioni: GSAP o, senza, tutto istantaneo ──────────────────────
    function speed() {
        if (G.reduced()) return 10;
        return S.queueLen > 8 ? 3 : S.queueLen > 4 ? 1.8 : 1;
    }
    const dur = (x) => x / speed();
    // .then() di GSAP non sostituisce gli onComplete gia' messi (quelli che tolgono le carte in volo).
    // Un'animazione che un'altra interrompe (overwrite) non «finisce» mai: si va avanti anche quando viene
    // interrotta, e comunque al piu' tardi poco dopo la sua durata (pagina in secondo piano, animazione persa).
    const done = (tl) => new Promise((res) => {
        if (!tl || !gsap || typeof tl.then !== 'function') return res();
        let over = false;
        let timer = 0;
        const fin = () => {
            if (over) return;
            over = true;
            clearTimeout(timer);
            res();
        };
        tl.then(fin);
        if (typeof tl.eventCallback === 'function') {
            const prev = tl.eventCallback('onInterrupt');
            tl.eventCallback('onInterrupt', function () {
                if (typeof prev === 'function') prev.apply(this, arguments);
                fin();
            });
        }
        const total = (typeof tl.totalDuration === 'function' ? tl.totalDuration() : 1) + (typeof tl.delay === 'function' ? tl.delay() : 0);
        const scale = typeof tl.timeScale === 'function' ? tl.timeScale() || 1 : 1;
        timer = setTimeout(fin, Math.min(15000, (total / scale) * 1000 + 1500));
    });
    function to(target, vars) {
        if (!gsap) {
            setT(target, vars);
            return Promise.resolve();
        }
        return done(gsap.to(target, Object.assign({ overwrite: 'auto' }, vars)));
    }
    function set(target, vars) {
        if (gsap) gsap.set(target, vars);
        else setT(target, vars);
    }
    function setT(target, v) {
        (Array.isArray(target) ? target : [target]).forEach((el) => {
            if (!el || !el.style) return;
            if ('x' in v || 'y' in v || 'rotation' in v || 'scale' in v) {
                el.style.transform = `translate(${v.x || 0}px, ${v.y || 0}px) rotate(${v.rotation || 0}deg) scale(${v.scale === undefined ? 1 : v.scale})`;
            }
            if ('opacity' in v) el.style.opacity = v.opacity;
            if ('zIndex' in v) el.style.zIndex = v.zIndex;
        });
    }
    function tl() {
        if (gsap) return gsap.timeline();
        const fake = { to(a, v) { setT(a, v); return fake; }, set(a, v) { setT(a, v); return fake; }, fromTo(a, x, v) { setT(a, v); return fake; },
            call(fn) { fn(); return fake; }, add() { return fake; }, eventCallback(n, fn) { if (n === 'onComplete') fn(); return fake; }, duration() { return 0; } };
        return fake;
    }

    /**
     * La coda: un evento alla volta, mai due animazioni sovrapposte. Nessun evento la puo' fermare: un errore o
     * un'animazione che non finisce (oltre QUEUE_LIMIT ms) si salta, e a coda vuota il tavolo si ricostruisce com'e'
     * sul server (recover). Prima un'animazione interrotta lasciava la coda ferma per sempre: mano bloccata, gioco fermo.
     */
    const QUEUE_LIMIT = 20000;
    function enqueue(fn) {
        S.queueLen++;
        S.queue = S.queue.then(() => {
            let timer = 0;
            const limit = new Promise((res) => { timer = setTimeout(() => { S.resync = true; console.error('[godo] evento troppo lungo: si va avanti'); res(); }, QUEUE_LIMIT); });
            return Promise.race([Promise.resolve().then(fn), limit]).finally(() => clearTimeout(timer));
        }).catch((e) => {
            S.resync = true;
            console.error('[godo]', e);
        }).then(() => {
            S.queueLen--;
            if (S.queueLen === 0) {
                if (S.resync) recover();
                if (S.relayout) relayout();
                syncInteract();
            }
        });
        return S.queue;
    }
    /** Dopo un evento andato storto: via i resti delle animazioni, tavolo e mano come dice il server. */
    function recover() {
        S.resync = false;
        try {
            S.gift = null;
            D.stack.style.visibility = '';
            $$('.gdt-packet, .gdt-prop', D.layer).forEach((n) => n.remove());
            $$(':scope > .gc', D.layer).forEach((n) => n.remove());
            if (gsap) gsap.killTweensOf($$('.gc, .gc-in', D.hand));
            S.hover = -1;
            if (S.match) layoutSeats();
            if (S.view || S.shownView) renderFull(S.view || S.shownView);
        } catch (e) {
            console.error('[godo] ripristino', e);
        }
        fetchState(true);
    }

    const rect = (el) => el.getBoundingClientRect();
    const center = (r) => ({ x: r.left + r.width / 2, y: r.top + r.height / 2 });
    const cardW = () => parseFloat(getComputedStyle(D.table).getPropertyValue('--cw')) || 80;
    function say(msg) {
        D.say.textContent = msg;
    }

    // ── Giocatori e posti ────────────────────────────────────────────────
    function member(uid, name) {
        return S.members.find((m) => (uid > 0 ? m.uid === uid : (!m.uid && m.name === name))) || null;
    }
    function buildPlayers() {
        const mp = S.match;
        S.players = mp ? mp.players.map((p, i) => {
            const m = member(p.uid, p.name);
            return { seat: i, uid: p.uid, name: p.name, bot: p.bot, avatar: p.uid > 0 ? '/includes/get_pfp.php?id=' + p.uid + '&size=128' : null, cosm: m && m.cosm ? m.cosm : null };
        }) : [];
    }
    const pname = (s) => (S.players[s] ? S.players[s].name : '?');

    /** Posizione (in % del tavolo) dell'i-esimo avversario su k: arco ellittico superiore. */
    function seatPos(i, k) {
        // Telefono in verticale: i posti stanno nella parte alta, il centro resta libero.
        const narrow = window.innerWidth < 700 && window.innerHeight > window.innerWidth;
        const a = Math.PI + ((i + 1) * Math.PI) / (k + 1);
        if (narrow) return { x: 50 + 41 * Math.cos(a), y: 29 + 21 * Math.sin(a) };
        return { x: 50 + 40 * Math.cos(a), y: 44 + 34 * Math.sin(a) };
    }

    function avatarHtml(p, size) {
        if (!p) return '';
        if (p.bot || !p.avatar) return `<span class="gdt-bot" aria-hidden="true">${esc((p.name || '?').slice(0, 1))}</span>`;
        return G.avatarHtml(p.avatar, size, p.cosm, '');
    }
    const timerSvg = '<svg class="gdt-timer" viewBox="0 0 70 70" aria-hidden="true"><circle class="t-bg" cx="35" cy="35" r="32"/><circle class="t-fg" cx="35" cy="35" r="32"/></svg>';

    /** La sleeve di chi gioca (slot cosmetico card_sleeve), o il retro classico GODO!. */
    function backHtml(p) {
        const html = window.CripsumCosm && window.CripsumCosm.sleeve && p && p.cosm && p.cosm.sl ? window.CripsumCosm.sleeve(p.cosm.sl) : '';
        return html || `<img src="${esc(G.card(null))}" alt="" draggable="false">`;
    }
    const myBack = () => backHtml(S.me !== null ? S.players[S.me] : null);

    /** Il titolo sotto nome e badge, con l'emblema del Set davanti se ha la Risonanza (come nel resto del sito). */
    function titleHtml(cosm) {
        const Cs = window.CripsumCosm;
        if (!cosm || !cosm.ti || !Cs) return '';
        return (cosm.m && Cs.emblem ? Cs.emblem(cosm.m) : '') + Cs.title(cosm.ti, C.lang, { small: true });
    }

    function seatHtml(p, mine) {
        return `<div class="gdt-seat${mine ? ' is-me' : ''}" data-seat="${p.seat}">
            ${mine || W ? '' : '<div class="gdt-fan"></div>'}
            <div class="gdt-av" data-pop="${p.seat}" role="button" tabindex="0" aria-label="${esc(p.name)}">${avatarHtml(p, 52)}${timerSvg}<span class="gdt-cnt">0</span></div>
            <div class="${mine ? 'gdt-me-col' : 'gdt-seat-col'}"><div class="gdt-nm">${G.nameHtml(p.name, p.cosm, true)}</div><div class="gdt-ti">${titleHtml(p.cosm)}</div><div class="gdt-chips"></div></div>
        </div>`;
    }

    function layoutSeats() {
        D.seats.innerHTML = '';
        D.me.innerHTML = '';
        S.fanOf = {};
        S.seatIdx = {};
        const n = S.players.length;
        if (!n) return;
        const base = S.me !== null ? S.me : -1;
        const order = [];
        for (let k = 1; k <= n; k++) {
            const s = (Math.max(0, base) + k) % n;
            if (s !== base) order.push(s);
        }
        if (base < 0 && order.length < n) order.unshift(0);
        const k = order.length;
        if (W) W.layout(k, { spect: base < 0 });
        order.forEach((s, i) => {
            const node = G.el(seatHtml(S.players[s], false));
            S.seatIdx[s] = i;
            if (W) {
                // Il ventaglio di questo posto sta sul tavolo, non dentro il nome.
                const fan = W.fanEl(i);
                if (fan) {
                    fan.dataset.seat = String(s);
                    S.fanOf[s] = fan;
                }
            } else {
                const pos = seatPos(i, k);
                node.style.left = pos.x + '%';
                node.style.top = pos.y + '%';
            }
            D.seats.appendChild(node);
        });
        D.seats.classList.toggle('is-many', k >= 7 || (k >= 5 && window.innerWidth < 700));
        if (base >= 0) {
            D.me.appendChild(G.el(seatHtml(S.players[base], true)));
            const rb = G.el(`<button type="button" class="gdt-react-btn" id="gdt-react" aria-label="${esc(t('react'))}" aria-haspopup="dialog">☺</button>`);
            D.me.appendChild(rb);
        }
        if (W) placeSeats();
        else aimFans();
        updatePad();
        if (window.CripsumCosm) window.CripsumCosm.observe(D.table);
    }

    /**
     * I nomi vanno dove il browser proietta il bordo del tavolo davanti a ogni posto; se due targhette si
     * toccano si scostano di lato, e nessuna esce dallo schermo.
     */
    function placeSeats() {
        if (!W) return;
        const box = rect(D.seats);
        const items = $$('.gdt-seat', D.seats).map((node) => {
            const p = W.seatScreen(S.seatIdx[Number(node.dataset.seat)]);
            const col = $('.gdt-seat-col', node);
            const w = Math.max(64, col ? col.offsetWidth : 0, $('.gdt-av', node).offsetWidth);
            return { node, x: p ? p.x - box.left : box.width / 2, y: p ? p.y - box.top : 80, w, h: node.offsetHeight };
        });
        const clamp = (it) => {
            const half = it.w / 2 + 6;
            it.x = Math.max(half, Math.min(box.width - half, it.x));
            it.y = Math.max(it.h + 2, it.y);
        };
        const touch = (a, b) => Math.abs(a.y - b.y) < (a.h + b.h) / 2 && Math.abs(b.x - a.x) < (a.w + b.w) / 2 + 8;
        items.forEach(clamp);
        // Di lato: ogni coppia che si tocca si allarga; il bordo dello schermo ferma la spinta (e la rimanda indietro).
        for (let it = 0; it < 16; it++) {
            items.sort((a, b) => a.x - b.x);
            let moved = false;
            for (let j = 1; j < items.length; j++) {
                const a = items[j - 1];
                const b = items[j];
                if (!touch(a, b)) continue;
                const push = ((a.w + b.w) / 2 + 8 - (b.x - a.x)) / 2 + 0.5;
                a.x -= push;
                b.x += push;
                clamp(a);
                clamp(b);
                moved = true;
            }
            if (!moved) break;
        }
        // Se due restano strette contro il bordo, quella piu' bassa scende quanto basta.
        for (let i = 0; i < items.length; i++) {
            for (let j = 0; j < items.length; j++) {
                const a = items[i];
                const b = items[j];
                if (i === j || !touch(a, b) || b.y < a.y || (b.y === a.y && j < i)) continue;
                b.y = a.y + b.h + 4;
            }
        }
        items.forEach((it) => {
            it.node.style.left = it.x.toFixed(1) + 'px';
            it.node.style.top = it.y.toFixed(1) + 'px';
        });
    }

    /** Ogni ventaglio guarda il centro del tavolo. */
    function aimFans() {
        if (W) return;
        const c = center(rect(D.center));
        $$('.gdt-seat', D.seats).forEach((node) => {
            const fan = $('.gdt-fan', node);
            if (!fan) return;
            const r = center(rect($('.gdt-av', node)));
            const ang = Math.atan2(c.y - r.y, c.x - r.x);
            const off = window.innerWidth < 700 ? 34 : 50;
            fan.style.transform = `translate(${Math.cos(ang) * off}px, ${Math.sin(ang) * off}px) rotate(${(ang * 180) / Math.PI + 90}deg)`;
        });
    }

    const seatNode = (s) => document.querySelector(`.gdt-seat[data-seat="${s}"]`);
    /** Il ventaglio coperto di un posto: sul tavolo nel mondo 2.5D, dentro il posto senza. */
    const fanOf = (s) => (W ? S.fanOf[s] : $('.gdt-fan', seatNode(s) || document.body)) || null;
    /** Da che parte arriva il suono di un posto (stereo). */
    const panOf = (s) => (W && s !== S.me && S.seatIdx[s] !== undefined ? W.seatPan(S.seatIdx[s]) : 0);
    function seatRect(s) {
        const node = seatNode(s);
        if (!node) return rect(D.center);
        // Il mio: una carta in piedi dove poggia la mano. Era tutta la fascia in basso: una carta che partiva da li' (Furto)
        // diventava grande quanto lo schermo.
        if (s === S.me) return handPileRect();
        const fan = fanOf(s);
        if (W && fan) {
            // Sul tavolo 2.5D le carte vanno nel ventaglio appoggiato sul panno, non sul nome.
            const cs = $$('.gc', fan).map(rect);
            if (cs.length) {
                const l = Math.min(...cs.map((c) => c.left)), t = Math.min(...cs.map((c) => c.top));
                const rr = Math.max(...cs.map((c) => c.right)), b = Math.max(...cs.map((c) => c.bottom));
                const w = Math.min(rr - l, cardW()), h = Math.min(b - t, cardW() * 1.5);
                return { left: (l + rr) / 2 - w / 2, top: (t + b) / 2 - h / 2, width: w, height: h };
            }
            const f = rect(fan);
            return { left: f.left - 12, top: f.top - 18, width: 24, height: 36 };
        }
        const r = rect($('.gdt-av', node));
        if (fan) {
            const f = rect(fan);
            return { left: (f.left + r.left) / 2 + r.width / 4, top: (f.top + r.top) / 2, width: r.width / 2, height: r.height / 2 };
        }
        return r;
    }

    /** Il ventaglio coperto: al massimo 10 carte, con la sleeve del giocatore. */
    function renderFan(s, n) {
        const node = seatNode(s);
        if (!node || s === S.me) return;
        const fan = fanOf(s);
        $('.gdt-cnt', node).textContent = n;
        if (!fan) return;
        const m = Math.min(10, n);
        const have = fan.children.length;
        const p = S.players[s];
        for (let i = have; i < m; i++) {
            fan.appendChild(G.el(`<div class="gc is-down"><div class="gc-in"><div class="gc-f"></div><div class="gc-b">${backHtml(p)}</div></div></div>`));
        }
        for (let i = have - 1; i >= m; i--) fan.children[i].remove();
        const spread = Math.min(54, 8 + m * 5);
        Array.from(fan.children).forEach((c, i) => {
            const rot = m > 1 ? -spread / 2 + (spread * i) / (m - 1) : 0;
            set(c, { rotation: rot, x: 0, y: 0 });
        });
    }

    // ── Carte ────────────────────────────────────────────────────────────
    function cardLabel(c) {
        if (!c) return '';
        if (c.c === 'k') return (C.chaos[c.v] && C.chaos[c.v].name) || (L.preset ? '' : '') || c.v;
        return t('c_' + c.c) + ' ' + c.v;
    }
    function cardTip(c) {
        if (!c) return '';
        if (C.chaos[c.v]) return C.chaos[c.v].name + ': ' + C.chaos[c.v].desc;
        return C.special[c.v] || '';
    }
    function cardEl(c, faceUp = true, back = null) {
        const node = G.el(`<div class="gc${faceUp ? '' : ' is-down'}"><div class="gc-in"><div class="gc-f">${c ? `<img src="${esc(G.card(c))}" alt="${esc(cardLabel(c))}" draggable="false">` : ''}</div><div class="gc-b">${back || backHtml(null)}</div></div></div>`);
        if (c) {
            node.dataset.id = c.id;
            node.dataset.c = c.c;
            node.dataset.v = c.v;
            const tip = cardTip(c);
            if (tip) node.title = tip;
        }
        return node;
    }
    function flipUp(node, d = 0.35) {
        node.classList.remove('is-down');
        const inner = $('.gc-in', node);
        if (!gsap) return Promise.resolve();
        return to(inner, { rotationY: 0, duration: dur(d), ease: 'power2.out', startAt: { rotationY: 180 } });
    }

    /** Una carta che vola da un rettangolo a un altro, sopra a tutto (livello #gdt-layer). */
    function fly(c, from, toR, opts = {}) {
        const w = cardW();
        const node = cardEl(c, opts.faceUp !== false && !!c, opts.back);
        node.style.left = '0px';
        node.style.top = '0px';
        node.style.width = w + 'px';
        node.style.height = w * 1.5 + 'px';
        D.layer.appendChild(node);
        const a = center(from);
        const b = center(toR);
        // Mai piu' grande di una carta e mezza, qualunque rettangolo arrivi.
        const sx = Math.max(0.3, Math.min(1.5, (from.width || w) / w));
        const ex = Math.max(0.3, Math.min(1.5, (toR.width || w) / w));
        set(node, { x: a.x - w / 2, y: a.y - w * 0.75, scale: opts.fromScale || sx, rotation: opts.fromRot || 0 });
        if (!gsap) {
            node.remove();
            return Promise.resolve();
        }
        const t1 = gsap.timeline({ onComplete: () => { if (!opts.keep) node.remove(); } });
        if (opts.delay) {
            // In attesa del suo momento non si vede: prima stavano tutte impilate in piedi sopra al mazzo.
            node.style.visibility = 'hidden';
            t1.call(() => { node.style.visibility = ''; }, [], opts.delay);
        }
        const midX = (a.x + b.x) / 2 + (opts.bend || 0);
        const midY = Math.min(a.y, b.y) - (opts.arc === undefined ? 90 : opts.arc);
        const motion = window.MotionPathPlugin && opts.arc !== null // arc null: dritta
            ? { motionPath: { path: [{ x: a.x - w / 2, y: a.y - w * 0.75 }, { x: midX - w / 2, y: midY - w * 0.75 }, { x: b.x - w / 2, y: b.y - w * 0.75 }], curviness: 1.25 } }
            : { x: b.x - w / 2, y: b.y - w * 0.75 };
        t1.to(node, Object.assign({ duration: dur(opts.d || 0.55), ease: opts.ease || 'power2.inOut', rotation: opts.rot === undefined ? (Math.random() * 30 - 15) : opts.rot, scale: opts.toScale || ex }, motion), opts.delay || 0);
        if (opts.flip && c) {
            t1.call(() => node.classList.remove('is-down'), [], (opts.delay || 0) + dur((opts.d || 0.55) * 0.35));
            t1.fromTo($('.gc-in', node), { rotationY: 180 }, { rotationY: 0, duration: dur((opts.d || 0.55) * 0.5), ease: 'power1.out' }, (opts.delay || 0) + dur((opts.d || 0.55) * 0.25));
        }
        if (opts.fade) t1.to(node, { opacity: 0, duration: dur(0.15) }, '>-0.12');
        return done(t1).then(() => node);
    }

    // ── Mani che passano di posto: mazzetti veri che viaggiano ──────────────
    // Scambia Mano / 7, Vortice / 0, Rimescola Tutto. Il ventaglio di chi cede si chiude in un mazzetto (la mia mano
    // si raccoglie e si gira), il mazzetto si solleva, viaggia su una curva fino al posto nuovo e li' si riapre.
    // Prima volava una carta sola che svaniva a meta' strada e poi i ventagli cambiavano di colpo.
    const tableMid = () => (W && W.midScreen && W.midScreen()) || center(rect(D.center));
    // A scheda nascosta niente scene: si mette subito lo stato finale, cosi' tornando la partita non e' rimasta indietro.
    const smooth = () => !!gsap && !G.reduced() && !document.hidden;

    /** Un mazzetto coperto (fino a 6 strati: lo spessore dice quante carte) sopra a tutto, centrato in r. */
    function packetEl(n, back, r) {
        const w = cardW();
        const layers = Math.max(1, Math.min(6, Math.ceil(n / 2)));
        let html = '';
        for (let i = 0; i < layers; i++) html += `<div class="gdt-pk-c" style="--i:${i}"><div class="gc is-down"><div class="gc-in"><div class="gc-f"></div><div class="gc-b">${back}</div></div></div></div>`;
        const node = G.el(`<div class="gdt-packet" style="width:${w}px;height:${w * 1.5}px">${html}</div>`);
        D.layer.appendChild(node);
        const c = center(r);
        set(node, { x: c.x - w / 2, y: c.y - w * 0.75, scale: Math.max(0.3, (r.width || w) / w), rotation: 0, opacity: 1 });
        return node;
    }
    /**
     * Il mazzetto va nel rettangolo toR. via: punti di passaggio (schermo); senza, una curva piegata di bend px.
     * Si solleva verso chi guarda a meta' strada (scala piu' grande) e si posa all'arrivo.
     */
    function movePacket(node, toR, opts = {}) {
        const w = cardW();
        const b = center(toR);
        const x0 = gsap.getProperty(node, 'x'), y0 = gsap.getProperty(node, 'y');
        const s0 = gsap.getProperty(node, 'scale');
        const s1 = opts.toScale || Math.max(0.3, (toR.width || w) / w);
        const end = { x: b.x - w / 2, y: b.y - w * 0.75 };
        let path;
        if (opts.via) path = [{ x: x0, y: y0 }, ...opts.via.map((p) => ({ x: p.x - w / 2, y: p.y - w * 0.75 })), end];
        else {
            // Una curva sola, piegata di lato rispetto alla linea dritta (due mazzetti che si incrociano piegano opposti).
            const dx = end.x - x0, dy = end.y - y0, len = Math.hypot(dx, dy) || 1;
            const bend = opts.bend === undefined ? len * 0.22 : opts.bend;
            // La curva resta dentro lo schermo (sul telefono il tavolo e' stretto).
            const mx = Math.max(w * 0.1, Math.min(window.innerWidth - w * 1.1, (x0 + end.x) / 2 - (dy / len) * bend));
            const my = Math.max(w * 0.1, Math.min(window.innerHeight - w * 1.6, (y0 + end.y) / 2 + (dx / len) * bend));
            path = [{ x: x0, y: y0 }, { x: mx, y: my }, end];
        }
        const d = dur(opts.d || 0.85);
        const t1 = gsap.timeline({ delay: opts.delay || 0 });
        t1.to(node, { duration: d, ease: 'power2.inOut', motionPath: window.MotionPathPlugin ? { path, curviness: 1.2 } : undefined,
            x: window.MotionPathPlugin ? undefined : end.x, y: window.MotionPathPlugin ? undefined : end.y, rotation: opts.rot || 0 }, 0);
        // Si solleva verso chi guarda, poco se e' gia' grande (la mia mano): mai piu' di una carta e mezza.
        const top = Math.min(1.5, Math.max(s0, s1) * (opts.lift || (Math.max(s0, s1) >= 0.85 ? 1.08 : 1.22)));
        t1.to(node, { scale: top, duration: d * 0.45, ease: 'sine.out' }, 0);
        t1.to(node, { scale: s1, duration: d * 0.55, ease: 'sine.inOut' }, d * 0.45);
        return done(t1);
    }
    /** Il ventaglio coperto di un posto si chiude: le carte ruotano una sull'altra. */
    function closeFan(s, d = 0.3) {
        const fan = fanOf(s);
        if (!fan || !fan.children.length) return Promise.resolve();
        return to(Array.from(fan.children), { rotation: 0, x: 0, y: 0, duration: dur(d), ease: 'power2.in', stagger: { each: dur(0.01), from: 'edges' } });
    }
    /** Il ventaglio si riapre (dopo renderFan le carte partono chiuse e si aprono). */
    function openFan(s, n, d = 0.45) {
        renderFan(s, n);
        const fan = fanOf(s);
        if (!fan || !smooth()) return Promise.resolve();
        const cards = Array.from(fan.children);
        const rots = cards.map((c) => gsap.getProperty(c, 'rotation'));
        set(cards, { rotation: 0 });
        return done(gsap.to(cards, { rotation: (i) => rots[i], duration: dur(d), ease: 'back.out(1.5)', stagger: dur(0.012) }));
    }
    /** Dove si raccoglie la mia mano: una carta in piedi sul punto d'appoggio del ventaglio. */
    function handPileRect() {
        const o = rect(D.hand);
        const w = cardW();
        return { left: o.left - w / 2, top: o.top - w * 1.5, width: w, height: w * 1.5 };
    }
    /** La mia mano si raccoglie in un mazzetto e si gira a faccia in giu' (col retro della mia sleeve). */
    async function closeHand(d = 0.32) {
        const nodes = $$('.gc', D.hand);
        if (!nodes.length) return;
        const n = nodes.length;
        const inners = nodes.map((nd) => $('.gc-in', nd)).filter(Boolean);
        // Prima si fermano i movimenti in corso (ventaglio, inclinazione sotto il mouse): niente da sovrascrivere.
        gsap.killTweensOf(nodes);
        gsap.killTweensOf(inners);
        S.hover = -1;
        nodes.forEach((nd) => { const b = $('.gc-b', nd); if (b) b.innerHTML = myBack(); });
        await done(gsap.to(nodes, { x: (i) => (i - (n - 1) / 2) * 0.8, y: (i) => -i * 0.35, rotation: 0, scale: 1, duration: dur(d), ease: 'power3.inOut', stagger: { each: dur(0.01), from: 'edges' } }));
        await done(gsap.to(inners, { rotationY: 180, rotationX: 0, duration: dur(0.26), ease: 'power2.inOut' }));
        // Coperte come dice il CSS (.is-down): se qualcosa le ridisegna adesso, restano coperte e si rigirano bene.
        nodes.forEach((nd) => nd.classList.add('is-down'));
        gsap.set(inners, { clearProps: 'transform' });
    }
    /** La mano nuova arriva coperta dal mazzetto, si apre a ventaglio e si gira carta per carta. */
    async function openHand(cards) {
        S.hand.slice().forEach((h) => handRemove(h.id));
        S.sel = [];
        cards.forEach((c) => {
            const node = cardEl(c, false, myBack());
            node.setAttribute('role', 'option');
            D.hand.appendChild(node);
            S.hand.push(c);
            attachDrag(node);
            set(node, { x: 0, y: 0, rotation: 0, scale: 1 });
        });
        layoutHand(true, 0.5);
        await sleep(dur(0.32) * 1000);
        const nodes = $$('.gc.is-down', D.hand);
        await Promise.all(nodes.map((nd, i) => sleep(i * dur(0.03) * 1000).then(() => flipUp(nd, 0.3))));
    }
    /**
     * Un gruppo di mani si sposta: moves = [{ from: posto, to: posto }], counts = carte nuove per posto, mine = la
     * mia mano nuova (se mi tocca). path(from, to, a, b) da' le opzioni del viaggio (curva, punti di passaggio).
     */
    async function moveHands(moves, counts, mine, path) {
        const me = S.me;
        // 1. Si chiudono i ventagli (e la mia mano), poi al loro posto compaiono i mazzetti.
        const froms = moves.map((m) => m.from);
        await Promise.all(froms.map((s) => (s === me ? closeHand() : closeFan(s))));
        const rects = {};
        moves.forEach((m) => { rects[m.from] = s2rect(m.from); rects[m.to] = rects[m.to] || s2rect(m.to); });
        const packs = moves.map((m) => {
            const n = m.from === me ? S.hand.length : countOf(m.from);
            return { m, node: packetEl(Math.max(1, n), backHtml(S.players[m.from]), rects[m.from]) };
        });
        froms.forEach((s) => {
            if (s === me) { S.hand.slice().forEach((h) => handRemove(h.id)); } else renderFan(s, 0);
        });
        // 2. Il viaggio.
        SFX.play('draw');
        await Promise.all(packs.map(({ m, node }, i) => movePacket(node, rects[m.to], Object.assign({ delay: dur(0.04) * i }, path(m.from, m.to, center(rects[m.from]), center(rects[m.to]))))));
        // 3. All'arrivo il mazzetto sparisce dentro il ventaglio che si apre (o nella mia mano).
        const lands = packs.map(({ m, node }) => {
            gsap.to(node, { opacity: 0, duration: dur(0.14), onComplete: () => node.remove() });
            SFX.play('deal');
            if (m.to === me) return openHand(mine || []);
            return openFan(m.to, counts[m.to]);
        });
        await Promise.all(lands);
    }
    /** Il rettangolo di un posto pensato per il mazzetto: per me il punto della mano, per gli altri il ventaglio. */
    function s2rect(s) {
        return seatRect(s);
    }

    /**
     * Le mani cambiano posto con l'animazione. Se qualcosa va storto si mette subito lo stato finale (mano nuova,
     * ventagli giusti, nessun mazzetto in giro): il gioco non resta mai a meta'.
     */
    async function handsMove(run, e, counts) {
        S.handMove = true;
        try {
            await run();
        } catch (err) {
            console.error('[godo] mani che cambiano posto', err);
            $$('.gdt-packet', D.layer).forEach((n) => n.remove());
            if (e.mine) replaceHand(e.mine);
            Object.keys(counts || {}).forEach((s) => renderFan(Number(s), counts[s]));
        } finally {
            S.handMove = false;
        }
    }
    /** Scambia Mano o 7: i due mazzetti si incrociano su due curve opposte. */
    async function animSwap(e) {
        if (!smooth()) {
            if (e.mine) replaceHand(e.mine);
            renderFan(e.a, e.na);
            renderFan(e.b, e.nb);
            return;
        }
        SFX.play('shuffle');
        const counts = { [e.a]: e.na, [e.b]: e.nb };
        await moveHands([{ from: e.a, to: e.b }, { from: e.b, to: e.a }], counts, e.mine, () => ({ d: 0.9, rot: 0 }));
    }
    /** Vortice o 0: tutti i mazzetti girano attorno al tavolo, nel verso del giro, fino al posto dopo. */
    async function animRotate(e) {
        const seats = Object.keys(e.counts).map(Number);
        if (!smooth() || seats.length < 2) {
            if (e.mine) replaceHand(e.mine);
            seats.forEach((s) => renderFan(s, e.counts[s]));
            return;
        }
        SFX.play('shuffle');
        const c = tableMid();
        const moves = seats.map((s) => ({ from: s, to: seats[(seats.indexOf(s) + (e.dir > 0 ? 1 : seats.length - 1)) % seats.length] }));
        await moveHands(moves, e.counts, e.mine, (from, to, a, b) => {
            // Lungo l'arco attorno al centro: angoli e distanze tra partenza e arrivo, nel verso del giro
            // (sullo schermo, con y in giu', il verso orario fa crescere l'angolo).
            const a0 = Math.atan2(a.y - c.y, a.x - c.x), a1 = Math.atan2(b.y - c.y, b.x - c.x);
            const r0 = Math.hypot(a.x - c.x, a.y - c.y), r1 = Math.hypot(b.x - c.x, b.y - c.y);
            let dA = a1 - a0;
            if (e.dir > 0) { while (dA <= 0) dA += Math.PI * 2; } else { while (dA >= 0) dA -= Math.PI * 2; }
            const via = [1, 2].map((k) => {
                const f = k / 3, ang = a0 + dA * f, rr = (r0 + (r1 - r0) * f) * 0.86;
                return { x: c.x + Math.cos(ang) * rr, y: c.y + Math.sin(ang) * rr };
            });
            return { via, d: 1.05, rot: e.dir > 0 ? 8 : -8, lift: 1.15 };
        });
    }
    /** Rimescola Tutto: tutte le mani al centro, un mazzo solo che si mescola, poi si distribuisce a tutti. */
    async function animShuffle(e) {
        const seats = Object.keys(e.counts).map(Number);
        if (!smooth()) {
            if (e.mine) replaceHand(e.mine);
            seats.forEach((s) => renderFan(s, e.counts[s]));
            return;
        }
        const me = S.me;
        const w = cardW();
        const c = tableMid();
        const mid = { left: c.x - w / 2, top: c.y - w * 0.75, width: w, height: w * 1.5 };
        // 1. Tutte le mani si chiudono e volano al centro.
        await Promise.all(seats.map((s) => (s === me ? closeHand() : closeFan(s))));
        const rects = {};
        seats.forEach((s) => { rects[s] = s2rect(s); });
        const total = seats.reduce((n, s) => n + (s === me ? S.hand.length : countOf(s)), 0);
        const packs = seats.map((s) => packetEl(Math.max(1, s === me ? S.hand.length : countOf(s)), backHtml(S.players[s]), rects[s]));
        seats.forEach((s) => { if (s === me) S.hand.slice().forEach((h) => handRemove(h.id)); else renderFan(s, 0); });
        SFX.play('draw');
        await Promise.all(packs.map((node, i) => movePacket(node, mid, { delay: dur(0.05) * i, d: 0.7, bend: 0, lift: 1.12, rot: (i % 2 ? 6 : -6) })));
        const deck = packetEl(Math.max(12, total), backHtml(null), mid);
        packs.forEach((node) => node.remove());
        // 2. Il mazzo si divide in due, le carte cadono alternate dalle due meta' e si ricompone (due volte).
        SFX.play('shuffle');
        for (let round = 0; round < 2; round++) {
            const L = packetEl(8, backHtml(null), mid);
            const R = packetEl(8, backHtml(null), mid);
            set(deck, { opacity: 0 });
            await Promise.all([
                to(L, { x: `-=${w * 0.62}`, rotation: -9, duration: dur(0.22), ease: 'power2.out' }),
                to(R, { x: `+=${w * 0.62}`, rotation: 9, duration: dur(0.22), ease: 'power2.out' }),
            ]);
            const drops = [];
            for (let k = 0; k < 10; k++) {
                const from = k % 2 ? R : L;
                const fr = from.getBoundingClientRect();
                drops.push(fly(null, { left: fr.left, top: fr.top, width: w, height: w * 1.5 }, mid, { faceUp: false, back: backHtml(null), d: 0.2, delay: k * dur(0.035), arc: 14, rot: (k % 2 ? 3 : -3), fade: true }));
            }
            await Promise.all(drops);
            await Promise.all([to(L, { x: `+=${w * 0.62}`, rotation: 0, duration: dur(0.18), ease: 'power2.in' }), to(R, { x: `-=${w * 0.62}`, rotation: 0, duration: dur(0.18), ease: 'power2.in' })]);
            L.remove();
            R.remove();
            set(deck, { opacity: 1 });
            await to(deck, { scale: 1.06, duration: dur(0.08), yoyo: true, repeat: 1, ease: 'sine.inOut' });
        }
        // 3. Si distribuisce, una carta a testa per giro, cominciando da chi viene dopo chi ha giocato la carta.
        const ring = seats.filter((s) => s > e.s).concat(seats.filter((s) => s <= e.s));
        const need = {};
        ring.forEach((s) => { need[s] = e.counts[s] || 0; });
        const got = {};
        ring.forEach((s) => { got[s] = 0; });
        const mine = (e.mine || []).slice();
        const sum = ring.reduce((n, s) => n + need[s], 0);
        const gap = Math.min(0.05, 1.6 / Math.max(1, sum));
        const jobs = [];
        let k = 0;
        const handOrigin = handPileRect();
        for (let r = 0, left = sum; left > 0; r++) {
            for (const s of ring) {
                if (r >= need[s]) continue;
                left--;
                const delay = k * dur(gap);
                k++;
                if (s === me) {
                    const card = mine[r];
                    jobs.push(fly(null, mid, handOrigin, { faceUp: false, back: myBack(), delay, d: 0.36, arc: 30, rot: 0 }).then((node) => {
                        node.remove();
                        if (!card) return;
                        const nd = cardEl(card, false, myBack());
                        nd.setAttribute('role', 'option');
                        D.hand.appendChild(nd);
                        S.hand.push(card);
                        attachDrag(nd);
                        set(nd, { x: 0, y: 0, rotation: 0, scale: 1 });
                        layoutHand(true, 0.4);
                        SFX.play('deal');
                    }));
                } else {
                    jobs.push(fly(null, mid, rects[s], { faceUp: false, back: backHtml(S.players[s]), delay, d: 0.36, arc: 36, fade: true }).then(() => {
                        got[s]++;
                        renderFan(s, got[s]);
                    }));
                }
            }
        }
        gsap.to(deck, { scale: 0.7, opacity: 0, duration: dur(gap * sum + 0.3), ease: 'power1.in', onComplete: () => deck.remove() });
        await Promise.all(jobs);
        await sleep(dur(0.2) * 1000);
        const downs = $$('.gc.is-down', D.hand);
        await Promise.all(downs.map((nd, i) => sleep(i * dur(0.03) * 1000).then(() => flipUp(nd, 0.3))));
    }

    // ── Le altre carte Caos: oggetti veri sul tavolo (assets/godo/props.js) ──
    // Calamita, specchio, lente, pacco e bomba partono dagli scarti (dove e' caduta la carta), fanno il loro lavoro
    // davanti ai posti giusti e spariscono. Niente onde o carte grandi quanto lo schermo: prima il Furto subito da me
    // faceva volare una carta larga quanto tutta la fascia della mano (il posto «mio» era quel rettangolo li').
    const P = window.GODOPROPS || null;
    const staged = () => smooth() && !!P;

    /** Un oggetto sopra al tavolo, centrato in p (schermo). */
    function propEl(html, w, h, p, cls = '') {
        const node = G.el(`<div class="gdt-prop ${cls}" style="width:${w.toFixed(1)}px;height:${h.toFixed(1)}px">${html}</div>`);
        D.layer.appendChild(node);
        set(node, { xPercent: -50, yPercent: -50, x: p.x, y: p.y });
        return node;
    }
    /** run riceve make(): gli oggetti che crea spariscono sempre alla fine, anche se qualcosa va storto a meta'. */
    async function withProps(run) {
        const made = [];
        try {
            await run((...a) => { const n = propEl(...a); made.push(n); return n; });
        } finally {
            made.forEach((n) => n.remove());
        }
    }
    /** Sposta un oggetto in p su una curva dolce (bend: quanto piega di lato, in px; positivo e negativo piegano opposti). */
    function glide(node, p, o = {}) {
        const x0 = gsap.getProperty(node, 'x'), y0 = gsap.getProperty(node, 'y');
        const dx = p.x - x0, dy = p.y - y0, len = Math.hypot(dx, dy) || 1;
        const bend = o.bend === undefined ? len * 0.16 : o.bend;
        const mid = { x: (x0 + p.x) / 2 - (dy / len) * bend, y: (y0 + p.y) / 2 + (dx / len) * bend - (o.arc || 0) };
        const vars = { duration: dur(o.d || 0.6), ease: o.ease || 'power2.inOut' };
        if (window.MotionPathPlugin) vars.motionPath = { path: [{ x: x0, y: y0 }, mid, { x: p.x, y: p.y }], curviness: 1.2 };
        else Object.assign(vars, { x: p.x, y: p.y });
        ['rotation', 'scale', 'opacity'].forEach((k) => { if (o[k] !== undefined) vars[k] = o[k]; });
        return to(node, vars);
    }
    /**
     * Un punto davanti a un posto, a d px dalle sue carte verso il centro del tavolo, sempre dentro lo schermo.
     * rot: di quanto girare un oggetto che guarda in basso perche' guardi le carte di quel posto.
     */
    function before(s, d) {
        const w = cardW();
        const c = center(s2rect(s));
        const m = tableMid();
        const a = Math.atan2(m.y - c.y, m.x - c.x);
        const x = Math.max(w * 0.8, Math.min(window.innerWidth - w * 0.8, c.x + Math.cos(a) * d));
        const y = Math.max(w * 0.9, Math.min(window.innerHeight - w * 0.9, c.y + Math.sin(a) * d));
        return { x, y, rot: (Math.atan2(c.y - y, c.x - x) * 180) / Math.PI - 90 };
    }
    const boxAt = (p, w) => ({ left: p.x - w / 2, top: p.y - w * 0.75, width: w, height: w * 1.5 });
    /** L'angolo b espresso nel giro piu' vicino ad a: si gira sempre dalla parte corta. */
    const nearTurn = (a, b) => b + Math.round((a - b) / 360) * 360;
    /** Le carte di un posto, dalla prima all'ultima: le mie o quelle coperte del ventaglio. */
    const cardsOf = (s) => (s === S.me ? S.hand.map((c) => handNode(c.id)).filter(Boolean) : Array.from((fanOf(s) || { children: [] }).children));

    /** Furto: la calamita va davanti alla vittima, una carta si stacca, ci resta attaccata e viaggia fino a chi ruba. */
    async function animSteal(e) {
        const me = S.me;
        const c = e.mine && e.mine[0] ? e.mine[0] : null;
        const lose = () => {
            if (e.target !== me) renderFan(e.target, Math.max(0, countOf(e.target) - 1));
            else {
                if (c) handRemove(c.id);
                layoutHand(true, 0.35);
            }
        };
        if (!staged()) {
            lose();
            if (e.s !== me) renderFan(e.s, countOf(e.s) + 1);
            else if (c) {
                handAdd(c);
                layoutHand(true);
            }
            return;
        }
        await withProps(async (make) => {
            const w = cardW();
            const cs = 0.85;
            const mine = e.target === me; // me la rubano: la carta la vedo, le altre viaggiano coperte
            const back = backHtml(S.players[e.target]);
            const a = before(e.target, w * (mine ? 2.3 : 1.85));
            const mag = make(`<div class="gdt-prop-card" style="--cw:${(w * cs).toFixed(1)}px;--ch:${(w * cs * 1.5).toFixed(1)}px"></div>${P.magnet()}`, w * 1.5, w * 1.71, center(rect(D.pile)), 'is-magnet');
            const slot = $('.gdt-prop-card', mag);
            slot.appendChild(cardEl(mine ? c : null, mine && !!c, back));
            // 1. Esce dalla carta appena giocata e punta la mano della vittima.
            set(mag, { scale: 0.2, rotation: nearTurn(a.rot, 0) });
            SFX.play('draw');
            await Promise.all([glide(mag, a, { d: 0.5, rotation: a.rot }), to(mag, { scale: 1, duration: dur(0.4), ease: 'back.out(1.7)' })]);
            // 2. Tira: le carte tremano verso di lei.
            mag.classList.add('is-pull');
            SFX.play('magnet', null, panOf(e.target));
            const shaken = cardsOf(e.target).map((n) => (mine ? $('.gc-in', n) : n)).filter(Boolean);
            await Promise.all([
                to(shaken, { x: 'random(-2.4, 2.4)', duration: dur(0.05), repeat: 7, repeatRefresh: true, ease: 'none' }),
                to(mag, { rotation: a.rot + 3, duration: dur(0.07), repeat: 5, yoyo: true, ease: 'sine.inOut' }),
            ]);
            if (mine) gsap.set(shaken, { clearProps: 'transform' });
            else set(shaken, { x: 0 });
            // 3. Una carta si stacca e ci si attacca.
            const at = center(rect(slot));
            const node = mine && c ? handNode(c.id) : null;
            const list = cardsOf(e.target);
            const from = node ? rect(node) : rect(list[Math.floor(list.length / 2)] || D.center);
            const opts = { faceUp: mine && !!c, back, d: 0.3, arc: null, ease: 'power2.in', rot: a.rot, toScale: cs, keep: true };
            if (node) Object.assign(opts, { fromScale: 1, fromRot: gsap.getProperty(node, 'rotation') });
            lose();
            const stuck = await fly(mine ? c : null, from, boxAt(at, w * cs), opts);
            stuck.remove();
            slot.style.visibility = 'visible';
            mag.classList.remove('is-pull');
            SFX.play('clack', null, panOf(e.target));
            await to(mag, { scale: 1.12, duration: dur(0.07), yoyo: true, repeat: 1, ease: 'sine.out' });
            // 4. Il viaggio fino a chi ruba, e la carta cade nella sua mano.
            const b = before(e.s, w * (e.s === me ? 2.6 : 2));
            await glide(mag, b, { d: 0.65, rotation: nearTurn(a.rot, b.rot) });
            const p = center(rect(slot));
            slot.style.visibility = 'hidden';
            const gone = to(mag, { scale: 0.3, opacity: 0, duration: dur(0.28), ease: 'power2.in' });
            if (e.s === me) {
                if (c) {
                    const nd = handAdd(c, boxAt(p, w * cs));
                    layoutHand(true, 0.4);
                    await sleep(dur(0.3) * 1000);
                    await flipUp(nd, 0.3);
                }
            } else {
                await fly(mine ? c : null, boxAt(p, w * cs), seatRect(e.s), { faceUp: mine && !!c, back, d: 0.26, arc: null, fromRot: b.rot, rot: b.rot, fade: true, ease: 'power2.in' });
                renderFan(e.s, countOf(e.s) + 1);
            }
            SFX.play('deal');
            await gone;
        });
    }

    /** Specchio: lo scudo si alza davanti a chi l'ha giocato, il cumulo ci sbatte contro e rimbalza su chi l'ha mandato. */
    async function animReflect(e) {
        if (!staged()) {
            banner(t('e_reflect', pname(e.s), pname(e.to)), 'gdt-bn-small', 0.6);
            return;
        }
        const n = Number(e.n) || 0;
        const from = center(rect(D.stack.hidden ? D.pile : D.stack));
        D.stack.style.visibility = 'hidden';
        try {
            await withProps(async (make) => {
                const w = cardW();
                const m = before(e.s, w * (e.s === S.me ? 2.4 : 1.35));
                const mir = make(P.mirror(), w * 1.6, w * 2.04, m, 'is-mirror');
                const num = make(`<div class="gdt-stack${n >= 16 ? ' is-inferno' : n >= 8 ? ' is-hot' : ''}"><b>+${n}</b></div>`, 90, 42, from, 'is-stack');
                gsap.set(mir, { scale: 0.4, rotationY: -100, opacity: 0, transformPerspective: 700 });
                SFX.play('draw', null, panOf(e.s));
                // Se l'ho giocato io so gia' cosa succede, e la scritta starebbe sotto allo specchio.
                if (e.s !== S.me) banner(t('e_reflect', pname(e.s), pname(e.to)), 'gdt-bn-small gdt-bn-low', 0.8);
                await Promise.all([
                    to(mir, { scale: 1, rotationY: 0, opacity: 1, duration: dur(0.42), ease: 'back.out(1.5)' }),
                    to(num, { scale: 1.2, duration: dur(0.36), ease: 'sine.out' }),
                ]);
                // Il cumulo prende la rincorsa e parte verso lo specchio.
                const back = { x: from.x + (from.x - m.x) * 0.08, y: from.y + (from.y - m.y) * 0.08 };
                await glide(num, back, { d: 0.16, bend: 0, ease: 'sine.out' });
                await glide(num, m, { d: 0.3, bend: 0, ease: 'power3.in' });
                // L'urto: lo specchio arretra, il riflesso lo attraversa.
                mir.classList.add('is-hit');
                SFX.play('glass', null, panOf(e.s));
                FX.sparks(m.x, m.y, '#ffffff', 9);
                const len = Math.hypot(m.x - from.x, m.y - from.y) || 1;
                const kick = { x: ((m.x - from.x) / len) * 14, y: ((m.y - from.y) / len) * 14 };
                to(mir, { x: '+=' + kick.x, y: '+=' + kick.y, duration: dur(0.09), ease: 'power2.out' })
                    .then(() => to(mir, { x: m.x, y: m.y, duration: dur(0.5), ease: 'elastic.out(1, 0.45)' }));
                // Rimbalza su chi l'aveva mandato.
                const dest = before(e.to, w * (e.to === S.me ? 1.5 : 0.5));
                await glide(num, dest, { d: 0.55, ease: 'power1.out', scale: 1.35 });
                seatPulse(e.to, '#ff7a2e');
                SFX.play('stack', n, panOf(e.to));
                await Promise.all([
                    to(num, { scale: 0.5, opacity: 0, duration: dur(0.24), ease: 'power2.in' }),
                    to(mir, { scale: 0.5, rotationY: 80, opacity: 0, duration: dur(0.28), ease: 'power2.in' }),
                ]);
            });
        } finally {
            D.stack.style.visibility = '';
        }
    }

    /** Sbirciata: la lente con l'occhio passa sulle carte del bersaglio, che si sollevano una dopo l'altra. */
    async function animPeek(e) {
        const me = S.me;
        const show = () => {
            if (!e.mine) return;
            S.view = Object.assign({}, S.view, { peek: { target: e.target, until: e.until, cards: e.mine } });
            renderPeek(S.view);
        };
        const cards = cardsOf(e.target);
        // Chi e' osservato lo sa subito, e resta scritto finche' dura (renderWatched).
        if (e.target === me) renderWatched({ by: e.s, until: e.until });
        if (!staged() || !cards.length) {
            show();
            return;
        }
        await withProps(async (make) => {
            const w = cardW();
            const mine = e.target === me;
            const start = center(rect(D.pile));
            const lens = make(P.lens(), w * (mine ? 2.1 : 1.7), w * (mine ? 2.1 : 1.7), start, 'is-lens');
            gsap.set(lens, { xPercent: -40.8, yPercent: -40.8, transformOrigin: '40.8% 40.8%', scale: 0.2, rotation: -40 });
            const spot = (n) => { const r = center(rect(n)); return { x: r.x, y: r.y - (mine ? w * 0.2 : 0) }; };
            let a = spot(cards[0]);
            let b = spot(cards[cards.length - 1]);
            if (a.x > b.x) [a, b] = [b, a];
            if (!mine && e.s !== me) banner(t('e_peek', pname(e.s), pname(e.target)), 'gdt-bn-small gdt-bn-low', 1);
            SFX.play('draw', null, panOf(e.s));
            await Promise.all([glide(lens, a, { d: 0.5, rotation: 0 }), to(lens, { scale: 1, duration: dur(0.42), ease: 'back.out(1.6)' })]);
            lens.classList.add('is-blink');
            SFX.play('peek', null, panOf(e.target));
            // La passata: la pupilla segue, le carte sotto la lente si alzano un momento.
            const sweep = 0.85;
            const iris = $('.gp-iride', lens);
            const order = cards.slice().sort((n1, n2) => center(rect(n1)).x - center(rect(n2)).x);
            const lift = mine ? w * 0.16 : (parseFloat(getComputedStyle(order[0]).width) || 30) * 0.3;
            const rise = order.map((n, i) => {
                const rot = mine ? 0 : (gsap.getProperty(n, 'rotation') * Math.PI) / 180;
                return to(mine ? $('.gc-in', n) : n, { x: Math.sin(rot) * lift, y: -Math.cos(rot) * lift, duration: dur(0.17), yoyo: true, repeat: 1, ease: 'sine.inOut',
                    delay: dur((sweep * 0.8 * i) / Math.max(1, order.length - 1)) });
            });
            await Promise.all([
                to(lens, { x: b.x, y: b.y, duration: dur(sweep), ease: 'sine.inOut',
                    onUpdate() { if (iris) iris.setAttribute('transform', `translate(${(-8 + 16 * this.progress()).toFixed(1)} ${(2 - 4 * Math.sin(this.progress() * Math.PI)).toFixed(1)})`); } }),
                ...rise,
            ]);
            if (mine) gsap.set(order.map((n) => $('.gc-in', n)), { clearProps: 'transform' });
            if (e.mine) {
                // Le vedo io: le carte escono dalla lente e si dispongono nel riquadro.
                show();
                const o = { x: gsap.getProperty(lens, 'x'), y: gsap.getProperty(lens, 'y') };
                const imgs = $$('.gdt-peek-cards img', D.peek);
                const spots = imgs.map((n) => center(rect(n)));
                gsap.fromTo(D.peek, { opacity: 0 }, { opacity: 1, duration: dur(0.2), clearProps: 'opacity' });
                to(lens, { scale: 0.3, opacity: 0, duration: dur(0.3), ease: 'power2.in' });
                await done(gsap.fromTo(imgs, { x: (i) => o.x - spots[i].x, y: (i) => o.y - spots[i].y, scale: 0.5, rotation: (i) => (i % 2 ? 14 : -14), opacity: 0 },
                    { x: 0, y: 0, scale: 1, rotation: 0, opacity: 1, duration: dur(0.46), ease: 'back.out(1.2)', stagger: dur(Math.min(0.05, 0.5 / imgs.length)), clearProps: 'transform,opacity' }));
                return;
            }
            // Gli altri vedono solo la lente che torna da chi l'ha usata.
            await glide(lens, before(e.s, w * 0.4), { d: 0.42, scale: 0.35, opacity: 0.2, ease: 'power2.in' });
        });
    }

    // Il pacco resta sul tavolo, aperto, finche' le 2 carte non ne sono uscite (evento «draw» col motivo gift).
    function closeGift(now) {
        const g = S.gift;
        S.gift = null;
        if (!g) return;
        if (now || !smooth()) {
            g.remove();
            return;
        }
        gsap.to(g, { scale: 0.4, opacity: 0, duration: dur(0.26), ease: 'power2.in', overwrite: 'auto', onComplete: () => g.remove() });
    }
    /** Regalo: il pacco vola dal posto di chi lo manda, si posa davanti a chi lo riceve e si apre. */
    async function animGift(e) {
        closeGift(true);
        if (!staged()) return;
        const w = cardW();
        const a = before(e.s, w * (e.s === S.me ? 1.9 : 1.1));
        const b = before(e.target, w * (e.target === S.me ? 2 : 1.45));
        const box = propEl(P.gift(), w * 1.6, w * 1.64, a, 'is-gift');
        S.gift = box;
        set(box, { scale: 0.2, rotation: -14 });
        SFX.play('draw', null, panOf(e.s));
        await to(box, { scale: 1, rotation: -6, duration: dur(0.34), ease: 'back.out(1.9)' });
        const len = Math.hypot(b.x - a.x, b.y - a.y);
        await Promise.all([
            glide(box, b, { d: 0.7, bend: 0, arc: Math.min(w * 1.5, len * 0.35), rotation: 5, ease: 'power1.inOut' }),
            to(box, { scale: 1.16, duration: dur(0.35), yoyo: true, repeat: 1, ease: 'sine.inOut' }),
        ]);
        // Si posa: schiacciata e rimbalzo, poi il coperchio trema e salta.
        SFX.play('thud', null, panOf(e.target));
        gsap.set(box, { transformOrigin: '50% 92%' });
        await to(box, { scaleX: 1.14, scaleY: 0.82, rotation: 0, duration: dur(0.09), ease: 'power2.out' });
        await to(box, { scaleX: 1, scaleY: 1, duration: dur(0.42), ease: 'elastic.out(1.1, 0.4)' });
        await to(box, { rotation: 3.5, duration: dur(0.06), yoyo: true, repeat: 3, ease: 'sine.inOut' });
        box.classList.add('is-open');
        const top = rect(box);
        FX.burst(top.left + top.width / 2, top.top + top.height * 0.35, ['r', 'y', 'w'], 14, 3.2);
        SFX.play('pop', null, panOf(e.target));
        await sleep(dur(0.2) * 1000);
    }
    /** Da dove escono le carte pescate: il pacco aperto, se sono un Regalo, o il mazzo. */
    function drawFrom(e) {
        if (e.why !== 'gift' || !S.gift) return rect(D.deck);
        const r = rect(S.gift);
        return boxAt({ x: r.left + r.width / 2, y: r.top + r.height * 0.4 }, cardW() * 0.45);
    }

    /**
     * Bomba Silenziosa: la miccia si consuma sopra al tavolo, la bomba si sgonfia in nuvolette del colore scelto e una
     * goccia va da ogni avversario: macchia chi non ha il colore (e pesca), si ferma sul sigillo di chi ce l'ha.
     */
    async function animBomb(e) {
        const hit = e.hit || [];
        const seats = (S.view && S.view.seats) || [];
        const others = S.players.map((p) => p.seat).filter((s) => s !== e.s && (hit.includes(s) || !(seats[s] || {}).out));
        if (!staged()) {
            hit.forEach((s) => seatPulse(s, COL[e.color]));
            return;
        }
        await withProps(async (make) => {
            const w = cardW();
            const m = tableMid();
            const at = { x: m.x, y: m.y - w * 0.95 };
            const bomb = make(P.bomb(e.color), w * 1.75, w * 1.79, center(rect(D.pile)), 'is-bomb');
            set(bomb, { scale: 0.2, rotation: 40 });
            SFX.play('draw');
            await Promise.all([glide(bomb, at, { d: 0.46, rotation: 0 }), to(bomb, { scale: 1, duration: dur(0.42), ease: 'back.out(1.6)' })]);
            // La miccia.
            const wick = $('.gp-miccia', bomb), spark = $('.gp-scintilla', bomb);
            const total = wick && wick.getTotalLength ? wick.getTotalLength() : 0;
            SFX.play('fuse');
            const burn = { k: 0 };
            await Promise.all([
                done(gsap.to(burn, { k: 1, duration: dur(0.75), ease: 'none', onUpdate() {
                    if (!total) return;
                    wick.style.strokeDashoffset = (-100 * burn.k).toFixed(1);
                    const p = wick.getPointAtLength(total * burn.k);
                    spark.setAttribute('transform', `translate(${p.x.toFixed(1)} ${p.y.toFixed(1)})`);
                } })),
                to(bomb, { scale: 1.1, duration: dur(0.125), yoyo: true, repeat: 5, ease: 'sine.inOut' }),
            ]);
            // Silenziosa: si gonfia e si scioglie in nuvolette, nessuno scoppio.
            SFX.play('pop');
            await to(bomb, { scaleX: 1.28, scaleY: 1.2, duration: dur(0.1), ease: 'power2.out' });
            to(bomb, { scale: 0.5, opacity: 0, duration: dur(0.14), ease: 'power2.in' });
            for (let i = 0; i < 11; i++) {
                const ang = (i / 11) * Math.PI * 2 + Math.random() * 0.4, far = w * (0.5 + Math.random() * 0.55), sz = w * (0.34 + Math.random() * 0.34);
                const puff = make('', sz, sz, at, 'is-puff');
                puff.style.background = i % 3 ? P.COL[e.color] : P.LIGHT[e.color];
                set(puff, { scale: 0.3 });
                gsap.to(puff, { x: at.x + Math.cos(ang) * far, y: at.y + Math.sin(ang) * far * 0.8, scale: 1.15, duration: dur(0.5), ease: 'power2.out' });
                gsap.to(puff, { opacity: 0, scale: 0.6, duration: dur(0.28), delay: dur(0.24 + Math.random() * 0.12), ease: 'power1.in' });
            }
            banner(t('e_bomb', t('c_' + e.color)), 'gdt-bn-small gdt-bn-low', 0.8);
            await Promise.all(others.map(async (s, i) => {
                const node = seatNode(s);
                if (!node) return;
                const av = $('.gdt-av', node);
                const drop = make('', w * 0.26, w * 0.26, at, 'is-drop-ink');
                drop.style.background = P.COL[e.color];
                set(drop, { scale: 0.4 });
                await sleep(dur(0.05 * i) * 1000);
                await glide(drop, center(rect(av)), { d: 0.5, bend: 0, arc: w * 0.7, scale: 1, ease: 'power1.in' });
                drop.remove();
                const bad = hit.includes(s);
                SFX.play(bad ? 'splash' : 'tick', null, panOf(s));
                await seatSeal(s, bad ? P.splat(e.color) : P.check(), bad ? 0.3 : 0.4);
            }));
        });
    }

    /** Jolly Roulette: le carte si girano una accanto all'altra sopra al tavolo finche' esce il colore, poi vanno tutte a chi le tiene. */
    async function animRoulette(e) {
        const n = e.cards.length;
        const me = S.me;
        if (!n) return;
        if (!smooth()) {
            if (e.s === me) {
                e.cards.forEach((c) => handAdd(c));
                layoutHand(false);
            } else renderFan(e.s, countOf(e.s) + n);
            return;
        }
        const w = cardW();
        const m = tableMid();
        const deckR = rect(D.deck);
        const step = n > 1 ? Math.min(w * 0.46, (Math.min(window.innerWidth * 0.8, w * 9) - w) / (n - 1)) : 0;
        const gap = Math.min(0.28, 2.8 / n); // tante carte: si girano piu' in fretta, mai oltre tre secondi
        const spot = (i) => ({ x: m.x + (i - (n - 1) / 2) * step, y: m.y - w * 1.5 });
        const nodes = await Promise.all(e.cards.map((c, i) => fly(c, deckR, boxAt(spot(i), w * 0.92), { faceUp: false, flip: true, d: 0.36, arc: 22, rot: i % 2 ? 2 : -2, delay: i * dur(gap), keep: true })
            .then((nd) => { SFX.play('tick'); return nd; })));
        const last = e.cards[n - 1];
        if (last.c === e.color) {
            const p = spot(n - 1);
            FX.burst(p.x, p.y, [e.color, 'w'], 14, 3.4);
            SFX.play('wild', null, panOf(e.s));
            await to(nodes[n - 1], { y: '-=' + (w * 0.2).toFixed(1), scale: 1.06, duration: dur(0.16), yoyo: true, repeat: 1, ease: 'sine.out' });
        }
        await sleep(dur(0.25) * 1000);
        SFX.play('draw', null, panOf(e.s));
        if (e.s === me) {
            const o = rect(D.hand);
            const rects = nodes.map((nd) => center(rect(nd)));
            nodes.forEach((nd) => nd.remove());
            e.cards.forEach((c, i) => set(handAdd(c), { x: rects[i].x - o.left, y: rects[i].y - o.top + w * 0.75, rotation: 0, scale: 0.92 }));
            layoutHand(true, 0.55);
            await sleep(dur(0.5) * 1000);
            return;
        }
        const end = center(seatRect(e.s));
        await Promise.all(nodes.map((nd, i) => to(nd, { x: end.x - w / 2, y: end.y - w * 0.75, rotation: 0, scale: 0.4, duration: dur(0.4), delay: dur((0.4 * i) / n), ease: 'power2.in' }).then(() => nd.remove())));
        renderFan(e.s, countOf(e.s) + n);
    }

    // ── Scarti, mazzo, colore, verso, cumulo ─────────────────────────────
    function hashRot(id) {
        const x = Math.sin(Number(id) * 12.9898) * 43758.5453;
        return (x - Math.floor(x)) * 26 - 13;
    }
    /**
     * Gli scarti si impilano nell'ordine in cui stanno: l'ultima carta arrivata sempre sopra. Prima il livello era
     * «quante carte ci sono + 1»: dopo il rimescolo restava solo la cima (livello 7) e le prime carte giocate dopo
     * (livelli 2, 3, 4...) le finivano sotto.
     */
    function pileOrder() {
        Array.from(D.pile.children).forEach((n, i) => { n.style.zIndex = String(i + 1); });
    }
    function pileAdd(c, animate = false) {
        const node = cardEl(c, true);
        D.pile.appendChild(node);
        const rot = hashRot(c.id);
        const off = { x: (hashRot(c.id * 7) / 13) * 4, y: (hashRot(c.id * 3) / 13) * 3 };
        if (animate && gsap) {
            gsap.fromTo(node, { scale: 1.18, rotation: rot - 12, x: off.x, y: off.y - 6 }, { scale: 1, rotation: rot, x: off.x, y: off.y, duration: dur(0.28), ease: 'back.out(2.2)' });
        } else {
            set(node, { rotation: rot, x: off.x, y: off.y });
        }
        while (D.pile.children.length > 6) D.pile.firstElementChild.remove();
        pileOrder();
    }
    function pileSync(top) {
        const want = (top || []).map((c) => c.id).join(',');
        const have = $$('.gc', D.pile).map((n) => Number(n.dataset.id)).join(',');
        if (want === have) return;
        D.pile.innerHTML = '';
        (top || []).forEach((c) => pileAdd(c, false));
    }
    function setColor(c, wave) {
        D.app.classList.remove('gdt-act-r', 'gdt-act-b', 'gdt-act-g', 'gdt-act-y');
        if (c) D.app.classList.add('gdt-act-' + c);
        D.chip.innerHTML = c ? `<i class="gdt-cbm gdt-cb-${c}"></i>${esc(t('c_' + c))}` : '';
        if (wave && c) {
            // Il colore nuovo si allarga sul panno attorno agli scarti (world.js, dentro al tavolo). Prima era un cerchio
            // di 14 px largo quasi quanto lo schermo, a ogni carta nera.
            D.chip.classList.remove('is-new');
            void D.chip.offsetWidth;
            D.chip.classList.add('is-new');
            if (W) W.fx.paint(c);
            else {
                const p = center(rect(D.pile));
                FX.wave(p.x, p.y, COL[c], cardW() * 2, 5);
            }
        }
    }
    let curDir = 1;
    function setDir(dir, animate) {
        if (dir === curDir && !animate) {
            D.app.classList.toggle('gdt-dir-ccw', dir < 0);
            return;
        }
        curDir = dir;
        D.app.classList.toggle('gdt-dir-ccw', dir < 0);
        if (!animate || G.reduced()) return;
        if (W) {
            // Il giro stampato sul panno: un giro intero, archi e punte specchiati insieme (world.css).
            W.ring(dir, true);
            const m = W.midScreen();
            if (m) FX.sparks(m.x, m.y - rect(D.center).height / 3, '#ffffff', 18);
            return;
        }
        // Il Cambio Giro: un giro intero del cerchio nel verso nuovo, con le classi CSS sull'<svg> esterno.
        // Niente GSAP sul gruppo che gira gia' da solo: GSAP sugli elementi SVG riscrive l'origine della
        // trasformazione e la rotazione continua finirebbe attorno all'angolo in alto a sinistra.
        const ring = D.ring;
        ring.classList.remove('is-flip-cw', 'is-flip-ccw');
        void ring.getBoundingClientRect(); // riparte da capo anche con due Cambio Giro di fila
        ring.classList.add(dir < 0 ? 'is-flip-ccw' : 'is-flip-cw');
        const done = (ev) => {
            if (ev.target !== ring) return;
            ring.classList.remove('is-flip-cw', 'is-flip-ccw');
            ring.removeEventListener('animationend', done);
        };
        ring.addEventListener('animationend', done);
        const c = center(rect(D.center));
        FX.sparks(c.x, c.y - rect(D.center).height / 2, '#ffffff', 18);
    }
    function setDeck(n) {
        D.deckN.textContent = n + ' ' + t('cards_n');
        D.deck.classList.toggle('is-thin', n < 8);
        D.deck.classList.toggle('is-empty', n === 0);
    }
    function setStack(p, shake) {
        // sleeve «Fornace»: si accende col cumulo (sleeves.css, data-sl-heat 1-3)
        const n = p && p.n ? p.n : 0;
        if (n >= 14) D.app.dataset.slHeat = '3';
        else if (n >= 8) D.app.dataset.slHeat = '2';
        else if (n >= 2) D.app.dataset.slHeat = '1';
        else delete D.app.dataset.slHeat;
        if (!p || !p.n) {
            D.stack.hidden = true;
            return;
        }
        D.stack.hidden = false;
        D.stack.innerHTML = '<b>+' + p.n + '</b>';
        D.stack.classList.toggle('is-hot', p.n >= 8 && p.n < 16);
        D.stack.classList.toggle('is-inferno', p.n >= 16);
        if (shake && gsap) {
            // L'animazione va sul numero: il riquadro ha la sua trasformazione (in piedi sul tavolo nel mondo 2.5D).
            const sb = $('b', D.stack);
            gsap.fromTo(sb, { scale: 1.45 }, { scale: 1, duration: dur(0.4), ease: 'elastic.out(1, 0.45)' });
            gsap.fromTo(sb, { x: -6 }, { x: 0, duration: dur(0.4), ease: 'rough({ strength: 2, points: 12, clamp: true })' });
            const r = center(rect(D.stack));
            FX.sparks(r.x, r.y, p.n >= 16 ? '#ff2d10' : '#ff7a2e', 10 + Math.min(30, p.n));
        }
    }

    // ── La mia mano ──────────────────────────────────────────────────────
    const ORDER_C = { r: 0, b: 1, g: 2, y: 3, k: 4 };
    const ORDER_V = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9', 'skip', 'rev', 'd2', 'd4', 'disc', 'skipall', 'wild', 'wd4', 'wrd4', 'wd6', 'wd10', 'roul',
        'swap', 'vortex', 'shuffle', 'reflect', 'steal', 'xray', 'gift', 'bomb'];
    function sortCards(cards) {
        const vi = (c) => ORDER_V.indexOf(c.v);
        return cards.slice().sort((a, b) => (S.sort === 'value'
            ? (vi(a) - vi(b)) || (ORDER_C[a.c] - ORDER_C[b.c])
            : (ORDER_C[a.c] - ORDER_C[b.c]) || (vi(a) - vi(b))) || (a.id - b.id));
    }
    const handNode = (id) => D.hand.querySelector(`.gc[data-id="${id}"]`);

    function handAdd(c, fromRect) {
        const node = cardEl(c, !fromRect, fromRect ? myBack() : null);
        node.setAttribute('role', 'option');
        D.hand.appendChild(node);
        if (!S.hand.some((h) => h.id === c.id)) S.hand.push(c);
        attachDrag(node);
        if (fromRect) {
            const o = rect(D.hand);
            const a = center(fromRect);
            set(node, { x: a.x - o.left, y: a.y - o.top + cardW() * 0.75, rotation: -20, scale: 0.8 });
        }
        return node;
    }
    function handRemove(id) {
        S.hand = S.hand.filter((h) => h.id !== id);
        S.sel = S.sel.filter((x) => x !== id);
        const node = handNode(id);
        if (node) {
            if (node._drag) node._drag.kill();
            node.remove();
        }
    }

    /** Il ventaglio: posizioni, fisarmonica attorno alla carta sotto il mouse, carte giocabili sollevate. */
    function layoutHand(animate = true, d = 0.42) {
        const cards = sortCards(S.hand);
        S.hand = cards;
        const W = cardW();
        const H = W * 1.5;
        const zone = Math.max(240, D.handzone.clientWidth - 40);
        const n = cards.length;
        const two = n > 16;
        D.handzone.classList.toggle('is-two', two);
        const rows = two ? [cards.slice(0, Math.ceil(n / 2)), cards.slice(Math.ceil(n / 2))] : [cards];
        const v = S.view || {};
        const myTurn = v.turn === S.me && v.phase !== 'over';
        const playable = new Set(v.playable || []);
        const jump = new Set(v.jump || []);
        rows.forEach((row, ri) => {
            const m = row.length;
            const step = m > 1 ? Math.min(W * 0.68, (zone - W) / (m - 1)) : 0;
            const total = step * (m - 1);
            const angStep = Math.min(4.2, 46 / Math.max(m, 1));
            const hoverIdx = row.findIndex((c) => c.id === S.hover);
            row.forEach((c, j) => {
                const node = handNode(c.id);
                if (!node) return;
                const mid = (m - 1) / 2;
                let x = -total / 2 + j * step;
                let lift = 0;
                if (hoverIdx >= 0 && !touch) {
                    const dist = j - hoverIdx;
                    if (dist !== 0) x += Math.sign(dist) * W * 0.3 * Math.max(0, 1 - (Math.abs(dist) - 1) / 3);
                    else lift = W * 0.32;
                }
                const isPlay = playable.has(c.id);
                const isJump = jump.has(c.id);
                const isSel = S.sel.includes(c.id) || S.armed === c.id;
                if (isSel) lift = Math.max(lift, W * 0.42);
                else if ((isPlay && myTurn) || isJump) lift = Math.max(lift, W * 0.14);
                const y = Math.pow(j - mid, 2) * (W * 0.012) * Math.min(1, 8 / Math.max(m, 1)) - lift - (two && ri === 0 ? H * 0.62 : 0);
                const rot = (j - mid) * angStep;
                node.classList.toggle('is-play', isPlay && myTurn);
                node.classList.toggle('is-jump', isJump);
                node.classList.toggle('is-dim', myTurn && !isPlay && v.phase !== 'over' && !isJump);
                node.classList.toggle('is-sel', isSel);
                node.classList.toggle('is-drawn', v.drawn === c.id && myTurn);
                node.classList.toggle('is-hover', c.id === S.hover);
                node.style.zIndex = String(10 + ri * 100 + j + (c.id === S.hover ? 50 : 0));
                if (c.id === S.dragId) return; // la tiene il dito (o il mouse)
                const target = { x, y, rotation: c.id === S.hover ? rot * 0.3 : rot, scale: 1 };
                if (animate && gsap) gsap.to(node, Object.assign({ duration: dur(d), ease: 'back.out(1.4)', overwrite: 'auto' }, target));
                else set(node, target);
            });
        });
    }

    let hoverRaf = 0;
    D.handzone.addEventListener('pointermove', (e) => {
        // Mentre la coda lavora la mano e' delle animazioni: inclinarla o risistemarla sotto il mouse le interrompeva.
        if (touch || e.pointerType === 'touch' || S.dragId || S.queueLen > 0) return;
        const node = e.target.closest && e.target.closest('.gc');
        const id = node && D.hand.contains(node) ? Number(node.dataset.id) : -1;
        if (node && D.hand.contains(node)) {
            // inclinazione 3D e riflesso
            const r = rect(node);
            const px = (e.clientX - r.left) / r.width;
            const py = (e.clientY - r.top) / r.height;
            node.style.setProperty('--gx', (px * 100).toFixed(1) + '%');
            node.style.setProperty('--gy', (py * 100).toFixed(1) + '%');
            if (gsap && !G.reduced()) gsap.to($('.gc-in', node), { rotationY: (px - 0.5) * 22, rotationX: -(py - 0.5) * 18, duration: 0.25, ease: 'power2.out', overwrite: 'auto' });
        }
        if (id !== S.hover) {
            const prev = handNode(S.hover);
            if (prev && gsap) gsap.to($('.gc-in', prev), { rotationY: 0, rotationX: 0, duration: 0.3, ease: 'power2.out' });
            S.hover = id;
            cancelAnimationFrame(hoverRaf);
            hoverRaf = requestAnimationFrame(() => layoutHand(true, 0.28));
            if (id > 0) SFX.play('hover');
        }
    });
    D.handzone.addEventListener('pointerleave', () => {
        if (S.queueLen > 0) {
            S.hover = -1;
            return;
        }
        const prev = handNode(S.hover);
        if (prev && gsap) gsap.to($('.gc-in', prev), { rotationY: 0, rotationX: 0, duration: 0.3 });
        S.hover = -1;
        layoutHand(true, 0.35);
    });

    /** Trascinare una carta sugli scarti (mouse e touch). Il clic semplice passa da onTap. */
    function attachDrag(node) {
        if (!Draggable) {
            node.addEventListener('click', () => onTap(Number(node.dataset.id)));
            return;
        }
        let lastTap = 0;
        node._drag = Draggable.create(node, {
            type: 'x,y',
            minimumMovement: 8,
            zIndexBoost: true,
            onPress() {
                S.pressId = Number(node.dataset.id);
            },
            onDragStart() {
                // Mentre la mano cambia posto (Scambia Mano, Vortice, Rimescola Tutto) le carte non si trascinano.
                if (S.handMove) {
                    this.endDrag();
                    return;
                }
                S.dragId = Number(node.dataset.id);
                if (gsap) gsap.to(node, { rotation: 0, scale: 1.08, duration: 0.15 });
            },
            onDrag() {
                D.pile.classList.toggle('is-drop', this.hitTest(D.pile, '25%'));
            },
            onDragEnd() {
                S.dragId = 0;
                const hit = this.hitTest(D.pile, '25%');
                D.pile.classList.remove('is-drop');
                const id = Number(node.dataset.id);
                if (hit && canPlayNow(id)) {
                    const ids = S.sel.includes(id) && S.sel.length > 1 ? S.sel.slice() : [id];
                    playCards(ids);
                } else if (!S.handMove) {
                    layoutHand(true, 0.35);
                }
            },
            onClick() {
                const id = Number(node.dataset.id);
                const now = Date.now();
                const dbl = now - lastTap < 320;
                lastTap = now;
                onTap(id, dbl);
            },
        })[0];
    }

    function canPlayNow(id) {
        const v = S.view;
        if (!v || S.me === null || S.inflight) return false;
        if ((v.jump || []).includes(id)) return true;
        return S.queueLen === 0 && (v.playable || []).includes(id);
    }
    function multiCandidates(c) {
        const v = S.view || {};
        if (!S.room || !S.room.rules || !S.room.rules.multi || v.phase !== 'play' || v.turn !== S.me || c.c === 'k') return [];
        return S.hand.filter((h) => h.id !== c.id && h.c !== 'k' && h.v === c.v);
    }

    function onTap(id, dbl) {
        const c = S.hand.find((h) => h.id === id);
        if (!c) return;
        const v = S.view || {};
        const ok = canPlayNow(id);
        // Multi-Drop: dopo la prima, le altre dello stesso valore si aggiungono alla selezione.
        if (S.sel.length && !ok) {
            const first = S.hand.find((h) => h.id === S.sel[0]);
            if (first && c.v === first.v && c.c !== 'k') {
                S.sel = S.sel.includes(id) ? S.sel.filter((x) => x !== id) : S.sel.concat(id);
                layoutHand();
                renderActions();
                return;
            }
        }
        if (!ok) {
            const node = handNode(id);
            if (node && gsap) gsap.fromTo(node, { x: '-=6' }, { x: '+=6', duration: 0.06, repeat: 3, yoyo: true });
            SFX.play('error');
            return;
        }
        const isJump = !(v.playable || []).includes(id) && (v.jump || []).includes(id);
        if (!isJump && multiCandidates(c).length) {
            if (S.sel.includes(id) && (dbl || S.sel.length === 1)) {
                playCards(S.sel.slice());
                return;
            }
            S.sel = S.sel.length && S.hand.find((h) => h.id === S.sel[0]).v === c.v ? (S.sel.includes(id) ? S.sel.filter((x) => x !== id) : S.sel.concat(id)) : [id];
            layoutHand();
            renderActions();
            return;
        }
        // Telefono: il primo tocco solleva, il secondo gioca.
        if (touch && S.armed !== id && !dbl) {
            S.armed = id;
            layoutHand();
            return;
        }
        S.armed = null;
        playCards([id], isJump);
    }

    // ── Scelte: colore e bersaglio ───────────────────────────────────────
    let popClose = null;
    function closePop() {
        if (popClose) popClose();
        popClose = null;
    }
    /**
     * La finestra sopra (o sotto) al pulsante che l'ha aperta, sempre tutta dentro lo schermo. Si rimisura quando cambia
     * misura (schede del pannello emoji, immagini che arrivano): prima la si piazzava una volta sola, con la larghezza
     * che aveva prima di averne una, e dal pulsante in alto a destra il pannello finiva fuori.
     */
    function placePop(pop, a) {
        const w = pop.offsetWidth, h = pop.offsetHeight; // misure vere: la scala dell'entrata animata non conta
        const x = Math.max(10, Math.min(window.innerWidth - w - 10, a.left + a.width / 2 - w / 2));
        const y = a.top - h - 10 < 10 ? a.bottom + 10 : a.top - h - 10;
        pop.style.left = x + 'px';
        pop.style.top = Math.max(10, Math.min(window.innerHeight - h - 10, y)) + 'px';
    }
    function openPop(html, anchor, opts = {}) {
        closePop();
        const scrim = opts.scrim ? G.el('<div class="gdt-scrim"></div>') : null;
        const pop = G.el(`<div class="gdt-pop ${opts.cls || ''}" role="dialog" aria-modal="${opts.scrim ? 'true' : 'false'}">${html}</div>`);
        if (scrim) document.body.appendChild(scrim);
        document.body.appendChild(pop);
        let watch = null;
        let place = null;
        if (anchor) {
            let at = anchor.getBoundingClientRect();
            place = () => {
                // Il pulsante puo' essere stato ridisegnato nel frattempo: resta l'ultimo posto buono.
                if (anchor.isConnected) at = anchor.getBoundingClientRect();
                placePop(pop, at);
            };
            place();
            if (window.ResizeObserver) {
                watch = new ResizeObserver(place);
                watch.observe(pop);
            }
            window.addEventListener('resize', place);
        } else {
            // Senza un punto d'appoggio la finestra sta al centro dello schermo, e ci resta anche quando il contenuto
            // arriva dopo (il modulo delle regole si disegna dentro subito dopo): la centra il CSS, non una misura
            // presa a finestra ancora vuota.
            pop.classList.add('is-center');
        }
        if (gsap && !G.reduced()) gsap.fromTo(pop, { opacity: 0, scale: 0.92, y: 8 }, { opacity: 1, scale: 1, y: 0, duration: 0.22, ease: 'back.out(2)' });
        const onKey = (e) => { if (e.key === 'Escape') closePop(); };
        const onDown = (e) => { if (!pop.contains(e.target) && !(anchor && anchor.contains(e.target))) closePop(); };
        document.addEventListener('keydown', onKey);
        setTimeout(() => document.addEventListener('pointerdown', onDown), 0);
        popClose = () => {
            document.removeEventListener('keydown', onKey);
            document.removeEventListener('pointerdown', onDown);
            if (watch) watch.disconnect();
            if (place) window.removeEventListener('resize', place);
            pop.remove();
            if (scrim) scrim.remove();
            if (opts.onClose) opts.onClose();
        };
        const first = pop.querySelector('button, input, [tabindex]');
        if (first) first.focus({ preventScroll: true });
        return pop;
    }

    /**
     * La ruota dei colori: quattro spicchi ad anello attorno al sigillo, ognuno un <button> vero ritagliato
     * (clip-path in percentuale, quindi nitido a ogni misura; il ritaglio vale anche per il clic).
     * Entrata, uscita dello spicchio sotto il puntatore e scelta sono animazioni CSS (niente GSAP sui
     * bottoni: si scontrava con la transizione del :hover e la ruota restava storta a meta').
     */
    const WHEEL = [['r', -135], ['b', -45], ['y', 45], ['g', 135]]; // spicchi in senso orario, angolo del centro
    function wheelSlice(mid) {
        const pts = [];
        const gap = 3.2, rOut = 49, rIn = 30, steps = 14;
        const a0 = mid - 45 + gap, a1 = mid + 45 - gap;
        const at = (r, a) => (50 + r * Math.cos(a * Math.PI / 180)).toFixed(2) + '% ' + (50 + r * Math.sin(a * Math.PI / 180)).toFixed(2) + '%';
        for (let k = 0; k <= steps; k++) pts.push(at(rOut, a0 + (a1 - a0) * k / steps));
        for (let k = steps; k >= 0; k--) pts.push(at(rIn, a0 + 0.6 + (a1 - a0 - 1.2) * k / steps)); // il bordo interno un filo piu' stretto: lo spacco resta dritto
        return 'polygon(' + pts.join(', ') + ')';
    }
    function pickColor() {
        return new Promise((resolve) => {
            let chosen = null;
            const btns = WHEEL.map(([c, mid], i) => {
                const rad = mid * Math.PI / 180;
                const lx = (50 + 39.5 * Math.cos(rad)).toFixed(2), ly = (50 + 39.5 * Math.sin(rad)).toFixed(2);
                const style = `--i:${i};--col:var(--c${c});--clip:${wheelSlice(mid)};--dx:${(Math.cos(rad) * 3.4).toFixed(2)}%;--dy:${(Math.sin(rad) * 3.4).toFixed(2)}%`;
                return `<button type="button" data-c="${c}" style="${style}" aria-label="${esc(t('c_' + c))}"><span class="gdt-wheel-l" style="left:${lx}%;top:${ly}%"><i class="gdt-cbm gdt-cb-${c}"></i>${esc(t('c_' + c))}</span></button>`;
            }).join('');
            const pop = openPop(`<p class="gdt-pop-t">${esc(t('pick_color'))}</p><div class="gdt-wheel" role="group" aria-label="${esc(t('pick_color'))}">${btns}<div class="gdt-wheel-hub"><img src="/assets/godo/cards/emblem.svg" alt=""></div></div>
                <button type="button" class="gdt-btn gdt-btn-sm gdt-wheel-x" data-cancel>${esc(t('cancel'))}</button>`, null, { scrim: true, cls: 'gdt-pop-wheel', onClose: () => resolve(chosen) });
            const wheel = pop.querySelector('.gdt-wheel');
            const buttons = $$('button[data-c]', wheel);
            pop.addEventListener('click', (e) => {
                const b = e.target.closest('button[data-c]');
                if (b && !chosen) {
                    chosen = b.dataset.c;
                    wheel.style.setProperty('--pick', `var(--c${chosen})`);
                    b.classList.add('is-picked');
                    wheel.classList.add('is-done');
                    setTimeout(closePop, G.reduced() ? 0 : 230);
                } else if (e.target.closest('[data-cancel]')) closePop();
            });
            // Frecce: si gira attorno alla ruota (in senso orario con destra/giu').
            wheel.addEventListener('keydown', (e) => {
                const k = buttons.indexOf(document.activeElement);
                if (k < 0) return;
                const step = { ArrowRight: 1, ArrowDown: 1, ArrowLeft: -1, ArrowUp: -1 }[e.key];
                if (!step) return;
                e.preventDefault();
                buttons[(k + step + buttons.length) % buttons.length].focus();
            });
        });
    }

    /**
     * Scegliere un giocatore cliccando il suo posto (avatar, nome o ventaglio). kind: 'opponent' | 'any'.
     * Una sola scelta aperta alla volta; Esc o «Annulla» la chiudono; se il tavolo si ridisegna
     * nel frattempo vale il numero del posto (data-seat), non l'elemento.
     */
    let targetCancel = null;
    function pickTarget(kind, c) {
        if (targetCancel) targetCancel();
        return new Promise((resolve) => {
            const v = S.view;
            const ok = (s) => s !== S.me && !(v.seats[s] || {}).out && !(c && c.v === 'steal' && (v.seats[s] || {}).n < 2);
            const seats = S.players.map((p) => p.seat).filter(ok);
            if (!seats.length) return resolve(null);
            if (seats.length === 1 && kind === 'opponent' && S.players.length === 2) return resolve(seats[0]);
            $$('.gdt-strip', D.table).forEach((n) => n.remove());
            const strip = G.el(`<div class="gdt-strip">${esc(t('pick_target'))} <button type="button" class="gdt-btn gdt-btn-sm">${esc(t('cancel'))}</button></div>`);
            D.table.appendChild(strip);
            const mark = () => $$('.gdt-seat', D.seats).forEach((n) => n.classList.toggle('is-target', seats.includes(Number(n.dataset.seat))));
            mark();
            const timer = setInterval(mark, 400); // se i posti vengono ridisegnati, restano evidenziati
            let closed = false;
            const cleanup = (val) => {
                if (closed) return;
                closed = true;
                clearInterval(timer);
                $$('.gdt-seat.is-target').forEach((n) => n.classList.remove('is-target'));
                strip.remove();
                document.removeEventListener('click', onClick, true);
                document.removeEventListener('keydown', onKey);
                targetCancel = null;
                resolve(val);
            };
            const onClick = (e) => {
                const node = e.target.closest && e.target.closest('.gdt-seat');
                if (node && seats.includes(Number(node.dataset.seat))) {
                    e.stopPropagation();
                    e.preventDefault();
                    cleanup(Number(node.dataset.seat));
                }
            };
            const onKey = (e) => { if (e.key === 'Escape') cleanup(null); };
            strip.querySelector('button').addEventListener('click', () => cleanup(null));
            document.addEventListener('click', onClick, true);
            document.addEventListener('keydown', onKey);
            targetCancel = () => cleanup(null);
        });
    }

    function targetKind(c, afterCount) {
        if (afterCount <= 0) return null;
        const rules = (S.room && S.room.rules) || {};
        if (c.v === '7' && (rules.sevenZero === 'seven' || rules.sevenZero === 'full')) return 'opponent';
        return C.chaos[c.v] ? C.chaos[c.v].target : null;
    }

    async function playCards(ids, jump) {
        if (S.inflight || !ids.length) return;
        const cards = ids.map((id) => S.hand.find((h) => h.id === id)).filter(Boolean);
        if (!cards.length) return;
        const last = cards[cards.length - 1];
        const body = { a: jump ? 'jump' : 'play', cards: ids };
        const kind = targetKind(last, S.hand.length - ids.length);
        if (kind) {
            const target = await pickTarget(kind, last);
            if (target === null) return layoutHand();
            body.target = target;
        }
        if (last.c === 'k') {
            const color = await pickColor();
            if (!color) return layoutHand();
            body.color = color;
        }
        S.sel = [];
        S.armed = null;
        // la carta parte subito (la risposta del server la porta agli scarti)
        ids.forEach((id) => { const n = handNode(id); if (n && gsap) gsap.to(n, { y: '-=' + cardW() * 0.5, duration: 0.18, ease: 'power2.out' }); });
        await act(body);
    }

    // ── Pulsanti delle mosse ─────────────────────────────────────────────
    /** GODO! si puo' chiamare adesso (pulsante giallo e campanello sul tavolo). */
    function canCallGodo(v) {
        if (!v || S.me === null || !S.match || S.match.status !== 'active') return false;
        const mine = v.seats ? v.seats[S.me] || {} : {};
        if (mine.out) return false;
        const n = (v.hand || []).length;
        const myTurn = v.turn === S.me;
        return v.myGodo !== 'called' && ((n === 1) || (n === 2 && myTurn && (v.playable || []).length && v.myGodo !== 'pre'));
    }
    function renderActions() {
        const v = S.view;
        const box = D.actions;
        if (!v || !S.match || S.match.status !== 'active' || S.room.status !== 'playing') {
            box.innerHTML = '';
            return;
        }
        const me = S.me;
        let html = '';
        if (me === null) {
            html = `<div class="gdt-turnhint">${esc(t('spectating'))} · ${esc(t('turn_of', pname(v.turn)))}</div>`;
            box.innerHTML = html;
            return;
        }
        const mine = v.seats[me] || {};
        if (mine.out) {
            // Ha finito le carte (o e' fuori per la Mercy): guarda il resto della mano, come uno spettatore.
            box.innerHTML = `<div class="gdt-turnhint">${esc(mine.fin ? t('fin_spect', t('fin_place', mine.fin)) : t('out_spect'))} · ${esc(t('turn_of', pname(v.turn)))}</div>`;
            return;
        }
        if (mine.auto === 'afk' || mine.auto === 'away') {
            box.innerHTML = `<div class="gdt-actions-row"><div class="gdt-turnhint">${esc(t('afk'))}</div><button type="button" class="gdt-btn gdt-btn-w" data-act="back">${esc(t('afk_back'))}</button></div>`;
            return;
        }
        const myTurn = v.turn === me;
        const row = [];
        if (myTurn && v.phase === 'stack') {
            html += `<div class="gdt-turnhint is-stack">${esc(t('stack_on_you', v.pending ? v.pending.n : 0))}</div>`;
            if (v.canChallenge) row.push(`<button type="button" class="gdt-btn gdt-btn-bad" data-act="challenge">${esc(t('challenge'))}</button>`);
            row.push(`<button type="button" class="gdt-btn gdt-btn-w" data-act="draw">${esc(t('accept', v.pending ? v.pending.n : 0))}</button>`);
        } else if (myTurn && v.phase === 'drawn') {
            html += `<div class="gdt-turnhint is-mine">${esc(t('your_turn'))}</div>`;
            row.push(`<button type="button" class="gdt-btn gdt-btn-w" data-act="pass">${esc(t('pass'))}</button>`);
        } else if (myTurn) {
            html += `<div class="gdt-turnhint is-mine">${esc(t('your_turn'))}</div>`;
            if (S.sel.length > 1) row.push(`<button type="button" class="gdt-btn gdt-btn-w" data-act="playsel">${esc(t('play_sel', S.sel.length))}</button>`);
            row.push(`<button type="button" class="gdt-btn${S.sel.length > 1 ? '' : ' gdt-btn-w'}" data-act="draw">${esc(t('draw'))}</button>`);
        } else {
            html += `<div class="gdt-turnhint">${esc(t('turn_of', pname(v.turn)))}</div>`;
            if ((v.jump || []).length) row.push(`<span class="gdt-pill">${esc(t('jump'))}</span>`);
        }
        const showGodo = canCallGodo(v);
        if (showGodo) row.unshift(`<button type="button" class="gdt-godo" data-act="godo">${esc(t('godo'))}${v.myGodo === 'vuln' ? '<i class="gdt-godo-bar"></i>' : ''}</button>`);
        row.push(`<button type="button" class="gdt-ibtn" data-act="sort" aria-label="${esc(S.sort === 'color' ? t('sort_value') : t('sort_color'))}" title="${esc(S.sort === 'color' ? t('sort_value') : t('sort_color'))}">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 4v16M7 20l-3-3M7 20l3-3M17 20V4M17 4l-3 3M17 4l3 3" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg></button>`);
        box.innerHTML = html + `<div class="gdt-actions-row">${row.join('')}</div>`;
        const bar = $('.gdt-godo-bar', box);
        if (bar && gsap) gsap.fromTo(bar, { scaleX: 1 }, { scaleX: 0, duration: 4, ease: 'none' });
        D.deck.classList.toggle('can-draw', myTurn && (v.phase === 'play' || v.phase === 'stack') && S.queueLen === 0);
    }

    D.actions.addEventListener('click', (e) => {
        const b = e.target.closest('[data-act]');
        if (!b) return;
        const a = b.dataset.act;
        if (a === 'sort') {
            S.sort = S.sort === 'color' ? 'value' : 'color';
            G.prefs.sort = S.sort;
            G.savePrefs();
            if (Flip && gsap) {
                const state = Flip.getState($$('.gc', D.hand));
                layoutHand(false);
                Flip.from(state, { duration: dur(0.5), ease: 'power3.inOut', stagger: 0.012 });
            } else {
                layoutHand();
            }
            renderActions();
            return;
        }
        if (a === 'playsel') return playCards(S.sel.slice());
        if (a === 'godo') {
            SFX.play('godo');
            return act({ a: 'godo' }, true);
        }
        if (a === 'back') return act({ a: 'back' }, true);
        if (['draw', 'pass', 'challenge'].includes(a)) act({ a });
    });
    D.deck.addEventListener('click', () => {
        const v = S.view;
        if (v && v.turn === S.me && (v.phase === 'play' || v.phase === 'stack') && S.queueLen === 0) act({ a: 'draw' });
    });

    // BECCATO! e scheda giocatore sui posti
    D.table.addEventListener('click', (e) => {
        const c = e.target.closest('[data-catch]');
        if (c) {
            e.stopPropagation();
            act({ a: 'catch', target: Number(c.dataset.catch) }, true);
            return;
        }
        const av = e.target.closest('[data-pop]');
        if (av && !e.target.closest('.is-target')) showPlayer(Number(av.dataset.pop), av);
        if (e.target.closest('#gdt-react')) openReactions(e.target.closest('#gdt-react'));
    });
    $('#gdt-btn-react').addEventListener('click', (e) => openReactions(e.currentTarget));

    // ── Chiamate al server ───────────────────────────────────────────────
    async function act(body, light) {
        if (S.inflight && !light) return;
        if (!light) S.inflight = true;
        try {
            const p = await G.api('act', Object.assign({ r: S.roomId, v: S.match ? S.match.v : -1, since: S.seq, rv: S.rv }, body));
            applyPayload(p);
        } catch (e) {
            if (e.code !== 'STALE') {
                G.toast(e.message, true);
                SFX.play('error');
            }
            layoutHand();
            fetchState(true);
        } finally {
            if (!light) S.inflight = false;
        }
    }

    async function fetchState(force) {
        if (S.fetching && !force) return;
        S.fetching = true;
        S.lastFetch = Date.now();
        try {
            const sinceNew = S.stampM && S.stampM !== S.matchId ? 0 : S.seq;
            const p = await G.api('state', null, { r: S.roomId, since: sinceNew, rv: S.rv, c: S.chatId, rr: S.reactId });
            applyPayload(p);
        } catch (e) {
            if (e.status === 404 || e.status === 403) {
                showClosed(e.message);
            }
        } finally {
            S.fetching = false;
        }
    }

    // ── Applicare una risposta ───────────────────────────────────────────
    function applyPayload(p, opts = {}) {
        if (typeof p.now === 'number') S.skew = p.now - Date.now() / 1000;
        if (p.room) applyRoom(p.room);
        if (p.room && p.room.status === 'closed') {
            showClosed(t('room_closed'));
            return;
        }
        if (p.match && p.match.id) applyMatch(p.match, opts);
        if (p.chat) applyChat(p.chat);
        if (p.reactions) applyReactions(p.reactions);
        enqueue(() => renderChrome());
    }

    function applyRoom(room) {
        const membersChanged = Array.isArray(room.members);
        const wasHost = !!(S.room && S.room.me && S.room.me.host);
        S.room = Object.assign(S.room || {}, room);
        // L'host me l'hanno passato (o e' uscito chi lo era): lo dico una volta.
        if (S.rv !== undefined && S.rv >= 0 && !wasHost && room.me && room.me.host && S.room.status !== 'closed') G.toast(t('host_now'));
        S.rv = room.rv;
        if (membersChanged) S.members = room.members;
        D.code.textContent = room.code || 'GODO!';
        D.rules.textContent = room.summary || '';
        const spect = S.members.filter((m) => m.seat === null && m.uid).length;
        D.spect.hidden = spect === 0;
        // Il ☺ in alto c'e' per chi e' seduto al tavolo, in ogni momento (partita, sala d'attesa, podio).
        const meM = S.members.find((m) => m.uid === C.me);
        $('#gdt-btn-react').hidden = !(meM && meM.seat !== null);
        D.spect.textContent = '👁 ' + spect;
        D.spect.title = t('spectators');
        if (W && !S.match) chooseRoom(true);
        updatePad();
        if (membersChanged && S.match) {
            buildPlayers();
            refreshSeatCosm();
        }
    }

    /**
     * La stanza della mano: quella che l'host ha scelto nelle regole («Stanza» in Impostazioni stanza), o una a caso
     * (la stessa per tutti al tavolo, diversa a ogni mano). Se cambia, i posti si rifanno; sottofondo e musica la seguono.
     */
    function chooseRoom(noLayout) {
        if (!W || !S.room) return;
        const scene = S.room.rules ? S.room.rules.scene : 'auto';
        const changed = W.room(W.pickRoom(S.room.code, S.matchId || S.room.match || 0, scene));
        if (changed && !noLayout && S.players.length) {
            layoutSeats();
            if (S.shownView) reconcile(S.shownView, false);
        }
        roomSound();
    }
    /** Il sottofondo sintetizzato e la musica caricata dallo staff per questa stanza (se c'e'), ognuno col suo interruttore. */
    function roomSound() {
        if (!W) return;
        const room = W.current();
        if (SFX.ambient) SFX.ambient(G.prefs.amb ? room : null);
        if (SFX.music) SFX.music(G.prefs.mus && C.music && C.music[room] ? C.music[room] : null);
    }

    /** Il blocco segnapunti: la serie (al meglio di 3, corsa ai 500) o la partita secca. */
    function padRows() {
        const room = S.room || {};
        const fmt = room.rules ? room.rules.format : 'single';
        const ser = room.series || {};
        const people = S.players.length ? S.players : S.members.filter((m) => m.seat !== null).map((m) => ({ uid: m.uid, name: m.name, bot: m.bot }));
        // Fuori gioco (barrati a matita): eliminati, chi ha lasciato il tavolo, e chi ha vinto quando la mano e' finita.
        const v = S.match ? S.view : null;
        const over = v && v.phase === 'over';
        const winner = S.match && S.match.result ? S.match.result.winner : null;
        return people.map((p) => {
            const key = p.uid > 0 && !p.bot ? 'u' + p.uid : 'b' + p.name;
            const val = fmt === 'p500' ? ((ser.points || {})[key] || 0) : ((ser.wins || {})[key] || 0);
            const lead = ser.champion ? ser.champion === key : (ser.last && ser.last.winner === key);
            const vs = v && p.seat !== undefined ? (v.seats || []).find((x) => x.seat === p.seat) : null;
            const out = !!(vs && (vs.out || vs.auto === 'left')) || (over && winner !== null && winner === p.seat);
            return [p.name, String(val), !!lead, out];
        });
    }
    function updatePad() {
        if (!W) return;
        const fmt = S.room && S.room.rules ? S.room.rules.format : 'single';
        W.pad('GODO! · ' + t('pad_' + fmt), padRows());
    }

    /** Il look delle persone e' cambiato (o e' arrivato): ridisegna foto e nomi senza toccare il resto. */
    function refreshSeatCosm() {
        S.players.forEach((p) => {
            const node = seatNode(p.seat);
            if (!node) return;
            const av = $('.gdt-av', node);
            const keep = [$('.gdt-timer', av), $('.gdt-cnt', av)];
            av.innerHTML = avatarHtml(p, 52);
            keep.forEach((k) => k && av.appendChild(k));
            $('.gdt-nm', node).innerHTML = G.nameHtml(p.name, p.cosm, true);
            const ti = $('.gdt-ti', node);
            if (ti) ti.innerHTML = titleHtml(p.cosm);
        });
    }

    function applyMatch(mp, opts) {
        const isNew = mp.id !== S.matchId;
        if (isNew) {
            if (targetCancel) targetCancel();
            S.matchId = mp.id;
            if (W) {
                W.reset();
                chooseRoom(true);
            }
            S.seq = -1;
            S.hand.forEach((h) => { const n = handNode(h.id); if (n && n._drag) n._drag.kill(); });
            S.hand = [];
            S.sel = [];
            D.hand.innerHTML = '';
            D.pile.innerHTML = '';
            S.endFor = 0;
            hideEnd();
        }
        const prevMe = S.me;
        S.match = mp;
        S.view = mp.view;
        S.me = typeof mp.view.me === 'number' ? mp.view.me : null;
        if (prevMe !== null && S.me === null && !isNew) {
            // Tolto dal tavolo dall'host a mano in corso: le carte che aveva non sono piu' sue, si guarda da spettatore.
            S.hand.forEach((h) => { const n = handNode(h.id); if (n && n._drag) n._drag.kill(); });
            S.hand = [];
            S.sel = [];
            D.hand.innerHTML = '';
        }
        if (isNew || prevMe !== S.me || !S.players.length) {
            buildPlayers();
            layoutSeats();
        }
        if (mp.full) {
            S.seq = mp.seq;
            const view = mp.view;
            enqueue(() => renderFull(view));
            return;
        }
        for (const e of mp.events) {
            if (e.seq <= S.seq) continue;
            S.seq = e.seq;
            enqueue(() => animate(e));
        }
        const view = mp.view;
        enqueue(() => reconcile(view, true));
    }

    function renderFull(view) {
        S.hand.forEach((h) => { const n = handNode(h.id); if (n && n._drag) n._drag.kill(); });
        D.hand.innerHTML = '';
        S.hand = [];
        (view.hand || []).forEach((c) => handAdd(c));
        pileSync(view.top);
        reconcile(view, false);
    }

    /** Il tavolo come dice il server, senza animazioni (o con un riassestamento morbido). */
    function reconcile(view, soft) {
        S.shownView = view;
        closeGift();
        setColor(view.color);
        setDir(view.dir, false);
        setDeck(view.deck);
        pileSync(view.top);
        setStack(view.phase === 'stack' ? view.pending : (view.pending || null), false);
        if (S.me !== null && Array.isArray(view.hand)) {
            const want = new Set(view.hand.map((c) => c.id));
            S.hand.slice().forEach((h) => { if (!want.has(h.id)) handRemove(h.id); });
            view.hand.forEach((c) => { if (!handNode(c.id)) handAdd(c, soft ? rect(D.deck) : null); });
            S.hand = view.hand.slice();
            layoutHand(soft);
            $$('.gc.is-down', D.hand).forEach((n) => flipUp(n, 0.3));
        }
        view.seats.forEach((s) => {
            renderFan(s.seat, s.n);
            const node = seatNode(s.seat);
            if (!node) return;
            node.classList.toggle('is-out', !!s.out && !s.fin);
            node.classList.toggle('is-fin', !!s.fin);
            node.classList.toggle('is-one', s.n === 1 && !s.out);
            node.classList.toggle('sl-alert', s.n === 1 && !s.out); // sleeve «Aura»: diventa oro a una carta
            const mercy = S.room && S.room.rules ? Number(S.room.rules.mercy) : 0;
            node.classList.toggle('is-danger', mercy > 0 && s.n >= mercy - 7 && s.n < mercy - 2);
            node.classList.toggle('is-critical', mercy > 0 && s.n >= mercy - 2);
            if (s.seat === S.me) $('.gdt-cnt', node).textContent = s.n;
            const chips = [];
            if (s.godo === 'called') chips.push(`<span class="gdt-chip gdt-chip-godo">GODO!</span>`);
            if (s.fin) chips.push(`<span class="gdt-chip gdt-chip-fin">${esc(t('fin_place', s.fin))}</span>`);
            else if (s.out) chips.push(`<span class="gdt-chip gdt-chip-ko">${esc(t('ko'))}</span>`);
            if (s.auto === 'afk') chips.push(`<span class="gdt-chip">AFK</span>`);
            if (s.auto === 'away') chips.push(`<span class="gdt-chip">${esc(t('away'))}</span>`);
            if (s.auto === 'left') chips.push(`<span class="gdt-chip">${esc(t('left'))}</span>`);
            if (s.bot) chips.push(`<span class="gdt-chip gdt-chip-bot">BOT</span>`);
            if (s.godo === 'vuln' && s.seat !== S.me && S.me !== null && !(view.seats[S.me] || {}).out) {
                chips.push(`<button type="button" class="gdt-catch" data-catch="${s.seat}">${esc(t('caught_btn'))}</button>`);
            }
            $('.gdt-chips', node).innerHTML = chips.join('');
        });
        setTurn(view);
        renderPeek(view);
        renderWatched(view.watched);
        renderActions();
        syncInteract();
        // Le targhette crescono quando arrivano i chip (BOT, GODO!, KO): si rimettono a posto. Il segnapunti barra chi esce.
        if (W) {
            placeSeats();
            updatePad();
        }
    }

    function setTurn(view) {
        const over = view.phase === 'over';
        $$('.gdt-seat').forEach((node) => {
            const s = Number(node.dataset.seat);
            const on = !over && view.turn === s;
            node.classList.toggle('is-turn', on);
            const fg = $('.gdt-timer .t-fg', node);
            if (!fg) return;
            fg.style.transition = 'none';
            if (!on || !view.deadline) {
                fg.style.strokeDashoffset = '201';
                node.classList.remove('is-low');
                return;
            }
            const left = Math.max(0, view.deadline - nowS());
            const total = Math.max(left, (S.room && S.room.rules ? Number(S.room.rules.timer) : 15) + 2);
            fg.style.strokeDashoffset = String(201 * (1 - left / total));
            void fg.getBoundingClientRect();
            fg.style.transition = `stroke-dashoffset ${left}s linear`;
            fg.style.strokeDashoffset = '201';
            clearTimeout(node._low);
            node.classList.remove('is-low');
            if (left > 5) node._low = setTimeout(() => node.classList.add('is-low'), (left - 5) * 1000);
            else node.classList.add('is-low');
        });
        const key = S.matchId + ':' + view.turn + ':' + view.moves;
        if (key !== S.turnKey) {
            S.turnKey = key;
            if (!over && view.turn === S.me && S.me !== null) SFX.play('turn');
        }
        if (W) {
            // La luce del turno sul panno davanti a chi gioca, e la clessidra col suo tempo.
            let left = 0;
            let total = 0;
            if (!over && view.deadline) {
                left = Math.max(0, view.deadline - nowS());
                total = Math.max(left, (S.room && S.room.rules ? Number(S.room.rules.timer) : 15) + 2);
            }
            const who = over || view.turn === null || view.turn === undefined ? null : (view.turn === S.me ? -1 : (S.seatIdx[view.turn] ?? null));
            W.turn(who, left, total);
        }
    }

    function syncInteract() {
        D.hand.classList.toggle('is-locked', S.queueLen > 0);
        const v = S.view;
        if (v) D.deck.classList.toggle('can-draw', v.turn === S.me && (v.phase === 'play' || v.phase === 'stack') && S.queueLen === 0);
    }

    /**
     * L'avviso a chi e' osservato (Sbirciata): chi gli guarda le carte e per quanto ancora. Sta sopra alla mano per
     * tutto il tempo; se intanto un altro usa la sua Sbirciata, quello gia' aperto resta fino alla fine.
     */
    function renderWatched(w) {
        const now = nowS();
        const over = S.view && S.view.phase === 'over';
        const shown = !D.watched.hidden && D.watched._match === S.matchId && D.watched._until > now;
        if (S.me === null || over || !w || w.until <= now) {
            if (S.me === null || over || !shown) D.watched.hidden = true;
            return;
        }
        const key = w.by + ':' + w.until;
        if (shown && D.watched.dataset.key === key) return;
        const left = w.until - now;
        D.watched.dataset.key = key;
        D.watched._match = S.matchId;
        D.watched._until = w.until;
        D.watched.innerHTML = `${P ? P.eye() : ''}<span>${esc(t('watched_t', pname(w.by)))}</span><i></i>`;
        D.watched.hidden = false;
        if (gsap) {
            if (!G.reduced()) gsap.fromTo(D.watched, { opacity: 0, y: 14, scale: 0.9 }, { opacity: 1, y: 0, scale: 1, duration: 0.32, ease: 'back.out(1.8)', overwrite: 'auto' });
            gsap.fromTo($('i', D.watched), { scaleX: 1 }, { scaleX: 0, duration: left, ease: 'none' });
        }
        clearTimeout(D.watched._t);
        D.watched._t = setTimeout(() => { D.watched.hidden = true; }, left * 1000);
    }

    function renderPeek(view) {
        if (!view.peek || view.peek.until <= nowS()) {
            // Un'altra Sbirciata al tavolo non chiude la mia: resta aperta fino al suo tempo.
            if (!D.peek.hidden && D.peek._match === S.matchId && D.peek._until > nowS() && view.phase !== 'over') return;
            D.peek.hidden = true;
            return;
        }
        const left = view.peek.until - nowS();
        // Gia' aperta con le stesse carte: resta com'e' (l'animazione d'ingresso non riparte da capo).
        const key = view.peek.target + ':' + view.peek.until;
        if (!D.peek.hidden && D.peek.dataset.key === key) return;
        D.peek.dataset.key = key;
        D.peek._match = S.matchId;
        D.peek._until = view.peek.until;
        D.peek.hidden = false;
        D.peek.innerHTML = `<div class="gdt-peek-t"><span>${esc(t('peek_t', pname(view.peek.target)))}</span><span>${Math.ceil(left)}s</span></div>
            <div class="gdt-peek-cards">${view.peek.cards.map((c) => `<img src="${esc(G.card(c))}" alt="${esc(cardLabel(c))}">`).join('')}</div><div class="gdt-peek-bar"></div>`;
        if (gsap) gsap.fromTo($('.gdt-peek-bar', D.peek), { scaleX: 1 }, { scaleX: 0, duration: left, ease: 'none' });
        clearTimeout(D.peek._t);
        D.peek._t = setTimeout(() => { D.peek.hidden = true; }, left * 1000);
    }

    // ── Gli eventi della mano ────────────────────────────────────────────
    function banner(text, cls = '', hold = 0.7) {
        const node = G.el(`<div class="gdt-bn ${cls}">${esc(text)}</div>`);
        D.banner.appendChild(node);
        // gdt-bn-low: sotto al mazzo e agli scarti (in alto coprirebbe la foto di chi sta di fronte).
        if (cls.includes('gdt-bn-low')) node.style.marginTop = Math.round(rect(D.chip).bottom + 8 - rect(D.banner).top) + 'px';
        if (!gsap) {
            setTimeout(() => node.remove(), 900);
            return Promise.resolve();
        }
        const t1 = gsap.timeline({ onComplete: () => node.remove() });
        t1.fromTo(node, { scale: 0.3, opacity: 0, rotation: -8 }, { scale: 1, opacity: 1, rotation: -3, duration: dur(0.32), ease: 'back.out(2.4)' })
            .to(node, { opacity: 0, y: -24, duration: dur(0.3), ease: 'power2.in' }, '+=' + dur(hold));
        return done(t1);
    }
    function seatPulse(s, color) {
        const node = seatNode(s);
        if (!node || !gsap) return;
        gsap.fromTo($('.gdt-av', node), { x: -7 }, { x: 0, duration: dur(0.45), ease: 'elastic.out(1.2, 0.3)' });
        if (color) {
            const c = center(rect($('.gdt-av', node)));
            FX.burst(c.x, c.y, color, 14, 3);
        }
    }
    function seatSeal(s, svg, hold = 0.35) {
        const node = seatNode(s);
        if (!node || !gsap) return Promise.resolve();
        const av = $('.gdt-av', node);
        const seal = G.el(`<span class="gdt-seal">${svg}</span>`);
        av.appendChild(seal);
        const t1 = gsap.timeline({ onComplete: () => seal.remove() });
        t1.fromTo(seal, { scale: 2.2, opacity: 0 }, { scale: 1, opacity: 1, duration: dur(0.25), ease: 'power3.in' })
            .call(() => seatPulse(s))
            .to(seal, { opacity: 0, duration: dur(0.3) }, '+=' + dur(hold));
        return done(t1);
    }
    const SKIP_SVG = '<svg viewBox="0 0 64 64" width="70" height="70"><circle cx="32" cy="32" r="24" fill="none" stroke="#ff453a" stroke-width="7"/><path d="M15 15l34 34" stroke="#ff453a" stroke-width="7" stroke-linecap="round"/></svg>';
    const countOf = (s) => Number(($('.gdt-cnt', seatNode(s) || document.body) || {}).textContent || 0);

    async function animate(e) {
        const me = S.me;
        // Il pacco del Regalo resta solo finche' ne escono le carte (in mezzo il mazzo puo' rimescolarsi).
        if (S.gift && e.t !== 'reshuffle' && !(e.t === 'draw' && e.why === 'gift')) closeGift();
        switch (e.t) {
            case 'deal': {
                SFX.play('shuffle');
                if (W) W.fx.deal();
                const order = [];
                const n = S.players.length;
                for (let k = 1; k <= n; k++) order.push((e.dealer + k) % n);
                const max = Math.max(...e.n);
                const deckR = rect(D.deck);
                const mine = e.mine || [];
                const counts = new Array(n).fill(0);
                order.forEach((s) => renderFan(s, 0));
                const jobs = [];
                let k = 0;
                for (let r = 0; r < max; r++) {
                    for (const s of order) {
                        if (r >= e.n[s]) continue;
                        const delay = k * (G.reduced() ? 0 : 0.045) / speed();
                        k++;
                        if (s === me && mine[r]) {
                            const c = mine[r];
                            jobs.push(sleep(delay * 1000).then(() => {
                                handAdd(c, deckR);
                                layoutHand(true, 0.45);
                                SFX.play('deal');
                            }));
                        } else {
                            jobs.push(fly(null, deckR, seatRect(s), { faceUp: false, back: backHtml(S.players[s]), delay, d: 0.42, toScale: 0.42, arc: 40, fade: true }).then(() => {
                                counts[s]++;
                                renderFan(s, counts[s]);
                            }));
                        }
                    }
                }
                await Promise.all(jobs);
                await sleep(dur(0.3) * 1000);
                $$('.gc.is-down', D.hand).forEach((node, i) => setTimeout(() => flipUp(node, 0.35), i * 40));
                await sleep(dur(0.5) * 1000);
                break;
            }
            case 'start': {
                const fromR = rect(D.deck);
                await fly(e.top, fromR, rect(D.pile), { faceUp: false, flip: true, d: 0.5, arc: 30, rot: hashRot(e.top.id) });
                pileAdd(e.top, true);
                setColor(e.color, true);
                setDir(e.dir, false);
                SFX.play('play');
                break;
            }
            case 'play': {
                const s = e.s;
                const pileR = rect(D.pile);
                if (e.jump) banner(t('e_jump', pname(s)), 'gdt-bn-small', 0.5);
                for (let i = 0; i < e.cards.length; i++) {
                    const c = e.cards[i];
                    let from;
                    let fromScale;
                    let fromRot = 0;
                    if (s === me && handNode(c.id)) {
                        from = rect(handNode(c.id));
                        fromScale = 1;
                        fromRot = gsap ? gsap.getProperty(handNode(c.id), 'rotation') : 0;
                        handRemove(c.id);
                        layoutHand(true, 0.35);
                    } else {
                        from = seatRect(s);
                        fromScale = 0.45;
                        renderFan(s, Math.max(0, countOf(s) - 1));
                    }
                    await fly(c, from, pileR, { faceUp: s === me, flip: s !== me, d: 0.48, fromScale, fromRot, rot: hashRot(c.id), arc: 70, ease: 'power3.inOut' });
                    pileAdd(c, true);
                    const p = center(pileR);
                    FX.burst(p.x, p.y, c.c === 'k' ? ['r', 'b', 'g', 'y'] : [c.c, 'w'], 18, c.c === 'k' ? 4.4 : 4);
                    SFX.play(c.c === 'k' ? 'wild' : 'play', null, panOf(s));
                    // Un jolly pesante fa oscillare la lampada.
                    if (W && ['wd4', 'wrd4', 'wd6', 'wd10'].includes(c.v)) W.fx.wild();
                }
                const last = e.cards[e.cards.length - 1];
                setColor(e.color, last.c === 'k');
                say(pname(s) + ': ' + e.cards.map(cardLabel).join(', '));
                break;
            }
            case 'draw': {
                const s = e.s;
                const deckR = drawFrom(e); // il mazzo, o il pacco aperto di un Regalo
                const n = e.n;
                const shown = Math.min(n, 12);
                if (e.why === 'stack' || e.why === 'challenge') SFX.play('stack', n, panOf(s));
                else SFX.play('draw', null, panOf(s));
                // +4, +10 e cumuli: tremano i bicchieri (e dal +10 Poppy apre un occhio).
                if (W && n >= 4) W.fx.hit(n);
                if (e.why === 'penalty') banner('+2', 'gdt-bn-bad gdt-bn-small', 0.3);
                if (s === me) {
                    const cards = e.mine || [];
                    for (let i = 0; i < cards.length; i++) {
                        if (i < shown) await sleep(i ? dur(0.07) * 1000 : 0);
                        handAdd(cards[i], deckR);
                        layoutHand(true, 0.4);
                    }
                    await sleep(dur(0.35) * 1000);
                    $$('.gc.is-down', D.hand).forEach((node) => flipUp(node, 0.3));
                } else {
                    const base = countOf(s);
                    const jobs = [];
                    for (let i = 0; i < shown; i++) {
                        jobs.push(fly(null, deckR, seatRect(s), { faceUp: false, back: backHtml(S.players[s]), delay: i * dur(0.07), d: 0.4, toScale: 0.42, arc: 30, fade: true })
                            .then(() => renderFan(s, base + i + 1)));
                    }
                    await Promise.all(jobs);
                    renderFan(s, base + n);
                    if (n >= 4) seatPulse(s, '#ff453a');
                }
                setDeck(Math.max(0, Number((D.deckN.textContent.match(/\d+/) || [0])[0]) - n));
                say(t('e_draw', pname(s), n));
                break;
            }
            case 'skip':
                SFX.play('skip');
                for (const s of e.skipped || []) await seatSeal(s, SKIP_SVG);
                break;
            case 'skipall': {
                SFX.play('skip');
                const others = S.players.map((p) => p.seat).filter((s) => s !== e.s && !((S.view.seats[s] || {}).out));
                await Promise.all(others.map((s) => seatSeal(s, SKIP_SVG)));
                say(t('e_skipall', pname(e.s)));
                break;
            }
            case 'reverse':
                SFX.play('reverse');
                setDir(e.dir, true);
                await sleep(dur(0.45) * 1000);
                say(t('e_reverse'));
                break;
            case 'stack':
                setStack({ n: e.n }, true);
                if (W && e.n >= 4) W.fx.hit(e.n);
                SFX.play('stack', e.n);
                seatPulse(e.to);
                await sleep(dur(0.35) * 1000);
                break;
            case 'reflect':
                if (W) W.fx.wild();
                await animReflect(e);
                say(t('e_reflect', pname(e.s), pname(e.to)));
                break;
            case 'challenge':
                await banner(t('challenge'), 'gdt-bn-small', 0.3);
                await banner(e.guilty ? t('e_challenge_ok', pname(e.target)) : t('e_challenge_no'), e.guilty ? 'gdt-bn-small' : 'gdt-bn-bad gdt-bn-small', 0.6);
                break;
            case 'swap':
                await handsMove(() => animSwap(e), e, { [e.a]: e.na, [e.b]: e.nb });
                say(t('e_swap', pname(e.a), pname(e.b)));
                break;
            case 'rotate':
                await handsMove(() => animRotate(e), e, e.counts);
                say(t('e_rotate'));
                break;
            case 'shuffleAll':
                await handsMove(() => animShuffle(e), e, e.counts);
                say(t('e_shuffle'));
                break;
            case 'steal':
                await animSteal(e);
                say(t('e_steal', pname(e.s), pname(e.target)));
                break;
            case 'peek':
                say(t('e_peek', pname(e.s), pname(e.target)));
                await animPeek(e);
                break;
            case 'gift':
                say(t('e_gift', pname(e.s), pname(e.target)));
                await animGift(e);
                break;
            case 'bomb':
                say(t('e_bomb', t('c_' + e.color)));
                await animBomb(e);
                break;
            case 'roulette':
                await animRoulette(e);
                say(t('e_roulette', pname(e.s), e.cards.length));
                break;
            case 'discardAll': {
                const s = e.s;
                const pileR = rect(D.pile);
                const top = D.pile.lastElementChild;
                const jobs = e.cards.map((c, i) => {
                    let from;
                    if (s === me && handNode(c.id)) {
                        from = rect(handNode(c.id));
                        handRemove(c.id);
                    } else {
                        from = seatRect(s);
                    }
                    return fly(c, from, pileR, { faceUp: s === me, flip: s !== me, d: 0.4, delay: i * dur(0.06), arc: 40, fade: true });
                });
                layoutHand(true);
                await Promise.all(jobs);
                if (s !== me) renderFan(s, Math.max(0, countOf(s) - e.cards.length));
                if (top) D.pile.appendChild(top);
                pileOrder();
                say(t('e_discard_all', pname(s), t('c_' + (e.cards[0] || {}).c)));
                break;
            }
            case 'godo':
                SFX.play('godo', null, panOf(e.s));
                if (W) W.fx.bell();
                await banner('GODO!', 'gdt-bn-godo', 0.55);
                say(t('e_godo', pname(e.s)));
                break;
            case 'caught':
                SFX.play('caught');
                await banner(t('caught_btn'), 'gdt-bn-bad', 0.45);
                say(t('e_caught', pname(e.s), pname(e.by)));
                break;
            case 'ko': {
                SFX.play('ko', null, panOf(e.s));
                if (W && S.seatIdx[e.s] !== undefined && e.s !== me) W.fx.ko(S.seatIdx[e.s]);
                const node = seatNode(e.s);
                const r = node ? center(rect($('.gdt-av', node))) : center(rect(D.center));
                FX.crack(r.x, r.y);
                FX.burst(r.x, r.y, ['#ff2d3c', '#000000'], 30, 6);
                await banner(t('ko'), 'gdt-bn-bad', 0.5);
                if (e.s === me) replaceHand([]);
                renderFan(e.s, 0);
                say(t('e_ko', pname(e.s)));
                break;
            }
            case 'reshuffle': {
                SFX.play('shuffle');
                const cards = $$('.gc', D.pile).slice(0, -1);
                const deckR = rect(D.deck);
                await Promise.all(cards.map((n, i) => {
                    const r = rect(n);
                    n.remove();
                    return fly(null, r, deckR, { faceUp: false, d: 0.4, delay: i * 0.04, arc: 20, fade: true });
                }));
                pileOrder(); // resta la cima, al primo livello: le carte giocate dopo le vanno sopra
                say(t('reshuffle'));
                break;
            }
            case 'timeout':
                seatPulse(e.s, '#ff453a');
                say(t('e_timeout', pname(e.s)));
                break;
            case 'afk':
                if (e.on) say(t('e_afk', pname(e.s)));
                break;
            case 'left':
                say(t(e.kick ? 'e_kicked' : 'e_left', pname(e.s)));
                if (e.kick && (S.players[e.s] || {}).uid === C.me) G.toast(t('kicked_you'));
                break;
            case 'done': {
                // «Fino all'ultimo»: ha finito le carte, prende il suo posto e la mano continua senza di lui.
                const mine = e.s === me;
                const place = t('fin_place', e.place);
                SFX.play('win', null, panOf(e.s));
                if (e.s === me) replaceHand([]);
                renderFan(e.s, 0);
                const node = seatNode(e.s);
                const c = node ? center(rect($('.gdt-av', node))) : center(rect(D.center));
                if (e.place === 1) {
                    // Il primo vince la mano: coriandoli e monete adesso, non a fine mano.
                    const shown = W ? W.fx.win(mine ? -1 : (S.seatIdx[e.s] ?? -1)) : false;
                    if (mine && !shown) FX.confetti(120);
                    else if (!shown) FX.burst(c.x, c.y, ['#F2C21A', '#f5f5f7'], 26, 5);
                } else {
                    FX.burst(c.x, c.y, ['#F2C21A', '#f5f5f7'], 18, 4);
                }
                await banner(mine ? t('you_done', place) : t('done_t', pname(e.s), place), e.place === 1 ? 'gdt-bn-godo' : '', 0.6);
                say(t('e_done', pname(e.s), place));
                break;
            }
            case 'win': {
                const win = e.s === me;
                SFX.play(win ? 'win' : 'lose');
                // Con «Fino all'ultimo» chi vince ha gia' festeggiato quando ha finito le carte: qui solo il cartello.
                const early = e.by !== undefined && e.by !== e.s;
                // Nel mondo 2.5D i coriandoli cadono sul tavolo e le monete vanno a chi ha vinto; senza, quelli di sempre.
                const shown = early || (W ? W.fx.win(win ? -1 : (S.seatIdx[e.s] ?? -1)) : false);
                if (win && !shown) FX.confetti(160);
                await banner(win ? t('you_win') : t('win_t', pname(e.s)), win ? 'gdt-bn-godo' : '', 0.9);
                break;
            }
            default:
                break;
        }
    }

    function replaceHand(cards) {
        S.hand.slice().forEach((h) => handRemove(h.id));
        cards.forEach((c) => handAdd(c));
        S.hand = cards.slice();
        layoutHand(false);
        if (gsap && !G.reduced()) gsap.from($$('.gc', D.hand), { y: 40, opacity: 0, duration: 0.35, stagger: 0.02, ease: 'power2.out' });
    }

    // ── Sala d'attesa, fine mano ─────────────────────────────────────────
    function renderChrome() {
        const room = S.room;
        if (!room) return;
        const mp = S.match;
        const finished = mp && mp.status === 'finished' && mp.result;
        if (finished && S.endFor !== mp.id && S.endHidden !== mp.id) renderEnd(mp);
        if (!finished) hideEnd();
        const showWait = room.status === 'lobby' && (!finished || S.endHidden === mp.id);
        D.wait.hidden = !showWait;
        D.table.classList.toggle('is-waiting', showWait);
        if (showWait) renderWait();
        const inPlay = room.status === 'playing' || (mp && !showWait);
        D.center.style.visibility = inPlay && mp ? 'visible' : 'hidden';
        D.handzone.style.visibility = inPlay && mp ? 'visible' : 'hidden';
        D.seats.style.visibility = inPlay && mp ? 'visible' : 'hidden';
        D.me.style.visibility = inPlay && mp ? 'visible' : 'hidden';
        if (W) W.play(inPlay && !!mp);
        renderActions();
    }

    function renderWait() {
        const room = S.room;
        const isHost = room.me && room.me.host;
        const mySeat = room.me ? room.me.seat : null;
        const seats = [];
        for (let s = 0; s < room.max; s++) {
            const m = S.members.find((x) => x.seat === s);
            if (m) {
                const p = { name: m.name, bot: m.bot, avatar: m.avatar, cosm: m.cosm };
                const tags = [];
                if (m.host) tags.push(`<span class="gdt-chip">${esc(t('host'))}</span>`);
                if (m.bot) tags.push(`<span class="gdt-chip">BOT · ${esc(t('bot_' + m.bot))}</span>`);
                else if (!m.host) tags.push(`<span class="gdt-chip${m.ready ? ' gdt-chip-godo' : ''}">${esc(m.ready ? t('ready') : t('not_ready'))}</span>`);
                if (!m.online) tags.push(`<span class="gdt-chip">${esc(t('away'))}</span>`);
                const kick = isHost && m.uid !== C.me ? `<button type="button" class="gdt-ibtn gdt-ibtn-sm gdt-wseat-x" data-kick="${s}" aria-label="${esc(t('remove'))}"><svg viewBox="0 0 24 24"><path d="M6 6l12 12M18 6L6 18" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/></svg></button>` : '';
                seats.push(`<div class="gdt-wseat">${kick}<div class="gdt-av" data-wpop="${m.uid || ''}">${avatarHtml(p, 52)}</div><div class="gdt-nm">${G.nameHtml(m.name, m.cosm, true)}</div><div class="gdt-ti">${titleHtml(m.cosm)}</div><div class="gdt-wseat-tags">${tags.join('')}</div></div>`);
            } else if (isHost) {
                seats.push(`<div class="gdt-wseat is-empty"><span>${esc(t('empty_seat'))}</span>
                    <select data-botlevel="${s}" aria-label="${esc(t('add_bot'))}">${C.bots.map((b) => `<option value="${b}"${b === 'tattico' ? ' selected' : ''}>${esc(t('bot_' + b))}</option>`).join('')}</select>
                    <button type="button" class="gdt-btn gdt-btn-sm" data-addbot="${s}">${esc(t('add_bot'))}</button></div>`);
            } else {
                seats.push(`<div class="gdt-wseat is-empty"><span>${esc(t('empty_seat'))}</span>${mySeat === null ? `<button type="button" class="gdt-btn gdt-btn-sm" data-sit="${s}">${esc(t('sit'))}</button>` : ''}</div>`);
            }
        }
        const seated = S.members.filter((m) => m.seat !== null).length;
        const me = S.members.find((m) => m.uid === C.me);
        const spect = S.members.filter((m) => m.seat === null && m.uid);
        const foot = [];
        foot.push(`<button type="button" class="gdt-btn gdt-btn-sm" data-wait="leave">${esc(t('leave'))}</button>`);
        if (isHost) {
            // L'host puo' passare il ruolo a un altro o chiudere la stanza invece di uscire e lasciarla aperta.
            foot.push(`<button type="button" class="gdt-btn gdt-btn-sm" data-wait="givehost">${esc(t('host_give'))}</button>`);
            foot.push(`<button type="button" class="gdt-btn gdt-btn-sm gdt-btn-bad" data-wait="shut">${esc(t('room_shut'))}</button>`);
        }
        if (mySeat !== null && !isHost) {
            foot.push(`<button type="button" class="gdt-btn gdt-btn-sm" data-wait="stand">${esc(t('stand'))}</button>`);
            foot.push(`<button type="button" class="gdt-btn ${me && me.ready ? '' : 'gdt-btn-w'}" data-wait="ready">${esc(me && me.ready ? t('not_ready') : t('ready'))}</button>`);
        }
        if (isHost) foot.push(`<button type="button" class="gdt-btn gdt-btn-w" data-wait="start"${seated < 2 ? ' disabled' : ''}>${esc(t('start'))}</button>`);
        const link = location.origin + C.urls.room + String(room.code || '').replace('GODO-', '');
        const html = `<div class="gdt-wait-box">
            <div class="gdt-wait-head"><div><div class="gdt-wait-code">${esc(room.code || '')}</div><div class="gdt-wait-sum">${esc(room.summary || '')} · ${esc(t('v_' + room.visibility))}</div></div>
                <div class="gdt-wait-tools"><button type="button" class="gdt-btn gdt-btn-sm" data-wait="copy" data-link="${esc(link)}">${esc(t('copy_link'))}</button>
                <button type="button" class="gdt-btn gdt-btn-sm" data-wait="invite">${esc(t('invite'))}</button>
                ${isHost ? `<button type="button" class="gdt-btn gdt-btn-sm" data-wait="settings">${esc(t('settings'))}</button>` : ''}</div></div>
            <div class="gdt-wait-seats">${seats.join('')}</div>
            <div class="gdt-wait-foot"><span class="gdt-wait-spect">${spect.length ? esc(t('spectators')) + ': ' + spect.map((m) => esc(m.name)).join(', ') : (seated < 2 ? esc(t('need2')) : '')}</span>
                <div class="gdt-actions-row">${foot.join('')}</div></div></div>`;
        // Ridisegna solo se e' cambiato qualcosa: a ogni aggiornamento si perdevano le nuvolette delle reazioni
        // (e il fuoco sui bottoni). Quando cambia davvero, le nuvolette ancora vive tornano sulle foto giuste.
        if (html === S.waitHtml) return;
        const alive = $$('.gdt-bubble', D.wait).map((b) => [b.closest('[data-wpop]')?.dataset.wpop, b]);
        D.wait.innerHTML = html;
        S.waitHtml = html;
        alive.forEach(([uid, b]) => { const av = uid && D.wait.querySelector(`[data-wpop="${uid}"]`); if (av) av.appendChild(b); });
        if (window.CripsumCosm) window.CripsumCosm.observe(D.wait);
    }

    async function roomCall(body, btn) {
        if (btn) btn.disabled = true;
        try {
            await G.api('room', Object.assign({ r: S.roomId }, body));
            await fetchState(true);
            return true;
        } catch (e) {
            G.toast(e.message, true);
            if (btn) btn.disabled = false;
            return false;
        }
    }

    D.wait.addEventListener('click', async (e) => {
        const b = e.target.closest('button');
        if (!b) return;
        if (b.dataset.addbot !== undefined) {
            const sel = D.wait.querySelector(`[data-botlevel="${b.dataset.addbot}"]`);
            return roomCall({ action: 'bot', level: sel ? sel.value : 'tattico' }, b);
        }
        if (b.dataset.kick !== undefined) return roomCall({ action: 'kick', seat: Number(b.dataset.kick) }, b);
        if (b.dataset.sit !== undefined) return roomCall({ action: 'seat', seat: Number(b.dataset.sit) }, b);
        const w = b.dataset.wait;
        if (w === 'start') return roomCall({ action: 'start' }, b);
        if (w === 'ready') {
            const me = S.members.find((m) => m.uid === C.me);
            return roomCall({ action: 'ready', ready: !(me && me.ready) }, b);
        }
        if (w === 'stand') return roomCall({ action: 'seat', seat: null }, b);
        if (w === 'leave') return leaveRoom();
        if (w === 'copy') {
            try {
                await navigator.clipboard.writeText(b.dataset.link);
                G.toast(t('copied'));
            } catch (err) {
                G.toast(b.dataset.link);
            }
            return;
        }
        if (w === 'invite') return openInvite(b);
        if (w === 'settings') return openRoomSettings();
        if (w === 'givehost') return openGiveHost(b);
        if (w === 'shut') {
            if (!window.confirm(t('room_shut_q'))) return;
            b.disabled = true;
            try {
                await G.api('room', { action: 'close', r: S.roomId });
            } catch (err) {
                G.toast(err.message, true);
                b.disabled = false;
                return;
            }
            location.href = C.urls.lobby;
        }
    });

    /** L'elenco delle persone della stanza (sedute e a guardare) a cui passare l'host, in ordine d'arrivo. */
    function openGiveHost(anchor) {
        const people = S.members.filter((m) => m.uid && m.uid !== C.me && !m.bot);
        const html = people.length
            ? `<div class="gdt-friends">${people.map((m) => `<button type="button" class="gdt-friend" data-host="${m.uid}">${avatarHtml({ name: m.name, avatar: m.avatar, cosm: m.cosm }, 28)}<span>${esc(m.name)}</span></button>`).join('')}</div>`
            : `<p class="gdt-sub">${esc(t('host_none'))}</p>`;
        const pop = openPop(`<p class="gdt-pop-t">${esc(t('host_give_t'))}</p>${html}`, anchor);
        pop.addEventListener('click', async (e) => {
            const b = e.target.closest('[data-host]');
            if (!b) return;
            const m = people.find((x) => x.uid === Number(b.dataset.host));
            if (!m || !window.confirm(t('host_give_q', m.name))) return;
            if (await roomCall({ action: 'host', uid: m.uid }, b)) closePop();
        });
    }

    async function openInvite(anchor) {
        let list = [];
        try {
            list = (await G.api('friends')).friends;
        } catch (e) {
            return G.toast(e.message, true);
        }
        const html = list.length ? list.map((f) => `<button type="button" class="gdt-friend" data-inv="${f.id}"><img src="${esc(f.avatar)}" alt=""><span>${esc(f.name)}</span>${f.online ? '<i></i>' : ''}</button>`).join('') : '<p class="gdt-sub">—</p>';
        const pop = openPop(`<p class="gdt-pop-t">${esc(t('invite'))}</p><div class="gdt-friends">${html}</div>`, anchor);
        pop.addEventListener('click', async (e) => {
            const b = e.target.closest('[data-inv]');
            if (!b) return;
            b.disabled = true;
            try {
                await G.api('room', { action: 'invite', r: S.roomId, friend: Number(b.dataset.inv) });
                G.toast(t('invited'));
            } catch (err) {
                G.toast(err.message, true);
                b.disabled = false;
            }
        });
    }

    function openRoomSettings() {
        const room = S.room;
        const pop = openPop(`<div class="gdt-pop-t"><span>${esc(t('settings'))}</span><button type="button" class="gdt-ibtn gdt-ibtn-sm" data-x aria-label="${esc(t('cancel'))}"><svg viewBox="0 0 24 24"><path d="M6 6l12 12M18 6L6 18" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/></svg></button></div><div class="gdt-settings-form"></div>`,
            null, { scrim: true, cls: 'gdt-settings-pop' });
        $('[data-x]', pop).addEventListener('click', closePop);
        const seated = S.members.filter((m) => m.seat !== null).length;
        G.rulesForm($('.gdt-settings-form', pop), { vis: room.visibility, max: room.max, preset: room.preset, rules: G.clone(room.rules), minMax: seated, open: true }, {
            submitLabel: t('save'),
            submitClass: 'gdp-btn-w',
            onSubmit: async (model, btn) => {
                if (await roomCall({ action: 'settings', visibility: model.vis, max: model.max, preset: model.preset, rules: model.rules }, btn)) closePop();
            },
        });
    }

    async function leaveRoom() {
        // Chi ha gia' finito le carte non perde niente: il suo posto in classifica resta.
        const done = S.view && S.me !== null && ((S.view.seats || [])[S.me] || {}).fin;
        if (S.room && S.room.status === 'playing' && S.me !== null && !window.confirm(t(done ? 'leave_fin_q' : 'leave_q'))) return;
        try {
            await G.api('room', { action: 'leave', r: S.roomId });
        } catch (e) { /* si esce comunque */ }
        location.href = C.urls.lobby;
    }
    $('#gdt-back').addEventListener('click', (e) => {
        if (S.room && (S.room.me || {}).member) {
            e.preventDefault();
            leaveRoom();
        }
    });

    function hideEnd() {
        if (!D.end.hidden) D.end.hidden = true;
    }

    function renderEnd(mp) {
        S.endFor = mp.id;
        const res = mp.result;
        const players = S.players;
        const champ = res.seriesEnd && res.series ? res.series.champion : null;
        const winnerName = pname(res.winner);
        const title = res.winner === S.me ? t('you_win') : (res.seriesEnd && res.series && res.series.format !== 'single' ? t('series_t', winnerName) : t('win_t', winnerName));
        const step = (s, place) => {
            const p = players[s];
            if (!p) return '<div></div>';
            return `<div class="gdt-step gdt-step-${place}"><div class="gdt-av" data-euid="${p.uid || ''}">${avatarHtml(p, 64)}</div><div class="gdt-nm">${G.nameHtml(p.name, p.cosm, true)}</div><div class="gdt-step-block">${place}</div></div>`;
        };
        const rk = res.ranking || [];
        const podium = `<div class="gdt-podium">${step(rk[1], 2)}${step(rk[0], 1)}${step(rk[2], 3)}</div>`;
        const awards = Object.entries(res.awards || {}).map(([k, s]) => `<span class="gdt-award"><b>${esc(t('aw_' + k))}</b><span>${esc(pname(s))}</span></span>`).join('');
        const rewards = (res.rewards || []).map((r) => `<span class="gdt-reward">${esc(t('reward', r.amount))}</span>`).join('');
        let series = '';
        if (res.series && res.series.format !== 'single') {
            const keys = Object.keys(res.series.names || {});
            const val = (k) => (res.series.format === 'p500' ? (res.series.points[k] || 0) : (res.series.wins[k] || 0));
            keys.sort((a, b) => val(b) - val(a));
            series = `<div class="gdt-series">${keys.map((k) => `<div class="gdt-series-row"><span>${esc(res.series.names[k])}</span><b>${val(k)}${res.series.format === 'p500' ? ' / 500' : ''}</b></div>`).join('')}</div>`;
        }
        const total = S.members.filter((m) => m.seat !== null && m.uid).length;
        const votes = S.members.filter((m) => m.seat !== null && m.uid && m.rematch).length;
        const mine = S.members.find((m) => m.uid === C.me);
        let actions = '';
        if (res.seriesEnd) {
            actions = `<div class="gdt-end-act">${S.me !== null ? `<button type="button" class="gdt-btn gdt-btn-w" data-end="rematch"${mine && mine.rematch ? ' disabled' : ''}>${esc(mine && mine.rematch ? t('rematch_wait') : t('rematch'))} ${total > 1 ? `(${votes}/${total})` : ''}</button>` : ''}
                <button type="button" class="gdt-btn" data-end="room">${esc(t('table'))}</button><a class="gdt-btn" href="${esc(C.urls.lobby)}" data-end="lobby">${esc(t('to_lobby'))}</a></div>`;
        } else if (res.series && res.series.next_at) {
            actions = `<p class="gdt-end-sub" data-next="${res.series.next_at}">${esc(t('next_hand', Math.max(0, Math.round(res.series.next_at - nowS()))))}</p>`;
        }
        D.end.innerHTML = `<div class="gdt-end-box"><h2 class="gdt-end-t">${esc(title)}</h2>
            <p class="gdt-end-sub">${esc(t('round', mp.round))}${res.points ? ' · ' + esc(t('points', res.points)) : ''}</p>
            ${podium}${awards ? `<div class="gdt-awards">${awards}</div>` : ''}${rewards ? `<div class="gdt-rewards">${rewards}</div>` : ''}
            ${res.practice ? `<p class="gdt-practice">${esc(t('practice'))}</p>` : ''}${series}${actions}</div>`;
        D.end.hidden = false;
        if (window.CripsumCosm) window.CripsumCosm.observe(D.end);
        if (gsap && !G.reduced()) {
            gsap.from($$('.gdt-step-block', D.end), { scaleY: 0, duration: 0.6, stagger: 0.12, ease: 'back.out(1.6)' });
            gsap.from($$('.gdt-step .gdt-av', D.end), { y: -60, opacity: 0, duration: 0.6, stagger: 0.12, delay: 0.3, ease: 'bounce.out' });
            gsap.from($$('.gdt-award, .gdt-reward', D.end), { y: 12, opacity: 0, duration: 0.4, stagger: 0.06, delay: 0.7 });
        }
        if (champ && champ === 'u' + C.me) FX.confetti(200);
        const next = $('[data-next]', D.end);
        if (next) {
            const tick = () => {
                if (!document.body.contains(next)) return;
                next.textContent = t('next_hand', Math.max(0, Math.round(Number(next.dataset.next) - nowS())));
                if (Number(next.dataset.next) - nowS() > -2) setTimeout(tick, 500);
                else fetchState(true);
            };
            tick();
        }
    }
    D.end.addEventListener('click', async (e) => {
        const b = e.target.closest('[data-end]');
        if (!b) return;
        if (b.dataset.end === 'rematch') {
            b.disabled = true;
            try {
                await G.api('room', { action: 'rematch', r: S.roomId });
                fetchState(true);
            } catch (err) {
                G.toast(err.message, true);
                b.disabled = false;
            }
        } else if (b.dataset.end === 'room') {
            S.endHidden = S.matchId;
            hideEnd();
            renderChrome();
        }
    });

    function showClosed(msg) {
        if (S.closed) return;
        S.closed = true;
        D.wait.hidden = false;
        D.wait.innerHTML = `<div class="gdt-wait-box" style="text-align:center"><p class="gdt-wait-code">${esc(msg || t('room_closed'))}</p><p><a class="gdt-btn gdt-btn-w" href="${esc(C.urls.lobby)}">${esc(t('to_lobby'))}</a></p></div>`;
    }

    // ── Scheda di un giocatore ───────────────────────────────────────────
    function showPlayer(s, anchor) {
        const p = S.players[s];
        if (!p) return;
        const k = p.cosm && p.cosm.k ? p.cosm.k : null;
        const attrs = k && window.CripsumCosm ? window.CripsumCosm.cardAttrs(k) : '';
        const layer = k && window.CripsumCosm ? window.CripsumCosm.cardLayer(k) : '';
        const title = p.cosm && p.cosm.ti && window.CripsumCosm ? window.CripsumCosm.title(p.cosm.ti, C.lang, { small: true }) : '';
        const pop = openPop(`<div class="gdt-ucard${k ? ' cosm-k' : ''}"${attrs}>${layer}<div class="gdt-ucard-in">
            <div class="gdt-av">${avatarHtml(p, 72)}</div><div class="gdt-nm">${G.nameHtml(p.name, p.cosm, false)}</div>${title}
            <div class="gdt-ucard-stats" data-ustats>${p.bot ? 'BOT · ' + esc(t('bot_' + p.bot)) : '…'}</div>
            ${p.uid > 0 && p.uid !== C.me ? `<div class="gdt-ucard-act"><a class="gdt-btn gdt-btn-sm" href="/u/${encodeURIComponent(p.name)}" target="_blank" rel="noopener">${esc(t('profile'))}</a>
                <span data-frel>${friendBtn(S.rel[p.uid])}</span></div>` : ''}
            ${canKick(p) ? `<div class="gdt-ucard-act"><button type="button" class="gdt-btn gdt-btn-sm gdt-btn-bad" data-kickuid="${p.uid}">${esc(t('kick'))}</button></div>` : ''}</div></div>`, anchor, { cls: 'gdt-card-pop' });
        const kb = $('[data-kickuid]', pop);
        if (kb) {
            kb.addEventListener('click', async () => {
                if (!window.confirm(t('kick_q', p.name))) return;
                if (await roomCall({ action: 'kick', uid: p.uid }, kb)) closePop();
            });
        }
        if (p.uid > 0) {
            const winsEl = $('[data-ustats]', pop);
            const m = S.members.find((x) => x.uid === p.uid);
            winsEl.textContent = t('wins_godo') + ': ' + (m && typeof m.wins === 'number' ? m.wins : '—');
        }
        if (!(p.uid > 0) || p.uid === C.me) return;
        const slot = $('[data-frel]', pop);
        const paint = (rel) => {
            S.rel[p.uid] = rel;
            if (slot.isConnected) slot.innerHTML = friendBtn(rel);
        };
        // Com'e' davvero adesso (amici, richiesta mandata o ricevuta, bloccati): il bottone giusto, mai «Aggiungi
        // amico» a chi e' gia' amico. Quello che si sapeva gia' compare subito, poi si aggiorna.
        friendRel(p.uid).then((rel) => paint(rel || { unknown: true }));
        pop.addEventListener('click', async (e) => {
            const b = e.target.closest('[data-friend], [data-faccept]');
            if (!b || b.disabled) return;
            b.disabled = true;
            const accept = b.hasAttribute('data-faccept');
            const res = await socialPost(accept ? 'accept_friend_request.php' : 'send_friend_request.php', accept ? { sender_id: p.uid } : { receiver_id: p.uid });
            G.toast(res.message || '✓', !res.ok);
            if (res.ok) paint(accept || (res.data && res.data.status === 'accepted') ? { is_friend: true } : { friend_request_sent: true });
            else paint((await friendRel(p.uid)) || { unknown: true });
        });
    }
    /**
     * L'host puo' togliere dal tavolo una persona anche a mano in corso (AFK, disturba): da li' gioca l'autopilota
     * al suo posto e lei guarda da spettatrice. Non i bot (si tolgono a fine mano) ne' chi e' gia' stato tolto.
     */
    function canKick(p) {
        const room = S.room || {};
        if (!(room.me && room.me.host) || room.status !== 'playing' || !(p.uid > 0) || p.uid === C.me || p.bot) return false;
        const m = S.members.find((x) => x.uid === p.uid);
        return !!(m && m.seat !== null && m.seat !== undefined);
    }
    /** Il bottone dell'amicizia nella scheda di un giocatore, dallo stato di relationship_status.php. */
    function friendBtn(rel) {
        if (!rel) return `<button type="button" class="gdt-btn gdt-btn-sm" disabled>…</button>`;
        if (rel.is_friend) return `<button type="button" class="gdt-btn gdt-btn-sm" disabled data-fstate="friends">✓ ${esc(t('friends_yes'))}</button>`;
        if (rel.friend_request_sent) return `<button type="button" class="gdt-btn gdt-btn-sm" disabled data-fstate="sent">${esc(t('friend_sent'))}</button>`;
        if (rel.friend_request_received) return `<button type="button" class="gdt-btn gdt-btn-sm gdt-btn-w" data-faccept data-fstate="received">${esc(t('friend_accept'))}</button>`;
        if (rel.unknown || rel.can_send_friend_request) return `<button type="button" class="gdt-btn gdt-btn-sm gdt-btn-w" data-friend data-fstate="add">${esc(t('add_friend'))}</button>`;
        return ''; // bloccati, o la persona non accetta richieste
    }
    async function friendRel(uid) {
        try {
            const res = await fetch('/api/social/relationship_status.php?target_id=' + Number(uid), { credentials: 'same-origin', headers: { Accept: 'application/json', 'X-Cripsum-Lang': C.lang } });
            const json = await res.json();
            return json && json.success && json.data && json.data.relations ? json.data.relations[uid] || null : null;
        } catch (e) {
            return null;
        }
    }
    async function socialPost(ep, body) {
        try {
            const res = await fetch('/api/social/' + ep, { method: 'POST', credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': C.csrf, 'X-Cripsum-Lang': C.lang }, body: JSON.stringify(body) });
            const json = await res.json().catch(() => ({}));
            // Gli errori arrivano come { error: { code, message } }: prima si vedeva «[object Object]».
            return { ok: res.ok && json.success !== false, message: json.message || (json.error && json.error.message) || '', data: json.data || null };
        } catch (e) {
            return { ok: false, message: t('conn_lost') };
        }
    }

    // ── Chat e reazioni ──────────────────────────────────────────────────
    function stickerUrl(code) {
        const s = (C.stickers || []).find((x) => x.code === code);
        return s ? s.url : null;
    }
    /** Una frase rapida: il testo lo manda il server col messaggio (txt), o e' nell'elenco della pagina. */
    function quickText(k, txt) {
        return txt || ((C.quick || []).find((q) => q.k === k) || {}).t || '…';
    }
    // Le emoji del sito viaggiano come :codice:, come nelle chat di Cripsum.
    const CODE = /:([A-Za-z0-9_-]{1,40}):/g;
    const siteEmoji = (code) => (C.siteEmojis || []).find((x) => x.code === code) || null;
    const emojiImg = (e) => `<img class="gdt-ce" src="${esc(e.url)}" alt=":${esc(e.code)}:" title=":${esc(e.code)}:" loading="lazy">`;
    /** Una emoji sola: l'immagine se e' del sito, il carattere se no. */
    function emojiHtml(v) {
        const e = siteEmoji(String(v).replace(/^:|:$/g, ''));
        return e && /^:.+:$/.test(v) ? emojiImg(e) : esc(v);
    }
    /** Il testo di un messaggio, con le emoji del sito al posto dei loro codici. */
    const textHtml = (s) => esc(s).replace(CODE, (all, code) => { const e = siteEmoji(code); return e ? emojiImg(e) : all; });
    /** Quanto e' lungo da leggere: una emoji del sito conta come una lettera. */
    const textLen = (s) => String(s).replace(CODE, (all, code) => (siteEmoji(code) ? '•' : all)).length;
    function msgBody(m) {
        if (m.kind === 'sticker') {
            const url = stickerUrl(m.body);
            return url ? `<img src="${esc(url)}" alt="${esc(m.body)}" loading="lazy">` : esc(m.body);
        }
        if (m.kind === 'quick') return esc(quickText(m.body, m.txt));
        if (m.kind === 'emoji') return emojiHtml(m.body);
        return textHtml(m.body);
    }
    function applyChat(list) {
        if (!list.length) return;
        let added = 0;
        for (const m of list) {
            if (m.id <= S.chatId) continue;
            S.chatId = m.id;
            const p = { avatar: '/includes/get_pfp.php?id=' + m.uid + '&size=64', cosm: m.cosm };
            const flair = m.cosm && m.cosm.c && window.CripsumCosm ? window.CripsumCosm.flairAttrs(m.cosm.c) : '';
            const row = G.el(`<li class="gdt-msg-row"${flair}>${G.avatarHtml(p.avatar, 28, m.cosm, '')}<div class="gdt-msg-b"><div class="gdt-msg-n">${G.nameHtml(m.name, m.cosm, true)}</div>
                <div class="gdt-msg-t${m.kind === 'emoji' ? ' is-emoji' : ''}">${msgBody(m)}</div></div></li>`);
            D.chatList.appendChild(row);
            added++;
            if (m.kind !== 'text' || textLen(m.body) < 40) bubble(m.uid, m.kind === 'emoji' ? 'e:' + m.body : m.kind === 'sticker' ? 's:' + m.body : m.kind === 'quick' ? 'q:' + m.body : 't:' + m.body, m.txt);
        }
        while (D.chatList.children.length > 80) D.chatList.firstElementChild.remove();
        D.chatList.scrollTop = D.chatList.scrollHeight;
        if (added && D.chat.hidden) D.unread.hidden = false;
        if (window.CripsumCosm) window.CripsumCosm.observe(D.chatList);
    }
    function applyReactions(list) {
        for (const r of list) {
            if (r.id <= S.reactId) continue;
            S.reactId = r.id;
            if (r.old) continue;
            if (String(r.body).startsWith('o:')) {
                // Un oggetto del tavolo toccato da un altro: lo si vede e lo si sente anche qui (il mio l'ho gia' sentito).
                if (r.uid !== C.me) replayPoke(r.uid, String(r.body).slice(2));
                continue;
            }
            bubble(r.uid, r.body, r.txt);
            tossReaction(r.uid, r.body);
        }
    }
    // ── Gli oggetti del tavolo toccati: li vedono e li sentono tutti ─────
    // Campanello, Poppy e bicchieri. I tocchi di fila si raccolgono (al massimo 5 per volta) e partono insieme;
    // chi li riceve li rifa' uno dopo l'altro. Al limite del server (GODO_POKE_BURST) si sentono solo qui.
    const pokeQ = new Map();
    let pokeT = 0;
    function sendPoke(key) {
        if (!S.roomId) return;
        pokeQ.set(key, Math.min(5, (pokeQ.get(key) || 0) + 1));
        if (!pokeT) pokeT = setTimeout(flushPokes, 350);
    }
    async function flushPokes() {
        pokeT = 0;
        const list = [...pokeQ.entries()];
        pokeQ.clear();
        for (const [key, n] of list) {
            try {
                await G.api('chat', { r: S.roomId, kind: 'reaction', body: 'o:' + key + (n > 1 ? '*' + n : '') });
            } catch (e) {
                // troppi di fila, o non sono nella stanza: resta un tocco mio
            }
        }
    }
    /** Il posto vero del bicchiere i del mondo (il mio e' l'ultimo, k) e viceversa. */
    function glassSeat(i) {
        const k = Object.keys(S.seatIdx).length;
        if (S.me !== null && i === k) return S.me;
        const hit = Object.entries(S.seatIdx).find(([, idx]) => idx === i);
        return hit ? Number(hit[0]) : null;
    }
    function glassIdx(seat) {
        if (seat === S.me) return Object.keys(S.seatIdx).length;
        return S.seatIdx[seat];
    }
    function replayPoke(uid, value) {
        if (!W) return;
        const m = /^(bell|cat|glass([0-7]))(?:\*([1-5]))?$/.exec(value);
        if (!m) return;
        const k = m[2] !== undefined ? 'glass' : m[1];
        const i = k === 'glass' ? glassIdx(Number(m[2])) : null;
        if (k === 'glass' && (i === undefined || i === null)) return;
        const n = Number(m[3] || 1);
        for (let j = 0; j < n; j++) setTimeout(() => W.poke(k, i), j * 170);
        // Chi suona il campanello si vede: la nuvoletta con la campanella vicino alla sua foto.
        if (k === 'bell') bubble(uid, 'e:🔔');
    }

    /** Durante la mano l'emoji (o lo sticker) si lancia anche sul tavolo, davanti a chi l'ha mandata. La nuvoletta resta. */
    function tossReaction(uid, body) {
        if (!W || !S.match || !S.room || S.room.status !== 'playing' || !D.end.hidden) return;
        const p = S.players.find((x) => x.uid === uid);
        if (!p) return;
        const who = p.seat === S.me ? -1 : S.seatIdx[p.seat];
        if (who === undefined) return;
        const [type, ...rest] = String(body).split(':');
        const value = rest.join(':');
        let html = '';
        if (type === 'e') html = emojiHtml(value);
        else if (type === 's') {
            const url = stickerUrl(value);
            if (url) html = `<img src="${esc(url)}" alt="">`;
        }
        if (html) W.fx.toss(who, html);
    }
    /** La nuvoletta vicino alla foto di chi ha reagito o scritto. */
    /** Dove far comparire la nuvoletta: sala d'attesa e podio coprono il tavolo, li' vale la loro foto. */
    function bubbleAnchor(uid) {
        if (uid > 0 && !D.end.hidden) {
            const a = D.end.querySelector(`[data-euid="${uid}"]`);
            if (a) return a;
        }
        if (uid > 0 && !D.wait.hidden) {
            const a = D.wait.querySelector(`[data-wpop="${uid}"]`);
            if (a) return a;
        }
        const p = S.players.find((x) => x.uid === uid);
        const node = p ? seatNode(p.seat) : null;
        return node ? $('.gdt-av', node) : null;
    }
    function bubble(uid, body, txt) {
        const av = bubbleAnchor(uid);
        if (!av) return;
        const [type, ...rest] = String(body).split(':');
        const value = rest.join(':');
        let inner = '';
        let cls = '';
        if (type === 'e') {
            inner = emojiHtml(value);
            cls = ' is-emoji';
        } else if (type === 's') {
            const url = stickerUrl(value);
            inner = url ? `<img src="${esc(url)}" alt="">` : esc(value);
            cls = ' is-emoji';
        } else if (type === 'q') {
            inner = esc(quickText(value, txt));
        } else {
            inner = textHtml(value);
        }
        $$('.gdt-bubble', av).forEach((b) => b.remove());
        const b = G.el(`<div class="gdt-bubble${cls}">${inner}</div>`);
        av.appendChild(b);
        // Chi siede in cima al tavolo o contro un bordo: la nuvoletta va sotto la foto, e mai fuori dallo schermo.
        const top = D.table.contains(av) ? rect(D.table).top : 0;
        if (rect(b).top < top + 4) b.classList.add('is-below');
        const br = rect(b);
        const side = Math.max(8 - br.left, 0) || Math.min(window.innerWidth - 8 - br.right, 0);
        if (side) b.style.marginLeft = side.toFixed(0) + 'px';
        if (gsap && !G.reduced()) gsap.fromTo(b, { scale: 0.4, y: 10, opacity: 0 }, { scale: 1, y: 0, opacity: 1, duration: 0.3, ease: 'back.out(2.4)' });
        setTimeout(() => { if (gsap) gsap.to(b, { opacity: 0, y: -8, duration: 0.3, onComplete: () => b.remove() }); else b.remove(); }, 3500);
    }

    function pickerHtml(tab) {
        const tabs = [['emoji', t('emoji')], ['stickers', t('stickers')], ['quick', t('phrases')]];
        let body = '';
        if (tab === 'emoji') {
            const site = C.siteEmojis || [];
            const std = `<div class="gdt-grid-pick">${(C.emojis || []).map((e) => `<button type="button" data-pick="e:${esc(e)}">${esc(e)}</button>`).join('')}</div>`;
            body = site.length
                ? `<p class="gdt-picks-t">${esc(t('emoji_site'))}</p><div class="gdt-grid-pick is-site">${site.map((e) => `<button type="button" data-pick="e::${esc(e.code)}:" title=":${esc(e.code)}:" aria-label="${esc(e.code)}">${emojiImg(e)}</button>`).join('')}</div><p class="gdt-picks-t">${esc(t('emoji_std'))}</p>${std}`
                : std;
        }
        else if (tab === 'stickers') body = (C.stickers || []).length ? `<div class="gdt-grid-pick is-stickers">${C.stickers.map((s) => `<button type="button" data-pick="s:${esc(s.code)}" title="${esc(s.name)}"><img src="${esc(s.url)}" alt="${esc(s.name)}" loading="lazy"></button>`).join('')}</div>` : '<p class="gdt-sub">—</p>';
        else body = (C.quick || []).length ? `<div class="gdt-quick">${C.quick.map((q) => `<button type="button" data-pick="q:${esc(q.k)}">${esc(q.t)}</button>`).join('')}</div>` : '<p class="gdt-sub">—</p>';
        return `<div class="gdt-tabs" role="tablist">${tabs.map(([k, l]) => `<button type="button" role="tab" aria-selected="${k === tab}" class="${k === tab ? 'is-on' : ''}" data-tab="${k}">${esc(l)}</button>`).join('')}</div><div class="gdt-picks">${body}</div>`;
    }
    function openPicker(anchor, onPick) {
        let tab = 'emoji';
        const pop = openPop(pickerHtml(tab), anchor, { cls: 'gdt-pop-picker' });
        pop.addEventListener('click', (e) => {
            const tb = e.target.closest('[data-tab]');
            if (tb) {
                tab = tb.dataset.tab;
                pop.innerHTML = pickerHtml(tab);
                return;
            }
            const pk = e.target.closest('[data-pick]');
            if (pk) {
                onPick(pk.dataset.pick);
                closePop();
            }
        });
    }
    async function sendReaction(pick, retry = true) {
        try {
            await G.api('chat', { r: S.roomId, kind: 'reaction', body: pick });
            bubble(C.me, pick);
        } catch (e) {
            // Al limite (8 reazioni in 10 secondi) la reazione non si perde: riparte da sola poco dopo.
            if (retry && e.code === 'RATE') {
                setTimeout(() => sendReaction(pick, false), 2500);
                return;
            }
            G.toast(e.message, true);
        }
    }
    function openReactions(anchor) {
        openPicker(anchor, (pick) => sendReaction(pick));
    }
    $('#gdt-chat-pick').addEventListener('click', (e) => openPicker(e.currentTarget, async (pick) => {
        const [type, ...rest] = pick.split(':');
        const value = rest.join(':');
        const kind = type === 'e' ? 'emoji' : type === 's' ? 'sticker' : 'quick';
        try {
            await G.api('chat', { r: S.roomId, kind, body: value });
            fetchState(true);
        } catch (err) {
            G.toast(err.message, true);
        }
    }));
    D.chatForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        const text = D.chatIn.value.trim();
        if (!text) return;
        D.chatIn.value = '';
        try {
            await G.api('chat', { r: S.roomId, kind: 'text', body: text });
            fetchState(true);
        } catch (err) {
            G.toast(err.message, true);
            D.chatIn.value = text;
        }
    });
    function toggleChat(open) {
        D.chat.hidden = !open;
        $('#gdt-btn-chat').setAttribute('aria-expanded', String(open));
        if (open) {
            D.unread.hidden = true;
            D.chatList.scrollTop = D.chatList.scrollHeight;
            D.chatIn.focus({ preventScroll: true });
        }
    }
    $('#gdt-btn-chat').addEventListener('click', () => toggleChat(D.chat.hidden));
    $('#gdt-chat-close').addEventListener('click', () => toggleChat(false));

    // ── Impostazioni: suoni, daltonici ───────────────────────────────────
    $('#gdt-btn-settings').addEventListener('click', (e) => {
        const p = G.prefs;
        const pop = openPop(`<p class="gdt-pop-t">${esc(t('sound'))}</p>
            <div class="gdt-set-row"><span>${esc(t('sound'))}</span><button type="button" class="gdt-switch" role="switch" aria-checked="${!p.mute}" data-pref="mute"></button></div>
            <div class="gdt-set-row"><span>${esc(t('volume'))}</span><input type="range" min="0" max="1" step="0.05" value="${p.vol}" data-pref="vol"></div>
            <div class="gdt-set-row"><span>${esc(t('colorblind'))}</span><button type="button" class="gdt-switch" role="switch" aria-checked="${!!p.cb}" data-pref="cb"></button></div>
            ${W ? `<div class="gdt-set-row"><span>${esc(t('ambience'))}</span><button type="button" class="gdt-switch" role="switch" aria-checked="${!!p.amb}" data-pref="amb"></button></div>
            ${C.music && Object.keys(C.music).length ? `<div class="gdt-set-row"><span>${esc(t('music'))}</span><button type="button" class="gdt-switch" role="switch" aria-checked="${!!p.mus}" data-pref="mus"></button></div>` : ''}
            <div class="gdt-set-row gdt-set-col"><span>${esc(t('quality'))}</span><div class="gdt-tabs" role="group" aria-label="${esc(t('quality'))}">${['auto', 'alta', 'media', 'bassa'].map((q) => `<button type="button" data-pref="q" data-v="${q}" class="${(p.q || 'auto') === q ? 'is-on' : ''}" aria-pressed="${(p.q || 'auto') === q}">${esc(t('q_' + q))}</button>`).join('')}</div></div>` : ''}
            ${S.room && S.room.me && S.room.me.host && S.room.status === 'lobby' ? `<div class="gdt-set-row"><span>${esc(t('settings'))}</span><button type="button" class="gdt-btn gdt-btn-sm" data-pref="room">${esc(t('settings'))}</button></div>` : ''}`, e.currentTarget);
        pop.addEventListener('click', (ev) => {
            const b = ev.target.closest('[data-pref]');
            if (!b || b.tagName === 'INPUT') return;
            if (b.dataset.pref === 'mute') {
                p.mute = !p.mute;
                b.setAttribute('aria-checked', String(!p.mute));
                SFX.mute(p.mute);
            } else if (b.dataset.pref === 'cb') {
                p.cb = !p.cb;
                b.setAttribute('aria-checked', String(p.cb));
            } else if (b.dataset.pref === 'amb' || b.dataset.pref === 'mus') {
                const k = b.dataset.pref;
                p[k] = !p[k];
                b.setAttribute('aria-checked', String(p[k]));
                G.savePrefs();
                roomSound();
                return;
            } else if (b.dataset.pref === 'q') {
                const group = b.parentElement;
                $$('button', group).forEach((x) => { x.classList.toggle('is-on', x === b); x.setAttribute('aria-pressed', String(x === b)); });
                p.q = b.dataset.v;
                G.savePrefs();
                W.quality(p.q);
                return;
            } else if (b.dataset.pref === 'room') {
                closePop();
                openRoomSettings();
                return;
            }
            G.savePrefs();
        });
        pop.addEventListener('input', (ev) => {
            if (ev.target.dataset.pref === 'vol') {
                p.vol = Number(ev.target.value);
                SFX.volume(p.vol);
                G.savePrefs();
            }
        });
    });

    // ── Tempo reale: il timbro (zero database), poi lo stato ─────────────
    async function poll() {
        let wait = document.hidden ? 4000 : 1000;
        if (!S.closed && !S.inflight) {
            try {
                const st = await G.stamp({ r: S.roomId });
                if (st.off) {
                    if (Date.now() - S.lastFetch > 3000) fetchState();
                } else {
                    S.stampM = st.m || S.stampM;
                    const due = st.dl > 0 && st.now >= st.dl;
                    const changed = S.stampV !== null && st.v !== S.stampV;
                    const news = st.ch > S.chatId || st.rr > S.reactId;
                    const first = S.stampV === null;
                    if (first) S.stampV = st.v;
                    if (first || changed || news || (due && Date.now() - S.lastFetch > 1500) || (st.m && st.m !== S.matchId)) {
                        S.stampV = st.v;
                        await fetchState();
                    }
                }
            } catch (e) {
                wait = 3000;
            }
        }
        setTimeout(poll, wait);
    }

    // Il tavolo si ridisegna quando cambia la finestra (sul telefono anche per la barra dell'indirizzo che compare e
    // sparisce): mai nel mezzo di un'animazione, che si ritroverebbe senza ventagli e senza mano. Si aspetta la coda.
    function relayout() {
        S.relayout = false;
        if (!S.match) {
            if (W) W.layout(0, {});
            return;
        }
        layoutSeats();
        if (S.shownView) reconcile(S.shownView, false);
    }
    window.addEventListener('resize', () => {
        if (FX.resize) FX.resize();
        if (S.queueLen > 0) {
            S.relayout = true;
            return;
        }
        relayout();
    });

    // ── Gli oggetti del tavolo che servono a giocare ─────────────────────
    if (W) {
        // Il campanello chiama GODO! quando si puo' (come il pulsante giallo); se no suona e basta.
        W.on('bell', () => {
            W.fx.bell();
            if (canCallGodo(S.view)) {
                SFX.play('godo');
                act({ a: 'godo' }, true);
            } else {
                sendPoke('bell'); // suona anche per gli altri
                if (!S.bellHint) {
                    S.bellHint = true;
                    G.toast(t('bell_hint'));
                }
            }
        });
        // Poppy e i bicchieri: il tocco parte anche verso gli altri (il mondo l'ha gia' fatto vedere e sentire qui).
        W.on('poke', (k, i) => {
            if (k === 'glass') {
                const seat = glassSeat(i);
                if (seat !== null) sendPoke('glass' + seat);
                return;
            }
            sendPoke(k);
        });
        // La scatola del mazzo: le regole della stanza.
        W.on('box', (node) => {
            const room = S.room || {};
            openPop(`<p class="gdt-pop-t">${esc(t('rules_t'))}</p><p class="gdt-pop-txt">${esc(room.summary || '')}</p>`, node);
        });
        // Il segnapunti: la serie.
        W.on('pad', (node) => {
            const room = S.room || {};
            const fmt = room.rules ? room.rules.format : 'single';
            const rows = padRows();
            const any = rows.some((r) => Number(r[1]) > 0);
            const body = fmt === 'single' && !any
                ? `<p class="gdt-pop-txt">${esc(t('pad_none'))}</p>`
                : `<div class="gdt-series gdt-series-pop">${rows.map(([n, v, lead]) => `<div class="gdt-series-row${lead ? ' is-lead' : ''}"><span>${esc(n)}</span><b>${esc(v)}${fmt === 'p500' ? ' / 500' : ''}</b></div>`).join('')}</div>`;
            openPop(`<p class="gdt-pop-t">${esc(t('pad_t'))} · ${esc(t('pad_' + fmt))}</p>${body}`, node);
        });
        // Qualita' cambiata: il tavolo si rifa', i posti tornano al loro posto.
        W.on('relayout', () => {
            if (!S.match) return;
            layoutSeats();
            if (S.shownView) reconcile(S.shownView, false);
        });
    }

    // ── Inizio ───────────────────────────────────────────────────────────
    const initial = JSON.parse(stateEl.textContent || 'null');
    if (!gsap) G.toast('GSAP non caricato: animazioni spente.', true);
    G.tips(document.getElementById('gdt-tip'));
    // Per le prove del banco (proposte-home/strumenti/godo): lo stato e due pezzi di interfaccia da chiamare a comando.
    G.table = { view: () => S.view, busy: () => S.queueLen > 0 || S.inflight, queue: () => S.queueLen, me: () => S.me, room: () => S.room, match: () => S.match, ui: { pickColor, setDir }, world: () => (W ? W.state() : null) };
    if (initial) {
        applyPayload(initial, { initial: true });
        if (initial.chat) S.chatId = Math.max(S.chatId, ...initial.chat.map((m) => m.id), -1);
    }
    setTimeout(poll, 800);
})();
