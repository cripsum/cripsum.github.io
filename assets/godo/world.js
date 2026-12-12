/* GODO! — il mondo del tavolo 2.5D (piano: proposte-home/godo-tavolo-piano.md, tavole F0 approvate il 2026-12-10).
 *
 * Come e' fatto (CSS 3D + arte SVG di world-art.js):
 *   .gdw                 tutto lo schermo, sotto l'interfaccia (primo figlio di #gdt-app)
 *     .gdw-stanza        la stanza (Bar, Club o Salotto), con una parallasse leggera col mouse
 *     .gdw-cam           la prospettiva
 *       .gdw-piano       il tavolo, ruotato di --cam: quello che ci sta sopra e' suo figlio
 *         .gdw-fianco    lo spessore del tavolo
 *         .gdw-tela      bordo, panno e luci in uno strato PIATTO a parte: mix-blend-mode su un figlio diretto
 *                        del piano 3D costringe Chrome ad appiattire tutto il tavolo (gli oggetti in piedi si schiaccerebbero)
 *         #gdt-center    mazzo, scarti e giro stampato (spostato qui da table.php)
 *         .gdw-cose      oggetti: .gdw-flat appoggiati, .gdw-up in piedi (girati di -cam verso chi guarda), ombre
 *         .gdw-fans      i ventagli coperti degli avversari, la parte chiusa verso chi li tiene
 *     .gdw-aria          la lampada o il faro, fra la camera e il tavolo
 *
 * L'interfaccia 2D (nomi, mano, pulsanti) resta in table.js: i posti vanno dove il browser proietta i segnaposti
 * del piano (screen(), con getBoundingClientRect su punti invisibili), cosi' quello che si vede coincide sempre.
 *
 * window.GODOWORLD: pickRoom, room, layout, seatScreen, fanEl, turn, pad, ring, fx, quality, reset, on.
 */
