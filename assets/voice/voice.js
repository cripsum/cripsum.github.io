/**
 * Cripsum™ — le chiamate fuori dalla loro finestra: il riquadro di chi sta
 * chiamando, la barra piccola mentre si è in chiamata, le strisce «chi c'è» e
 * l'apertura della finestra (assets/voice/call.js).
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
            lost: 'Non riesco a riaprirla da qui: cerca la finestra della chiamata.'
        },
        en: {
            calling: 'Is calling you', answer: 'Answer', decline: 'Decline', join: 'Join', inside: 'You are in', open: 'Open the call',
            down: 'Voice is not available', micOn: 'Turn the microphone on', micOff: 'Turn the microphone off', end: 'End the call', ringing: 'Calling',
            lost: 'It cannot be reopened from here: look for the call window.'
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

    // ── Il portatile risponde? ─────────────────────────────────────────────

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

    /** Il portatile era spento: glielo si richiede ogni minuto, a scheda visibile, finché il pulsante c'è. */
    function whenBack(node, done) {
        const timer = setInterval(async () => {
            if (!node.isConnected) return clearInterval(timer);
            if (document.hidden || !await available() || !node.isConnected) return;
            clearInterval(timer);
            done();
        }, 60000);
    }

    // ── La finestra ────────────────────────────────────────────────────────

    let live = null; // la chiamata aperta in questo browser, come la racconta la sua finestra
    let ref = null;

    function urlFor(call) {
        const base = (cfg.home || '') + '/' + lang + '/chiamata';
        if (call.kind === 'global') return base + '?globale=1';
        if (call.kind === 'group') return base + '?g=' + Number(call.id);
        return base + '?c=' + Number(call.id) + (call.call ? '&k=' + Number(call.call) : '');
    }

    const same = (a, b) => !!a && !!b && a.kind === b.kind && Number(a.id || 0) === Number(b.id || 0);

    /** Va chiamata dentro a un clic, altrimenti il browser blocca la finestra. */
    function open(call) {
        if (same(live, call) && focus()) return;
        const w = 420;
        const height = Math.min(680, window.screen.availHeight - 80);
        const left = Math.max(0, Math.round((window.screenX || 0) + window.outerWidth - w - 40));
        const top = Math.max(0, Math.round((window.screenY || 0) + 80));
        ref = window.open(urlFor(call), NAME, 'popup=yes,width=' + w + ',height=' + height + ',left=' + left + ',top=' + top);
        if (ref) ref.focus();
        else window.location.href = urlFor(call);
    }

    /** Riporta davanti la finestra già aperta. Da una scheda che non l'ha aperta il browser può non permetterlo. */
    function focus() {
        if (bus) bus.postMessage({ t: 'focus' });
        try {
            if (!ref || ref.closed) ref = window.open('', NAME, 'popup=yes,width=420,height=640');
            if (ref && ref.location.pathname.endsWith('/chiamata')) {
                ref.focus();
                return true;
            }
            if (ref) ref.close();
        } catch (_) {
            /* non è la nostra finestra */
        }
        ref = null;
        return false;
    }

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
        const inline = !!(composer && composer.offsetParent);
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
                    open(call);
                }, icon('fa-phone'), T.answer)));
        card.setAttribute('role', 'alertdialog');
        card.setAttribute('aria-label', (event.n || '') + ', ' + T.calling);
        ringing = { id, chat: call.id, card, quiet: startTone(id), timer: setTimeout(() => stopRing(id), lasts) };
        place(card);
    }

    // ── Barra piccola: sei in chiamata in un'altra finestra ────────────────

    let mini = null;
    let miniTimer = null;
    let onChange = new Set();

    const clock = (since) => {
        const s = Math.max(0, Math.floor((Date.now() - since) / 1000));
        const two = (n) => String(n).padStart(2, '0');
        return s >= 3600 ? Math.floor(s / 3600) + ':' + two(Math.floor(s / 60) % 60) + ':' + two(s % 60) : two(Math.floor(s / 60)) + ':' + two(s % 60);
    };

    function paintMini() {
        clearInterval(miniTimer);
        if (!live) {
            if (mini) mini.remove();
            mini = null;
            lift();
            return;
        }
        const time = el('time');
        const tick = () => {
            time.textContent = live.phase === 'ringing' ? T.ringing : (live.since ? clock(live.since) : '');
        };
        tick();
        if (live.since) miniTimer = setInterval(tick, 1000);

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
        const next = el('div', 'vc-mini', face, el('span', 'vc-mini__txt', title, time),
            live.ptt ? null : button('vc-ic' + (live.mic ? '' : ' is-off'), live.mic ? T.micOff : T.micOn, () => bus.postMessage({ t: 'mic' }), icon(live.mic ? 'fa-microphone' : 'fa-microphone-slash')),
            button('vc-ic', T.open, () => {
                if (!focus() && window.ChatKit) window.ChatKit.toast(T.lost);
            }, icon('fa-up-right-from-square')),
            button('vc-ic is-end', T.end, () => bus.postMessage({ t: 'leave' }), icon('fa-phone-slash')));
        if (mini) mini.replaceWith(next);
        mini = next;
        lift();
    }

    const bus = 'BroadcastChannel' in window ? new BroadcastChannel(MARK) : null;
    if (bus) {
        bus.onmessage = (event) => {
            const data = event.data || {};
            if (data.t === 'state') {
                live = data;
                if (ringing && data.kind === 'private' && same(data, { kind: 'private', id: ringing.chat })) stopRing();
            } else if (data.t === 'end') live = null;
            else return;
            paintMini();
            onChange.forEach((fn) => fn(live));
        };
        bus.postMessage({ t: 'hi' });
        window.addEventListener('pageshow', (event) => {
            if (event.persisted) bus.postMessage({ t: 'hi' });
        });
    }

    // ── Striscia «chi c'è», nelle chat ─────────────────────────────────────

    /**
     * Riempie `host` con la striscia di una stanza.
     * data: { icon, title, text, people: [{i, n, f}], count, call: {kind, id} }
     */
    function strip(host, data) {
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
        host.replaceChildren(icon(data.icon), el('div', 'vc-strip__txt', title, data.text ? text : null), data.count ? faces : '', enter);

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
        open, ring, stopRing, strip, available, whenBack,
        ready: !!cfg.http,
        text: T,
        /** Avvisa quando in questo browser una chiamata comincia, cambia o finisce. */
        onChange: (fn) => (onChange.add(fn), () => onChange.delete(fn)),
        current: () => live
    };
})();
