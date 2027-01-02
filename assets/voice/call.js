/**
 * Cripsum™ — la finestra della chiamata (includes/voice_page.php).
 *
 * Audio e video vanno dal browser al server della voce e viceversa, con la libreria di
 * LiveKit (vendor/livekit-client.umd.js): il sito dà solo il permesso per entrare
 * (api/voice/call.php). Webcam e schermo stanno in video.js, la pulizia del microfono in mic.js. Nessun controllo a tempo verso il sito: chi entra, chi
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
        vw_noise: { it: 'Riduzione dei rumori', en: 'Noise reduction' },
        vw_noise_off: { it: 'No', en: 'Off' },
        vw_noise_on: { it: 'Normale', en: 'Normal' },
        vw_noise_strong: { it: 'Forte', en: 'Strong' },
        vw_gate: { it: 'Soglia automatica', en: 'Automatic threshold' },
        vw_gate_level: { it: 'Soglia del microfono', en: 'Microphone threshold' },
        vw_line: { it: 'Connessione', en: 'Connection' },
        vw_line_ms: { it: 'Ritardo', en: 'Delay' },
        vw_line_lost: { it: 'Pacchetti persi', en: 'Lost packets' },
        vw_line_up: { it: 'In uscita', en: 'Sending' },
        vw_line_down: { it: 'In arrivo', en: 'Receiving' },
        vw_line_cpu: { it: 'frenato dal computer', en: 'held back by the computer' },
        vw_line_bandwidth: { it: 'frenato dalla linea', en: 'held back by the line' },
        vw_weak: { it: 'Linea debole', en: 'Weak line' },
        vw_leave_share: { it: 'Tornare al sito?', en: 'Back to the site?' },
        vw_leave_share_text: { it: 'La condivisione dello schermo si ferma. La voce continua.', en: 'Screen sharing stops. The voice goes on.' },
        vw_leave_share_go: { it: 'Ferma e torna', en: 'Stop and go back' },
        vw_staff_video: { it: 'Ferma webcam e schermo', en: 'Stop webcam and screen' },
        vw_staff_video_done: { it: '{name} non può mandare video per 10 minuti.', en: '{name} cannot send video for 10 minutes.' },
        vw_video_stopped: { it: 'Lo staff ha fermato webcam e schermo.', en: 'The staff stopped webcam and screen.' },
        vw_cues: { it: 'Suoni della chiamata', en: 'Call sounds' },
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
    const HELD = !!C.dock;         // la porta una pagina del sito, in un riquadro
    const BLIND = C.dock === 1;    // quel riquadro non si vede: c'è solo l'audio
    const INSIDE = C.dock === 2;   // è la schermata dentro a una chat (assets/voice/stage.js)

    // La pagina che mi tiene dentro, se è di questo sito (assets/voice/voice.js): dice se la chiamata
    // è nuova, e se adesso si vede.
    const page = (() => {
        try {
            return HELD && window.parent !== window ? window.parent.CripsumVoice.seat(window) : null;
        } catch (_) {
            return null; // un profilo, su bio.cripsum.com
        }
    })();

    // ── Preferenze (di questo dispositivo) ─────────────────────────────────

    const PREFS = 'cripsum.voice';
    const prefs = Object.assign({ in: '', out: '', noise: 'on', gate: null, echo: true, ptt: false, cues: true, open: true, vol: {}, volLive: {} }, (() => {
        try {
            return JSON.parse(localStorage.getItem(PREFS) || '{}');
        } catch (_) {
            return {};
        }
    })());
    if (!['off', 'on', 'strong'].includes(prefs.noise)) prefs.noise = prefs.noise === false ? 'off' : 'on'; // prima era un sì o no
    if (typeof prefs.gate !== 'number') prefs.gate = null;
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
        seen: !INSIDE || !!(page && page.seen()), // la schermata si vede: dentro a una chat può stare sotto ai messaggi
        asleep: INSIDE && !(page && page.seen()), // non si vede da un po': i video non si scaricano
        joined: 0,           // da quando ci sono io
        big: '',             // cosa è in grande: una persona, o lo schermo che mostra (chiave di tilesOf)
        auto: '',            // messo in grande da sé: uno schermo appena partito
        watch: new Map(),    // identità → se guardo la sua stream: solo dove ho scelto io
        hidden: new Set()    // chi ho bloccato, o mi ha bloccato
    };
    /** Qui non arriva nessun video. */
    const dark = () => BLIND || state.asleep;
    /** Qui adesso non guarda nessuno: quello che c'è da dire lo mostra la pagina. */
    const unseen = () => BLIND || !state.seen;
    let room = null;
    let ctx = null;          // AudioContext: suoni brevi e misura del volume
    let turn = 0;            // aumenta a ogni ingresso: le risposte di quello prima si buttano
    const faces = new Map(); // identità → pezzi già disegnati; gli schermi stanno sotto «identità:live»
    const shown = new Set(); // gli schermi già visti partire: in grande ci vanno da soli una volta
    const said = new Map();  // identità → quello che ha detto il suo browser: chi sta guardando, cuffie spente
    const seats = new Map(); // identità → da quando c'è
    const leaving = new Map(); // identità → uscita da confermare: può essere solo un cambio di pagina
    const away = new Map();    // identità → la persona com'era, finché l'uscita non è confermata
    const calm = new Map();    // identità → fino a quando non mostrarla a microfono spento: è appena rientrata
    // Webcam e schermo stanno solo dove c'è qualcosa da vedere: nel riquadro invisibile c'è la voce e basta.
    const video = !BLIND && LK && window.CallVideo ? window.CallVideo({
        room: () => room, touch, lang, prefs, savePrefs,
        changed: () => {
            paintFoot();
            paintPeople();
            tell();
        },
        volume: (id) => volumeFor(id, true), setVolume: (id, value) => setVolume(id, value, true), hush: (id) => hushLive(id), slide,
        watch: (identity, on) => watchLive(identity, on), menu: (identity, anchor) => openLive(identity, anchor)
    }) : null;

    // ── Impalcatura ────────────────────────────────────────────────────────

    const ui = {
        title: h('strong'),
        sub: h('span'),
        note: h('div', { class: 'vw__note', role: 'status', hidden: true }),
        views: h('span', { class: 'vw__views', hidden: true }),
        body: h('main', { class: 'vw__people' }),
        deck: h('div', { class: 'vw__deck' }),
        foot: h('footer', { class: 'vw__foot' }),
        sounds: h('div', { hidden: true }),
        min: h('button', { type: 'button', class: 'vw__min', title: t('vw_min'), 'aria-label': t('vw_min'), hidden: true, onClick: minimise }, icon('fa-solid fa-chevron-down'))
    };
    ui.title.textContent = C.title || t('vw_ended');
    const viewBtn = (view, key, name) => h('button', {
        type: 'button', class: 'vw__view', title: t(key), 'aria-label': t(key),
        onClick: () => setView(view)
    }, icon(name));
    const lineBtn = h('button', { type: 'button', class: 'vw__view vw__line', title: t('vw_line'), 'aria-label': t('vw_line'), 'aria-haspopup': 'menu', hidden: true, onClick: () => openLine(lineBtn) }, icon('fa-solid fa-signal'));
    const gridBtn = viewBtn('grid', 'vw_grid', 'fa-solid fa-table-cells-large');
    const bigBtn = viewBtn('big', 'vw_big', 'fa-regular fa-square');
    ui.views.append(gridBtn, bigBtn);
    root.append(h('header', { class: 'vw__head' }, h('div', null, ui.title, ui.sub), ui.views, lineBtn, ui.min), ui.note, ui.body, ui.foot, ui.sounds);

    const micIcon = icon('fa-solid fa-microphone-slash');
    const micBtn = h('button', { type: 'button', class: 'vk' }, micIcon);
    const pickBtn = h('button', { type: 'button', class: 'vk__pick', title: t('vw_pick'), 'aria-label': t('vw_pick'), 'aria-haspopup': 'menu', onClick: () => pickDevices(pickBtn) }, icon('fa-solid fa-chevron-up'));
    const camIcon = icon('fa-solid fa-video-slash');
    const camBtn = h('button', { type: 'button', class: 'vk', onClick: () => (video.camOn() ? video.stopCam() : video.askCam()) }, camIcon);
    const camPick = video ? h('button', { type: 'button', class: 'vk__pick', title: t('vw_cam_pick'), 'aria-label': t('vw_cam_pick'), 'aria-haspopup': 'menu', onClick: () => video.pickCam(camPick) }, icon('fa-solid fa-chevron-up')) : null;
    const shareBtn = h('button', { type: 'button', class: 'vk', onClick: () => video.shareButton(shareBtn) }, icon('fa-solid fa-display'));
    const micSet = touch ? micBtn : h('div', { class: 'vk2' }, micBtn, pickBtn);
    const camSet = touch || !camPick ? camBtn : h('div', { class: 'vk2' }, camBtn, camPick);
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
        if (HELD) tell(); // se qui non lo vede nessuno lo mostra la pagina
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

    const S = LK ? LK.Track.Source : {};
    const pubOf = (participant, source) => participant.getTrackPublication && participant.getTrackPublication(source);
    /** Sta mandando questo video? Il mio c'è quando c'è la traccia, quello degli altri quando l'hanno pubblicato. */
    const sends = (participant, source) => {
        const pub = pubOf(participant, source);
        return pub && !pub.isMuted && (participant !== room.localParticipant || pub.track) ? pub : null;
    };
    const liveKey = (participant) => participant.identity + ':live';
    const livePeople = () => visiblePeople().filter((p) => sends(p, S.ScreenShare));

    // Quali stream guardare. Una chiusa non si scarica: né il video né il suo audio. La scelta vale per
    // tutta la sua stream, anche se chi la manda cambia schermo; senza scelta decide «Apri le stream da sole».
    const watching = (p) => p === room.localParticipant || (state.watch.has(p.identity) ? state.watch.get(p.identity) : prefs.open);

    /** Serve questa traccia? La voce sempre; i video solo se si vedono, e fra le stream quelle aperte. */
    function wanted(pub, p) {
        if (state.hidden.has(uid(p))) return false;
        if (pub.source === S.Microphone) return true;
        const sound = pub.source === S.ScreenShareAudio;
        // Dietro ai messaggi della chat il suono di una stream che si stava guardando continua.
        if (dark() && !(INSIDE && sound && pub.track)) return false;
        return !(sound || pub.source === S.ScreenShare) || watching(p);
    }

    /** Si scarica solo quello che si sente o si vede. Senza `who`: di tutti. */
    function choose(who) {
        if (!room) return;
        (who ? [who] : [...room.remoteParticipants.values()]).forEach((p) => p.trackPublications.forEach((pub) => {
            const on = wanted(pub, p);
            if (pub.isDesired !== on) pub.setSubscribed(on);
        }));
    }

    /** Chiude una stream, o torna a guardarla: in grande. */
    function watchLive(identity, on) {
        const p = room && room.remoteParticipants.get(identity);
        if (!p) return;
        const key = liveKey(p);
        if (!on && faces.has(key)) faces.get(key).freeze();
        state.watch.set(identity, on);
        choose(p);
        if (on) {
            state.view = 'big';
            state.big = key;
            state.auto = '';
        }
        paintPeople();
        tell();
    }

    /** I riquadri, in ordine: prima gli schermi, poi le persone. */
    const tilesOf = (people) => [
        ...people.filter((p) => sends(p, S.ScreenShare)).map((p) => ({ key: liveKey(p), p, live: true })),
        ...people.map((p) => ({ key: p.identity, p, live: false }))
    ];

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
            // Affiancate stanno meglio che in colonna, anche se vengono un filo più piccole.
            if (hh > 0 && area > best.area * (rows === 1 && !narrow ? 0.88 : 1)) best = { area, cols, w, h: hh };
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
        const [w, hh, rows] = [Math.floor(best.w), Math.floor(best.h), Math.ceil(n / best.cols)];
        const tall = rows * hh + gap * (rows - 1);
        const spots = Array.from({ length: n }, (_, i) => {
            const row = Math.floor(i / best.cols);
            const inRow = Math.min(best.cols, n - row * best.cols);
            const mine = rest && i >= n - rest ? wide : w;
            const free = (best.scroll ? W - (touch ? 0 : 12) : W) - inRow * mine - gap * (inRow - 1);
            return { x: Math.round(free / 2) + (i % best.cols) * (mine + gap), y: Math.max(0, Math.round((H - tall) / 2)) + row * (hh + gap), w: mine, h: hh };
        });
        return { spots, tall };
    }

    const liveBar = () => (slim.matches ? 46 : 54); // la barra sotto al video di uno schermo (call.css, video.js)

    /**
     * Quante colonne di lato, e quanto larghe. Su uno schermo grande si prendono lo spazio che al
     * video non serve: in altezza è già al massimo, e ai lati resterebbero due bande nere.
     */
    function sideCols(n, W, H, live) {
        const least = W < 860 ? 184 : 232;
        if (W < 1100) return { cols: 1, w: least };
        const spare = live ? W - 14 - Math.round((H - liveBar()) * 16 / 9) : 0;
        const space = Math.min(Math.max(least, W * 0.16, spare), W * 0.34);
        let best = { cols: 1, w: 0 };
        for (let cols = 1; cols <= Math.min(3, n); cols += 1) {
            const rows = Math.ceil(n / cols);
            const w = Math.floor(Math.min(560, (space - 12 * (cols - 1)) / cols, (H - 12 * (rows - 1)) / rows * 16 / 9));
            if (w > best.w) best = { cols, w };
        }
        return best.w < 184 ? { cols: 1, w: least } : best; // non ci stanno tutte: scorrono
    }

    /** Una in grande e le altre di lato; con poco spazio sotto, a due a due. Scorrono loro, la grande resta ferma. */
    function sideFor(n, W, H, live) {
        const narrow = slim.matches;
        const gap = narrow ? 10 : 12;
        const { cols, w } = narrow ? { cols: 2, w: Math.floor((W - 10) / 2) } : sideCols(n, W, H, live);
        const wide = cols * w + gap * (cols - 1);
        const big = narrow
            ? { x: 0, y: 0, w: W, h: Math.round(Math.min(W * 9 / 16 + (live ? liveBar() : 0), H * 0.55)) }
            : { x: 0, y: 0, w: W - wide - 14, h: H };
        const hh = Math.round(narrow ? w * 0.72 : w * 9 / 16);
        const rows = Math.ceil(n / cols);
        const tall = rows * hh + gap * (rows - 1);
        const top = narrow ? big.h + gap : Math.max(0, Math.round((H - tall) / 2));
        const rest = narrow ? 0 : n % cols; // di lato l'ultima riga, se non è piena, sta in mezzo
        const spots = Array.from({ length: n }, (_, i) => ({
            x: (narrow ? 0 : W - wide) + (i % cols) * (w + gap) + (rest && i >= n - rest ? Math.round((cols - rest) * (w + gap) / 2) : 0),
            y: top + Math.floor(i / cols) * (hh + gap), w, h: hh
        }));
        return { big, spots, tall: top + tall };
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
    function nameOf(who, className) {
        const cosm = (Cosm && who.cosm) || {};
        const name = h('span', { class: className });
        if (cosm.n) name.innerHTML = Cosm.name(who.name, cosm.n, { lite: true });
        else name.textContent = who.name;
        return name;
    }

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
        const weak = h('i', { class: 'vp__weak fa-solid fa-signal', title: t('vw_weak'), hidden: true });
        const bars = [h('i'), h('i'), h('i')];
        const name = nameOf(who, 'vp__name');
        const cam = h('video', { class: 'vp__cam', hidden: true });
        cam.muted = cam.autoplay = cam.playsInline = true;
        const badges = h('span', { class: 'vp__badges' });
        if (cosm.b && cosm.b.length) badges.innerHTML = Cosm.badges(cosm.b, lang);

        const hit = h('button', { type: 'button', class: 'vp__hit', onClick: () => enlarge(identity) });
        el.append(h('span', { class: 'vp__in' }, photo, cosm.ti ? title : null), cam, hit, h('i', { class: 'vp__ln' }),
            h('span', { class: 'vp__tag' }, h('span', { class: 'vp__talk' }, bars), mute, deaf, quiet, weak, name, badges.childNodes.length ? badges : null));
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
        let flip = null;
        if (who.mine && touch && video) {
            flip = h('button', { type: 'button', class: 'vp__more', title: t('vw_cam_flip'), 'aria-label': t('vw_cam_flip'), hidden: true, onClick: video.flip }, icon('fa-solid fa-camera-rotate'));
            el.append(flip);
        }
        const face = { el, photo, hit, mute, deaf, quiet, weak, cam, flip, bars, name: who.name, frame: cosm.f || null, talk: false, lod: '' };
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

    function sizeFace(face, { x, y, w, h: hh }) {
        const set = (name, value) => face.el.style.setProperty(name, value + 'px');
        set('--vp-x', x);
        set('--vp-y', y);
        set('--vp-w', w);
        set('--vp-h', hh);
        if (face.live) return;
        const photo = Math.round(Math.min(w * 0.44, hh * 0.45, Math.max(180, Math.min(280, hh * 0.4))));
        set('--vp-a', photo);
        face.el.classList.toggle('is-small', w < 240 || hh < 200);
        face.el.classList.toggle('is-tiny', w < 150);
        frameOn(face, lodFor(photo));
    }

    /** Clic su un riquadro: va in grande, gli altri di lato (sotto, su telefono). Di nuovo: torna la griglia. */
    function enlarge(key) {
        if (!room) return;
        const tiles = tilesOf(visiblePeople());
        const tile = tiles.find((one) => one.key === key);
        if (tile && tile.live && !watching(tile.p)) return watchLive(tile.p.identity, true);
        if (tiles.length < 2) return;
        const same = state.view === 'big' && state.big === key;
        state.view = same ? 'grid' : 'big';
        state.big = same ? '' : key;
        state.auto = '';
        paintPeople();
    }

    /** Griglia o una in grande: i due tasti in alto. */
    function setView(view) {
        state.view = view;
        paintPeople();
    }

    function paintViews(tiles) {
        const on = state.phase === 'live' && !state.settings;
        if (INSIDE && page) page.tools({ on, many: on && tiles > 1, big: state.view === 'big' });
        lineBtn.hidden = !on;
        ui.views.hidden = !on || tiles < 2;
        gridBtn.setAttribute('aria-pressed', String(state.view !== 'big'));
        bigBtn.setAttribute('aria-pressed', String(state.view === 'big'));
    }

    /**
     * Si tocca il DOM solo se è cambiato chi c'è: i temi e le cornici animate non ripartono, i video
     * nemmeno. Le card che se ne stanno andando (.is-bye) finiscono da sole.
     */
    function fill(box, list) {
        const now = [...box.children].filter((el) => !el.classList.contains('is-bye'));
        if (list.length === now.length && list.every((el, i) => now[i] === el)) return;
        now.forEach((el) => list.includes(el) || el.remove());
        list.forEach((el, i) => {
            const at = [...box.children].filter((other) => !other.classList.contains('is-bye'))[i];
            if (at !== el) box.insertBefore(el, at || null);
        });
    }

    // ── Le card si spostano ────────────────────────────────────────────────
    //
    // Ogni card ha un posto e una misura precisi. Quando cambia chi c'è, o cosa è in grande, si
    // guarda dov'erano, si mettono dove vanno e ci scivolano, da dove si vedono in quel momento:
    // un altro clic a metà strada riparte da lì. Chi arriva compare, chi esce sfuma.

    const GLIDE = { duration: 340, easing: 'cubic-bezier(0.22, 0.8, 0.24, 1)' };
    let laid = { who: '', size: '', at: 0 };
    let plain = false;       // il prossimo giro senza scivolate: la schermata è appena ricomparsa
    let shift = null;        // di quanto si è spostata la schermata intera, quando la sposta la pagina della chat
    const still = () => K.reducedMotion() || !state.seen || document.hidden || !ui.deck.animate;

    function measure(face) {
        const box = face.el.getBoundingClientRect();
        const photo = face.photo && face.photo.getBoundingClientRect();
        return {
            x: box.left, y: box.top, w: box.width, h: box.height, stage: face.el.classList.contains('is-stage'),
            a: photo ? photo.width : 0, ax: photo ? photo.left + photo.width / 2 - box.left - box.width / 2 : 0, ay: photo ? photo.top + photo.height / 2 - box.top - box.height / 2 : 0
        };
    }

    function halt(face) {
        (face.moves || []).forEach((move) => move.cancel());
        face.moves = [];
        pin(face, null);
    }

    /** Il disegno del tema fermo a una misura, mentre la card cambia la sua; niente misura: torna a seguirla. */
    function pin(face, size) {
        const skin = face.live ? null : face.el.querySelector(':scope > .cosm-k-l');
        if (!skin) return null;
        Object.assign(skin.style, size
            ? { width: size.w + 'px', height: size.h + 'px', right: 'auto', bottom: 'auto', transformOrigin: '0 0' }
            : { width: '', height: '', right: '', bottom: '', transformOrigin: '' });
        return skin;
    }

    function glide(face, was) {
        const now = measure(face);
        const [dx, dy] = [was.x - now.x, was.y - now.y];
        const sized = Math.abs(was.w - now.w) > 1 || Math.abs(was.h - now.h) > 1;
        if (!sized && Math.abs(dx) < 1 && Math.abs(dy) < 1) return;
        const from = { transform: 'translate(' + dx + 'px, ' + dy + 'px)' };
        const to = { transform: 'none' };
        if (sized) {
            Object.assign(from, { width: was.w + 'px', height: was.h + 'px' });
            Object.assign(to, { width: now.w + 'px', height: now.h + 'px' });
        }
        face.moves = [face.el.animate([from, to], GLIDE)];
        // Il tema prende subito la misura nuova e si ingrandisce con la card: ridisegnarlo a ogni passo fa scattare i computer lenti.
        const skin = sized ? pin(face, now) : null;
        if (skin) face.moves.push(skin.animate([{ transform: 'scale(' + was.w / now.w + ', ' + was.h / now.h + ')' }, { transform: 'none' }], GLIDE));
        if (sized && was.a && now.a) {
            face.moves.push(face.photo.animate([
                { transform: 'translate(' + (was.ax - now.ax) + 'px, ' + (was.ay - now.ay) + 'px) scale(' + was.a / now.a + ')' }, { transform: 'none' }
            ], GLIDE));
        }
        if (face.live && was.stage !== now.stage) face.moves.push(...face.turn(now.stage, GLIDE));
        // Quella che cresce, o che torna piccola, passa sopra alle altre.
        if (was.stage || now.stage) face.el.style.zIndex = '7';
        face.moves[0].onfinish = () => {
            face.el.style.zIndex = '';
            pin(face, null);
        };
    }

    const arrive = (face) => (face.moves = [face.el.animate([{ opacity: 0, transform: 'scale(0.92)' }, { opacity: 1, transform: 'none' }], { duration: 260, easing: GLIDE.easing })]);

    /** Una card che non serve più. Il video si stacca alla fine, per non diventare nero mentre sfuma. */
    function leaveTable(face, calm) {
        if (watcher) watcher.unobserve(face.el);
        const end = () => {
            face.el.remove();
            if (face.live || face.cam) video.plug(face.live ? face.video : face.cam, null);
        };
        halt(face);
        if (calm || !face.el.isConnected) return end();
        face.el.classList.add('is-bye');
        face.el.style.setProperty('--vp-y', face.el.offsetTop + 'px'); // quella in grande segue lo scorrimento: qui si ferma
        face.el.classList.remove('is-front');
        face.el.animate([{ opacity: 1, transform: 'none' }, { opacity: 0, transform: 'scale(0.94)' }], { duration: 180, easing: 'ease-in', fill: 'forwards' }).onfinish = end;
    }

    /**
     * Mette le card al loro posto: list = [{ key, face, spot, stage }], nell'ordine giusto.
     * `W×H`: lo spazio. Se cambia solo quello, e di continuo (si tira il bordo della finestra),
     * ci vanno subito: una scivolata a ogni passo resterebbe sempre indietro.
     */
    function layOut(list, tall, W, H) {
        const now = performance.now();
        const who = state.view + ' ' + list.map((item) => item.key).join(' ') + ' ' + state.big;
        const size = W + 'x' + H;
        const sized = size !== laid.size;
        const smooth = !plain && !still() && list.length < 25 && (who !== laid.who || !!shift || (sized && !!laid.size && now - laid.at > 250));
        const first = !laid.size;
        laid = { who, size, at: sized ? now : laid.at };
        const before = new Map();
        if (smooth) list.forEach(({ key, face, from }) => face.el.isConnected && before.set(key, measure(face)) || (from && before.set(key, from)));
        if (smooth || sized) list.forEach(({ face }) => halt(face));

        list.forEach(({ face, spot, stage }) => {
            sizeFace(face, spot);
            face.el.classList.toggle('is-stage', !!stage);
            face.el.classList.toggle('is-front', !!stage);
            if (face.live && !stage) face.whole();
        });
        const big = list.some((item) => item.stage);
        ui.body.classList.toggle('is-big', big);
        ui.body.classList.toggle('is-scroll', tall > H + 1);
        ui.deck.style.height = Math.max(tall, big ? H : 0) + 'px';
        if (ui.deck.parentNode !== ui.body) ui.body.replaceChildren(ui.deck);
        if (tall <= H + 1 && ui.body.scrollTop) ui.body.scrollTop = 0;
        fill(ui.deck, list.map((item) => item.face.el));
        if (smooth) {
            list.forEach(({ key, face }) => {
                const was = before.get(key);
                if (was) glide(face, shift ? Object.assign(was, { x: was.x + shift.x, y: was.y + shift.y }) : was);
                else if (!first || !shift) arrive(face);
            });
        }
        plain = false;
    }

    function paintPeople() {
        if (state.phase === 'over' || state.settings || BLIND || state.asleep) return;
        const W = ui.body.offsetWidth;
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
            only.hit.hidden = true;
            const { spots, tall } = gridFor(1, W, H);
            layOut([{ key, face: only, spot: spots[0] }], tall, W, H);
            return paintViews(1);
        }
        if (!room) return;

        const people = visiblePeople();
        const tiles = tilesOf(people);
        const me = room.localParticipant;
        // Uno schermo appena partito va in grande da solo, se non si sta già guardando altro; finito, torna tutto com'era.
        tiles.filter((tile) => tile.live && tile.p !== me && !shown.has(tile.key)).forEach((tile) => {
            shown.add(tile.key);
            if (state.view === 'big' || !watching(tile.p)) return;
            state.view = 'big';
            state.big = state.auto = tile.key;
        });
        shown.forEach((key) => tiles.some((tile) => tile.key === key) || shown.delete(key));
        const open = tiles.filter((tile) => !tile.live || watching(tile.p));
        const gone = state.view === 'big' && !open.some((tile) => tile.key === state.big);
        if (tiles.length < 2 || (gone && state.big.endsWith(':live'))) state.view = 'grid';
        const big = state.view === 'big' ? open.find((tile) => tile.key === state.big) || open[0] : null;
        state.big = big ? big.key : '';
        const plan = big ? sideFor(tiles.length - 1, W, H, big.live) : gridFor(tiles.length, W, H);
        const spots = plan.spots.slice();
        const list = [];
        // Chi si stava chiamando ha risposto: la sua card è quella di prima, e da lì si sposta.
        const ringing = faces.get('squillo');
        const place = (face, tile) => {
            face.hit.hidden = tiles.length < 2;
            if (tile.live && !watching(tile.p)) face.hit.setAttribute('aria-label', t('vw_live_watch') + ': ' + t('vw_live_of', { name: face.name }));
            else face.hit.setAttribute('aria-label', tile === big ? t('vw_grid') : t('vw_card_big', { name: tile.live ? (tile.p === me ? t('vw_live_mine') : t('vw_live_of', { name: face.name })) : face.name }));
            list.push({
                key: tile.key, face, stage: tile === big, spot: tile === big ? plan.big : spots.shift(),
                from: ringing && tile.p !== me && !tile.live && ringing.el.isConnected ? measure(ringing) : null
            });
        };
        tiles.forEach((tile) => {
            const participant = tile.p;
            const who = person(participant);
            let face = faces.get(tile.key);
            if (tile.live) {
                if (!face) {
                    who.label = nameOf(who, '');
                    face = video.buildLive(Object.assign(who, { identity: participant.identity }), () => enlarge(tile.key));
                    faces.set(tile.key, face);
                }
                face.paint({ pub: pubOf(participant, S.ScreenShare), sound: pubOf(participant, S.ScreenShareAudio), viewers: viewersOf(participant.identity), open: watching(participant) });
                return place(face, tile);
            }
            if (!face) {
                face = buildFace(who, participant.identity, 'm', people.length > 12);
                faces.set(participant.identity, face);
            }
            const webcam = video && sends(participant, S.Camera);
            const camTrack = (webcam && webcam.track) || null;
            video.plug(face.cam, camTrack);
            face.cam.hidden = !camTrack;
            face.cam.classList.toggle('is-mirror', who.mine && video.mirrored());
            face.el.classList.toggle('has-cam', !!camTrack);
            if (face.flip) face.flip.hidden = !camTrack;
            face.weak.hidden = ![LK.ConnectionQuality.Poor, LK.ConnectionQuality.Lost].includes(participant.connectionQuality);
            const open = who.mine ? state.mic : participant.isMicrophoneEnabled;
            const passing = !who.mine && (!room.remoteParticipants.has(participant.identity) || calm.get(participant.identity) > Date.now());
            if (open || !passing) face.mute.hidden = open;
            face.deaf.hidden = !(who.mine ? state.deaf : (said.get(participant.identity) || {}).d);
            face.quiet.hidden = who.mine || prefs.vol[who.id] !== 0;
            face.el.classList.toggle('is-quiet', !face.quiet.hidden);
            place(face, tile);
        });
        [...faces].forEach(([key, face]) => {
            if (tiles.some((tile) => tile.key === key)) return;
            faces.delete(key);
            leaveTable(face, still() || face === ringing);
        });
        ui.body.classList.toggle('is-many', people.length > 9);
        layOut(list, plan.tall, W, H);
        if (Cosm) Cosm.observe(ui.body);
        paintViews(tiles.length);
        paintSub();
        video.awake(open.some((tile) => tile.live) || people.some((p) => sends(p, S.Camera)));
        say();
    }

    // ── Quello che i browser si dicono fra loro ────────────────────────────
    //
    // Poche cose, che il server della voce non sa: chi sta guardando quale schermo,
    // chi ha le cuffie spente, chi usa «premi per parlare» (il suo microfono non deve
    // suonare a ogni frase). Si mandano quando cambiano, e a chi entra.

    const TOPIC = 'cripsum';
    let lastSaid = '';

    function viewersOf(identity) {
        const others = [...room.remoteParticipants.keys()].filter((who) => ((said.get(who) || {}).g || []).includes(identity)).length;
        const me = identity !== room.localParticipant.identity && watching(room.remoteParticipants.get(identity) || { identity });
        return others + (me ? 1 : 0);
    }

    /** `to`: solo a chi è appena entrato. */
    function say(to) {
        if (!room || state.phase !== 'live' || room.state !== LK.ConnectionState.Connected) return;
        const g = dark() || state.settings ? [] : livePeople().filter((p) => p !== room.localParticipant && watching(p)).map((p) => p.identity);
        const text = JSON.stringify({ g, d: state.deaf ? 1 : 0, p: prefs.ptt ? 1 : 0 });
        if (!to && text === lastSaid) return;
        if (!to) lastSaid = text;
        if (!room.remoteParticipants.size) return;
        room.localParticipant.publishData(new TextEncoder().encode(text), { reliable: true, topic: TOPIC, destinationIdentities: to ? [to] : undefined }).catch(() => {});
    }

    function hearSaid(payload, participant) {
        try {
            const data = payload.length < 2000 ? JSON.parse(new TextDecoder().decode(payload)) : null;
            if (!data || !Array.isArray(data.g)) return;
            said.set(participant.identity, { g: data.g.slice(0, 50).map(String), d: !!data.d, p: !!data.p });
            paintPeople();
        } catch (_) {
            /* non è un messaggio nostro */
        }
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
        if (!ctx) {
            ctx = new AudioContext();
            if (prefs.out && ctx.setSinkId) ctx.setSinkId(prefs.out).catch(() => {});
            ctx.addEventListener('statechange', () => applySound());
        }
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
        if (state.phase !== 'live' || !room || state.settings || !state.seen) return;
        const now = performance.now();
        const mine = room.localParticipant.identity;
        faces.forEach((face, identity) => {
            if (face.live) return;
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
        if (state.settings || BLIND) return;
        const can = !!video && state.phase === 'live' && video.allowed();
        const on = can && video.camOn();
        const camText = t(on ? 'vw_cam_off' : 'vw_cam_on');
        camBtn.title = camText + (touch ? '' : ' (V)');
        camBtn.setAttribute('aria-label', camText);
        camBtn.setAttribute('aria-pressed', String(on));
        camIcon.className = 'fa-solid ' + (on ? 'fa-video' : 'fa-video-slash');
        const sharing = can && video.sharing();
        shareBtn.classList.toggle('is-live', sharing);
        shareBtn.title = t(sharing ? 'vw_share_on' : 'vw_share');
        shareBtn.setAttribute('aria-label', shareBtn.title);
        shareBtn.setAttribute('aria-pressed', String(sharing));
        fill(ui.foot, [micSet, can && video.canCam ? camSet : null, can && video.canShare ? shareBtn : null, deafBtn, gearBtn, endBtn].filter(Boolean));
    }

    // ── Cuffie: non sento nessuno, e nessuno mi sente ──────────────────────

    // Il volume di una persona, e quello dello schermo che mostra, a parte. Oltre il 100% un <audio>
    // non ci arriva: il suono passa da un amplificatore del browser e l'elemento tace. Su iPhone è
    // così per ogni volume: lì un <audio> non si lascia regolare.

    const boosts = new Map(); // <audio> → amplificatore
    const fixedVolume = (() => {
        const probe = document.createElement('audio');
        probe.volume = 0.5;
        return probe.volume !== 0.5;
    })();
    const volumeFor = (id, live) => {
        const value = (live ? prefs.volLive : prefs.vol)[id];
        return value === undefined ? 1 : value;
    };
    const volumeOf = (el) => volumeFor(Number(el.dataset.who.slice(1)), el.dataset.kind === 'live');

    function unboost(el) {
        const boost = boosts.get(el);
        if (!boost) return;
        boost.source.disconnect();
        boost.gain.disconnect();
        boosts.delete(el);
    }

    function applyVolume(el) {
        const volume = volumeOf(el);
        if (volume > 1 || (fixedVolume && volume > 0 && volume < 1)) {
            if (!boosts.has(el) && el.srcObject && audio().state === 'running') {
                const source = ctx.createMediaStreamSource(el.srcObject);
                const gain = ctx.createGain();
                source.connect(gain).connect(ctx.destination);
                boosts.set(el, { source, gain });
            }
        } else unboost(el);
        const boost = boosts.get(el);
        if (boost) boost.gain.gain.value = state.deaf ? 0 : volume;
        el.volume = Math.min(1, volume);
        el.muted = state.deaf || volume === 0 || !!boost;
    }
    const applySound = () => [...ui.sounds.children].forEach(applyVolume);
    /** La libreria, quando fa ripartire l'audio, toglie il muto a tutti. */
    const soundOn = () => (room ? room.startAudio().catch(() => {}).then(applySound) : null);

    function setDeaf(on) {
        if (!room || state.phase === 'over' || state.deaf === on) return;
        state.deaf = on;
        applySound();
        cue(on ? 'deafOn' : 'deafOff');
        if (on) {
            state.micBack = state.opening ? state.want : state.mic;
            if (state.opening) state.want = false;
            else setMic(false, false, true);
        } else if (state.micBack && !prefs.ptt) {
            if (state.opening) state.want = true;
            else setMic(true, false, true);
        }
        paintFoot();
        paintPeople();
        tell();
    }

    // ── Microfono ──────────────────────────────────────────────────────────

    const capture = () => ({
        deviceId: prefs.in || undefined,
        echoCancellation: !!prefs.echo,
        noiseSuppression: prefs.noise === 'on' || (prefs.noise === 'strong' && !cleaning),
        autoGainControl: true
    });

    /** Rumori «Forte» e soglia li fa mic.js: se il browser non può, resta la sua riduzione normale. */
    let cleaning = false;
    const wantsCleaning = () => prefs.noise === 'strong' || prefs.gate !== null;
    const cleanTune = () => ({ strong: prefs.noise === 'strong', gate: prefs.gate });
    async function beforeMic() {
        cleaning = wantsCleaning() && !!window.CallMic && await window.CallMic.ready();
        if (wantsCleaning() && !cleaning && window.CallMic) window.CallMic.whenReady(() => useMic().catch(() => {}));
    }

    /** Mette, cambia o toglie la pulizia su una traccia del microfono. */
    async function clean(track) {
        const now = track.getProcessor && track.getProcessor();
        if (!cleaning) return now ? track.stopProcessor() : undefined;
        if (now) return now.tune(cleanTune());
        track.setAudioContext(window.CallMic.context());
        return track.setProcessor(new window.CallMic.Cleaner(cleanTune())).catch(() => (cleaning = false));
    }

    async function openMic() {
        await beforeMic();
        const track = await LK.createLocalAudioTrack(capture());
        await clean(track);
        return track;
    }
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
                const cleaner = old.getProcessor && old.getProcessor();
                const voice = cleaner ? cleaner.source : old.mediaStreamTrack; // il microfono vero, non quello già ripulito
                if (attempt >= 5 || mine !== turn || state.phase === 'over' || voice.readyState !== 'live') throw error;
                track = new LK.LocalAudioTrack(voice.clone(), capture());
                await clean(track);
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

    /** `again`: rimetterlo su, anche se risulta già acceso. `quiet`: senza suono. */
    async function setMic(on, again, quiet) {
        if (!room || state.phase === 'over') return;
        if (on && state.deaf) { // riaccendere il microfono riaccende anche le cuffie
            state.deaf = false;
            applySound();
        }
        state.wish = on; // detto mentre il microfono sta ancora cambiando: vale appena ha finito
        if (state.micBusy || (on === state.mic && !again)) return;
        state.micBusy = true;
        let ok = false;
        try {
            const live = room;
            const pub = micTrack();
            if (on && !(pub && pub.track)) await publish(live, await openMic(), turn);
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
        if (ok && !again && !quiet && !prefs.ptt) cue(on ? 'micOn' : 'micOff');
        oneMic();
        paintFoot();
        paintPeople();
        tell();
        // «Premi per parlare»: il tasto può essere stato lasciato mentre il microfono partiva.
        if (prefs.ptt && state.mic !== held) setMic(held);
        else if (!prefs.ptt && ok && state.wish !== state.mic) setMic(state.wish, false, quiet);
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

    // M microfono, V webcam, D cuffie, F schermo intero (di quello che si sta guardando, se è uno schermo).
    window.addEventListener('keydown', (event) => {
        if (HELD && !state.seen || event.repeat || event.ctrlKey || event.metaKey || event.altKey || typing(event) || document.querySelector('.ck-dialog, .ck-menu') || !room || state.settings) return;
        const key = event.key.toLowerCase();
        if (key === 'm' && !prefs.ptt && !state.opening) setMic(!state.mic);
        else if (key === 'd') setDeaf(!state.deaf);
        else if (key === 'v' && camBtn.isConnected) camBtn.click();
        else if (key === 'f' && faces.get(state.big) && faces.get(state.big).live) video.fullScreen(faces.get(state.big));
        else if (key === 'f') (document.fullscreenElement ? document.exitFullscreen() : document.documentElement.requestFullscreen()).catch(() => {});
    });

    // ── Suoni ──────────────────────────────────────────────────────────────

    /** Adesso o niente: se il browser tiene fermo l'audio, un suono che arriva in ritardo confonde. */
    function play(name, volume) {
        try {
            const asked = Date.now();
            const draw = () => window.CallSounds.play(ctx, name, volume);
            if (audio().state === 'running') draw();
            else ctx.resume().then(() => Date.now() - asked < 600 && draw()).catch(() => {});
        } catch (_) {
            /* il browser non lascia suonare: la chiamata va avanti lo stesso */
        }
    }

    const played = new Map(); // suono → quando: in tre entrati insieme si sente una volta
    function cue(name, volume) {
        if (!prefs.cues || Date.now() - (played.get(name) || 0) < 150) return;
        played.set(name, Date.now());
        play(name, volume);
    }

    // Quello che fanno gli altri si ricava guardando com'erano un attimo prima, non dai singoli eventi:
    // cambiare schermo, ricaricare la pagina o una linea che salta spengono e riaccendono tutto.

    const FEW = 8;           // in di più, microfoni e webcam degli altri non si sentono: sarebbe un continuo
    const noted = new Map(); // identità → com'era: schermo, webcam, microfono
    let noting = null;
    let calmUntil = 0;       // appena tornata la linea si prende nota e basta

    const steady = () => !!room && room.state === LK.ConnectionState.Connected && Date.now() >= calmUntil;
    /** Un suono per quello che fa un altro. Con le cuffie spente non si sente niente. */
    const cueOther = (name, volume) => !state.deaf && steady() && cue(name, volume);

    function noteSounds() {
        clearTimeout(noting);
        noting = setTimeout(checkSounds, 40);
    }

    function checkSounds() {
        clearTimeout(noting);
        if (!room || state.phase !== 'live') return;
        const now = Date.now();
        const people = visiblePeople();
        let pending = false;
        people.forEach((p) => {
            const me = p === room.localParticipant;
            if (!me && !room.remoteParticipants.has(p.identity)) return; // sta cambiando pagina: vale com'era
            const is = { live: !!sends(p, S.ScreenShare), cam: !!sends(p, S.Camera), mic: !!p.isMicrophoneEnabled };
            const was = noted.get(p.identity);
            if (!was) return void noted.set(p.identity, Object.assign(is, { settled: now + 4000, off: {} }));
            (me ? ['live', 'cam'] : ['live', 'cam', 'mic']).forEach((key) => { // il mio microfono suona da setMic
                if (is[key] === was[key]) return void delete was.off[key];
                // Sparito, non spento: può essere un cambio. Si aspetta un attimo prima di dirlo.
                const swapping = !is[key] && (me ? video && video.busy() : key !== 'mic' || !pubOf(p, S.Microphone));
                if (swapping) {
                    was.off[key] = was.off[key] || now;
                    if (me || now - was.off[key] < 700) return void (pending = true);
                }
                delete was.off[key];
                was[key] = is[key];
                const name = key + (is[key] ? 'On' : 'Off');
                if (me) return void (steady() && cue(name));
                if (key === 'live') return void cueOther(name);
                // Chi è appena entrato accende il microfono da sé.
                const silent = key === 'mic' && (now < was.settled || (said.get(p.identity) || {}).p);
                if (people.length <= FEW && !silent) cueOther(name, 0.6);
            });
        });
        if (pending) noting = setTimeout(checkSounds, 200);
    }

    let tone = null;
    function ringTone(on) {
        clearInterval(tone);
        tone = null;
        if (on) {
            const ring = () => play('ring');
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
        state.big = state.auto = '';
        state.watch = new Map((before && before.watch) || []);
        state.bye = false;
        if (before) state.call = Number(before.call) || state.call;
        notes.clear();
        faces.clear();
        K.clear(ui.deck);
        laid = { who: '', size: '', at: 0 };
        seats.clear();
        noted.clear();
        shown.clear();
        said.clear();
        lastSaid = '';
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
        const track = wantMic ? openMic().catch((error) => error) : null;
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
        if (isPrivate && !HELD) {
            // Ricaricare la pagina riporta in questa chiamata, non ne fa partire un'altra.
            history.replaceState(null, '', '?c=' + C.id + '&k=' + state.call);
        }

        const live = room = new LK.Room({
            audioCaptureDefaults: capture(),
            audioOutput: prefs.out ? { deviceId: prefs.out } : undefined,
            // Voce piena, e una copia di riserva di ogni pacchetto (red): se se ne perde uno non si sente.
            // In silenzio (dtx) non parte quasi niente, quindi in tanti pesa solo chi parla.
            publishDefaults: { audioPreset: { maxBitrate: isPrivate ? 64000 : 48000 }, dtx: true, red: true },
            // Ognuno riceve la copia grande quanto il suo riquadro; quello che nessuno guarda non parte nemmeno.
            adaptiveStream: { pixelDensity: touch ? 1.5 : 'screen' },
            dynacast: true,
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
        state.joined = (before && before.joined) || Date.now();
        applyHidden();
        choose();
        paintSub();
        paintFoot();
        paintPeople();
        tell();
        say();
        checkSounds(); // chi c'è già, e com'è messo
        if (!before && !waiting) cue('join');
        ui.min.hidden = !canMove;
        cancelAnimationFrame(hearing);
        if (!BLIND) hear();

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
        choose();
    }

    /**
     * Dentro a una chat: la schermata è davanti, o sotto ai messaggi. Chi torna a guardare dopo un
     * attimo ritrova i video già in moto; dopo un po' che non si vedono si smette di scaricarli.
     */
    let rest = null;
    function look(on) {
        if (state.seen === on) return;
        state.seen = on;
        clearTimeout(rest);
        if (!on) {
            if (state.phase === 'over') return gone();
            rest = setTimeout(() => {
                state.asleep = true;
                choose();
                say();
                if (video) video.awake(false);
            }, 15000);
            return;
        }
        if (state.asleep) {
            state.asleep = false;
            choose();
            say();
        }
        plain = true;
        paintPeople();
    }

    function hush(which) {
        [...ui.sounds.children].filter(which).forEach((el) => {
            unboost(el);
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
            if (!back && !state.hidden.has(uid(p))) cueOther('join');
            if (noted.has(p.identity)) noted.get(p.identity).settled = Date.now() + 4000;
            noteSounds();
            setTimeout(() => mine === turn && say(p.identity), 900); // appena entrato non ascolta ancora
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
                noted.delete(p.identity);
                if (!state.hidden.has(uid(p))) cueOther('leave');
                paintPeople();
                tell();
            }, moving ? 8000 : 1200));
        });
        on(E.TrackPublished, (pub, p) => {
            choose(p);
            noteSounds();
            if (pub.kind !== 'video') return;
            paintPeople();
            tell();
        });
        on(E.TrackSubscribed, (track, pub, p) => {
            if (track.kind !== 'audio') return paintPeople();
            // Un suono solo a testa, più quello dello schermo: chi rientra da un'altra pagina ne porta uno nuovo, quello vecchio è muto.
            const kind = pub.source === S.ScreenShareAudio ? 'live' : 'voice';
            hush((el) => el.dataset.who === p.identity && el.dataset.kind === kind);
            const sound = track.attach();
            sound.dataset.who = p.identity;
            sound.dataset.kind = kind;
            sound.dataset.sid = p.sid; // chi si ricollega ha la stessa identità ma un sid nuovo
            sound.dataset.track = pub.trackSid;
            ui.sounds.append(sound);
            applyVolume(sound);
            paintPeople();
        });
        on(E.TrackUnsubscribed, (track, pub) => {
            track.detach();
            hush((el) => el.dataset.track === pub.trackSid);
            paintPeople();
        });
        on(E.TrackSubscriptionFailed, (sid, p) => {
            const face = faces.get(liveKey(p));
            if (face && (pubOf(p, S.ScreenShare) || {}).trackSid === sid) face.unable();
        });
        on(E.TrackMuted, (pub, p) => {
            if (p === live.localParticipant && pub.source === S.Microphone && state.mic && !state.micBusy) {
                state.mic = false;
                cue('micOff');
                note('staff', { icon: 'fa-solid fa-microphone-slash', text: t('vw_note_staff') });
                paintFoot();
                tell();
            }
            noteSounds();
            paintPeople();
        });
        on(E.TrackUnmuted, noteSounds);
        [E.TrackUnmuted, E.ConnectionQualityChanged, E.VideoTrackDimensionsChanged].filter(Boolean).forEach((event) => on(event, paintPeople));
        on(E.TrackUnpublished, (pub, p) => {
            // La scelta vale per quella stream. Chi cambia schermo, o pagina, la riprende entro pochi secondi.
            if (pub.source === S.ScreenShare) setTimeout(() => {
                const now = live.remoteParticipants.get(p.identity);
                if (mine === turn && !(now && pubOf(now, S.ScreenShare))) state.watch.delete(p.identity);
            }, 10000);
            noteSounds();
            paintPeople();
            tell();
        });
        on(E.DataReceived, (payload, p, kind, topic) => p && topic === TOPIC && hearSaid(payload, p));
        // Lo staff può togliere o dare webcam e schermo a chi è già dentro.
        on(E.ParticipantPermissionsChanged, (old, p) => {
            if (!video || p !== live.localParticipant) return;
            if (!video.allowed() && (video.camOn() || video.sharing())) {
                video.stopCam();
                video.stopShare();
                K.toast(t('vw_video_stopped'), 'error');
            }
            paintFoot();
        });
        if (video) {
            [E.LocalTrackPublished, E.LocalTrackUnpublished].forEach((event) => on(event, (pub) => {
                if (pub.source === S.Microphone) return;
                noteSounds();
                paintFoot();
                paintPeople();
                tell();
            }));
        }
        on(E.LocalTrackPublished, () => setTimeout(oneMic, 0));

        const line = () => note('line', { icon: 'fa-solid fa-rotate', text: t('vw_note_reconnect') });
        on(E.Reconnecting, line);
        on(E.SignalReconnecting, line);
        on(E.Reconnected, () => {
            calmUntil = Date.now() + 2500;
            note('line', null);
            paintPeople();
            lastSaid = '';
            say();
            // Il microfono deve essere tornato insieme alla linea.
            setTimeout(() => {
                const pub = micTrack();
                if (mine !== turn || !state.mic || state.micBusy || (pub && pub.track)) return;
                setMic(true, true);
            }, 2500);
        });
        on(E.AudioPlaybackStatusChanged, () => note('sound', live.canPlaybackAudio ? null : {
            icon: 'fa-solid fa-volume-xmark', text: t(BLIND ? 'vw_note_sound_dock' : 'vw_note_sound'), label: t('vw_note_sound_on'), onClick: soundOn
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
            if (unseen() && waiting) ringTone(false); // senza schermata si dice solo com'è finita
            else over(t('vw_ended'), 'vw_again', !waiting);
            if (waiting) {
                try {
                    const data = await K.api('/api/voice/call.php', { body: { action: 'state', call: id } });
                    over(t(data.call.status === 'declined' ? 'vw_declined' : 'vw_no_answer'), 'vw_again');
                } catch (_) {
                    if (unseen()) over(t('vw_ended'), 'vw_again');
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
        hush(() => true);
        if (video) video.awake(false);
        if (document.fullscreenElement) document.exitFullscreen().catch(() => {});
        leaving.forEach((timer) => clearTimeout(timer));
        leaving.clear();
        away.clear();
        ui.min.hidden = lineBtn.hidden = ui.views.hidden = true;
        const old = room;
        room = null;
        if (old) old.disconnect();
    }

    let closing = null;

    /** Schermata finale. `auto`: si chiude da sola dopo qualche secondo. */
    function over(message, action, auto) {
        const lasted = state.phase === 'live' && isPrivate ? elapsed() : 0;
        if (state.phase !== 'over') {
            const inside = state.phase !== 'start';
            stop();
            if (inside) cue('leave');
        }
        state.phase = 'over';
        state.settings = false;
        if (unseen()) {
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
        root.classList.remove('is-settings');
        const back = action && action !== 'vw_again' ? state.call : 0;
        ui.body.replaceChildren(h('p', null, message), h('div', null,
            action ? h('button', {
                type: 'button', class: 'vw__btn is-main is-big', onClick: () => {
                    clearTimeout(closing);
                    if (INSIDE) return page.again({ kind: C.kind, id: C.id, call: back });
                    state.call = back;
                    ui.body.className = 'vw__people';
                    enter();
                }
            }, action === 'vw_again' ? icon('fa-solid fa-phone') : null, t(action)) : null,
            h('button', { type: 'button', class: 'vw__btn is-big', onClick: closeWindow }, t('close'))));
        tell();
        unlock();
        if (INSIDE) up({ t: 'over' }); // la pagina lascia il lucchetto, il riquadro resta finché si legge
        clearTimeout(closing);
        if (auto) closing = setTimeout(closeWindow, 5000);
    }

    /** Una scheda aperta dal sito si può chiudere; una pagina aperta a mano no, e allora torna alla chat. */
    function closeWindow() {
        if (INSIDE) return gone();
        window.close();
        setTimeout(() => {
            window.location.href = C.back || '/';
        }, 250);
    }

    function hangUp() {
        stop();
        cue('leave');
        state.phase = 'over';
        tell();
        if (HELD) return gone();
        K.clear(ui.body);
        K.clear(ui.foot);
        ui.sub.textContent = t('vw_ended');
        // Un attimo perché il saluto a LiveKit parta, e il suono finisca, prima che la finestra sparisca.
        setTimeout(closeWindow, 360);
    }

    /** Via la scheda, la chiamata resta: la riprende la pagina che c'è sotto. Se non ce n'è, si torna alla chat qui. */
    async function minimise() {
        if (video && video.sharing()) {
            if (!await K.confirm({ title: t('vw_leave_share'), text: t('vw_leave_share_text'), confirmLabel: t('vw_leave_share_go') })) return;
            await video.stopShare();
        }
        if (state.phase === 'over') return;
        state.moving = true;
        if (heirs) window.close();
        setTimeout(() => {
            window.location.href = (C.back || '/') + '#chiamata';
        }, heirs ? 250 : 0);
    }

    /** La chiamata è passata a un'altra pagina di questo browser: qui finisce senza dirlo a nessuno. */
    function quit() {
        if (state.phase === 'over') return;
        stop();
        state.phase = 'over';
        if (HELD) return gone();
        window.close();
        setTimeout(() => over(t('vw_moved')), 250);
    }

    // ── Una persona: volume, segnala, strumenti dello staff ────────────────

    const participantOf = (id) => room && [...room.remoteParticipants.values()].find((p) => uid(p) === id);

    /** `live`: il volume dello schermo che mostra, non della sua voce. */
    function setVolume(id, value, live) {
        const table = live ? prefs.volLive : prefs.vol;
        if (value === 1) delete table[id];
        else table[id] = value;
        savePrefs();
        applySound();
        paintPeople();
    }

    /** Il cursore di un volume, da 0 a 200: a metà si ferma su quello normale. */
    function slide(label, onPick, className) {
        const el = h('input', { type: 'range', min: '0', max: '200', step: '1', class: className || '', 'aria-label': label });
        const set = (volume) => {
            el.value = String(Math.round(volume * 100));
            el.style.setProperty('--v', Number(el.value) / 2 + '%');
            el.setAttribute('aria-valuetext', el.value + '%');
        };
        el.addEventListener('input', () => {
            if (Math.abs(Number(el.value) - 100) < 5) el.value = '100';
            set(Number(el.value) / 100);
            onPick(Number(el.value) / 100);
        });
        return { el, set };
    }

    /** La riga del volume in un menu. */
    function volumeRow(label, volume, onPick) {
        const percent = h('span', { class: 'vm__percent' });
        const range = slide(label, (value) => {
            percent.textContent = Math.round(value * 100) + '%';
            onPick(value);
        });
        range.set(volume);
        percent.textContent = Math.round(volume * 100) + '%';
        return { node: h('div', { class: 'vm__volume' }, icon('fa-solid fa-volume-high'), range.el, percent) };
    }

    const loud = new Map(); // persona → il volume della sua stream prima di toglierlo
    function hushLive(id) {
        const now = volumeFor(id, true);
        if (now) loud.set(id, now);
        setVolume(id, now ? 0 : loud.get(id) || 1, true);
    }

    /** Il menu di una stream: volume, audio, schermo intero, chiudi o guarda. */
    function openLive(identity, anchor) {
        const p = room && room.remoteParticipants.get(identity);
        if (!p) return;
        const who = person(p);
        const open = watching(p);
        const face = faces.get(liveKey(p));
        const sound = open && pubOf(p, S.ScreenShareAudio);
        const volume = volumeFor(who.id, true);
        K.menu(anchor, [
            sound ? volumeRow(t('vw_live_volume'), volume, (value) => setVolume(who.id, value, true)) : null,
            sound ? { label: t(volume ? 'vw_live_mute' : 'vw_live_unmute'), icon: 'fa-solid ' + (volume ? 'fa-volume-xmark' : 'fa-volume-high'), onSelect: () => hushLive(who.id) } : null,
            open && face ? { label: t('vw_full'), icon: 'fa-solid fa-expand', onSelect: () => video.fullScreen(face) } : null,
            { label: t(open ? 'vw_live_close' : 'vw_live_watch'), icon: 'fa-solid ' + (open ? 'fa-xmark' : 'fa-play'), onSelect: () => watchLive(identity, !open) }
        ], { header: t('vw_live_of', { name: who.name }), sheet: touch });
    }

    function openPerson(id, anchor) {
        const participant = participantOf(id);
        if (!participant) return;
        const who = person(participant);
        const volume = volumeFor(id);
        const staff = isGlobal && C.me.staff;
        K.menu(anchor, [
            volumeRow(t('vw_volume', { name: who.name }), volume, (value) => setVolume(id, value)),
            { label: t(volume === 0 ? 'vw_unsilence' : 'vw_silence'), icon: 'fa-solid ' + (volume === 0 ? 'fa-volume-high' : 'fa-volume-xmark'), onSelect: () => setVolume(id, volume === 0 ? 1 : 0) },
            who.username ? { label: t('vw_profile'), icon: 'fa-regular fa-user', onSelect: () => window.open('/u/' + encodeURIComponent(who.username), '_blank', 'noopener') } : null,
            { label: t('vw_report'), icon: 'fa-regular fa-flag', onSelect: () => report(who) },
            staff ? { divider: true } : null,
            staff ? { label: t('vw_staff_mute'), icon: 'fa-solid fa-microphone-slash', disabled: !participant.isMicrophoneEnabled, onSelect: () => moderate({ action: 'voice_mute', user_id: id }, t('vw_done_mute', { name: who.name })) } : null,
            staff && (sends(participant, S.Camera) || sends(participant, S.ScreenShare)) ? { label: t('vw_staff_video'), icon: 'fa-solid fa-video-slash', onSelect: () => moderate({ action: 'voice_stop', user_id: id }, t('vw_staff_video_done', { name: who.name })) } : null,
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
        if (meter.cleaner) meter.cleaner.destroy();
        meter.context.close().catch(() => {});
        meter = null;
    }

    /** Dai dB alla riga del livello, da 0 a 1, e ritorno: la soglia si regola sulla stessa scala. */
    const levelOf = (db) => (db + 60) / 50;
    const gateAt = (level) => level * 50 - 60;

    async function openMeter(bars) {
        closeMeter();
        try {
            await beforeMic();
            const stream = await navigator.mediaDevices.getUserMedia({ audio: Object.assign(capture(), { deviceId: prefs.in ? { exact: prefs.in } : undefined }) });
            if (!state.settings) return stream.getTracks().forEach((track) => track.stop());
            const context = new AudioContext();
            const analyser = context.createAnalyser();
            analyser.fftSize = 512;
            // Si misura quello che partirebbe davvero: già senza rumori, prima della soglia.
            let cleaner = null;
            if (cleaning && prefs.noise === 'strong') {
                cleaner = new window.CallMic.Cleaner({ strong: true, gate: null });
                await cleaner.init({ track: stream.getAudioTracks()[0] });
            }
            context.createMediaStreamSource(cleaner ? new MediaStream([cleaner.processedTrack]) : stream).connect(analyser);
            const data = new Float32Array(analyser.fftSize);
            meter = { stream, context, cleaner, frame: 0 };
            let peak = 0;
            const tick = () => {
                if (!meter || meter.context !== context) return;
                analyser.getFloatTimeDomainData(data);
                let sum = 0;
                for (let i = 0; i < data.length; i += 1) sum += data[i] * data[i];
                const db = 20 * Math.log10(Math.sqrt(sum / data.length) + 1e-6);
                peak = Math.max(peak - 0.02, Math.min(1, Math.max(0, levelOf(db))));
                const closed = prefs.gate !== null && peak < levelOf(prefs.gate);
                bars.forEach((bar, i) => {
                    bar.classList.toggle('is-on', i < Math.round(peak * bars.length));
                    bar.classList.toggle('is-low', closed);
                });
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
    const useOut = (id) => {
        if (ctx && ctx.setSinkId) ctx.setSinkId(id || '').catch(() => {}); // suoni brevi e volumi oltre il 100%
        return room && room.switchActiveDevice('audiooutput', id || 'default');
    };
    const useMic = async () => {
        await beforeMic();
        const pub = micTrack();
        if (!pub || !pub.track) return;
        if (!cleaning) await clean(pub.track);
        await pub.track.restartTrack(capture());
        await clean(pub.track);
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
        root.classList.add('is-settings');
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

        const noise = video.pieces(t('vw_noise'), ['off', 'on', 'strong'].map((key) => [key, t('vw_noise_' + key)]), prefs.noise, async (value) => {
            prefs.noise = value;
            savePrefs();
            try {
                await restart();
            } catch (error) {
                micProblem(error);
            }
        });
        // La soglia: automatica, o a mano sulla stessa riga del livello.
        const gate = h('input', { type: 'range', min: '0', max: '100', step: '1', class: 'vs__gate', 'aria-label': t('vw_gate_level') });
        const auto = h('input', { type: 'checkbox' });
        auto.checked = prefs.gate === null;
        gate.hidden = auto.checked;
        gate.value = String(Math.round(levelOf(prefs.gate === null ? -45 : prefs.gate) * 100));
        const setGate = async (fresh) => {
            gate.style.setProperty('--v', gate.value + '%');
            prefs.gate = auto.checked ? null : gateAt(Number(gate.value) / 100);
            savePrefs();
            if (fresh) await useMic().catch(micProblem);
            else if (micTrack() && micTrack().track) await clean(micTrack().track);
        };
        gate.style.setProperty('--v', gate.value + '%');
        gate.addEventListener('input', () => setGate(false));
        auto.addEventListener('change', () => {
            gate.hidden = auto.checked;
            setGate(true);
        });

        ui.views.hidden = lineBtn.hidden = true;
        ui.body.className = 'vs';
        ui.body.replaceChildren(...[
            h('div', null, h('span', { class: 'vs__label' }, t('vw_mic')), mic.button),
            h('div', null, h('span', { class: 'vs__label' }, t('vw_level')), h('div', { class: 'vs__level', 'aria-hidden': 'true' }, bars), gate),
            h('label', { class: 'ck-switch' }, h('span', null, t('vw_gate')), auto, h('i')),
            out ? h('div', null, h('span', { class: 'vs__label' }, t('vw_out')), out.button) : null,
            noise.el,
            toggle('echo', t('vw_echo'), restart),
            toggle('ptt', t(touch ? 'vw_ptt_touch' : 'vw_ptt_label'), () => {
                say();
                return setMic(!prefs.ptt);
            }),
            toggle('cues', t('vw_cues'), () => cue('join')),
            // Vale dalla prossima: quelle che ci sono già restano come sono.
            toggle('open', t('vw_live_open'), () => livePeople().forEach((p) => state.watch.has(p.identity) || state.watch.set(p.identity, !prefs.open)))
        ].filter(Boolean));
        ui.foot.replaceChildren(h('button', { type: 'button', class: 'vw__btn is-main is-big', onClick: closeSettings }, t('vw_done')));
        say(); // qui non si vede più nessuno schermo
        openMeter(bars).then(() => {
            mic.paint();
            if (out) out.paint();
        });
    }

    // ── Connessione: ritardo, pacchetti persi, quanto passa ────────────────

    /** I contatori di adesso, dalle due connessioni con il server: una manda, una riceve. */
    async function lineNow() {
        const now = { at: Date.now(), ms: 0, up: 0, down: 0, got: 0, lost: 0, upLost: 0 };
        const pipes = room && room.engine && room.engine.pcManager;
        for (const pipe of pipes ? [pipes.publisher, pipes.subscriber] : []) {
            const rows = pipe ? await pipe.getStats() : null;
            if (!rows) continue;
            rows.forEach((row) => {
                if (row.type === 'candidate-pair' && row.nominated && row.state === 'succeeded') {
                    now.ms = Math.max(now.ms, Math.round((row.currentRoundTripTime || 0) * 1000));
                    now.up += row.bytesSent || 0;
                    now.down += row.bytesReceived || 0;
                } else if (row.type === 'inbound-rtp') {
                    now.got += row.packetsReceived || 0;
                    now.lost += Math.max(0, row.packetsLost || 0);
                } else if (row.type === 'remote-inbound-rtp') now.upLost = Math.max(now.upLost, row.fractionLost || 0);
            });
        }
        return now;
    }

    function openLine(anchor) {
        const rows = ['ms', 'lost', 'up', 'down', 'share'].map((key) => {
            const value = h('b', null, '–');
            return { key, value, el: h('p', { hidden: key === 'share' }, h('span', null, t(key === 'share' ? 'vw_live_mine' : 'vw_line_' + key)), value) };
        });
        const put = (key, text) => (rows.find((row) => row.key === key).value.textContent = text);
        const box = h('div', { class: 'vm__line' }, rows.map((row) => row.el));
        const speed = (bytes, ms) => (bytes * 8 / ms / 1000).toLocaleString(lang, { maximumFractionDigits: bytes * 8 / ms < 950 ? 2 : 1 }) + ' Mbit/s';
        let before = null;
        const look = async () => {
            try {
                const now = await lineNow();
                put('ms', now.ms ? now.ms + ' ms' : '–');
                if (before) {
                    const span = Math.max(1, now.at - before.at);
                    const all = now.got - before.got + now.lost - before.lost;
                    put('lost', (Math.max(all > 0 ? (now.lost - before.lost) / all : 0, now.upLost) * 100).toLocaleString(lang, { maximumFractionDigits: 1 }) + '%');
                    put('up', speed(Math.max(0, now.up - before.up), span));
                    put('down', speed(Math.max(0, now.down - before.down), span));
                }
                before = now;
                const mine = video && await video.report();
                rows[4].el.hidden = !mine || !mine.text;
                if (mine) put('share', mine.text + (['cpu', 'bandwidth'].includes(mine.why) ? ', ' + t('vw_line_' + mine.why) : ''));
            } catch (_) {
                /* la linea è caduta proprio adesso: si riprova al giro dopo */
            }
            await wait(before && before.again ? 2000 : 1000);
            if (before) before.again = true;
            if (box.isConnected && room) look();
        };
        K.menu(anchor, [{ node: box }], { header: t('vw_line'), sheet: touch, alignRight: true });
        look();
    }

    function closeSettings() {
        state.settings = false;
        closeMeter();
        root.classList.remove('is-settings');
        ui.title.textContent = C.title;
        ui.body.className = 'vw__people';
        ui.body.replaceChildren();
        laid.who = ''; // le card ricompaiono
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
    let heirAt = 0;      // quando l'ha detto l'ultima
    let release = null;  // apre il lucchetto

    /** La pagina che mi tiene dentro: su bio.cripsum.com è un altro sito e non sente `bus`, le si parla a mano. */
    const host = (() => {
        if (!HELD || window.parent === window) return null;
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
        const top = HELD ? NOTE_ORDER.map((key) => notes.get(key)).find(Boolean) : null;
        return {
            t: 'state', by: ME, me: C.me.id, kind: C.kind, id: C.id, call: state.call, title: C.title, phase: then ? then.phase : state.phase, since: then ? then.since : (isGlobal ? 0 : state.since),
            until: then ? then.until : (state.phase === 'ringing' ? state.until : 0), mic: state.opening ? state.want : state.mic, ptt: !!prefs.ptt, had: !!(pub && pub.track), dock: C.dock || 0, deaf: state.deaf, micBack: state.micBack, watch: [...(then ? then.watch || [] : state.watch)],
            live: room ? livePeople().length : 0, joined: then ? then.joined : state.joined, ...(INSIDE ? company() : {}),
            note: top ? top.text : '', mute: notes.has('sound'), face: isPrivate ? { id: C.peer.id, f: C.peer.c && C.peer.c.f } : null, img: C.avatar || ''
        };
    }

    /** Per la striscia sopra ai messaggi: quanti siamo, le prime facce, e se sto mostrando lo schermo. */
    function company() {
        const people = state.phase === 'live' ? visiblePeople() : [];
        return {
            n: people.length, share: !!(video && state.phase === 'live' && video.sharing()),
            p: people.slice(0, 4).map(person).map((who) => ({ i: who.id, n: who.name, f: (who.cosm || {}).f || null }))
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
        if (canMove && !HELD && !release) {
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
        if (data.heir) { // una pagina si è appena messa in fila: da adesso mi posso chiudere
            heirs = true;
            heirAt = Date.now();
        }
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
        else if (data.t === 'deaf') setDeaf(!state.deaf);
        else if (data.t === 'leave' && state.phase !== 'over') {
            // Prima si rientra, poi si esce: LiveKit altrimenti terrebbe dentro ancora per un po' la connessione di prima.
            if (state.phase === 'start') state.bye = true;
            else hangUp();
        } else if (data.t === 'focus' && !HELD) window.focus();
        else if (data.t === 'drop' && state.phase !== 'over') {
            // Qui sta per aprirsi un'altra chiamata: questa finisce, la finestra serve ancora.
            stop();
            state.phase = 'over';
            tell();
            if (HELD) gone();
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
        // Su un computer lento il browser la mette in fila anche due secondi dopo che l'ha detto: intanto vale la sua parola.
        if (canMove && !HELD) heirs = ((await navigator.locks.query()).pending || []).some((lock) => lock.name === MARK) || Date.now() - heirAt < 6000;
    }
    setInterval(beat, 4000);
    if (canMove && !HELD) [600, 1500, 2800].forEach((ms) => setTimeout(beat, ms));

    // Chiudere la finestra ferma lo schermo condiviso: il browser chiede conferma.
    window.addEventListener('beforeunload', (event) => {
        if (state.phase !== 'live' || !video || !video.sharing()) return;
        event.preventDefault();
        event.returnValue = '';
    });
    window.addEventListener('pagehide', () => {
        if (state.phase === 'over') return;
        // La voce passa a un'altra pagina, il video no: si toglie subito, senza lasciare agli altri un'immagine ferma.
        if (video && room) [S.Camera, S.ScreenShareAudio, S.ScreenShare].forEach((source) => sends(room.localParticipant, source) && room.localParticipant.unpublishTrack(pubOf(room.localParticipant, source).track));
        if (canMove && (HELD || heirs || state.moving)) {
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

    if (INSIDE) root.classList.add('is-inside');
    if (page) {
        up({ t: 'here' });
        page.ready({
            look, view: setView, line: (x, y) => openLine({ x, y }), close: () => K.closeMenu(),
            /** La schermata ha cambiato posto e misura: le card partono da dove si vedevano. */
            shift(x, y, foot) {
                shift = { x, y };
                paintPeople();
                shift = null;
                if (!still()) ui.foot.animate([{ transform: 'translate(' + foot + 'px, ' + y + 'px)' }, { transform: 'none' }], GLIDE);
            },
            stopShare: () => (video ? video.stopShare() : null)
        });
        window.addEventListener('blur', () => K.closeMenu()); // un clic sulla chat attorno non arriva fin qui
    }
    if (page && page.fresh && !(C.error && unseen())) {
        // Un clic su «Chiama», «Entra» o «Rispondi» in questa pagina.
        if (C.error) over(C.error);
        else enter();
    } else if (HELD) {
        // Altrimenti si riprende solo una chiamata già cominciata in questo browser: aprire questo
        // indirizzo dentro a un'altra pagina non fa entrare nessuno in nessuna stanza.
        const record = canMove && host && C.me ? fresh() : null;
        // window.name: chi la portava quando la pagina mi ha caricato. Se intanto l'ha presa un altro, resta a lui.
        if (C.error || (INSIDE && !page) || !record || !mineIs(record) || (!host.far && window.name && record.by !== window.name)) {
            if (host) up({ t: 'gone', text: (record || (page && page.fresh)) && C.error ? C.error : '' });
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
