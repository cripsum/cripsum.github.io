/**
 * Cripsum™ — le chiamate nelle pagine del sito: il riquadro di chi sta
 * chiamando, la barra piccola mentre si è in chiamata, le strisce «chi c'è» e
 * la pagina che porta la chiamata.
 *
 * La schermata vera è assets/voice/call.js. Nelle chat si vede dentro al
 * pannello dei messaggi (assets/voice/stage.js); nelle altre pagine la chiamata
 * va avanti senza farsi vedere: vedi «Chi porta la chiamata».
 *
 * Le chat lo caricano con la pagina; sulle altre lo carica assets/rt/rt.js
 * solo quando serve: squilla qualcosa, o c'è una chiamata aperta.
 */
(() => {
    'use strict';

    if (window.CripsumVoice) return;

    const nav = window.CNAV_STATE || {};
    const cfg = nav.voice || {};
    const RT = window.CripsumRT || null;
    const lang = nav.lang === 'en' || document.documentElement.lang === 'en' ? 'en' : 'it';
    const T = {
        it: {
            calling: 'Ti sta chiamando', answer: 'Rispondi', decline: 'Rifiuta', join: 'Entra', inside: 'Sei dentro', open: 'Apri la chiamata',
            down: 'Voce non disponibile', micOn: 'Accendi il microfono', micOff: 'Spegni il microfono', end: 'Chiudi la chiamata', ringing: 'Sto chiamando',
            hold: 'Tieni premuto per parlare', close: 'Chiudi', screen: 'Chiamata'
        },
        en: {
            calling: 'Is calling you', answer: 'Answer', decline: 'Decline', join: 'Join', inside: 'You are in', open: 'Open the call',
            down: 'Voice is not available', micOn: 'Turn the microphone on', micOff: 'Turn the microphone off', end: 'End the call', ringing: 'Calling',
            hold: 'Hold to talk', close: 'Close', screen: 'Call'
        }
    }[lang];
    const NAME = 'cripsum-voce';
    const MARK = 'cripsum.voce';

    const el = (tag, className, ...children) => {
        const node = document.createElement(tag);
        if (className) node.className = className;
        node.append(...children.filter(Boolean));
        return node;
    };
    const icon = (name) => {
        const node = el('i', 'fa-solid ' + name);
        node.setAttribute('aria-hidden', 'true');
        return node;
    };
    const button = (className, label, onClick, ...children) => {
        const node = el('button', className, ...children);
        node.type = 'button';
        if (label) node.title = label;
        if (label) node.setAttribute('aria-label', label);
        node.addEventListener('click', onClick);
        return node;
    };

    // ── Cosmetici ──────────────────────────────────────────────────────────

    let cosmLoad = null;
    /** Il disegno dei cosmetici non c'è su tutte le pagine: si carica la prima volta che serve. */
    function cosm() {
        if (window.CripsumCosm) return Promise.resolve(window.CripsumCosm);
        if (!cfg.cosmJs) return Promise.resolve(null);
        if (!cosmLoad) {
            cosmLoad = new Promise((resolve) => {
                const sheet = document.createElement('link');
                sheet.rel = 'stylesheet';
                sheet.href = cfg.cosmCss;
                const script = document.createElement('script');
                script.src = cfg.cosmJs;
                script.onload = () => resolve(window.CripsumCosm || null);
                script.onerror = () => resolve(null);
                document.head.append(sheet, script);
            });
        }
        return cosmLoad;
    }

    /** Foto di una persona, con la cornice dello Shop Godos se ce l'ha. */
    function photo(id, frame, lod) {
        const img = document.createElement('img');
        img.src = '/includes/get_pfp.php?id=' + encodeURIComponent(id);
        img.alt = '';
        const wrap = el('span', 'vc-face', img);
        if (frame) {
            cosm().then((C) => {
                if (!C) return;
                wrap.classList.add('cosm-host');
                wrap.insertAdjacentHTML('beforeend', C.frame(frame, lod || 's'));
            });
        }
        return wrap;
    }

    // ── Il server risponde? ─────────────────────────────────────────────

    let checked = { at: 0, ok: false, wait: null };
    /** Lo chiede il browser direttamente a LiveKit, al massimo una volta al minuto: al sito non costa niente. */
    function available() {
        if (!cfg.http) return Promise.resolve(false);
        if (checked.wait) return checked.wait;
        if (Date.now() - checked.at < (checked.ok ? 60000 : 15000)) return Promise.resolve(checked.ok);
        const stop = new AbortController();
        const timer = setTimeout(() => stop.abort(), 5000);
        checked.wait = fetch(cfg.http + '/', { cache: 'no-store', credentials: 'omit', signal: stop.signal })
            .then((response) => response.ok, () => false)
            .then((ok) => {
                clearTimeout(timer);
                checked = { at: Date.now(), ok, wait: null };
                return ok;
            });
        return checked.wait;
    }

    /** Il server della voce era spento: glielo si richiede ogni minuto, a scheda visibile, finché il pulsante c'è. */
    function whenBack(node, done) {
        const timer = setInterval(async () => {
            if (!node.isConnected) return clearInterval(timer);
            if (document.hidden || !await available() || !node.isConnected) return;
            clearInterval(timer);
            done();
        }, 60000);
    }

    // ── Aprire una chiamata ────────────────────────────────────────────────

    let live = null;  // la chiamata aperta in questo browser, come la racconta chi la porta
    let ref = null;   // la scheda in cui è stata portata
    let stage = null; // il suo posto in questa pagina, se è una chat (assets/voice/stage.js)

    function urlFor(call) {
        const base = (cfg.home || '') + '/' + lang + '/chiamata';
        if (call.kind === 'global') return base + '?globale=1';
        if (call.kind === 'group') return base + '?g=' + Number(call.id);
        return base + '?c=' + Number(call.id) + (call.call ? '&k=' + Number(call.call) : '');
    }

    const same = (a, b) => !!a && !!b && a.kind === b.kind && Number(a.id || 0) === Number(b.id || 0);

    /** La chat in cui sta una chiamata. */
    function chatFor(call) {
        const base = (cfg.home || '') + '/' + lang;
        if (call.kind === 'global') return base + '/global-chat';
        return base + '/chat?' + (call.kind === 'group' ? 'g=' : 'c=') + Number(call.id);
    }

    // Nel mezzo di una partita non si cambia pagina: si risponde da lì, e la barra piccola porta alla chat dopo.
    const MATCH = /^\/(it|en)\/(duelli|godo)(\/|$)/;

    /**
     * Entra in una chiamata, o ci torna. Si vede dentro alla sua chat: se è questa pagina compare
     * qui, altrimenti ci si va. `answer`: è la risposta a chi sta chiamando.
     */
    async function open(call, answer) {
        const on = same(live, call);
        if (on && !live.dock && focus()) return;
        const here = stage && stage.fits(call);
        if (canCarry && !FAR && (here || (answer && MATCH.test(window.location.pathname)))) return sit(call);
        if (live && !on) await drop();
        // Un browser troppo vecchio per tenerla nella pagina la apre a tutto schermo.
        window.location.href = here ? urlFor(call) : chatFor(call) + '#chiamata' + (call.call ? '=' + Number(call.call) : '');
    }

    /** «Apri in una scheda»: la stessa chiamata, che passa di là. Chiusa la scheda torna qui. Va chiamata dentro a un clic. */
    function tab() {
        if (!live) return;
        ref = window.open(urlFor(live), NAME);
        if (ref) ref.focus();
        else window.location.href = urlFor(live);
    }

    /** Riporta davanti la scheda già aperta. Da una pagina che non l'ha aperta il browser può non permetterlo. */
    function focus() {
        send({ t: 'focus' });
        if (FAR) return false;
        try {
            if (!ref || ref.closed) ref = window.open('', NAME);
            if (ref && ref.location.pathname.endsWith('/chiamata')) {
                ref.focus();
                return true;
            }
            if (ref) ref.close();
        } catch (_) {
            /* non è la nostra scheda */
        }
        ref = null;
        return false;
    }

    // ── Chi porta la chiamata ──────────────────────────────────────────────
    //
    // Chi porta la chiamata tiene un lucchetto del browser, tutte le altre pagine
    // sono in fila. Quando si libera (scheda chiusa, pagina cambiata) la prima
    // della fila carica la stessa chiamata in un riquadro: nella sua chat si può
    // vedere, nelle altre pagine no. Così si gira per il sito e si continua a parlare.
    //
    // Su bio.cripsum.com il lucchetto di cripsum.com non si vede: il riquadro si
    // carica subito e in fila ci si mette lui.

    const FAR = !!cfg.home;
    const TOP = window.top === window; // le pagine dentro ad altre pagine (anteprime) non portano chiamate
    const canCarry = TOP && !!navigator.locks && 'BroadcastChannel' in window;
    const bus = !FAR && 'BroadcastChannel' in window ? new BroadcastChannel(MARK) : null;
    let frame = null;
    let entry = null;    // com'è il riquadro: { fresh: la chiamata comincia adesso, inside: si può vedere }
    let frameDone = null;
    let frameTimer = null;
    let queued = false;
    let seated = false;  // il riquadro è partito e la chiamata la porta lui
    let told = false;    // chi porta la chiamata si è fatto sentire
    let leaving = false; // ho riattaccato e sto aspettando che lo faccia lui
    const later = [];    // comandi dati mentre la chiamata passava da una pagina all'altra

    /** Un comando dalla barra. Se la chiamata sta ancora arrivando qui aspetta, invece di perdersi. */
    function order(data) {
        if (told) return send(data);
        later.push(data);
    }

    function send(data) {
        if (bus) bus.postMessage(data);
        else if (frame && frame.contentWindow) frame.contentWindow.postMessage({ voce: data }, cfg.home);
    }

    /** La chiamata in corso come l'ha scritta chi la porta, se è di chi è entrato ora e non è più vecchia di `age` secondi. */
    function record(age) {
        try {
            const data = JSON.parse(localStorage.getItem(MARK) || 'null');
            return data && data.by && Number(data.me) === Number(nav.userId) && Date.now() - data.at < age * 1000 ? data : null;
        } catch (_) {
            return null;
        }
    }

    /** Chi aspetta che la chiamata finisca può andare avanti: il lucchetto si libera. */
    function settleFrame() {
        const done = frameDone;
        frameDone = null;
        if (done) done();
    }

    /** `ms`: la chiamata è finita, ma il riquadro resta ancora un attimo per il suono d'uscita. */
    function dropFrame(ms) {
        clearTimeout(frameTimer);
        const old = frame;
        const inside = entry && entry.inside;
        frame = entry = null;
        if (old && ms) setTimeout(() => old.remove(), ms);
        else if (old) old.remove();
        settleFrame();
        if (old && inside) stage.gone();
    }

    /** Carica la chiamata nel riquadro. La promessa si risolve quando ha finito. `from`: chi la portava. */
    function carry(call, from, fresh) {
        const inside = !!(stage && stage.fits(call));
        if (inside) stage.take(call);
        dropFrame();
        told = false;
        seated = false;
        frame = document.createElement('iframe');
        entry = { fresh: !!fresh, inside };
        frame.name = from || '';
        if (inside) {
            frame.className = 'vc-frame';
            frame.allow = 'microphone; camera; display-capture; autoplay; fullscreen; picture-in-picture; screen-wake-lock';
            frame.title = T.screen;
        } else {
            frame.allow = 'microphone; autoplay';
            frame.title = T.inside;
            frame.tabIndex = -1;
            frame.setAttribute('aria-hidden', 'true');
            // Non display:none (alcuni browser lì fermano l'audio), e in linea: i fogli dei profili toccano i figli di body.
            frame.style.cssText = 'position:fixed!important;left:0;bottom:0;width:1px;height:1px;border:0;opacity:0;pointer-events:none;z-index:-1';
        }
        frame.src = urlFor(call) + '&dock=' + (inside ? 2 : 1);
        if (inside) stage.box.append(frame);
        else document.body.append(frame);
        frameTimer = setTimeout(() => {
            dropFrame();
            heard({ t: 'end' });
        }, 25000);
        return new Promise((done) => (frameDone = done));
    }

    /**
     * Il riquadro si presenta (call.js). Risponde solo a quello messo qui da questa pagina: un altro
     * riquadro con lo stesso indirizzo non fa entrare nessuno in nessuna stanza.
     */
    function seat(win) {
        if (!frame || frame.contentWindow !== win) return null;
        const mine = entry;
        return {
            fresh: mine.fresh,
            seen: () => mine.inside && stage.seen(),
            ready: (api) => mine.inside && mine === entry && stage.ready(api),
            tools: (info) => mine.inside && mine === entry && stage.tools(info),
            again: (call) => sit(call)
        };
    }

    // Nelle chat il posto della chiamata lo prepara lo script della pagina, che arriva dopo di questo.
    let placed = null;
    const placeReady = new Promise((ok) => (placed = ok));
    if (!document.querySelector('#pcApp, #gcApp')) placed();
    else window.addEventListener('load', placed);

    /** Tiene il lucchetto finché dura la chiamata che `begin` carica. Se non ne carica, lo lascia subito. */
    let holding = 0;
    let line = null;
    async function hold(steal, begin) {
        const me = ++holding;
        if (line) line.abort(); // il mio posto in fila di prima non serve più
        const stop = line = new AbortController();
        queued = true;
        let mine = null;
        let lost = false;
        await navigator.locks.request(MARK, steal ? { steal: true } : { signal: stop.signal }, async () => {
            await Promise.all([placeReady, new Promise((ok) => setTimeout(ok, 120))]); // chi ha riattaccato ha appena cancellato la chiamata
            if (lost || me !== holding) return;
            const done = begin();
            mine = done ? frame : null;
            await done;
        }).catch(() => {
            // L'ha presa un'altra pagina. Se era solo stata ricaricata (F5) il riquadro non è ancora partito:
            // va tolto adesso, altrimenti arriva dopo di lei e le porta via la chiamata.
            lost = true;
            if (mine && frame === mine && !seated) dropFrame();
        });
        if (me !== holding) return;
        queued = false;
        // Ripresa da un'altra pagina: di nuovo in fila, dietro a lei.
        if (live && (mine || record(20))) setTimeout(queue, 200);
    }

    /** In fila per la chiamata. `now`: chi la portava non dà più segni di vita, la si prende subito. */
    function queue(now) {
        if (!canCarry || FAR || (queued && !now)) return;
        bus.postMessage({ t: 'queue', heir: true });
        hold(now === true, () => {
            const call = record(now === true ? 60 : 20);
            if (call) return carry(call, call.by);
            if (live && !record(20)) heard({ t: 'end' });
            return null;
        });
    }

    /** La porta questa pagina, da adesso: nuova, o presa da dov'è. */
    async function sit(call) {
        const on = same(live, call);
        if (on && frame && seated && entry.inside) return stage.show();
        if (stage && stage.fits(call)) stage.expect(call);
        if (live && !on) await drop();
        hold(true, () => {
            const now = on ? record(20) : null;
            return carry(now ? Object.assign({}, call, { call: now.call }) : call, now ? now.by : '', !now);
        });
    }

    /** Chiude la chiamata di prima: se ne sta aprendo un'altra. */
    async function drop() {
        send({ t: 'drop' });
        for (let i = 0; i < 18 && live; i += 1) await new Promise((ok) => setTimeout(ok, 40));
        live = null;
    }

    // Di solito a liberare il lucchetto è il browser. Se invece chi portava la chiamata si è solo
    // bloccato (una scheda messa a dormire dal telefono), la riprende la pagina che si sta guardando.
    // Prima glielo si chiede: se si era fermato tutto il computer, chi la porta è vivo e risponde.
    let asking = false;
    setInterval(() => {
        if (!live || frame || asking || document.hidden || !canCarry || FAR) return;
        const call = record(60);
        if (!call) return void heard({ t: 'end' });
        if (Date.now() - call.at < 10000) return;
        asking = true;
        send({ t: 'hi' });
        setTimeout(() => {
            asking = false;
            const now = record(60);
            if (live && !frame && now && now.at === call.at) queue(true);
        }, 2500);
    }, 4000);

    window.addEventListener('message', (event) => {
        if (!frame || event.source !== frame.contentWindow || event.origin !== (FAR ? cfg.home : window.location.origin)) return;
        const data = event.data && event.data.voce;
        if (!data) return;
        clearTimeout(frameTimer);
        if (data.t === 'here') return; // ha cominciato a caricarsi
        if (data.t === 'over') { // com'è finita lo sta mostrando lui: il riquadro resta finché si legge
            settleFrame();
            return void stage.over();
        }
        seated = true;
        if (data.t !== 'gone') return void (FAR && heard(data));
        dropFrame(450);
        if (data.text) heard(Object.assign({}, data, { t: 'end' }));
        else if (live && (FAR || !record(20))) heard({ t: 'end' });
    });

    // ── In basso a destra ──────────────────────────────────────────────────

    let dock = null;
    function place(node) {
        if (!dock || !dock.isConnected) {
            dock = el('div', 'vc-dock');
            // Scritta anche in linea: il foglio del profilo rimette nel flusso i figli di body che non la dichiarano qui.
            dock.style.position = 'fixed';
            document.body.append(dock);
        }
        dock.append(node);
        lift();
    }

    /** La barra piccola: nella colonna della chat aperta, altrimenti sospesa in basso a destra. */
    let composerSeen = null;
    function settle() {
        const composer = document.querySelector('.ck-composer');
        if (composer && !composerSeen && 'ResizeObserver' in window) {
            composerSeen = new ResizeObserver(lift); // la chat si apre e si chiude senza cambiare pagina
            composerSeen.observe(composer);
        }
        if (!mini) return;
        const inline = !!(composer && composer.offsetParent) && !(stage && stage.away());
        mini.classList.toggle('is-inline', inline);
        if (inline && composer.previousElementSibling !== mini) composer.before(mini);
        else if (!inline && (!dock || mini.parentNode !== dock)) place(mini);
    }

    /** Sopra la riga di scrittura delle chat, e con gli altri riquadri spinti più in su. */
    let cookieWatch = null;
    function lift() {
        settle();
        if (!dock) return;
        const shown = dock.children.length > 0;
        const composer = document.querySelector('.ck-composer');
        const box = composer && composer.offsetParent ? composer.getBoundingClientRect() : null;
        const overlaps = box && box.right > window.innerWidth - 380 && box.top < window.innerHeight && box.bottom > window.innerHeight - 160;
        let base = overlaps ? Math.max(0, Math.round(window.innerHeight - box.top)) : 0;
        // Sul telefono il riquadro dei cookie occupa il fondo: una chiamata che squilla gli sta sopra.
        const cookies = shown && document.querySelector('.cookie-card');
        const covers = cookies && cookies.offsetLeft + cookies.offsetWidth > window.innerWidth - 380;
        if (covers) base = Math.max(base, Math.min(window.innerHeight - cookies.offsetTop, window.innerHeight - dock.offsetHeight - 24));
        dock.style.zIndex = covers ? '2147482501' : '';
        if (cookies && !cookieWatch) {
            cookieWatch = new MutationObserver(() => {
                if (document.querySelector('.cookie-card')) return;
                cookieWatch.disconnect();
                cookieWatch = null;
                lift();
            });
            cookieWatch.observe(document.body, { childList: true });
        }
        dock.style.setProperty('--vc-base', base + 'px');
        document.documentElement.style.setProperty('--vc-up', shown ? dock.offsetHeight + base + 10 + 'px' : '0px');
    }
    window.addEventListener('resize', lift, { passive: true });

    // ── Squillo ────────────────────────────────────────────────────────────

    let ringing = null;
    const RINGER = 'cripsum.rt.ring';

    /** Suona una scheda sola: quella visibile se c'è, altrimenti la prima che arriva. */
    function startTone(id) {
        if (RT && !RT.prefs.sound) return null;
        const state = { stopped: false, timer: null, ctx: null };
        const begin = () => {
            if (state.stopped) return;
            try {
                if (localStorage.getItem(RINGER) === String(id)) return;
                localStorage.setItem(RINGER, String(id));
            } catch (_) {
                /* senza memoria condivisa suona ogni scheda */
            }
            try {
                state.ctx = new AudioContext();
            } catch (_) {
                return;
            }
            // Due colpi e una pausa, su tre note vicine.
            const loop = () => {
                if (state.stopped) return;
                const ctx = state.ctx;
                [[659, 0], [784, 0.16], [988, 0.32], [659, 0.75], [784, 0.91], [988, 1.07]].forEach(([frequency, start]) => {
                    const osc = ctx.createOscillator();
                    const gain = ctx.createGain();
                    const at = ctx.currentTime + 0.05 + start;
                    osc.type = 'triangle';
                    osc.frequency.value = frequency;
                    gain.gain.setValueAtTime(0, at);
                    gain.gain.linearRampToValueAtTime(0.16, at + 0.015);
                    gain.gain.exponentialRampToValueAtTime(0.001, at + 0.42);
                    osc.connect(gain).connect(ctx.destination);
                    osc.start(at);
                    osc.stop(at + 0.45);
                });
                state.timer = setTimeout(loop, 2900);
            };
            loop();
        };
        setTimeout(begin, document.visibilityState === 'visible' ? 0 : 500);
        return () => {
            state.stopped = true;
            clearTimeout(state.timer);
            if (state.ctx) state.ctx.close().catch(() => {});
        };
    }

    function stopRing(callId) {
        if (!ringing || (callId && Number(callId) !== ringing.id)) return;
        clearTimeout(ringing.timer);
        if (ringing.quiet) ringing.quiet();
        ringing.card.remove();
        ringing = null;
        lift();
    }

    /** `event`: { c: conversazione, k: chiamata, f: chi chiama, n: nome, u: fino a quando, x: cosmetici } */
    function ring(event) {
        const id = Number(event.k);
        const left = Number(event.u) * 1000 - Date.now();
        if (ringing && ringing.id === id) return;
        // L'orologio di questo computer può essere avanti: lo squillo dura comunque poco.
        const lasts = Math.min(50000, left > 0 ? left : 20000);
        stopRing();

        const call = { kind: 'private', id: Number(event.c), call: id };
        const name = el('strong');
        name.textContent = event.n || '';
        const piece = event.x && event.x.n;
        if (piece) cosm().then((C) => C && (name.innerHTML = C.name(event.n || '', piece, { lite: true })));

        const card = el('div', 'vc-ring',
            el('div', 'vc-ring__who', photo(event.f, event.x && event.x.f, 'm'), el('div', '', name, el('span', '', T.calling))),
            el('div', 'vc-ring__act',
                button('vc-btn', '', () => {
                    stopRing(id);
                    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || document.body.dataset.csrf || '';
                    fetch('/api/voice/call.php', {
                        method: 'POST', credentials: 'same-origin',
                        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf, 'X-Cripsum-Lang': lang },
                        body: JSON.stringify({ action: 'decline', call: id })
                    }).catch(() => {});
                }, T.decline),
                button('vc-btn is-main', '', () => {
                    stopRing(id);
                    open(call, true);
                }, icon('fa-phone'), T.answer)));
        card.setAttribute('role', 'alertdialog');
        card.setAttribute('aria-label', (event.n || '') + ', ' + T.calling);
        ringing = { id, chat: call.id, card, quiet: startTone(id), timer: setTimeout(() => stopRing(id), lasts) };
        place(card);
    }

    // ── Barra piccola: sei in chiamata ─────────────────────────────────────

    let ended = null; // com'è finita, se va detto: resta qualche secondo al posto della barra
    let endTimer = null;
    let mini = null;
    let miniTimer = null;
    let onChange = new Set();

    const clock = (since) => {
        const s = Math.max(0, Math.floor((Date.now() - since) / 1000));
        const two = (n) => String(n).padStart(2, '0');
        return s >= 3600 ? Math.floor(s / 3600) + ':' + two(Math.floor(s / 60) % 60) + ':' + two(s % 60) : two(Math.floor(s / 60)) + ':' + two(s % 60);
    };

    /** `node` al posto della barra di prima, o nessuna barra. */
    function setMini(node) {
        if (!live) miniTick = null;
        if (mini && node) mini.replaceWith(node);
        else if (mini) mini.remove();
        mini = node;
        lift();
    }

    /** Il tasto del microfono. Con «premi per parlare» si tiene premuto. */
    function micButton() {
        const node = button('vc-ic', '', () => {
            if (!live || live.ptt) return;
            order({ t: 'mic' });
            live = Object.assign({}, live, { mic: !live.mic }); // si vede subito; poi vale quello che dice chi porta la chiamata
            paintMic(node);
        }, icon('fa-microphone'));
        node.addEventListener('contextmenu', (event) => live && live.ptt && event.preventDefault());
        node.addEventListener('pointerdown', (event) => {
            if (!live || !live.ptt) return;
            event.preventDefault();
            send({ t: 'hold', on: true });
            // Sulla pagina, non sul tasto: mentre si parla la barra si ridisegna.
            const up = () => {
                ['pointerup', 'pointercancel', 'blur'].forEach((name) => window.removeEventListener(name, up));
                send({ t: 'hold', on: false });
            };
            ['pointerup', 'pointercancel', 'blur'].forEach((name) => window.addEventListener(name, up));
        });
        return node;
    }

    function paintMic(node) {
        const label = live.ptt ? T.hold : (live.mic ? T.micOff : T.micOn);
        node.className = 'vc-ic' + (live.ptt ? (live.mic ? ' is-live' : '') : (live.mic ? '' : ' is-off'));
        node.title = label;
        node.setAttribute('aria-label', label);
        node.firstChild.className = 'fa-solid ' + (live.mic ? 'fa-microphone' : 'fa-microphone-slash');
    }

    let miniMic = null;
    let miniTick = null;
    let miniSig = '';
    /** Quello che cambia di continuo si aggiorna sul posto: rifare la barra farebbe perdere il clic di chi la sta premendo. */
    function freshenMini() {
        miniTick();
        if (live.since) miniTimer = setInterval(miniTick, 1000);
        if (miniMic) paintMic(miniMic);
        lift();
    }

    function paintMini() {
        clearInterval(miniTimer);
        clearTimeout(endTimer);
        if (!live && ended) {
            const call = ended;
            const close = () => {
                ended = null;
                if (!live) setMini(null);
            };
            endTimer = setTimeout(close, 12000);
            const text = el('span', 'vc-mini__txt');
            text.textContent = call.text;
            return setMini(el('div', 'vc-mini is-end', text,
                call.label ? button('vc-btn', '', () => {
                    close();
                    open(call);
                }, call.label) : null,
                button('vc-ic', T.close, close, icon('fa-xmark'))));
        }
        if (!live || (stage && stage.showing())) return setMini(null); // nella chat della chiamata c'è già tutto in alto
        ended = null;
        const signature = JSON.stringify([live.kind, live.id, live.title, live.face, live.img, live.ptt, live.dock, live.note, !!live.live]);
        if (mini && miniTick && signature === miniSig) return freshenMini();
        miniSig = signature;
        const time = el('time');
        miniTick = () => {
            time.textContent = live.phase === 'ringing' ? T.ringing : (live.since ? clock(live.since) : '');
        };

        let face;
        if (live.face) face = photo(live.face.id, live.face.f);
        else if (live.img) {
            const img = document.createElement('img');
            img.src = live.img;
            img.alt = '';
            face = el('span', 'vc-face', img);
        } else face = el('span', 'vc-face vc-face--icon', icon(live.kind === 'global' ? 'fa-headphones' : 'fa-user-group'));

        const title = el('strong');
        title.textContent = live.title || '';
        let note = null;
        if (live.note) {
            note = el('p', 'vc-mini__note');
            note.textContent = live.note;
        }
        // Con la scheda aperta «premi per parlare» sta lì, con la barra spaziatrice.
        miniMic = live.ptt && !live.dock ? null : micButton();
        freshenMini();
        setMini(el('div', 'vc-mini' + (note ? ' has-note' : ''), note, face, el('span', 'vc-mini__txt', title, live.live ? el('b', 'vc-live', 'LIVE') : null, time),
            miniMic,
            button('vc-ic', T.open, () => open(live), icon('fa-expand')),
            button('vc-ic is-end', T.end, hangUp, icon('fa-phone-slash'))));
    }

    function hangUp() {
        order({ t: 'leave' });
        leaving = true;
        setTimeout(() => (leaving = false), 8000);
        setMini(null);
    }

    /** Notizie da chi porta la chiamata. */
    function heard(data) {
        if (data.t === 'state') {
            if (frame && !frameDone && !FAR) dropFrame(); // quella di prima era finita: via la sua schermata
            told = true;
            later.splice(0).forEach(send);
            live = data;
            if (leaving) return;
            if (ringing && data.kind === 'private' && same(data, { kind: 'private', id: ringing.chat })) stopRing();
            queue();
        } else if (data.t === 'end') {
            later.length = 0;
            leaving = false;
            if (!live && !data.text) return;
            ended = data.text ? { text: data.text, label: data.label || '', kind: data.kind, id: data.id, call: data.call || 0 } : null;
            live = null;
        } else return;
        paintMini();
        onChange.forEach((fn) => fn(live));
    }

    /** All'apertura della pagina la barra c'è da subito, com'era in quella di prima. */
    function begin() {
        if (!TOP) return;
        if (FAR) {
            const [kind, id, call] = ((/(?:^|; )cripsum_voce=([a-z]+-\d+-\d+)/.exec(document.cookie) || [])[1] || '').split('-');
            if (kind && canCarry && !frame) carry({ kind, id, call });
            return;
        }
        live = record(20);
        if (live) {
            paintMini();
            queue();
            // Nelle chat la riga di scrittura nasce dopo la barra: appena c'è, la barra le va sopra.
            [150, 500, 1200, 2500].forEach((ms) => setTimeout(() => mini && lift(), ms));
        }
        send({ t: 'hi' });
    }
    if (bus) bus.onmessage = (event) => heard(event.data || {});
    // Un gesto qualsiasi basta al browser per far ripartire l'audio.
    ['pointerdown', 'keydown'].forEach((name) => window.addEventListener(name, () => live && live.dock && live.mute && send({ t: 'sound' }), { capture: true, passive: true }));
    window.addEventListener('pageshow', (event) => {
        if (!event.persisted) return;
        dropFrame();
        begin();
    });
    begin();

    // ── Striscia «chi c'è», nelle chat ─────────────────────────────────────

    /**
     * Riempie `host` con la striscia di una stanza.
     * data: { icon, title, text, people: [{i, n, f}], count, live: quanti mostrano lo schermo, call: {kind, id} }
     */
    function strip(host, data) {
        if (stage && stage.owns(host)) return;
        const signature = data ? JSON.stringify([data, same(live, data.call)]) : '';
        if (host.dataset.sig === signature) return;
        host.dataset.sig = signature;
        host.hidden = !data;
        if (!data) return host.replaceChildren();

        const title = el('strong');
        title.textContent = data.title;
        const text = el('span');
        text.textContent = data.text || '';
        const faces = el('span', 'vc-faces', ...data.people.slice(0, 4).map((p) => {
            const face = photo(p.i, p.f);
            face.title = p.n || '';
            return face;
        }));
        if (data.count > 4) faces.append(el('b', '', '+' + (data.count - 4)));
        const inside = same(live, data.call);
        const enter = button('vc-btn is-main', '', () => open(data.call), inside ? T.open : T.join);
        host.className = 'vc-strip';
        host.replaceChildren(icon(data.icon), el('div', 'vc-strip__txt', title, data.text ? text : null), data.live ? el('b', 'vc-live', 'LIVE') : '', data.count ? faces : '', enter);

        available().then((ok) => {
            if (ok || inside || !enter.isConnected) return;
            enter.disabled = true;
            enter.className = 'vc-btn';
            enter.textContent = T.down;
            whenBack(enter, () => {
                host.dataset.sig = '';
                strip(host, data);
            });
        });
    }

    window.CripsumVoice = {
        open, ring, stopRing, strip, available, whenBack, tab, seat,
        /** La chat dà alla chiamata un posto in cui farsi vedere. */
        place(where) {
            stage = where;
            placed();
            paintMini();
        },
        /** I pezzi che servono anche a stage.js. */
        parts: { el, icon, button, photo, clock, same, order, hangUp, micButton, paintMic, paintMini, sit },
        ready: !!cfg.http,
        text: T,
        /** Avvisa quando in questo browser una chiamata comincia, cambia o finisce. */
        onChange: (fn) => (onChange.add(fn), () => onChange.delete(fn)),
        current: () => live
    };
})();
