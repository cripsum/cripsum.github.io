/**
 * Cripsum™ — la finestra della chiamata (includes/voice_page.php).
 *
 * L'audio va dal browser al server della voce e viceversa, con la libreria di LiveKit
 * (vendor/livekit-client.umd.js): il sito dà solo il permesso per entrare
 * (api/voice/call.php). Nessun controllo a tempo verso il sito: chi entra, chi
 * esce, chi parla e chi è muto arrivano da LiveKit.
 *
 * Le altre pagine aperte sanno della chiamata da `BroadcastChannel`: mostrano
 * la barra piccola con microfono, riapri e chiudi (assets/voice/voice.js).
 *
 * Chiudere questa finestra non chiude la chiamata: la riprende una pagina del
 * sito, che carica questo stesso file in un riquadro invisibile (`?dock=1`).
 * Vedi «Chi porta la chiamata», in fondo.
 */
(() => {
    'use strict';

    const C = window.VOICE_CALL;
    const K = window.ChatKit;
    const LK = window.LivekitClient;
    const Cosm = window.CripsumCosm;
    const { h, icon, t } = K;
    const root = document.getElementById('vw');

    K.extend({
        vw_connecting: { it: 'Mi collego', en: 'Connecting' },
        vw_ringing: { it: 'Sto chiamando', en: 'Calling' },
        vw_inside: { it: '{n} in chiamata', en: '{n} in the call' },
        vw_you: { it: 'Tu', en: 'You' },
        vw_mic_on: { it: 'Accendi il microfono', en: 'Turn the microphone on' },
        vw_mic_off: { it: 'Spegni il microfono', en: 'Turn the microphone off' },
        vw_ptt: { it: 'Tieni premuto per parlare', en: 'Hold to talk' },
        vw_audio: { it: 'Audio', en: 'Audio' },
        vw_pick: { it: 'Scegli microfono e uscita', en: 'Choose microphone and output' },
        vw_deaf_on: { it: 'Disattiva l\'audio', en: 'Deafen' },
        vw_deaf_off: { it: 'Riattiva l\'audio', en: 'Undeafen' },
        vw_grid: { it: 'Griglia', en: 'Grid' },
        vw_big: { it: 'Una in grande', en: 'One large' },
        vw_card_big: { it: 'Ingrandisci {name}', en: 'Enlarge {name}' },
        vw_more: { it: 'Opzioni di {name}', en: 'Options for {name}' },
        vw_leave: { it: 'Esci dalla chiamata', en: 'Leave the call' },
        vw_ended: { it: 'Chiamata finita', en: 'Call ended' },
        vw_no_answer: { it: 'Nessuna risposta', en: 'No answer' },
        vw_declined: { it: 'Chiamata rifiutata', en: 'Call declined' },
        vw_closed: { it: 'Lo staff ha chiuso la voce globale.', en: 'The staff closed the global voice.' },
        vw_removed: { it: 'Non sei più nella chiamata.', en: 'You are no longer in the call.' },
        vw_moved: { it: 'La chiamata continua in un\'altra finestra.', en: 'The call goes on in another window.' },
        vw_min: { it: 'Torna al sito, resti in chiamata', en: 'Back to the site, you stay in the call' },
        vw_note_sound_dock: { it: 'Tocca la pagina per sentire l\'audio.', en: 'Tap the page to hear the sound.' },
        vw_elsewhere: { it: 'Sei entrato da un altro dispositivo.', en: 'You joined from another device.' },
        vw_lost: { it: 'La linea è caduta.', en: 'The line dropped.' },
        vw_down: { it: 'Voce non disponibile.', en: 'Voice is not available.' },
        vw_old: { it: 'Questo browser non supporta le chiamate.', en: 'This browser does not support calls.' },
        vw_again: { it: 'Richiama', en: 'Call again' },
        vw_retry: { it: 'Riprova', en: 'Try again' },
        vw_back: { it: 'Rientra', en: 'Rejoin' },
        vw_note_reconnect: { it: 'Linea caduta, mi sto ricollegando.', en: 'The line dropped, reconnecting.' },
        vw_note_blocked: { it: 'Il browser blocca il microfono: senti, ma non ti sentono.', en: 'The browser blocks the microphone: you can hear, but nobody hears you.' },
        vw_note_missing: { it: 'Nessun microfono trovato: senti, ma non ti sentono.', en: 'No microphone found: you can hear, but nobody hears you.' },
        vw_note_busy: { it: 'Il microfono non parte: forse lo usa un altro programma.', en: 'The microphone does not start: another program may be using it.' },
        vw_note_unlock: { it: 'Come si sblocca', en: 'How to unblock it' },
        vw_note_sound: { it: 'Il browser tiene l\'audio spento.', en: 'The browser keeps the sound off.' },
        vw_note_sound_on: { it: 'Accendi l\'audio', en: 'Turn the sound on' },
        vw_note_staff: { it: 'Lo staff ti ha spento il microfono.', en: 'The staff turned your microphone off.' },
        vw_unlock_title: { it: 'Sbloccare il microfono', en: 'Unblock the microphone' },
        vw_unlock_text: { it: 'Clicca l\'icona a sinistra dell\'indirizzo, in alto nella finestra, metti «Microfono» su «Consenti» e poi riaccendi il microfono qui. Se non basta, controlla che il telefono o il computer lasci usare il microfono al browser.', en: 'Click the icon to the left of the address, at the top of the window, set "Microphone" to "Allow", then turn the microphone on here. If that is not enough, check that your phone or computer lets the browser use the microphone.' },
        vw_mic: { it: 'Microfono', en: 'Microphone' },
        vw_level: { it: 'Livello', en: 'Level' },
        vw_out: { it: 'Uscita', en: 'Output' },
        vw_default: { it: 'Predefinito', en: 'Default' },
        vw_noise: { it: 'Riduci i rumori di fondo', en: 'Reduce background noise' },
        vw_echo: { it: 'Elimina l\'eco', en: 'Remove echo' },
        vw_ptt_label: { it: 'Premi per parlare (barra spaziatrice)', en: 'Push to talk (space bar)' },
        vw_ptt_touch: { it: 'Premi per parlare', en: 'Push to talk' },
        vw_done: { it: 'Fatto', en: 'Done' },
        vw_volume: { it: 'Volume di {name}', en: 'Volume of {name}' },
        vw_silence: { it: 'Silenzia solo per me', en: 'Mute for me only' },
        vw_unsilence: { it: 'Torna a sentire', en: 'Hear again' },
        vw_profile: { it: 'Apri il profilo', en: 'Open profile' },
        vw_report: { it: 'Segnala', en: 'Report' },
        vw_report_title: { it: 'Segnalare {name}?', en: 'Report {name}?' },
        vw_report_what: { it: 'Cosa è successo?', en: 'What happened?' },
        vw_report_send: { it: 'Invia', en: 'Send' },
        vw_report_done: { it: 'Segnalazione inviata allo staff.', en: 'Report sent to the staff.' },
        vw_staff_mute: { it: 'Spegni il microfono', en: 'Turn microphone off' },
        vw_staff_kick: { it: 'Fai uscire', en: 'Remove' },
        vw_staff_kick_done: { it: '{name} è fuori per 10 minuti.', en: '{name} is out for 10 minutes.' },
        vw_staff_timeout: { it: 'Timeout', en: 'Timeout' },
        vw_staff_timeout_done: { it: 'Timeout dato a {name}.', en: '{name} was timed out.' },
        vw_done_mute: { it: 'Microfono di {name} spento.', en: '{name}\'s microphone is off.' },
        vw_t10: { it: '10 minuti', en: '10 minutes' },
        vw_t60: { it: '1 ora', en: '1 hour' },
        vw_t1440: { it: '24 ore', en: '24 hours' }
    });

    const touch = window.matchMedia('(pointer: coarse)').matches;
    const lang = (document.documentElement.lang || 'it').slice(0, 2) === 'en' ? 'en' : 'it';
    const isGlobal = C.kind === 'global';
    const isPrivate = C.kind === 'private';
    const DOCK = !!C.dock; // nessuna finestra: la chiamata la porta una pagina del sito

    // ── Preferenze (di questo dispositivo) ─────────────────────────────────

    const PREFS = 'cripsum.voice';
    const prefs = Object.assign({ in: '', out: '', noise: true, echo: true, ptt: false, vol: {} }, (() => {
        try {
            return JSON.parse(localStorage.getItem(PREFS) || '{}');
        } catch (_) {
            return {};
        }
    })());
    const savePrefs = () => {
        try {
            localStorage.setItem(PREFS, JSON.stringify(prefs));
        } catch (_) {
            /* navigazione privata: valgono per questa chiamata */
        }
    };

    // ── Stato ──────────────────────────────────────────────────────────────

    const state = {
        phase: 'start',      // start | ringing | live | over
        call: Number(C.call) || 0,
        since: 0,            // inizio, sull'orologio di questo browser
        mic: false,          // il mio microfono si sente
        want: false,         // come lo voglio: finché `opening` è vero il microfono non è ancora partito
        opening: false,
        resumed: null,       // la chiamata com'era, se la si riprende da un'altra pagina
        bye: false,          // riattaccato mentre ci si collegava
        micBusy: false,
        wish: false,
        leaving: false,
        settings: false,
        deaf: false,         // cuffie spente: non sento nessuno
        micBack: false,      // com'era il microfono prima di spegnerle
        view: 'grid',        // grid | big
        big: '',             // chi è in grande
        hidden: new Set()    // chi ho bloccato, o mi ha bloccato
    };
    let room = null;
    let ctx = null;          // AudioContext: suoni brevi e misura del volume
    let turn = 0;            // aumenta a ogni ingresso: le risposte di quello prima si buttano
    const faces = new Map(); // identità → pezzi già disegnati
    const seats = new Map(); // identità → da quando c'è
    const leaving = new Map(); // identità → uscita da confermare: può essere solo un cambio di pagina
    const away = new Map();    // identità → la persona com'era, finché l'uscita non è confermata
    const calm = new Map();    // identità → fino a quando non mostrarla a microfono spento: è appena rientrata

    // ── Impalcatura ────────────────────────────────────────────────────────

    const ui = {
        title: h('strong'),
        sub: h('span'),
        note: h('div', { class: 'vw__note', role: 'status', hidden: true }),
        views: h('span', { class: 'vw__views', hidden: true }),
        body: h('main', { class: 'vw__people' }),
        side: h('div', { class: 'vw__side' }),
        foot: h('footer', { class: 'vw__foot' }),
        sounds: h('div', { hidden: true }),
        min: h('button', { type: 'button', class: 'vw__min', title: t('vw_min'), 'aria-label': t('vw_min'), hidden: true, onClick: minimise }, icon('fa-solid fa-chevron-down'))
    };
    ui.title.textContent = C.title || t('vw_ended');
    const SIDE = 232; // larghezza delle card di lato, con una in grande
    const viewBtn = (view, key, name) => h('button', {
        type: 'button', class: 'vw__view', title: t(key), 'aria-label': t(key),
        onClick: () => {
            state.view = view;
            paintPeople();
        }
    }, icon(name));
    const gridBtn = viewBtn('grid', 'vw_grid', 'fa-solid fa-table-cells-large');
    const bigBtn = viewBtn('big', 'vw_big', 'fa-regular fa-square');
    ui.views.append(gridBtn, bigBtn);
    root.append(h('header', { class: 'vw__head' }, h('div', null, ui.title, ui.sub), ui.views, ui.min), ui.note, ui.body, ui.foot, ui.sounds);

    const micIcon = icon('fa-solid fa-microphone-slash');
    const micBtn = h('button', { type: 'button', class: 'vk' }, micIcon);
    const pickBtn = h('button', { type: 'button', class: 'vk__pick', title: t('vw_pick'), 'aria-label': t('vw_pick'), 'aria-haspopup': 'menu', onClick: () => pickDevices(pickBtn) }, icon('fa-solid fa-chevron-up'));
    const deafBtn = h('button', { type: 'button', class: 'vk is-ears', onClick: () => setDeaf(!state.deaf) }, icon('fa-solid fa-headphones'));
    const gearBtn = h('button', { type: 'button', class: 'vk', title: t('vw_audio'), 'aria-label': t('vw_audio'), onClick: openSettings }, icon('fa-solid fa-sliders'));
    const endBtn = h('button', { type: 'button', class: 'vk is-end', title: t('vw_leave'), 'aria-label': t('vw_leave'), onClick: () => hangUp() }, icon('fa-solid fa-phone-slash'));

    const clock = (seconds) => {
        const s = Math.max(0, Math.floor(seconds));
        const two = (n) => String(n).padStart(2, '0');
        return s >= 3600 ? Math.floor(s / 3600) + ':' + two(Math.floor(s / 60) % 60) + ':' + two(s % 60) : two(Math.floor(s / 60)) + ':' + two(s % 60);
    };
    const elapsed = () => (state.since ? (Date.now() - state.since) / 1000 : 0);

    function paintSub() {
        if (state.phase === 'over') return void (ui.sub.textContent = '');
        if (state.phase === 'start') return void (ui.sub.textContent = t('vw_connecting'));
        if (state.phase === 'ringing') return void (ui.sub.textContent = t('vw_ringing'));
        const n = room ? visiblePeople().length : 0;
        ui.sub.textContent = isGlobal ? t('vw_inside', { n })
            : (isPrivate ? clock(elapsed()) : t('vw_inside', { n }) + ' · ' + clock(elapsed()));
    }
    setInterval(() => {
        if (state.phase === 'live' && !isGlobal && !state.settings) paintSub();
    }, 1000);

    // ── Avvisi ─────────────────────────────────────────────────────────────

    const notes = new Map(); // più di uno può valere insieme: si mostra il più urgente
    const NOTE_ORDER = ['line', 'sound', 'staff', 'mic'];

    function note(key, data) {
        if (data) notes.set(key, data);
        else notes.delete(key);
        const top = NOTE_ORDER.map((k) => notes.get(k)).find(Boolean);
        K.clear(ui.note);
        ui.note.hidden = !top || state.phase === 'over';
        if (top) {
            ui.note.append(icon(top.icon), h('span', null, top.text));
            if (top.label) ui.note.append(h('button', { type: 'button', class: 'vw__btn', onClick: top.onClick }, top.label));
        }
        if (DOCK) tell(); // qui non lo vede nessuno: lo mostra la barra piccola
    }

    // ── Persone ────────────────────────────────────────────────────────────

    const uid = (participant) => Number(String(participant.identity).slice(1)) || 0;

    function person(participant) {
        let extra = {};
        try {
            extra = JSON.parse(participant.metadata || '{}') || {};
        } catch (_) {
            extra = {};
        }
        const mine = participant === room.localParticipant;
        const id = uid(participant);
        return {
            id,
            mine,
            name: mine ? t('vw_you') : (isPrivate && C.peer && C.peer.id === id ? C.peer.n : (participant.name || extra.u || '')),
            username: extra.u || '',
            cosm: extra.c || null
        };
    }

    function visiblePeople() {
        if (!room) return [];
        // Chi sta passando da una pagina all'altra resta al suo posto finché non è rientrato.
        const moving = [...away.entries()].filter(([who]) => leaving.has(who) && !room.remoteParticipants.has(who)).map(([, p]) => p);
        const others = [...room.remoteParticipants.values(), ...moving].filter((p) => !state.hidden.has(uid(p)));
        // Chi cambia pagina rientra con una connessione nuova: tiene il posto che aveva.
        others.forEach((p) => seats.has(p.identity) || seats.set(p.identity, Number(p.joinedAt) || Date.now()));
        others.sort((a, b) => seats.get(a.identity) - seats.get(b.identity));
        return [...others, room.localParticipant];
    }

    /** Con la finestra stretta (telefono) le card sono alte, altrimenti 16:9. */
    const slim = window.matchMedia('(max-width: 679px)');

    /** Quante colonne: quelle che danno le card più grandi. Se non ci stanno tutte si scorre. */
    function gridFor(n, W, H) {
        const narrow = slim.matches;
        const gap = narrow ? 10 : 14;
        let best = { area: 0 };
        for (let cols = 1; cols <= n; cols += 1) {
            const rows = Math.ceil(n / cols);
            let w = (W - gap * (cols - 1)) / cols;
            let hh = (H - gap * (rows - 1)) / rows;
            if (narrow) hh = Math.min(hh, w * 1.25);
            else {
                w = Math.min(w, hh * 16 / 9);
                hh = w * 9 / 16;
            }
            const area = Math.min(w, hh * 1.9) * hh;
            if (hh > 0 && area > best.area) best = { area, cols, w, h: hh };
        }
        const least = narrow ? 104 : 168;
        if (!best.cols || best.w < least || best.h < 92) {
            const room2 = W - (touch ? 0 : 12); // la barra di scorrimento
            const cols = Math.max(1, Math.floor((room2 + gap) / (least + gap)));
            const w = (room2 - gap * (cols - 1)) / cols;
            best = { cols, w, h: narrow ? w * 1.1 : w * 9 / 16, scroll: true };
        }
        // Su telefono l'ultima riga, se non è piena, si allarga.
        const rest = narrow && !best.scroll ? n % best.cols : 0;
        const wide = rest ? Math.floor((W - gap * (rest - 1)) / rest) : 0;
        return (i) => ({ w: rest && i >= n - rest ? wide : Math.floor(best.w), h: Math.floor(best.h) });
    }

    /** La tinta scura di chi non ha un tema: il colore più presente nella sua foto. */
    const tints = new Map();
    function tintOf(id) {
        if (!tints.has(id)) {
            tints.set(id, new Promise((done) => {
                const img = new Image();
                img.onerror = () => done('');
                img.onload = () => {
                    try {
                        const side = 24;
                        const canvas = document.createElement('canvas');
                        canvas.width = canvas.height = side;
                        const paint = canvas.getContext('2d', { willReadFrequently: true });
                        paint.drawImage(img, 0, 0, side, side);
                        const px = paint.getImageData(0, 0, side, side).data;
                        let x = 0;
                        let y = 0;
                        let all = 0;
                        for (let i = 0; i < px.length; i += 4) {
                            const [r, g, b] = [px[i], px[i + 1], px[i + 2]];
                            // La tinta come direzione: i grigi non spostano niente, due colori opposti si annullano.
                            const force = px[i + 3] / 255;
                            x += (r - (g + b) / 2) * force;
                            y += (g - b) * 0.866 * force;
                            all += Math.max(r, g, b) * force;
                        }
                        const hue = (Math.atan2(y, x) * 180 / Math.PI + 360) % 360;
                        const sat = Math.min(46, Math.hypot(x, y) / (all || 1) * 130);
                        done('hsl(' + hue.toFixed(0) + ' ' + sat.toFixed(0) + '% 16%)');
                    } catch (_) {
                        done('');
                    }
                };
                img.src = K.avatarUrl(id);
            }));
        }
        return tints.get(id);
    }

    // Le card fuori dalla parte visibile non si muovono.
    const watcher = 'IntersectionObserver' in window ? new IntersectionObserver((entries) => {
        entries.forEach((entry) => entry.target.toggleAttribute('data-off', !entry.isIntersecting));
    }) : null;

    const lodFor = (photo) => (photo <= 96 ? 'm' : 'l');

    /**
     * La card di una persona, con quello che ha addosso dallo Shop Godos: tema, cornice, nome,
     * titolo e badge. In basso il nome, e il segno di chi parla o del microfono spento.
     */
    function buildFace(who, identity, lod, many) {
        const cosm = (Cosm && who.cosm) || {};
        const el = h('div', { class: 'vp' });

        const theme = cosm.k ? Cosm.cardAttrs(cosm.k, true) : '';
        if (theme) {
            const probe = document.createElement('div');
            probe.innerHTML = '<i' + theme + '></i>';
            [...probe.firstChild.attributes].forEach((a) => el.setAttribute(a.name, a.value));
            el.classList.add('cosm-k');
            el.insertAdjacentHTML('afterbegin', Cosm.cardLayer(cosm.k, !many && !K.reducedMotion()));
        } else if (who.id) {
            tintOf(who.id).then((color) => color && el.style.setProperty('--vp-bg', color));
        }

        const photo = h('span', { class: 'vp__photo' }, h('img', { src: K.avatarUrl(who.id), alt: '' }));
        const title = h('span', { class: 'vp__title' });
        if (cosm.ti) title.innerHTML = Cosm.title(cosm.ti, lang);

        const mute = h('i', { class: 'vp__mute fa-solid fa-microphone-slash', hidden: true });
        const deaf = h('i', { class: 'vp__deaf fa-solid fa-headphones', hidden: true });
        const quiet = h('i', { class: 'vp__quiet fa-solid fa-volume-xmark', hidden: true });
        const bars = [h('i'), h('i'), h('i')];
        const name = h('span', { class: 'vp__name' });
        if (cosm.n) name.innerHTML = Cosm.name(who.name, cosm.n, { lite: true });
        else name.textContent = who.name;
        const badges = h('span', { class: 'vp__badges' });
        if (cosm.b && cosm.b.length) badges.innerHTML = Cosm.badges(cosm.b, lang);

        const hit = h('button', { type: 'button', class: 'vp__hit', onClick: () => enlarge(identity) });
        el.append(h('span', { class: 'vp__in' }, photo, cosm.ti ? title : null), hit, h('i', { class: 'vp__ln' }),
            h('span', { class: 'vp__tag' }, h('span', { class: 'vp__talk' }, bars), mute, deaf, quiet, name, badges.childNodes.length ? badges : null));
        if (!who.mine && who.id) {
            el.append(h('button', {
                type: 'button', class: 'vp__more', title: t('vw_more', { name: who.name }), 'aria-label': t('vw_more', { name: who.name }), 'aria-haspopup': 'menu',
                onClick: (event) => openPerson(who.id, event.currentTarget)
            }, icon('fa-solid fa-ellipsis')));
            el.addEventListener('contextmenu', (event) => {
                event.preventDefault();
                openPerson(who.id, { x: event.clientX, y: event.clientY });
            });
        }
        const face = { el, photo, hit, mute, deaf, quiet, bars, name: who.name, frame: cosm.f || null, talk: false, lod: '' };
        frameOn(face, lod);
        if (watcher) watcher.observe(el);
        return face;
    }

    /** La cornice ha due dettagli, per le foto piccole e per le grandi: cambia solo lei, la card resta. */
    function frameOn(face, lod) {
        if (!face.frame || face.lod === lod) return;
        face.lod = lod;
        const old = face.photo.querySelector('.cosm-f');
        if (old) old.remove();
        face.photo.classList.add('cosm-host');
        face.photo.insertAdjacentHTML('beforeend', Cosm.frame(face.frame, lod));
    }

    function sizeFace(face, w, hh) {
        const photo = Math.round(Math.min(w * 0.44, hh * 0.45, 180));
        face.el.style.setProperty('--vp-w', w + 'px');
        face.el.style.setProperty('--vp-h', hh + 'px');
        face.el.style.setProperty('--vp-a', photo + 'px');
        face.el.classList.toggle('is-small', w < 240 || hh < 200);
        face.el.classList.toggle('is-tiny', w < 150);
        frameOn(face, lodFor(photo));
    }

    /** Clic su una card: va in grande, le altre di lato (sotto, su telefono). Di nuovo: torna la griglia. */
    function enlarge(identity) {
        if (!room || visiblePeople().length < 2) return;
        const same = state.view === 'big' && state.big === identity;
        state.view = same ? 'grid' : 'big';
        state.big = same ? '' : identity;
        paintPeople();
    }

    function paintViews(people) {
        const on = state.phase === 'live' && !state.settings && people > 1;
        ui.views.hidden = !on;
        gridBtn.setAttribute('aria-pressed', String(state.view !== 'big'));
        bigBtn.setAttribute('aria-pressed', String(state.view === 'big'));
    }

    /** Si tocca il DOM solo se è cambiato chi c'è: i temi e le cornici animate non ripartono. */
    function fill(box, list) {
        if (list.length !== box.children.length || list.some((el, i) => box.children[i] !== el)) box.replaceChildren(...list);
    }

    function paintPeople() {
        if (state.phase === 'over' || state.settings || DOCK) return;
        const W = ui.body.clientWidth;
        const H = ui.body.clientHeight;
        if (!W || !H) return;

        // Prima che l'altro risponda c'è solo la sua card.
        if (isPrivate && state.phase !== 'live') {
            const key = 'squillo';
            if (!faces.has(key)) {
                faces.clear();
                faces.set(key, buildFace({ id: C.peer.id, mine: true, name: C.peer.n, cosm: C.peer.c }, key, 'l'));
            }
            const only = faces.get(key);
            const size = gridFor(1, W, H)(0);
            sizeFace(only, size.w, size.h);
            only.hit.hidden = true;
            fill(ui.body, [only.el]);
            return paintViews(1);
        }
        if (!room) return;

        const people = visiblePeople();
        if (people.length < 2) state.view = 'grid';
        const big = state.view === 'big' ? people.find((p) => p.identity === state.big) || people[0] : null;
        state.big = big ? big.identity : '';
        const narrow = slim.matches;
        const sizeOf = big ? null : gridFor(people.length, W, H);
        const wanted = [];
        people.forEach((participant, i) => {
            const who = person(participant);
            let face = faces.get(participant.identity);
            if (!face) {
                face = buildFace(who, participant.identity, 'm', people.length > 12);
                faces.set(participant.identity, face);
            }
            const open = who.mine ? state.mic : participant.isMicrophoneEnabled;
            const passing = !who.mine && (!room.remoteParticipants.has(participant.identity) || calm.get(participant.identity) > Date.now());
            if (open || !passing) face.mute.hidden = open;
            face.deaf.hidden = !(who.mine && state.deaf);
            face.quiet.hidden = who.mine || prefs.vol[who.id] !== 0;
            face.el.classList.toggle('is-quiet', !face.quiet.hidden);
            face.hit.hidden = people.length < 2;
            face.hit.setAttribute('aria-label', participant === big ? t('vw_grid') : t('vw_card_big', { name: who.name }));

            if (!big) {
                const size = sizeOf(i);
                sizeFace(face, size.w, size.h);
            } else if (participant === big) {
                if (narrow) sizeFace(face, W, Math.round(Math.min(W * 9 / 16, H * 0.55)));
                else sizeFace(face, W - SIDE - 14, H);
            } else if (narrow) {
                const w = Math.floor((W - 10) / 2);
                sizeFace(face, w, Math.round(w * 0.72));
            } else sizeFace(face, SIDE, Math.round(SIDE * 9 / 16));
            if (participant !== big) wanted.push(face.el);
        });
        [...faces].forEach(([key, face]) => {
            if (people.some((p) => p.identity === key)) return;
            if (watcher) watcher.unobserve(face.el);
            faces.delete(key);
        });
        ui.body.classList.toggle('is-big', !!big);
        ui.body.classList.toggle('is-many', people.length > 9);
        if (big) {
            fill(ui.side, wanted);
            fill(ui.body, [faces.get(big.identity).el, ui.side]);
        } else fill(ui.body, wanted);
        if (Cosm) Cosm.observe(ui.body);
        paintViews(people.length);
        paintSub();
    }

    // ── Chi parla ──────────────────────────────────────────────────────────
    //
    // Il volume si misura qui, fotogramma per fotogramma, sullo stesso suono che
    // esce dalle casse: il segno si accende insieme alla voce. LiveKit direbbe chi
    // parla con mezzo secondo di ritardo: serve solo se il browser non lascia misurare.

    // Una barra per tono: da che fetta a che fetta (circa 94 Hz l'una), e fra quali valori si muove una voce normale.
    const BANDS = [[1, 4, 110, 240], [4, 12, 90, 235], [12, 36, 45, 200]];
    const TALK_DB = -50;    // da qui in su è voce, sotto è il fondo della stanza
    const TALK_HOLD = 240;  // fra una parola e l'altra il segno resta acceso
    const ears = new Map(); // identità → misuratore del suo suono
    let hearing = 0;

    function audio() {
        ctx = ctx || new AudioContext();
        if (ctx.state === 'suspended') ctx.resume().catch(() => {});
        return ctx;
    }

    /** Il misuratore di una persona: si rifà se il suo suono è cambiato (microfono riacceso, linea nuova). */
    function earFor(identity, track) {
        const old = ears.get(identity);
        if (old && old.track === track) return old;
        deafen(identity);
        if (!track || track.readyState !== 'live') return null;
        const analyser = audio().createAnalyser();
        analyser.fftSize = 512;
        analyser.smoothingTimeConstant = 0.35;
        analyser.minDecibels = -75;
        analyser.maxDecibels = -28;
        const source = ctx.createMediaStreamSource(new MediaStream([track]));
        source.connect(analyser);
        const ear = { track, source, analyser, wave: new Float32Array(analyser.fftSize), tones: new Uint8Array(analyser.frequencyBinCount), until: 0 };
        ears.set(identity, ear);
        return ear;
    }

    function deafen(identity) {
        const ear = ears.get(identity);
        if (ear) ear.source.disconnect();
        ears.delete(identity);
    }

    function hear() {
        hearing = requestAnimationFrame(hear);
        if (state.phase !== 'live' || !room || state.settings) return;
        const now = performance.now();
        const mine = room.localParticipant.identity;
        faces.forEach((face, identity) => {
            let talk = false;
            const participant = identity === mine ? room.localParticipant : room.remoteParticipants.get(identity);
            if (participant && face.mute.hidden) {
                let ear = null;
                try {
                    const pub = participant.getTrackPublication(LK.Track.Source.Microphone);
                    ear = earFor(identity, pub && pub.track ? pub.track.mediaStreamTrack : null);
                } catch (_) {
                    /* questo browser non lascia misurare: vale quello che dice LiveKit */
                }
                if (ear && ctx.state === 'running') {
                    ear.analyser.getFloatTimeDomainData(ear.wave);
                    let sum = 0;
                    for (let i = 0; i < ear.wave.length; i += 1) sum += ear.wave[i] * ear.wave[i];
                    if (10 * Math.log10(sum / ear.wave.length + 1e-12) > TALK_DB) ear.until = now + TALK_HOLD;
                    talk = now < ear.until;
                    if (talk) {
                        ear.analyser.getByteFrequencyData(ear.tones);
                        BANDS.forEach(([from, to, low, high], i) => {
                            const level = (Math.max(...ear.tones.subarray(from, to)) - low) / (high - low);
                            face.bars[i].style.transform = 'scaleY(' + (0.25 + 0.75 * Math.min(1, Math.max(0, level))).toFixed(2) + ')';
                        });
                    }
                } else talk = participant.isSpeaking;
            }
            if (talk !== face.talk) {
                face.talk = talk;
                face.el.classList.toggle('is-on', talk);
            }
        });
        ears.forEach((_, identity) => faces.has(identity) || deafen(identity));
    }

    // ── Comandi in basso ───────────────────────────────────────────────────

    function paintFoot() {
        if (state.phase === 'over') return void K.clear(ui.foot);
        const label = prefs.ptt ? t('vw_ptt') : t(state.mic ? 'vw_mic_off' : 'vw_mic_on');
        micBtn.title = label + (prefs.ptt || touch ? '' : ' (M)');
        micBtn.setAttribute('aria-label', label);
        micBtn.setAttribute('aria-pressed', String(state.mic));
        micBtn.classList.toggle('is-off', !state.mic && !prefs.ptt);
        micBtn.classList.toggle('is-live', state.mic && prefs.ptt);
        micBtn.disabled = !room || state.phase === 'start';
        // Si cambia solo la classe: togliere l'icona mentre la si preme farebbe perdere il clic.
        micIcon.className = 'fa-solid ' + (state.mic ? 'fa-microphone' : 'fa-microphone-slash');
        const ears2 = t(state.deaf ? 'vw_deaf_off' : 'vw_deaf_on');
        deafBtn.title = ears2 + (touch ? '' : ' (D)');
        deafBtn.setAttribute('aria-label', ears2);
        deafBtn.setAttribute('aria-pressed', String(state.deaf));
        deafBtn.classList.toggle('is-off', state.deaf);
        deafBtn.disabled = micBtn.disabled;
        // Con le impostazioni aperte in basso c'è «Fatto»: deve restare lì.
        if (!micBtn.isConnected && !state.settings) ui.foot.replaceChildren(touch ? micBtn : h('div', { class: 'vk2' }, micBtn, pickBtn), deafBtn, gearBtn, endBtn);
    }

    // ── Cuffie: non sento nessuno, e nessuno mi sente ──────────────────────

    const applyDeaf = () => [...ui.sounds.children].forEach((el) => (el.muted = state.deaf));
    /** La libreria, quando fa ripartire l'audio, toglie il muto a tutti. */
    const soundOn = () => (room ? room.startAudio().catch(() => {}).then(applyDeaf) : null);

    function setDeaf(on) {
        if (!room || state.phase === 'over' || state.deaf === on) return;
        state.deaf = on;
        applyDeaf();
        if (on) {
            state.micBack = state.opening ? state.want : state.mic;
            if (state.opening) state.want = false;
            else setMic(false);
        } else if (state.micBack && !prefs.ptt) {
            if (state.opening) state.want = true;
            else setMic(true);
        }
        paintFoot();
        paintPeople();
        tell();
    }

    // ── Microfono ──────────────────────────────────────────────────────────

    const capture = () => ({
        deviceId: prefs.in || undefined,
        echoCancellation: !!prefs.echo,
        noiseSuppression: !!prefs.noise,
        autoGainControl: true
    });
    const wait = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

    /**
     * Manda il microfono nella stanza. Se la linea fa un salto proprio adesso la
     * libreria si ricollega, ma quello che stava pubblicando resta appeso per
     * dieci secondi: dopo ogni salto si riprova da capo con una copia della traccia.
     */
    async function publish(live, track, mine) {
        for (let attempt = 0; ; attempt += 1) {
            let back = 0;
            const mark = () => (back = Date.now());
            live.on(LK.RoomEvent.Reconnected, mark);
            const sent = live.localParticipant.publishTrack(track, { source: LK.Track.Source.Microphone });
            let waiting = true;
            try {
                await Promise.race([sent, (async () => {
                    for (let ms = 0; waiting && ms < 9000 && !(back && Date.now() - back > 1200); ms += 200) await wait(200);
                    throw new Error('publish');
                })()]);
                return;
            } catch (error) {
                const old = track;
                sent.then(() => live.localParticipant.unpublishTrack(old), () => old.stop()); // se arriva tardi, il doppione se ne va
                if (attempt >= 5 || mine !== turn || state.phase === 'over' || old.mediaStreamTrack.readyState !== 'live') throw error;
                track = new LK.LocalAudioTrack(old.mediaStreamTrack.clone(), capture());
                // Il browser rifiuta se in quell'istante sta entrando qualcun altro: riprovare subito fallirebbe ancora.
                await wait(300 * 2 ** attempt);
                for (let i = 0; i < 40 && live.state !== LK.ConnectionState.Connected; i += 1) await wait(250);
            } finally {
                waiting = false;
                live.off(LK.RoomEvent.Reconnected, mark);
            }
        }
    }

    const micTrack = () => room && room.localParticipant.getTrackPublication(LK.Track.Source.Microphone);

    /**
     * Un microfono solo. Se la linea cade due volte di fila LiveKit può rimetterne su uno mentre ne parte
     * un altro: il secondo resterebbe acceso anche dopo averlo spento.
     */
    function oneMic() {
        if (!room) return;
        const me = room.localParticipant;
        const mics = [...me.trackPublications.values()].filter((pub) => pub.source === LK.Track.Source.Microphone && pub.track);
        mics.slice(0, -1).forEach((pub) => me.unpublishTrack(pub.track));
        const last = mics[mics.length - 1];
        if (last && !state.mic && !state.micBusy && !state.opening && !last.isMuted) last.track.mute();
    }

    /** Acceso ma non parte niente (succede dopo certe cadute di linea): lo si rimette su da capo. */
    const flow = { sent: -1, still: 0 };
    async function checkMic() {
        const live = room;
        if (!live || state.phase !== 'live' || !state.mic || state.micBusy || state.opening || live.state !== LK.ConnectionState.Connected) {
            flow.still = 0;
            return;
        }
        const pub = micTrack();
        let sent = 0;
        try {
            // Anche in silenzio parte qualche pacchetto al secondo.
            if (pub && pub.track && pub.track.sender) (await pub.track.sender.getStats()).forEach((row) => row.type === 'outbound-rtp' && (sent += row.packetsSent || 0));
        } catch (_) {
            return;
        }
        flow.still = sent && sent !== flow.sent ? 0 : flow.still + 1;
        flow.sent = sent;
        if (flow.still < 2 || room !== live || !state.mic || state.micBusy) return;
        flow.still = 0;
        if (pub && pub.track) await live.localParticipant.unpublishTrack(pub.track);
        if (room !== live || !state.mic || state.micBusy) return;
        setMic(true, true);
    }
    setInterval(checkMic, 4000);

    function micProblem(error) {
        const name = error && error.name;
        const key = name === 'NotAllowedError' || name === 'SecurityError' ? 'vw_note_blocked'
            : (name === 'NotFoundError' || name === 'OverconstrainedError' ? 'vw_note_missing' : 'vw_note_busy');
        if (name === 'OverconstrainedError') {
            prefs.in = ''; // il microfono scelto non c'è più
            savePrefs();
        }
        note('mic', {
            icon: 'fa-solid fa-microphone-slash',
            text: t(key),
            label: key === 'vw_note_blocked' ? t('vw_note_unlock') : '',
            onClick: () => K.dialog({ title: t('vw_unlock_title'), body: t('vw_unlock_text') })
        });
    }

    /** `again`: rimetterlo su, anche se risulta già acceso. */
    async function setMic(on, again) {
        if (!room || state.phase === 'over') return;
        if (on && state.deaf) { // riaccendere il microfono riaccende anche le cuffie
            state.deaf = false;
            applyDeaf();
        }
        state.wish = on; // detto mentre il microfono sta ancora cambiando: vale appena ha finito
        if (state.micBusy || (on === state.mic && !again)) return;
        state.micBusy = true;
        let ok = false;
        try {
            const live = room;
            const pub = micTrack();
            if (on && !(pub && pub.track)) await publish(live, await LK.createLocalAudioTrack(capture()), turn);
            else await live.localParticipant.setMicrophoneEnabled(on);
            if (room !== live) return;
            state.mic = on;
            ok = true;
            note('mic', null);
            if (on) note('staff', null);
        } catch (error) {
            state.mic = false;
            micProblem(error);
        } finally {
            state.micBusy = false;
        }
        oneMic();
        paintFoot();
        paintPeople();
        tell();
        // «Premi per parlare»: il tasto può essere stato lasciato mentre il microfono partiva.
        if (prefs.ptt && state.mic !== held) setMic(held);
        else if (!prefs.ptt && ok && state.wish !== state.mic) setMic(state.wish);
    }

    let held = false;
    const hold = (on) => {
        if (held === on) return;
        held = on;
        setMic(on);
    };
    micBtn.addEventListener('click', () => {
        if (!prefs.ptt && !state.opening) setMic(!state.mic);
    });
    micBtn.addEventListener('pointerdown', (event) => {
        if (!prefs.ptt) return;
        event.preventDefault();
        micBtn.setPointerCapture(event.pointerId);
        hold(true);
    });
    ['pointerup', 'pointercancel', 'lostpointercapture'].forEach((name) => micBtn.addEventListener(name, () => prefs.ptt && hold(false)));
    micBtn.addEventListener('contextmenu', (event) => event.preventDefault());
    const typing = (event) => event.target.closest && event.target.closest('input, textarea, .ck-dialog, .ck-menu');
    window.addEventListener('keydown', (event) => {
        if (prefs.ptt && event.code === 'Space' && !typing(event)) {
            event.preventDefault();
            if (!event.repeat) hold(true);
        }
    });
    window.addEventListener('keyup', (event) => {
        if (prefs.ptt && event.code === 'Space') hold(false);
    });
    window.addEventListener('blur', () => prefs.ptt && hold(false));

    // M microfono, D cuffie, F schermo intero.
    window.addEventListener('keydown', (event) => {
        if (DOCK || event.repeat || event.ctrlKey || event.metaKey || event.altKey || typing(event) || document.querySelector('.ck-dialog, .ck-menu') || !room || state.settings) return;
        const key = event.key.toLowerCase();
        if (key === 'm' && !prefs.ptt && !state.opening) setMic(!state.mic);
        else if (key === 'd') setDeaf(!state.deaf);
        else if (key === 'f') (document.fullscreenElement ? document.exitFullscreen() : document.documentElement.requestFullscreen()).catch(() => {});
    });

    // ── Suoni ──────────────────────────────────────────────────────────────

    /** Note brevi, disegnate dal browser: [[frequenza, inizio, durata], ...]. */
    function play(notesList, volume) {
        try {
            audio();
            notesList.forEach(([frequency, start, length]) => {
                const osc = ctx.createOscillator();
                const gain = ctx.createGain();
                const at = ctx.currentTime + start;
                osc.frequency.value = frequency;
                gain.gain.setValueAtTime(0, at);
                gain.gain.linearRampToValueAtTime(volume, at + 0.02);
                gain.gain.setValueAtTime(volume, at + Math.max(0.03, length - 0.05));
                gain.gain.linearRampToValueAtTime(0, at + length);
                osc.connect(gain).connect(ctx.destination);
                osc.start(at);
                osc.stop(at + length + 0.02);
            });
        } catch (_) {
            /* il browser non lascia suonare: la chiamata va avanti lo stesso */
        }
    }
    const beepIn = () => play([[520, 0, 0.09], [780, 0.1, 0.12]], 0.05);
    const beepOut = () => play([[520, 0, 0.09], [390, 0.1, 0.12]], 0.05);
    let tone = null;
    function ringTone(on) {
        clearInterval(tone);
        tone = null;
        if (on) {
            const ring = () => play([[425, 0, 1]], 0.045);
            ring();
            tone = setInterval(ring, 4000);
        }
    }

    // ── Entrare ────────────────────────────────────────────────────────────

    let ringTimer = null;

    async function enter() {
        const mine = ++turn;
        const before = claim(); // la chiamata che si sta riprendendo da un'altra pagina, se c'è
        state.phase = 'start';
        state.leaving = false;
        state.mic = false;
        state.since = 0;
        state.want = before ? !!before.mic : !isGlobal;
        state.opening = true;
        state.resumed = before;
        state.deaf = !!(before && before.deaf);
        state.micBack = !!(before && before.micBack);
        state.view = 'grid';
        state.bye = false;
        if (before) state.call = Number(before.call) || state.call;
        notes.clear();
        faces.clear();
        seats.clear();
        note('line', null);
        tell();
        K.clear(ui.body);
        paintSub();
        paintFoot();
        paintPeople();

        if (!LK || !LK.isBrowserSupported()) return over(t('vw_old'));

        // Il permesso del microfono si chiede subito, mentre ci si collega. Nella voce globale
        // si entra a microfono spento: lì lo chiede il primo clic sul microfono. Chi riprende la
        // chiamata lo ritrova com'era.
        const wantMic = state.want || !!(before && before.had && prefs.ptt);
        const track = wantMic ? LK.createLocalAudioTrack(capture()).catch((error) => error) : null;
        const dropTrack = () => track && track.then((value) => value.stop && value.stop());

        let pass;
        try {
            pass = await K.api('/api/voice/call.php', { body: { action: 'enter', kind: C.kind, id: C.id, call: state.call } });
        } catch (error) {
            dropTrack();
            if (mine !== turn) return;
            const gone = error.status === 410;
            state.call = gone ? 0 : state.call;
            return over(error.message, gone && isPrivate ? 'vw_again' : ([0, 409, 500, 502, 503].includes(error.status) ? 'vw_retry' : ''));
        }
        if (mine !== turn) return dropTrack();

        state.call = Number(pass.call.id) || 0;
        state.hidden = new Set((pass.hidden || []).map(Number));
        if (isPrivate && !DOCK) {
            // Ricaricare la pagina riporta in questa chiamata, non ne fa partire un'altra.
            history.replaceState(null, '', '?c=' + C.id + '&k=' + state.call);
        }

        const live = room = new LK.Room({
            audioCaptureDefaults: capture(),
            audioOutput: prefs.out ? { deviceId: prefs.out } : undefined,
            // 32 kbit bastano per la voce. Con tante persone la copia di riserva (red) raddoppierebbe
            // quello che esce dal server: nella voce globale si lascia stare.
            publishDefaults: { audioPreset: { maxBitrate: 32000 }, dtx: true, red: !isGlobal },
            // Chiudere la pagina non è riattaccare: se ne occupa «pagehide», qui sotto.
            disconnectOnPageLeave: false,
            // Due connessioni, una per parlare e una per ascoltare: con una sola, chi accende il microfono
            // mentre entra un'altra persona a volte resta muto.
            singlePeerConnection: false
        });
        listen(live, mine);

        try {
            await live.connect(pass.url, pass.token);
        } catch (_) {
            dropTrack();
            if (mine === turn && !state.leaving) over(t('vw_down'), 'vw_retry');
            return;
        }
        if (mine !== turn || state.leaving) {
            dropTrack();
            return live.disconnect();
        }

        const skew = Date.now() - Number(pass.call.now || 0) * 1000;
        const began = Number(pass.call.since) * 1000 + skew;
        const waiting = isPrivate && pass.call.status === 'ringing' && !live.remoteParticipants.size;
        if (waiting) {
            state.phase = 'ringing';
            const left = before && before.until ? before.until - Date.now() : Number(pass.call.ring || 45) * 1000;
            state.until = Date.now() + Math.max(1000, left);
            ringTone(true);
            ringTimer = setTimeout(() => {
                if (state.phase === 'ringing') over(t('vw_no_answer'), 'vw_again');
            }, Math.max(1000, left));
        } else {
            state.phase = 'live';
            state.since = Number(pass.call.since) ? Math.min(Date.now(), began) : Date.now();
        }
        applyHidden();
        paintSub();
        paintFoot();
        paintPeople();
        tell();
        ui.min.hidden = !canMove;
        cancelAnimationFrame(hearing);
        if (!DOCK) hear();

        if (state.bye) return hangUp();

        if (!track) {
            state.opening = false;
            if (state.want) setMic(true);
            return;
        }
        const ready = await track;
        if (mine !== turn || state.phase === 'over') return ready.stop && ready.stop();
        if (!ready.stop) {
            state.opening = false;
            micProblem(ready);
            return tell();
        }
        try {
            await publish(live, ready, mine);
            if (mine !== turn) return ready.stop();
            state.mic = true;
            state.opening = false;
            if (prefs.ptt || !state.want) await setMic(false);
        } catch (error) {
            ready.stop();
            if (mine !== turn) return;
            micProblem(error);
        }
        state.opening = false;
        paintFoot();
        paintPeople();
        tell();
    }

    /** Fra due persone che si sono bloccate l'audio non passa in nessuna delle due direzioni. */
    function applyHidden() {
        if (!room || !state.hidden.size) return;
        room.localParticipant.setTrackSubscriptionPermissions(false, [...room.remoteParticipants.values()]
            .filter((p) => !state.hidden.has(uid(p))).map((p) => ({ participantIdentity: p.identity, allowAll: true })));
        room.remoteParticipants.forEach((p) => {
            if (state.hidden.has(uid(p))) p.trackPublications.forEach((pub) => pub.setSubscribed(false));
        });
    }

    function hush(which) {
        [...ui.sounds.children].filter(which).forEach((el) => {
            el.srcObject = null;
            el.remove();
        });
    }

    function listen(live, mine) {
        const E = LK.RoomEvent;
        const on = (event, fn) => live.on(event, (...args) => {
            if (mine === turn) fn(...args);
        });

        on(E.ParticipantConnected, (p) => {
            applyHidden();
            if (state.phase === 'ringing') {
                clearTimeout(ringTimer);
                ringTone(false);
                state.phase = 'live';
                state.since = Date.now();
                paintFoot();
            }
            const back = leaving.get(p.identity);
            clearTimeout(back);
            leaving.delete(p.identity);
            away.delete(p.identity);
            if (back) {
                calm.set(p.identity, Date.now() + 1500);
                setTimeout(() => mine === turn && paintPeople(), 1600);
            }
            if (!back && !isGlobal && !state.hidden.has(uid(p))) beepIn();
            paintPeople();
            tell();
        });
        on(E.ParticipantDisconnected, (p, reason) => {
            hush((el) => el.dataset.sid === p.sid);
            // Un'altra sua pagina ha preso il posto di questa: sta rientrando, gli si dà più tempo.
            const moving = reason === LK.DisconnectReason.DUPLICATE_IDENTITY || reason === LK.DisconnectReason.SIGNAL_CLOSE;
            if (isPrivate) {
                // Ha chiuso: il sito cancella la stanza e lo dice «Disconnected». Se invece ha solo
                // perso la linea, o cambiato pagina, qui torna entro pochi secondi.
                const grace = moving ? 9000 : 5000;
                clearTimeout(leaving.get(p.identity));
                away.set(p.identity, p);
                leaving.set(p.identity, setTimeout(() => {
                    leaving.delete(p.identity);
                    if (mine === turn) paintPeople();
                }, grace));
                setTimeout(() => {
                    if (mine === turn && state.phase === 'live' && !live.remoteParticipants.size) over(t('vw_ended'), 'vw_again', true);
                }, grace);
                return;
            }
            // Chi passa da una pagina all'altra esce e rientra subito: si aspetta un attimo prima di dirlo.
            clearTimeout(leaving.get(p.identity));
            away.set(p.identity, p);
            leaving.set(p.identity, setTimeout(() => {
                if (mine !== turn) return;
                leaving.delete(p.identity);
                seats.delete(p.identity);
                if (!isGlobal && !state.hidden.has(uid(p))) beepOut();
                paintPeople();
                tell();
            }, moving ? 8000 : 1200));
        });
        on(E.TrackPublished, (pub, p) => {
            if (state.hidden.has(uid(p))) pub.setSubscribed(false);
        });
        on(E.TrackSubscribed, (track, pub, p) => {
            if (track.kind !== 'audio') return;
            // Un suono solo a testa: chi rientra da un'altra pagina ne porta uno nuovo, quello vecchio è muto.
            hush((el) => el.dataset.who === p.identity);
            const sound = track.attach();
            sound.dataset.who = p.identity;
            sound.muted = state.deaf;
            sound.dataset.sid = p.sid; // chi si ricollega ha la stessa identità ma un sid nuovo
            ui.sounds.append(sound);
            const volume = prefs.vol[uid(p)];
            if (volume !== undefined) p.setVolume(volume);
            paintPeople();
        });
        on(E.TrackUnsubscribed, (track) => {
            track.detach().forEach((el) => el.remove());
            paintPeople();
        });
        on(E.TrackMuted, (pub, p) => {
            if (p === live.localParticipant && state.mic && !state.micBusy) {
                state.mic = false;
                note('staff', { icon: 'fa-solid fa-microphone-slash', text: t('vw_note_staff') });
                paintFoot();
                tell();
            }
            paintPeople();
        });
        [E.TrackUnmuted, E.TrackUnpublished].forEach((event) => on(event, paintPeople));
        on(E.LocalTrackPublished, () => setTimeout(oneMic, 0));

        const line = () => note('line', { icon: 'fa-solid fa-rotate', text: t('vw_note_reconnect') });
        on(E.Reconnecting, line);
        on(E.SignalReconnecting, line);
        on(E.Reconnected, () => {
            note('line', null);
            paintPeople();
            // Il microfono deve essere tornato insieme alla linea.
            setTimeout(() => {
                const pub = micTrack();
                if (mine !== turn || !state.mic || state.micBusy || (pub && pub.track)) return;
                setMic(true, true);
            }, 2500);
        });
        on(E.AudioPlaybackStatusChanged, () => note('sound', live.canPlaybackAudio ? null : {
            icon: 'fa-solid fa-volume-xmark', text: t(DOCK ? 'vw_note_sound_dock' : 'vw_note_sound'), label: t('vw_note_sound_on'), onClick: soundOn
        }));
        on(E.Disconnected, (reason) => {
            // In entrata non è una linea caduta: ci pensa chi aspetta connect(), con «Voce non disponibile».
            if (state.phase !== 'over' && state.phase !== 'start' && !state.leaving) dropped(reason);
        });
    }

    /** Chiusa da fuori: perché? */
    async function dropped(reason) {
        const R = LK.DisconnectReason;
        // L'ha ripresa un'altra pagina di questo browser: qui si sparisce in silenzio.
        if (!owned) return quit();
        if (reason === R.DUPLICATE_IDENTITY) return over(t('vw_elsewhere'));
        if (reason === R.PARTICIPANT_REMOVED) return over(t('vw_removed'), 'vw_back');
        if (reason === R.ROOM_DELETED || reason === R.ROOM_CLOSED) {
            if (isGlobal) return over(t('vw_closed'));
            if (!isPrivate) return over(t('vw_ended'), '', true);
            const waiting = state.phase === 'ringing';
            const id = state.call;
            if (DOCK && waiting) ringTone(false); // senza schermata si dice solo com'è finita
            else over(t('vw_ended'), 'vw_again', !waiting);
            if (waiting) {
                try {
                    const data = await K.api('/api/voice/call.php', { body: { action: 'state', call: id } });
                    over(t(data.call.status === 'declined' ? 'vw_declined' : 'vw_no_answer'), 'vw_again');
                } catch (_) {
                    if (DOCK) over(t('vw_ended'), 'vw_again');
                }
            }
            return;
        }
        over(t('vw_lost'), 'vw_back');
    }

    // ── Uscire ─────────────────────────────────────────────────────────────

    function stop() {
        state.leaving = true;
        turn += 1;
        clearTimeout(ringTimer);
        ringTone(false);
        closeMeter();
        cancelAnimationFrame(hearing);
        [...ears.keys()].forEach(deafen);
        leaving.forEach((timer) => clearTimeout(timer));
        leaving.clear();
        away.clear();
        ui.min.hidden = true;
        const old = room;
        room = null;
        if (old) old.disconnect();
        ui.sounds.replaceChildren();
    }

    let closing = null;

    /** Schermata finale. `auto`: si chiude da sola dopo qualche secondo. */
    function over(message, action, auto) {
        const lasted = state.phase === 'live' && isPrivate ? elapsed() : 0;
        if (state.phase !== 'over') {
            stop();
            if (auto) beepOut();
        }
        state.phase = 'over';
        state.settings = false;
        if (DOCK) {
            const ending = auto ? null : { text: message, label: action ? t(action) : '', call: action === 'vw_again' ? 0 : state.call };
            tell(ending);
            return gone(ending);
        }
        note('line', null);
        ui.title.textContent = C.title || 'Cripsum™';
        paintSub();
        if (lasted) ui.sub.textContent = clock(lasted);
        paintFoot();
        ui.body.className = 'vw__over';
        const back = action && action !== 'vw_again' ? state.call : 0;
        ui.body.replaceChildren(h('p', null, message), h('div', null,
            action ? h('button', {
                type: 'button', class: 'vw__btn is-main is-big', onClick: () => {
                    clearTimeout(closing);
                    state.call = back;
                    ui.body.className = 'vw__people';
                    enter();
                }
            }, action === 'vw_again' ? icon('fa-solid fa-phone') : null, t(action)) : null,
            h('button', { type: 'button', class: 'vw__btn is-big', onClick: closeWindow }, t('close'))));
        tell();
        unlock();
        clearTimeout(closing);
        if (auto) closing = setTimeout(closeWindow, 5000);
    }

    /** Una finestra aperta dal sito si può chiudere; una pagina aperta a mano no, e allora torna alla chat. */
    function closeWindow() {
        window.close();
        setTimeout(() => {
            window.location.href = C.back || '/';
        }, 250);
    }

    function hangUp() {
        stop();
        state.phase = 'over';
        tell();
        if (DOCK) return gone();
        K.clear(ui.body);
        K.clear(ui.foot);
        ui.sub.textContent = t('vw_ended');
        // Un attimo perché il saluto a LiveKit parta prima che la finestra sparisca.
        setTimeout(closeWindow, 200);
    }

    /** Via la finestra, la chiamata resta: la riprende la pagina che c'è sotto. Se non ce n'è, si torna alla chat qui. */
    function minimise() {
        state.moving = true;
        if (heirs) window.close();
        setTimeout(() => {
            window.location.href = C.back || '/';
        }, heirs ? 250 : 0);
    }

    /** La chiamata è passata a un'altra pagina di questo browser: qui finisce senza dirlo a nessuno. */
    function quit() {
        if (state.phase === 'over') return;
        stop();
        state.phase = 'over';
        if (DOCK) return gone();
        window.close();
        setTimeout(() => over(t('vw_moved')), 250);
    }

    // ── Una persona: volume, segnala, strumenti dello staff ────────────────

    const participantOf = (id) => room && [...room.remoteParticipants.values()].find((p) => uid(p) === id);

    function setVolume(id, value) {
        if (value === 1) delete prefs.vol[id];
        else prefs.vol[id] = value;
        savePrefs();
        const participant = participantOf(id);
        if (participant) participant.setVolume(value);
        paintPeople();
    }

    function openPerson(id, anchor) {
        const participant = participantOf(id);
        if (!participant) return;
        const who = person(participant);
        const volume = prefs.vol[id] === undefined ? 1 : prefs.vol[id];
        const range = h('input', { type: 'range', min: '0', max: '100', step: '1', 'aria-label': t('vw_volume', { name: who.name }) });
        range.value = String(Math.round(volume * 100));
        range.style.setProperty('--v', range.value + '%');
        range.addEventListener('input', () => {
            range.style.setProperty('--v', range.value + '%');
            setVolume(id, Number(range.value) / 100);
        });

        const staff = isGlobal && C.me.staff;
        K.menu(anchor, [
            { node: h('div', { class: 'vm__volume' }, icon('fa-solid fa-volume-high'), range) },
            { label: t(volume === 0 ? 'vw_unsilence' : 'vw_silence'), icon: 'fa-solid ' + (volume === 0 ? 'fa-volume-high' : 'fa-volume-xmark'), onSelect: () => setVolume(id, volume === 0 ? 1 : 0) },
            who.username ? { label: t('vw_profile'), icon: 'fa-regular fa-user', onSelect: () => window.open('/u/' + encodeURIComponent(who.username), '_blank', 'noopener') } : null,
            { label: t('vw_report'), icon: 'fa-regular fa-flag', onSelect: () => report(who) },
            staff ? { divider: true } : null,
            staff ? { label: t('vw_staff_mute'), icon: 'fa-solid fa-microphone-slash', disabled: !participant.isMicrophoneEnabled, onSelect: () => moderate({ action: 'voice_mute', user_id: id }, t('vw_done_mute', { name: who.name })) } : null,
            staff ? { label: t('vw_staff_kick'), icon: 'fa-solid fa-arrow-right-from-bracket', danger: true, onSelect: () => moderate({ action: 'voice_kick', user_id: id }, t('vw_staff_kick_done', { name: who.name })) } : null,
            staff ? { label: t('vw_staff_timeout'), icon: 'fa-regular fa-clock', danger: true, onSelect: () => openTimeout(id, who, anchor) } : null
        ], { header: who.name, sheet: touch });
    }

    function openTimeout(id, who, anchor) {
        K.menu(anchor, [10, 60, 1440].map((minutes) => ({
            label: t('vw_t' + minutes), icon: 'fa-regular fa-clock',
            onSelect: () => moderate({ action: 'timeout', user_id: id, minutes, reason: '' }, t('vw_staff_timeout_done', { name: who.name }))
        })), { header: t('vw_staff_timeout') + ', ' + who.name, sheet: touch });
    }

    async function moderate(body, done) {
        try {
            await K.api('/api/chat/moderate.php', { body });
            K.toast(done);
        } catch (error) {
            K.toast(error.message, 'error');
        }
    }

    async function report(who) {
        const text = await K.prompt({ title: t('vw_report_title', { name: who.name }), label: t('vw_report_what'), multiline: true, maxLength: 400, confirmLabel: t('vw_report_send') });
        if (!text) return;
        try {
            // Le stesse segnalazioni dei profili: lo staff le trova già nel pannello.
            await K.api('/api/report_profile.php', { body: { reported_user_id: who.id, reason: 'other', detail: (isGlobal ? 'Voce globale: ' : 'In chiamata: ') + text } });
            K.toast(t('vw_report_done'));
        } catch (error) {
            K.toast(error.message, 'error');
        }
    }

    // ── Audio: microfono, uscita, livello ──────────────────────────────────

    let meter = null;

    function closeMeter() {
        if (!meter) return;
        cancelAnimationFrame(meter.frame);
        meter.stream.getTracks().forEach((track) => track.stop());
        meter.context.close().catch(() => {});
        meter = null;
    }

    async function openMeter(bars) {
        closeMeter();
        try {
            const stream = await navigator.mediaDevices.getUserMedia({ audio: Object.assign(capture(), { deviceId: prefs.in ? { exact: prefs.in } : undefined }) });
            if (!state.settings) return stream.getTracks().forEach((track) => track.stop());
            const context = new AudioContext();
            const analyser = context.createAnalyser();
            analyser.fftSize = 512;
            context.createMediaStreamSource(stream).connect(analyser);
            const data = new Float32Array(analyser.fftSize);
            meter = { stream, context, frame: 0 };
            let shown = 0;
            const tick = () => {
                if (!meter || meter.context !== context) return;
                analyser.getFloatTimeDomainData(data);
                let sum = 0;
                for (let i = 0; i < data.length; i += 1) sum += data[i] * data[i];
                const db = 20 * Math.log10(Math.sqrt(sum / data.length) + 1e-6);
                shown = Math.max(shown - 0.02, Math.min(1, Math.max(0, (db + 60) / 50)));
                bars.forEach((bar, i) => bar.classList.toggle('is-on', i < Math.round(shown * bars.length)));
                meter.frame = requestAnimationFrame(tick);
            };
            tick();
        } catch (error) {
            micProblem(error);
        }
    }

    async function devices(kind) {
        try {
            return (await navigator.mediaDevices.enumerateDevices()).filter((d) => d.kind === kind && d.deviceId && d.deviceId !== 'default' && d.deviceId !== 'communications' && d.label);
        } catch (_) {
            return [];
        }
    }

    const canPickOut = !!(LK && LK.supportsAudioOutputSelection && LK.supportsAudioOutputSelection());
    const useOut = (id) => room && room.switchActiveDevice('audiooutput', id || 'default');
    const useMic = async () => {
        const pub = micTrack();
        if (pub && pub.track) await pub.track.restartTrack(capture());
    };

    /** La tendina accanto al microfono: si cambia dispositivo senza aprire le impostazioni. */
    async function pickDevices(anchor) {
        const [ins, outs] = await Promise.all([devices('audioinput'), canPickOut ? devices('audiooutput') : []]);
        const group = (label, list, key, apply) => [
            { node: h('div', { class: 'vm__label' }, label) },
            ...[{ deviceId: '', label: t('vw_default') }, ...list].map((d) => ({
                label: d.label, icon: (prefs[key] || '') === d.deviceId ? 'fa-solid fa-check' : '',
                onSelect: async () => {
                    prefs[key] = d.deviceId;
                    savePrefs();
                    try {
                        await apply(d.deviceId);
                    } catch (error) {
                        micProblem(error);
                    }
                }
            }))
        ];
        K.menu(anchor, [...group(t('vw_mic'), ins, 'in', useMic), canPickOut ? { divider: true } : null, ...(canPickOut ? group(t('vw_out'), outs, 'out', useOut) : [])], { sheet: touch });
    }

    function openSettings() {
        if (state.phase === 'over') return;
        state.settings = true;
        note('mic', null);
        const bars = Array.from({ length: 18 }, () => h('i'));
        ui.title.textContent = t('vw_audio');
        ui.sub.textContent = '';

        const picker = (kind, key, apply) => {
            const text = h('span', null, t('vw_default'));
            const button = h('button', { type: 'button', class: 'vs__pick', 'aria-haspopup': 'menu' }, text, icon('fa-solid fa-chevron-down'));
            const paint = async () => {
                const found = (await devices(kind)).find((d) => d.deviceId === prefs[key]);
                text.textContent = found ? found.label : t('vw_default');
            };
            button.addEventListener('click', async () => {
                const list = await devices(kind);
                const choose = async (id) => {
                    prefs[key] = id;
                    savePrefs();
                    await paint();
                    try {
                        await apply(id);
                    } catch (error) {
                        micProblem(error);
                    }
                };
                K.menu(button, [{ deviceId: '', label: t('vw_default') }, ...list].map((d) => ({
                    label: d.label, icon: (prefs[key] || '') === d.deviceId ? 'fa-solid fa-check' : '', onSelect: () => choose(d.deviceId)
                })), { sheet: touch });
            });
            paint();
            return { button, paint };
        };

        const restart = async () => {
            await useMic();
            await openMeter(bars);
        };
        const mic = picker('audioinput', 'in', restart);
        const out = canPickOut ? picker('audiooutput', 'out', useOut) : null;
        const toggle = (key, label, apply) => {
            const box = h('input', { type: 'checkbox' });
            box.checked = !!prefs[key];
            box.addEventListener('change', async () => {
                prefs[key] = box.checked;
                savePrefs();
                try {
                    await apply();
                } catch (error) {
                    micProblem(error);
                }
            });
            return h('label', { class: 'ck-switch' }, h('span', null, label), box, h('i'));
        };

        ui.views.hidden = true;
        ui.body.className = 'vs';
        ui.body.replaceChildren(...[
            h('div', null, h('span', { class: 'vs__label' }, t('vw_mic')), mic.button),
            h('div', null, h('span', { class: 'vs__label' }, t('vw_level')), h('div', { class: 'vs__level', 'aria-hidden': 'true' }, bars)),
            out ? h('div', null, h('span', { class: 'vs__label' }, t('vw_out')), out.button) : null,
            toggle('noise', t('vw_noise'), restart),
            toggle('echo', t('vw_echo'), restart),
            toggle('ptt', t(touch ? 'vw_ptt_touch' : 'vw_ptt_label'), () => setMic(!prefs.ptt))
        ].filter(Boolean));
        ui.foot.replaceChildren(h('button', { type: 'button', class: 'vw__btn is-main is-big', onClick: closeSettings }, t('vw_done')));
        openMeter(bars).then(() => {
            mic.paint();
            if (out) out.paint();
        });
    }

    function closeSettings() {
        state.settings = false;
        closeMeter();
        ui.title.textContent = C.title;
        ui.body.className = 'vw__people';
        ui.body.replaceChildren();
        paintSub();
        paintFoot();
        paintPeople();
    }

    // ── Chi porta la chiamata ──────────────────────────────────────────────
    //
    // Una pagina sola per volta: questa finestra, o una pagina del sito che
    // tiene questo file in un riquadro invisibile. Se la passano con un
    // lucchetto del browser («cripsum.voce»): chi si chiude lo lascia, la prima
    // pagina in attesa lo prende e rientra con la stessa identità. LiveKit vede
    // il doppione, chiude quello vecchio, e per gli altri non è uscito nessuno.
    //
    // Com'è la chiamata sta in localStorage, sotto lo stesso nome: chi la porta
    // lo riscrive ogni pochi secondi, chi riattacca lo cancella. Un cookie dice
    // solo «c'è una chiamata, quale» ai profili, che stanno su bio.cripsum.com.

    const MARK = 'cripsum.voce';
    const ME = Math.random().toString(36).slice(2);
    const FRESH = 20000; // più vecchio di così, la chiamata è finita male e non si riprende
    const bus = 'BroadcastChannel' in window ? new BroadcastChannel(MARK) : null;
    const canMove = !!(bus && navigator.locks);
    let owned = false;   // la porto io
    let heirs = false;   // c'è una pagina pronta a riprenderla
    let release = null;  // apre il lucchetto

    /** La pagina che mi tiene dentro: su bio.cripsum.com è un altro sito e non sente `bus`, le si parla a mano. */
    const host = (() => {
        if (!DOCK || window.parent === window) return null;
        try {
            if (window.parent.location.origin === window.location.origin) return { origin: window.location.origin, far: false };
        } catch (_) {
            /* un altro sito: chi è lo dice la pagina di provenienza */
        }
        try {
            const from = new URL(document.referrer);
            return /(^|\.)cripsum\.com$/.test(from.hostname) ? { origin: from.origin, far: true } : null;
        } catch (_) {
            return null;
        }
    })();
    const up = (data) => host && window.parent.postMessage({ voce: data }, host.origin);

    function read() {
        try {
            const record = JSON.parse(localStorage.getItem(MARK) || 'null');
            return record && record.by ? record : null;
        } catch (_) {
            return null;
        }
    }
    const fresh = () => {
        const record = read();
        return record && record.me === C.me.id && Date.now() - record.at < FRESH ? record : null;
    };
    const mineIs = (r) => r.kind === C.kind && Number(r.id) === Number(C.id) && (!isPrivate || !Number(C.call) || Number(r.call) === Number(C.call) || Number(r.call) === state.call);

    function write(record) {
        try {
            if (record) localStorage.setItem(MARK, JSON.stringify(record));
            else localStorage.removeItem(MARK);
        } catch (_) {
            /* senza memoria la barra compare solo nelle pagine già aperte */
        }
        const shared = /(^|\.)cripsum\.com$/.test(window.location.hostname) ? ';domain=.cripsum.com' : '';
        const what = record ? [record.kind, Number(record.id) || 0, Number(record.call) || 0].join('-') : '';
        document.cookie = 'cripsum_voce=' + what + ';path=/;max-age=' + (record ? 30 : 0) + ';samesite=lax' + shared + (window.location.protocol === 'https:' ? ';secure' : '');
    }

    const isOn = () => state.phase === 'ringing' || state.phase === 'live' || (state.phase === 'start' && !!state.resumed);

    function describe() {
        const pub = micTrack();
        const then = state.phase === 'start' ? state.resumed : null; // mentre ci si ricollega vale com'era
        const top = DOCK ? NOTE_ORDER.map((key) => notes.get(key)).find(Boolean) : null;
        return {
            t: 'state', by: ME, me: C.me.id, kind: C.kind, id: C.id, call: state.call, title: C.title, phase: then ? then.phase : state.phase, since: then ? then.since : (isGlobal ? 0 : state.since),
            until: then ? then.until : (state.phase === 'ringing' ? state.until : 0), mic: state.opening ? state.want : state.mic, ptt: !!prefs.ptt, had: !!(pub && pub.track), dock: DOCK, deaf: state.deaf, micBack: state.micBack,
            note: top ? top.text : '', mute: notes.has('sound'), face: isPrivate ? { id: C.peer.id, f: C.peer.c && C.peer.c.f } : null, img: C.avatar || ''
        };
    }

    /** Racconta la chiamata alle altre schede: loro mostrano la barra piccola. `ending`: com'è finita, se va detto. */
    function tell(ending) {
        if (!owned || (state.phase === 'start' && !state.resumed)) return;
        const data = isOn() ? describe() : Object.assign({ t: 'end', kind: C.kind, id: C.id }, ending || {});
        if (isOn()) {
            write(Object.assign({ at: Date.now() }, data));
        } else {
            const record = read();
            if (!record || record.by === ME) write(null);
            owned = false;
        }
        // Com'è finita lo dice solo la pagina che portava la chiamata (gone), non tutte le schede.
        if (bus) bus.postMessage(isOn() ? data : { t: 'end', kind: C.kind, id: C.id });
        up(data);
    }

    /** Da adesso la porto io. Restituisce la chiamata com'era, se la sto riprendendo. */
    function claim() {
        const record = fresh();
        const same = record && mineIs(record);
        owned = true;
        if (same) write(Object.assign({}, record, { by: ME, at: Date.now() }));
        else if (record) write(null);
        if (bus) bus.postMessage({ t: 'taken', by: ME, kind: C.kind, id: C.id });
        if (canMove && !DOCK && !release) {
            navigator.locks.request(MARK, { steal: true }, () => new Promise((done) => (release = done))).catch(() => (release = null));
        }
        return same ? record : null;
    }

    /** Un attimo dopo: le altre pagine devono già sapere che la chiamata è finita. */
    function unlock() {
        const open = release;
        release = null;
        if (open) setTimeout(open, 400);
    }

    let finished = null;
    /** Senza finestra: ho finito, la pagina può togliere il riquadro. */
    function gone(ending) {
        if (finished) finished();
        finished = null;
        if (host && !host.far) up(Object.assign({ t: 'gone', kind: C.kind, id: C.id }, ending || {}));
    }

    function command(data) {
        if (data.heir) heirs = true; // una pagina si è appena messa in fila: da adesso mi posso chiudere
        if (data.t === 'taken' && data.by !== ME) {
            if (state.phase === 'over') return;
            owned = false;
            if (data.kind !== C.kind || Number(data.id) !== Number(C.id) || state.phase === 'start') return quit();
            // La stessa chiamata: mi chiude LiveKit appena l'altra pagina è entrata. Se non ci riesce, faccio da solo.
            setTimeout(() => owned || quit(), 12000);
        } else if (!owned) {
            return;
        } else if (data.t === 'hi') tell();
        else if (data.t === 'mic') {
            if (!state.opening) return void setMic(!state.mic);
            state.want = !state.want;
            tell();
        } else if (data.t === 'hold') hold(prefs.ptt && !!data.on);
        else if (data.t === 'sound') soundOn();
        else if (data.t === 'leave' && state.phase !== 'over') {
            // Prima si rientra, poi si esce: LiveKit altrimenti terrebbe dentro ancora per un po' la connessione di prima.
            if (state.phase === 'start') state.bye = true;
            else hangUp();
        } else if (data.t === 'focus' && !DOCK) window.focus();
        else if (data.t === 'drop' && state.phase !== 'over') {
            // Qui sta per aprirsi un'altra chiamata: questa finisce, la finestra serve ancora.
            stop();
            state.phase = 'over';
            tell();
            if (DOCK) gone();
        }
    }
    if (bus) {
        bus.onmessage = (event) => {
            const data = event.data || {};
            command(data);
            if (host && host.far && (data.t === 'state' || data.t === 'end')) up(data);
        };
    }
    if (host && host.far) {
        window.addEventListener('message', (event) => {
            const data = event.source === window.parent && event.origin === host.origin && event.data && event.data.voce;
            if (!data) return;
            if (owned) command(data);
            else if (bus) bus.postMessage(data);
        });
    }

    async function beat() {
        if (owned && isOn()) {
            const record = read();
            if (record && record.by !== ME) command({ t: 'taken', by: record.by, kind: record.kind, id: record.id });
            else write(Object.assign({ at: Date.now() }, describe()));
        }
        if (canMove && !DOCK) heirs = ((await navigator.locks.query()).pending || []).some((lock) => lock.name === MARK);
    }
    setInterval(beat, 4000);
    if (canMove && !DOCK) [600, 1500, 2800].forEach((ms) => setTimeout(beat, ms));

    window.addEventListener('pagehide', () => {
        if (state.phase === 'over') return;
        if (canMove && (DOCK || heirs || state.moving)) {
            // Niente saluti a LiveKit: fra un momento rientra un'altra pagina al posto mio. Se non
            // arriva nessuno la connessione cade da sola dopo qualche secondo.
            const record = read();
            if (owned && record && record.by === ME) write(Object.assign({}, isOn() ? describe() : record, { at: Date.now() }));
            turn += 1;
            state.phase = 'over';
            return;
        }
        if (state.phase === 'start') return;
        state.phase = 'over';
        tell();
        if (room) room.disconnect();
    });
    window.addEventListener('pageshow', (event) => {
        if (event.persisted) window.location.reload();
    });
    // Cambia la finestra, o compare un avviso sopra: le card si rifanno la misura.
    if ('ResizeObserver' in window) new ResizeObserver(() => requestAnimationFrame(paintPeople)).observe(ui.body);
    else window.addEventListener('resize', paintPeople, { passive: true });
    window.addEventListener('pointerdown', () => ctx && audio(), { passive: true }); // l'audio era fermo in attesa di un gesto

    // ── Avvio ──────────────────────────────────────────────────────────────

    /** Su un profilo il lucchetto lo aspetta il riquadro: la pagina intorno è di un altro sito e non lo vede. */
    async function waitTurn() {
        for (;;) {
            let other = null;
            await navigator.locks.request(MARK, async () => {
                await wait(150);
                const record = fresh();
                if (record && !mineIs(record)) other = record;
                else if (record) await new Promise((done) => { finished = done; enter(); });
            }).catch(() => {});
            const record = other || fresh();
            if (!record) return up({ t: 'gone' });
            if (!mineIs(record)) {
                const key = record.kind === 'global' ? 'globale=1' : (record.kind === 'group' ? 'g=' + Number(record.id) : 'c=' + Number(record.id) + '&k=' + Number(record.call));
                return window.location.replace('?' + key + '&dock=1');
            }
        }
    }

    if (DOCK) {
        // Riprende solo una chiamata già cominciata in questo browser: aprire questo indirizzo dentro
        // a un'altra pagina non fa entrare nessuno in nessuna stanza.
        const record = canMove && host && C.me ? fresh() : null;
        if (C.error || !record || !mineIs(record)) {
            if (host) up({ t: 'gone', text: record && C.error ? C.error : '' });
        } else if (host.far) {
            bus.postMessage({ t: 'hi', heir: true });
            waitTurn();
        } else {
            enter();
        }
    } else if (C.error) {
        ui.title.textContent = C.title || 'Cripsum™';
        over(C.error);
    } else {
        enter();
    }
})();