(function () {
    'use strict';
    const ART = window.GODOART;
    const G = window.GODO;
    const app = document.getElementById('gdt-app');
    if (!ART || !G || !app) return;

    const $ = (s, r = document) => r.querySelector(s);
    const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));
    const el = (html) => { const t = document.createElement('template'); t.innerHTML = html.trim(); return t.content.firstElementChild; };
    const O = ART.O;
    const ROOMS = ['bar', 'club', 'salotto'];
    const INK = { bar: '#efe2c0', club: '#e5b443', salotto: '#b5583c' };
    const lang = (G.C && G.C.lang) || 'it';
    const T = (it, en) => (lang === 'en' ? en : it);
    const reduced = () => G.reduced();
    const handlers = {};
    const emit = (name, ...a) => { if (handlers[name]) handlers[name](...a); };

    /** Gli angoli dei posti attorno al bordo lontano (gradi, 180 = sinistra, 270 = di fronte), da 1 a 8 avversari. */
    const ANGLES = {
        desk: [[270], [215, 325], [190, 270, 350], [190, 245, 295, 350], [188, 228, 270, 312, 352], [187, 220, 253, 287, 320, 353],
            [186, 214, 242, 270, 298, 326, 354], [184, 208, 232, 256, 284, 308, 332, 356]],
        phone: [[270], [232, 308], [212, 270, 328], [204, 248, 292, 336], [198, 234, 270, 306, 342], [195, 224, 255, 285, 316, 345],
            [194, 219, 244, 270, 296, 321, 346], [192, 214, 236, 258, 282, 304, 326, 348]],
    };

    // ── La scena ────────────────────────────────────────────────────────────
    const root = el(`<div class="gdw" id="gdw">
        <div class="gdw-stanza" aria-hidden="true"></div>
        <div class="gdw-cam"><div class="gdw-piano">
            <div class="gdw-fianco" aria-hidden="true"></div>
            <div class="gdw-tela" aria-hidden="true"><div class="gdw-bordo"></div><div class="gdw-panno"></div><div class="gdw-luce gdw-l-lampada"></div><div class="gdw-luce gdw-l-turno"></div></div>
            <div class="gdw-cose"></div>
            <div class="gdw-fans" aria-hidden="true"></div>
        </div></div>
        <div class="gdw-aria" aria-hidden="true"></div>
    </div>`);
    app.insertBefore(root, app.firstChild);
    document.body.classList.add('gdw-on');
    const stanza = $('.gdw-stanza', root);
    const piano = $('.gdw-piano', root);
    const tela = $('.gdw-tela', root);
    const cose = $('.gdw-cose', root);
    const fans = $('.gdw-fans', root);
    const aria = $('.gdw-aria', root);
    const turnLight = $('.gdw-l-turno', root);

    // La luce del colore attivo e il centro (mazzo, scarti, giro) vanno sul tavolo.
    const light = document.getElementById('gdt-light');
    if (light) {
        light.classList.add('gdw-luce', 'gdw-l-colore');
        tela.insertBefore(light, turnLight);
    }
    const center = document.getElementById('gdt-center');
    if (center) {
        const old = document.getElementById('gdt-ring');
        if (old) old.remove();
        center.insertBefore(el(O.ring('#efe2c0')), center.firstChild);
        piano.insertBefore(center, cose);
    }
    const ringSvg = () => document.getElementById('gdt-ring');

    const S = {
        room: null,
        q: 'alta',
        qWanted: prefs().q || 'auto',
        k: 0,
        spect: false,
        phone: false,
        M: null,
        seats: [],
        props: {},
        segs: {},
        turn: null,
        timer: 0,
        cat: { taps: 0, gone: false },
        litFor: '',
    };
    function prefs() { return G.prefs || {}; }

    // ── Metriche: quanto e' grande il tavolo, dove sta, quanto e' inclinato ──
    function metrics() {
        const vw = window.innerWidth;
        const vh = window.innerHeight;
        const phone = vw < 700 && vh > vw;
        const s = phone ? Math.min(vw / 390, vh / 844) : Math.min(vw / 1440, vh / 900);
        const low = S.q === 'bassa';
        const M = phone
            ? { phone, s, pw: 400 * s, ph: 700 * s, py: 0.53, persp: 1000 * s, po: 6, cw: 36 * s, ring: 70 * s, ps: 0.56 * Math.max(0.8, s), cam: low ? 0 : (S.spect ? 34 : 40) }
            : { phone, s, pw: 1160 * s, ph: 690 * s, py: 0.6, persp: 1500 * s, po: 14, cw: 62 * s, ring: 150 * s, ps: Math.max(0.62, s), cam: low ? 0 : (S.spect ? 40 : 50) };
        M.vw = vw;
        M.vh = vh;
        return M;
    }
    function applyMetrics() {
        const M = S.M = metrics();
        S.phone = M.phone;
        const st = root.style;
        st.setProperty('--cam', M.cam + 'deg');
        st.setProperty('--gdw-pw', M.pw.toFixed(1) + 'px');
        st.setProperty('--gdw-ph', M.ph.toFixed(1) + 'px');
        st.setProperty('--gdw-py', (M.py * 100) + '%');
        st.setProperty('--gdw-persp', M.persp.toFixed(0) + 'px');
        st.setProperty('--gdw-po', M.po + '%');
        st.setProperty('--gdw-cw', M.cw.toFixed(1) + 'px');
        st.setProperty('--gdw-s', M.s.toFixed(3));
        st.setProperty('--gdw-ps', M.ps.toFixed(3));
        root.classList.toggle('gdw-phone', M.phone);
    }

    // ── Posizionare le cose sul piano ───────────────────────────────────────
    const at = (x, y) => `left:${(x * 100).toFixed(2)}%;top:${(y * 100).toFixed(2)}%`;
    function put(html, parent = cose) { const n = el(html); parent.appendChild(n); return n; }
    /** Appoggiato sul tavolo. */
    function flat(x, y, inner, { r = 0, z = 3, cls = '', s = 1, attrs = '' } = {}) {
        return put(`<div class="gdw-flat ${cls}" style="${at(x, y)};--r:${r}deg;--z:${z}px;--sc:${s}"${attrs}>${inner}</div>`);
    }
    /** In piedi, girato verso chi guarda, con l'ombra di contatto sotto tutta la base (w = larghezza della base). */
    function stand(x, y, inner, { w = 40, z = 3, cls = '', s = 1, tag = 'div', attrs = '' } = {}) {
        const sc = s * S.M.ps;
        const sw = w * sc * 1.28, sh = sw * 0.42;
        const shadow = put(`<i class="gdw-ombra" style="${at(x, y)};width:${sw.toFixed(1)}px;height:${sh.toFixed(1)}px;--oy:${(-sh * 0.24).toFixed(1)}px"></i>`);
        const node = put(`<${tag} class="gdw-up ${cls}" style="${at(x, y)};--z:${z}px"${attrs}><span class="gdw-sc" style="--sc:${sc.toFixed(3)}">${inner}</span></${tag}>`);
        node._shadow = shadow;
        return node;
    }
    /** Un segnaposto invisibile: il browser ne proietta il punto e l'interfaccia 2D ci si appoggia. */
    function seg(key, x, y) {
        let n = S.segs[key];
        if (!n) {
            n = S.segs[key] = put('<i class="gdw-seg"></i>');
        }
        n.style.left = (x * 100).toFixed(2) + '%';
        n.style.top = (y * 100).toFixed(2) + '%';
        return n;
    }
    function screenOf(node) {
        const r = node.getBoundingClientRect();
        return { x: r.left + r.width / 2, y: r.top + r.height / 2 };
    }

    /** Un punto del bordo ellittico (r = 1 sul bordo). */
    function onRim(deg, r) {
        const a = deg * Math.PI / 180;
        return { x: 0.5 + 0.5 * r * Math.cos(a), y: 0.5 + 0.5 * r * Math.sin(a), a: deg };
    }

    // ── La stanza ───────────────────────────────────────────────────────────
    /**
     * La stanza di questa mano: quella che l'host ha scelto nelle regole (scene), o «a caso»: una per mano, uguale
     * per tutti al tavolo perche' dipende solo dal codice della stanza e dalla mano.
     */
    function pickRoom(code, matchId, scene) {
        if (ROOMS.includes(scene)) return scene;
        const key = String(code || '') + ':' + String(matchId || 0);
        let h = 2166136261;
        for (let i = 0; i < key.length; i++) h = Math.imul(h ^ key.charCodeAt(i), 16777619) >>> 0;
        return ROOMS[h % ROOMS.length];
    }

    function setRoom(name) {
        if (!ROOMS.includes(name)) name = 'bar';
        if (name === S.room && stanza.firstChild) return false;
        S.room = name;
        ROOMS.forEach((r) => root.classList.toggle('gdw-r-' + r, r === name));
        stanza.innerHTML = S.q === 'bassa' ? '' : ART.rooms[name](lang);
        aria.innerHTML = '';
        if (ART.air[name] && S.q !== 'bassa') {
            aria.appendChild(el(`<div class="gdw-lamp gdw-lamp-${name}">${ART.air[name]()}</div>`));
            if (S.q === 'alta') aria.appendChild(dustHtml());
        }
        const ring = ringSvg();
        if (ring) {
            const base = $('.gdw-giro-base', ring);
            const txt = $('text', ring);
            if (base) base.setAttribute('stroke', INK[name]);
            if (txt) txt.setAttribute('fill', INK[name]);
        }
        if (S.M) buildProps();
        return true;
    }

    function dustHtml() {
        let s = '';
        let seed = 5;
        const rnd = () => ((seed = (seed * 16807) % 2147483647) - 1) / 2147483646;
        for (let i = 0; i < 16; i++) {
            s += `<i style="--x:${(rnd() * 100).toFixed(1)}%;--y:${(20 + rnd() * 70).toFixed(1)}%;--d:${(9 + rnd() * 10).toFixed(1)}s;--dl:${(-rnd() * 12).toFixed(1)}s;--sz:${(1.5 + rnd() * 2.2).toFixed(1)}px"></i>`;
        }
        return el(`<div class="gdw-dust">${s}</div>`);
    }

    // ── I posti ─────────────────────────────────────────────────────────────
    /**
     * k posti (avversari, o tutti per chi guarda): segnaposti dei nomi, ventagli, oggetti personali.
     * Va richiamato quando cambiano i giocatori, la finestra o la stanza.
     */
    function layout(k, opts = {}) {
        S.k = Math.max(0, Math.min(8, k | 0));
        S.spect = !!opts.spect;
        applyMetrics();
        const M = S.M;
        const list = (M.phone ? ANGLES.phone : ANGLES.desk)[Math.max(0, S.k - 1)] || [];
        fans.innerHTML = '';
        S.seats = list.map((deg, i) => {
            const anchor = onRim(deg, M.phone ? 1.06 : 1.04);
            // Il ventaglio sta fra il posto e il centro; la sua parte chiusa guarda chi gioca.
            const pull = M.phone ? 0.2 : 0.22;
            const fx = anchor.x + (0.5 - anchor.x) * pull;
            const fy = anchor.y + (0.5 - anchor.y) * pull + (M.phone ? 0.02 : 0);
            const dx = (0.5 - fx) * M.pw;
            const dy = (0.5 - fy) * M.ph;
            const len = Math.hypot(dx, dy) || 1;
            const rot = Math.atan2(dx / len, -dy / len) * 180 / Math.PI;
            const fan = put(`<div class="gdt-fan gdw-fan" style="${at(fx, fy)};--r:${rot.toFixed(1)}deg"></div>`, fans);
            seg('p' + i, anchor.x, anchor.y);
            seg('f' + i, fx, fy);
            return { i, deg, anchor, fan, fanAt: { x: fx, y: fy }, u: { x: dx / len, y: dy / len } };
        });
        seg('me', 0.5, 1.0);
        seg('mid', 0.5, 0.5);
        buildProps();
        if (S.turn) {
            // Il turno continua: la clessidra riparte dal tempo che resta, non da capo.
            const gone = (performance.now() - S.turn.t0) / 1000;
            turn(S.turn.at, Math.max(0, S.turn.left - gone), S.turn.total, true);
        }
        return S.seats;
    }

    /** Il punto sullo schermo dove va il nome dell'avversario i (o null). */
    function seatScreen(i) {
        const n = S.segs['p' + i];
        return n ? screenOf(n) : null;
    }
    const fanEl = (i) => (S.seats[i] ? S.seats[i].fan : null);
    const midScreen = () => (S.segs.mid ? screenOf(S.segs.mid) : null);

    // ── Gli oggetti ─────────────────────────────────────────────────────────
    function buildProps() {
        if (!S.M) return;
        $$('.gdw-flat, .gdw-up, .gdw-ombra', cose).forEach((n) => { if (!n.classList.contains('gdw-keep')) n.remove(); });
        S.props = {};
        const M = S.M;
        const R = S.room || 'bar';
        const P = M.phone;
        const low = S.q === 'bassa';
        const few = P ? S.k >= 4 : S.k >= 5;

        // Sotto gli scarti del salotto, il centrotavola di vimini.
        if (R === 'salotto' && !low) flat(0.5, 0.5, O.doily(M.ring * 1.25), { z: 1.5, cls: 'gdw-doily' });

        // Quelli che servono a giocare: ognuno e' un pulsante col suo doppio nei comandi normali.
        const btn = (k, label) => ({ tag: 'button', attrs: ` type="button" data-gdw="${k}" aria-label="${G.esc(label)}"` });
        S.props.box = stand(P ? 0.28 : 0.37, P ? 0.44 : 0.4, O.box(), Object.assign({ w: 90, cls: 'gdw-box gdw-tocca' }, btn('box', T('Scatola del mazzo: regole della stanza', 'Deck box: room rules'))));
        const bellAt = R === 'salotto' ? (P ? [0.64, 0.69] : [0.62, 0.62]) : (P ? [0.7, 0.4] : [0.64, 0.36]);
        S.props.bell = stand(bellAt[0], bellAt[1], O.bell(), Object.assign({ w: 78, cls: 'gdw-bell gdw-tocca' }, btn('bell', T('Campanello: chiama GODO!', 'Bell: call GODO!'))));
        S.props.hourglass = stand(P ? 0.28 : 0.36, P ? 0.62 : 0.6, O.hourglass(0), { w: 50, cls: 'gdw-hourglass' });
        S.props.pad = flat(P ? 0.8 : 0.79, P ? 0.64 : 0.7, '', { r: -8, z: 2, s: P ? 0.42 : 0.78, cls: 'gdw-pad gdw-tocca', attrs: ` role="button" tabindex="0" data-gdw="pad" aria-label="${G.esc(T('Segnapunti: la serie', 'Score pad: the series'))}"` });
        renderPad();
        if (!P && !low) flat(0.71, 0.74, O.pencil(), { r: 58, z: 4, cls: 'gdw-pencil' });

        if (!low) {
            // La pila di Godos (il premio scivola da qui verso chi vince).
            if (!P) {
                S.props.coins = stand(0.27, 0.7, O.stack(7), { w: 52, cls: 'gdw-coins' });
                [[0.31, 0.72], [0.28, 0.75], [0.335, 0.76]].forEach(([x, y], i) => flat(x, y, O.coin(28 * M.ps), { r: i * 40, z: 2.5 + i * 0.4 }));
            }
            let catNear = false;
            if (R === 'salotto') {
                flat(P ? 0.72 : 0.64, P ? 0.4 : 0.33, O.cookies(), { z: 2, s: M.ps });
                catNear = buildCat();
            }
            // Gli oggetti di ognuno (bicchiere, fiches, tazza), solo quando c'e' posto. Se Poppy dorme al mio
            // posto, la mia tazza non c'e'.
            if (!few) S.seats.forEach((seat, i) => seatProps(seat, i));
            if (!S.spect && !catNear) seatProps(null, S.k);
        }
    }

    const LIQ = ['#b8621c', '#3a1a0a', '#d9a030', '#7a3a10', '#c47a2a', '#5a2a0a', '#e0b040', '#8a4a1a'];
    const CHIPS = ['#9a1c1c', '#e5b443', '#1d4a3a', '#efe6d4', '#1e4f8a', '#6a2a6a', '#2a2a2a', '#c4553a'];
    const MUGS = ['#3d6a5a', '#d9b44a', '#4a6a9a', '#8a5a9a', '#6a8a3a', '#b56a3a', '#3a5a6a', '#9a3a3a'];
    /** Il bicchiere (o la tazza) di un posto: a destra del ventaglio, guardando dal posto verso il centro. Il mio sta in basso a sinistra. */
    function seatProps(seat, i) {
        const M = S.M;
        let x;
        let y;
        if (!seat) {
            x = M.phone ? 0.23 : 0.21;
            y = M.phone ? 0.75 : 0.8;
        } else {
            const u = seat.u;
            const t = seat.anchor.x <= 0.5 ? { x: u.y, y: -u.x } : { x: -u.y, y: u.x };
            x = seat.anchor.x + (u.x * 0.13 * M.ph + t.x * 0.12 * M.pw) / M.pw;
            y = seat.anchor.y + (u.y * 0.13 * M.ph + t.y * 0.12 * M.pw) / M.ph;
            x = Math.max(0.06, Math.min(0.94, x));
            y = Math.max(0.05, Math.min(0.95, y));
        }
        const attrs = ` data-gdw="glass" data-gdw-i="${i}"`; // i: il posto (k = il mio), per farlo tintinnare anche dagli altri
        if (S.room === 'bar') {
            flat(x, y, O.coaster(), { z: 2, s: M.ps, cls: 'gdw-coaster' });
            stand(x, y, O.glass(LIQ[i % LIQ.length]), { w: 46, cls: 'gdw-glass gdw-trema', attrs });
        } else if (S.room === 'club') {
            stand(x, y, O.tumbler(), { w: 62, cls: 'gdw-glass gdw-trema', attrs });
            if (!M.phone) stand(x + (x > 0.5 ? -0.055 : 0.055), y + 0.02, O.chips(4 + (i % 3), CHIPS[i % CHIPS.length]), { w: 44, s: 1.5, cls: 'gdw-trema' });
        } else {
            stand(x, y, O.mug(seat ? MUGS[i % MUGS.length] : '#c4553a'), { w: 58, cls: 'gdw-mug gdw-trema', attrs });
        }
    }

    /**
     * Poppy: dorme sul bordo lontano, nel buco piu' largo fra i posti in alto a destra. Se li' non c'e' posto
     * (tanti giocatori) si mette sul bordo vicino, al posto della mia tazza: in quel caso restituisce true.
     */
    function buildCat() {
        if (S.cat.gone) return false;
        const M = S.M;
        let p = null;
        if (!M.phone) {
            const taken = S.seats.map((s) => s.deg).filter((d) => d >= 270 && d <= 360);
            let gap = -1;
            let best = 316;
            for (let d = 292; d <= 344; d += 4) {
                const g = Math.min(...taken.map((t) => Math.abs(t - d)), 99);
                if (g > gap) { gap = g; best = d; }
            }
            if (gap >= 26) p = onRim(best, 0.9);
        } else if (S.k <= 3) {
            p = { x: 0.86, y: 0.5 };
        }
        const near = !p;
        // Sul bordo vicino e' piu' grande (e' vicina alla camera): un po' piu' piccola, fuori dalla mia targhetta.
        if (near) p = M.phone ? { x: 0.4, y: 0.74 } : { x: 0.14, y: 0.64 };
        S.props.cat = stand(p.x, p.y, O.poppy(), { w: 125, s: M.phone ? 1.08 : (near ? 1.05 : 1.34), cls: 'gdw-cat gdw-tocca', tag: 'button',
            attrs: ' type="button" data-gdw="cat" aria-label="Poppy"' });
        return near;
    }

    // ── Il segnapunti ───────────────────────────────────────────────────────
    let padData = { title: 'GODO!', rows: [] };
    let padKey = '';
    const struck = new Set();
    /** rows: [nome, valore, in testa, fuori gioco]. Chi esce di gioco viene barrato a matita (una volta, con un tratto). */
    function pad(title, rows) {
        const key = JSON.stringify([title, rows]);
        if (key === padKey && S.props.pad && S.props.pad.firstChild) return;
        padKey = key;
        padData = {
            title,
            rows: rows.map(([n, v, lead, out]) => {
                const fresh = !!out && !struck.has(n);
                if (out) struck.add(n);
                else struck.delete(n);
                return [n, v, lead, !!out, fresh && !reduced()];
            }),
        };
        renderPad();
    }
    function renderPad() {
        const n = S.props.pad;
        if (!n) return;
        n.innerHTML = O.pad(padData.title, padData.rows.length ? padData.rows : [['—', '']], S.room === 'club');
        // Ridisegnato (stanza o qualita' cambiata): le righe gia' tirate non ripartono.
        padData.rows.forEach((row) => { row[4] = false; });
    }

    // ── Il turno: la luce e la clessidra ────────────────────────────────────
    /**
     * at: indice del posto (0..k-1), -1 per me, null per nessuno. left/total: secondi del timer del turno.
     */
    function turn(who, left, total, quiet) {
        const key = who === null || who === undefined ? '' : String(who);
        const changed = !S.turn || String(S.turn.at) !== key;
        S.turn = { at: who, left, total, t0: performance.now() };
        let p = null;
        if (who === -1) p = { x: 0.5, y: 0.86 };
        else if (who !== null && who !== undefined && S.seats[who]) {
            const a = S.seats[who].anchor;
            p = { x: a.x + (0.5 - a.x) * 0.2, y: a.y + (0.5 - a.y) * 0.2 };
        }
        turnLight.classList.toggle('is-off', !p);
        if (p) {
            turnLight.style.setProperty('--gdw-lx', (p.x * 100).toFixed(1) + '%');
            turnLight.style.setProperty('--gdw-ly', (p.y * 100).toFixed(1) + '%');
        }
        const hg = S.props.hourglass;
        if (hg && changed && !quiet && p && !reduced() && S.q !== 'bassa') {
            hg.classList.remove('is-gira');
            void hg.offsetWidth;
            hg.classList.add('is-gira');
        }
        clearInterval(S.timer);
        sand(left > 0 && total > 0 ? 1 - left / total : 0);
        if (left > 0 && total > 0) {
            S.timer = setInterval(() => {
                const el2 = (performance.now() - S.turn.t0) / 1000;
                const q = 1 - Math.max(0, left - el2) / total;
                sand(q);
                if (q >= 1) clearInterval(S.timer);
            }, 250);
        }
    }
    let lastSand = -1;
    function sand(q) {
        const hg = S.props.hourglass;
        if (!hg) return;
        const v = Math.round(Math.max(0, Math.min(1, q)) * 200) / 200;
        if (v === lastSand && hg._sandOk) return;
        lastSand = v;
        hg._sandOk = true;
        const g = $('.gdw-sabbia', hg);
        if (g) g.innerHTML = O.sand(v);
    }

    // ── Il giro stampato ────────────────────────────────────────────────────
    /** Il Cambio Giro: un giro intero nel verso nuovo; archi e punte si specchiano a meta' (CSS, mai GSAP sull'SVG). */
    function ring(dir, animate) {
        const svg = ringSvg();
        if (!svg || !animate || reduced()) return;
        svg.classList.remove('is-flip-cw', 'is-flip-ccw');
        void svg.getBoundingClientRect();
        svg.classList.add(dir < 0 ? 'is-flip-ccw' : 'is-flip-cw');
        const done = (ev) => {
            if (ev.target !== svg) return;
            svg.classList.remove('is-flip-cw', 'is-flip-ccw');
            svg.removeEventListener('animationend', done);
        };
        svg.addEventListener('animationend', done);
        sway();
    }

    // ── Gli eventi messi in scena ───────────────────────────────────────────
    function once(node, cls, ms) {
        if (!node || reduced() || S.q === 'bassa') return;
        node.classList.remove(cls);
        void node.offsetWidth;
        node.classList.add(cls);
        clearTimeout(node['_t_' + cls]);
        node['_t_' + cls] = setTimeout(() => node.classList.remove(cls), ms);
    }
    function sway() { once($('.gdw-lamp', aria), 'is-sway', 1700); }

    const fx = {
        /** Un jolly pesante o uno Specchio: la lampada oscilla. */
        wild() { sway(); },
        /** Il colore scelto con una carta nera: un velo che si allarga sul panno attorno agli scarti e svanisce. */
        paint(c) {
            if (reduced()) return;
            const felt = $('.gdw-panno', tela);
            if (!felt) return;
            $$('.gdw-tinta', felt).forEach((n) => n.remove());
            const n = el('<i class="gdw-tinta"></i>');
            n.style.setProperty('--c', { r: '#E52521', b: '#1E64D8', g: '#35b862', y: '#F2C21A' }[c] || '#fff');
            felt.appendChild(n);
            setTimeout(() => n.remove(), 1100);
        },
        /** +4, +10 e cumuli grossi: tremano i bicchieri; dal +10 Poppy apre un occhio. */
        hit(n) {
            if (n >= 4) $$('.gdw-trema', cose).forEach((g, i) => setTimeout(() => once(g, 'is-trema', 700), i * 30));
            if (n >= 10) fx.wake();
        },
        wake() {
            const c = S.props.cat;
            if (c && !S.cat.gone) once(c, 'is-awake', 1800);
        },
        /** Il campanello suona (GODO!). */
        bell() {
            once(S.props.bell, 'is-ring', 900);
            const SFX = window.GODOSFX;
            if (SFX && SFX.ding) SFX.ding(panOf(S.props.bell));
        },
        /** Distribuzione: la scatola sobbalza. */
        deal() { once(S.props.box, 'is-hop', 600); },
        /**
         * La vittoria: coriandoli che cadono SUL tavolo e ci restano, la luce piena, le monete del premio che
         * scivolano dal centro verso chi ha vinto (at: indice del posto, -1 per me).
         */
        win(who) {
            if (S.q === 'bassa' || reduced()) return false;
            once($('.gdw-lamp', aria), 'is-full', 2600);
            once(tela, 'is-full', 2600);
            const cols = ['#E52521', '#1E64D8', '#229A48', '#F2C21A', '#f5f5f7', '#e5b443'];
            const n = S.q === 'alta' ? 90 : 46;
            let html = '';
            let seed = 9 + Math.floor(Math.random() * 1000);
            const rnd = () => ((seed = (seed * 16807) % 2147483647) - 1) / 2147483646;
            for (let i = 0; i < n; i++) {
                const a = rnd() * Math.PI * 2, r = Math.sqrt(rnd()) * 0.46;
                html += `<i class="gdw-conf gdw-keep" style="${at(0.5 + Math.cos(a) * r, 0.5 + Math.sin(a) * r * 0.92)};--c:${cols[i % cols.length]};--rz:${Math.round(rnd() * 360)}deg;--d:${(rnd() * 0.9).toFixed(2)}s;--dx:${Math.round(rnd() * 120 - 60)}px"></i>`;
            }
            const tmp = el(`<div>${html}</div>`);
            Array.from(tmp.children).forEach((i) => cose.appendChild(i));
            let dest;
            if (who === -1 || !S.seats[who]) dest = { x: 0.41, y: 0.77 };
            else { const a = S.seats[who].anchor; dest = { x: a.x + (0.5 - a.x) * 0.3, y: a.y + (0.5 - a.y) * 0.3 }; }
            for (let k = 0; k < 8; k++) {
                const c = flat(dest.x + (rnd() - 0.5) * 0.07, dest.y + (rnd() - 0.5) * 0.05, O.coin(26 * S.M.ps), { r: Math.round(rnd() * 90), z: 3 + k * 0.3, cls: 'gdw-coin-v gdw-keep' });
                c.style.setProperty('--fx', ((0.5 - dest.x) * 100).toFixed(1) + '%');
                c.style.setProperty('--fy', ((0.46 - dest.y) * 100).toFixed(1) + '%');
                c.style.setProperty('--d', (0.5 + k * 0.08).toFixed(2) + 's');
            }
            return true;
        },
        /** KO: il ventaglio di chi esce si chiude di colpo. */
        ko(who) {
            const s = S.seats[who];
            if (s) once(s.fan, 'is-ko', 700);
        },
        /** Una reazione lanciata sul tavolo: parte dal posto (o da me) e rimbalza sul panno davanti al centro. */
        toss(who, html) {
            if (S.q === 'bassa' || reduced() || !html) return;
            const from = who === -1 || !S.seats[who] ? { x: 0.5, y: 0.92 } : S.seats[who].anchor;
            const to = { x: 0.5 + (from.x - 0.5) * 0.45 + (Math.random() - 0.5) * 0.08, y: 0.5 + (from.y - 0.5) * 0.45 + (Math.random() - 0.5) * 0.06 };
            const n = put(`<div class="gdw-up gdw-toss gdw-keep" style="${at(to.x, to.y)};--z:3px;--fx:${((from.x - to.x) * S.M.pw).toFixed(0)}px;--fy:${((from.y - to.y) * S.M.ph).toFixed(0)}px"><span class="gdw-sc" style="--sc:${S.M.ps.toFixed(3)}">${html}</span></div>`);
            setTimeout(() => n.remove(), 2600);
        },
    };

    function panOf(node) {
        if (!node) return 0;
        const r = node.getBoundingClientRect();
        return Math.max(-1, Math.min(1, ((r.left + r.width / 2) / window.innerWidth) * 2 - 1)) * 0.7;
    }
    /** Da che parte arriva il suono di un posto (-1 sinistra, 1 destra). */
    function seatPan(i) {
        const s = S.seats[i];
        return s ? Math.max(-1, Math.min(1, (s.anchor.x - 0.5) * 2)) * 0.7 : 0;
    }

    // ── Toccare gli oggetti ─────────────────────────────────────────────────
    root.addEventListener('click', (e) => {
        const n = e.target.closest('[data-gdw]');
        if (!n) return;
        const k = n.dataset.gdw;
        // Bicchieri e Poppy: lo vedono e lo sentono anche gli altri (table.js lo manda al tavolo).
        if (k === 'glass') {
            clink(n);
            emit('poke', 'glass', Number(n.dataset.gdwI));
            return;
        }
        if (k === 'cat') {
            if (petCat(n)) emit('poke', 'cat');
            return;
        }
        emit(k, n, e);
    });
    root.addEventListener('keydown', (e) => {
        const n = e.target.closest('[data-gdw="pad"]');
        if (n && (e.key === 'Enter' || e.key === ' ')) {
            e.preventDefault();
            emit('pad', n, e);
        }
    });
    function clink(n) {
        once(n, 'is-trema', 500);
        const SFX = window.GODOSFX;
        if (SFX && SFX.clink) SFX.clink(panOf(n));
    }
    /** Una carezza a Poppy: alla terza se ne va. false se non c'e' piu'. */
    function petCat(n) {
        if (S.cat.gone) return false;
        S.cat.taps++;
        const SFX = window.GODOSFX;
        if (S.cat.taps >= 3) {
            S.cat.gone = true;
            if (SFX && SFX.mew) SFX.mew(panOf(n));
            if (reduced()) {
                n.remove();
                if (n._shadow) n._shadow.remove();
                return;
            }
            n.classList.add('is-away');
            if (n._shadow) n._shadow.classList.add('is-away');
            setTimeout(() => { n.remove(); if (n._shadow) n._shadow.remove(); }, 1100);
            return true;
        }
        if (SFX && SFX.purr) SFX.purr(panOf(n));
        once(n, S.cat.taps === 1 ? 'is-ears' : 'is-awake', 1200);
        return true;
    }
    /**
     * Un oggetto toccato da un altro al tavolo: campanello, Poppy, un bicchiere (i: il posto del bicchiere, k = il
     * mio). Restituisce false se qui quell'oggetto non c'e' (qualita' bassa, troppi posti, Poppy gia' andata via).
     */
    function poke(k, i) {
        if (k === 'bell') {
            if (!S.props.bell) return false;
            fx.bell();
            return true;
        }
        if (k === 'cat') {
            const c = S.props.cat;
            return c && c.isConnected ? petCat(c) : false;
        }
        if (k === 'glass') {
            const g = root.querySelector(`[data-gdw="glass"][data-gdw-i="${Number(i)}"]`);
            if (!g) return false;
            clink(g);
            return true;
        }
        return false;
    }

    // ── Qualita' grafica ────────────────────────────────────────────────────
    const QS = ['alta', 'media', 'bassa'];
    function setQuality(q, auto) {
        if (!QS.includes(q)) q = 'alta';
        const changed = q !== S.q;
        S.q = q;
        QS.forEach((x) => root.classList.toggle('gdw-q-' + x, x === q));
        if (!auto) S.qWanted = q;
        if (changed && S.room) {
            const r = S.room;
            S.room = null;
            setRoom(r);
            layout(S.k, { spect: S.spect });
            emit('relayout');
        }
    }
    /** Automatica: si parte da Alta (Media sul telefono) e si scende se per 3 secondi si va sotto i 45 fotogrammi. */
    function autoQuality() {
        const want = prefs().q || 'auto';
        S.qWanted = want;
        if (want !== 'auto') {
            setQuality(want);
            return;
        }
        const small = window.innerWidth < 700 || (navigator.hardwareConcurrency || 8) <= 4;
        setQuality(small ? 'media' : 'alta', true);
        let frames = 0;
        let t0 = performance.now();
        let bad = 0;
        const warm = t0 + 3000; // i primi secondi (caricamento della pagina) non contano
        const stopAt = t0 + 90000;
        const tick = (now) => {
            if (S.qWanted !== 'auto') return;
            if (document.hidden || now < warm) {
                frames = 0;
                t0 = now;
                requestAnimationFrame(tick);
                return;
            }
            frames++;
            if (now - t0 >= 1500) {
                const fps = (frames * 1000) / (now - t0);
                bad = fps < 45 ? bad + 1 : 0;
                frames = 0;
                t0 = now;
                if (bad >= 2 && S.q !== 'bassa') {
                    bad = 0;
                    setQuality(S.q === 'alta' ? 'media' : 'bassa', true);
                }
            }
            if (now < stopAt && S.q !== 'bassa') requestAnimationFrame(tick);
        };
        requestAnimationFrame(tick);
    }

    // ── Parallasse (Alta, niente «Riduci movimento») ────────────────────────
    let px = 0, py = 0, praf = 0;
    function parallax(x, y) {
        px = x;
        py = y;
        if (praf) return;
        praf = requestAnimationFrame(() => {
            praf = 0;
            root.style.setProperty('--gdw-mx', px.toFixed(3));
            root.style.setProperty('--gdw-my', py.toFixed(3));
        });
    }
    window.addEventListener('pointermove', (e) => {
        if (S.q !== 'alta' || reduced() || e.pointerType === 'touch') return;
        parallax((e.clientX / window.innerWidth) * 2 - 1, (e.clientY / window.innerHeight) * 2 - 1);
    }, { passive: true });
    window.addEventListener('deviceorientation', (e) => {
        if (S.q !== 'alta' || reduced() || e.gamma === null) return;
        parallax(Math.max(-1, Math.min(1, e.gamma / 30)), Math.max(-1, Math.min(1, (e.beta - 45) / 30)));
    }, { passive: true });

    // Le animazioni a riposo si fermano a scheda nascosta.
    document.addEventListener('visibilitychange', () => root.classList.toggle('is-paused', document.hidden));

    /** Nuova mano: via coriandoli e monete, Poppy torna a dormire al suo posto. */
    function reset() {
        $$('.gdw-keep', cose).forEach((n) => n.remove());
        struck.clear();
        if (S.cat.gone) {
            S.cat = { taps: 0, gone: false };
            if (S.room === 'salotto' && S.M && S.q !== 'bassa') buildCat();
        } else {
            S.cat.taps = 0;
        }
    }

    function play(on) { root.classList.toggle('is-play', !!on); }

    applyMetrics();
    autoQuality();

    window.GODOWORLD = {
        root, ROOMS,
        pickRoom, room: setRoom, current: () => S.room,
        layout, seatScreen, fanEl, midScreen, seatPan,
        turn, pad, ring, fx, reset, play, poke,
        quality: (q) => { if (q === 'auto') { prefs().q = 'auto'; autoQuality(); } else setQuality(q); },
        q: () => S.q,
        on: (name, fn) => { handlers[name] = fn; },
        state: () => ({ room: S.room, q: S.q, k: S.k, phone: S.phone, cam: S.M ? S.M.cam : null, seats: S.seats.map((s) => ({ deg: s.deg, x: s.anchor.x, y: s.anchor.y })), cat: Object.assign({}, S.cat) }),
    };
})();
