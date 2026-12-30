/**
 * Cripsum™ — la finestra della chiamata (includes/voice_page.php).
 *
 * L'audio va dal browser al portatile e viceversa, con la libreria di LiveKit
 * (vendor/livekit-client.umd.js): il sito dà solo il permesso per entrare
 * (api/voice/call.php). Nessun controllo a tempo verso il sito: chi entra, chi
 * esce, chi parla e chi è muto arrivano da LiveKit.
 *
 * Le altre pagine aperte sanno della chiamata da `BroadcastChannel`: mostrano
 * la barra piccola con microfono, riapri e chiudi (assets/voice/voice.js).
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
        vw_of: { it: '{n} su {max}', en: '{n} of {max}' },
        vw_you: { it: 'Tu', en: 'You' },
        vw_mic_on: { it: 'Accendi il microfono', en: 'Turn the microphone on' },
        vw_mic_off: { it: 'Spegni il microfono', en: 'Turn the microphone off' },
        vw_ptt: { it: 'Tieni premuto per parlare', en: 'Hold to talk' },
        vw_audio: { it: 'Audio', en: 'Audio' },
        vw_leave: { it: 'Esci dalla chiamata', en: 'Leave the call' },
        vw_ended: { it: 'Chiamata finita', en: 'Call ended' },
        vw_no_answer: { it: 'Nessuna risposta', en: 'No answer' },
        vw_declined: { it: 'Chiamata rifiutata', en: 'Call declined' },
        vw_closed: { it: 'Lo staff ha chiuso la voce globale.', en: 'The staff closed the global voice.' },
        vw_removed: { it: 'Non sei più nella chiamata.', en: 'You are no longer in the call.' },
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
    const isGlobal = C.kind === 'global';
    const isPrivate = C.kind === 'private';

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
        micBusy: false,
        leaving: false,
        settings: false,
        hidden: new Set()    // chi ho bloccato, o mi ha bloccato
    };
    let room = null;
    let turn = 0;            // aumenta a ogni ingresso: le risposte di quello prima si buttano
    const faces = new Map(); // identità → pezzi già disegnati

    // ── Impalcatura ────────────────────────────────────────────────────────

    const ui = {
        title: h('strong'),
        sub: h('span'),
        note: h('div', { class: 'vw__note', role: 'status', hidden: true }),
        body: h('main', { class: 'vw__people' }),
        foot: h('footer', { class: 'vw__foot' }),
        sounds: h('div', { hidden: true })
    };
    ui.title.textContent = C.title || t('vw_ended');
    root.append(h('header', { class: 'vw__head' }, ui.title, ui.sub), ui.note, ui.body, ui.foot, ui.sounds);

    const micIcon = icon('fa-solid fa-microphone-slash');
    const micBtn = h('button', { type: 'button', class: 'vk' }, micIcon);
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
        ui.sub.textContent = isGlobal ? t('vw_of', { n, max: C.max })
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
        const others = [...room.remoteParticipants.values()].filter((p) => !state.hidden.has(uid(p)));
        others.sort((a, b) => (Number(a.joinedAt) || 0) - (Number(b.joinedAt) || 0));
        return [...others, room.localParticipant];
    }

    /** Con le cornici le foto sono un po' più piccole: i cerchi di chi parla, che passano fuori, non devono toccarsi. */
    function sizeFor(n, framed) {
        const base = framed ? (n <= 2 ? 116 : n <= 4 ? 100 : n <= 6 ? 84 : n <= 12 ? 66 : 54)
            : (n <= 2 ? 132 : n <= 4 ? 108 : n <= 6 ? 92 : n <= 12 ? 70 : 58);
        return window.innerWidth >= 760 ? Math.round(base * 1.25) : base;
    }

    /** Una persona: foto con la sua cornice, cerchio di chi parla, segno del microfono spento, nome col suo stile. */
    function buildFace(who, size) {
        const photo = h('span', { class: 'vp__photo' }, h('img', { src: K.avatarUrl(who.id), alt: '' }));
        const framed = !!(Cosm && who.cosm && who.cosm.f);
        if (framed) {
            photo.classList.add('cosm-host');
            photo.insertAdjacentHTML('beforeend', Cosm.frame(who.cosm.f, size <= 96 ? 'm' : 'l'));
        }
        const mute = h('span', { class: 'vp__mute', hidden: true }, icon('fa-solid fa-microphone-slash'));
        photo.append(h('span', { class: 'vp__on' }), mute);

        const name = h('span', { class: 'vp__name' });
        if (Cosm && who.cosm && who.cosm.n) name.innerHTML = Cosm.name(who.name, who.cosm.n, { lite: true });
        else name.textContent = who.name;

        const el = who.mine || !who.id
            ? h('div', { class: 'vp' }, photo, name)
            : h('button', { type: 'button', class: 'vp', 'aria-label': who.name, onClick: (event) => openPerson(who.id, event.currentTarget) }, photo, name);
        el.classList.toggle('is-framed', framed);
        return { el, mute, lod: size <= 96 ? 'm' : 'l' };
    }

    function paintPeople() {
        if (state.phase === 'over' || state.settings) return;

        // Prima che l'altro risponda c'è solo la sua foto.
        if (isPrivate && state.phase !== 'live') {
            K.clear(ui.body);
            const only = buildFace({ id: C.peer.id, mine: true, name: C.peer.n, cosm: C.peer.c }, sizeFor(1));
            only.el.style.setProperty('--s', sizeFor(1) + 'px');
            ui.body.append(only.el);
            return;
        }
        if (!room) return;

        const people = visiblePeople();
        const size = sizeFor(people.length, people.some((p) => (person(p).cosm || {}).f));
        ui.body.style.setProperty('--s', size + 'px');
        const speaking = new Set(room.activeSpeakers.map((p) => p.identity));
        const wanted = [];
        people.forEach((participant) => {
            const who = person(participant);
            let face = faces.get(participant.identity);
            if (!face || face.lod !== (size <= 96 ? 'm' : 'l')) {
                face = buildFace(who, size);
                faces.set(participant.identity, face);
            }
            const quiet = !who.mine && prefs.vol[who.id] === 0;
            const open = who.mine ? state.mic : participant.isMicrophoneEnabled;
            face.mute.hidden = open;
            face.el.style.setProperty('--s', size + 'px');
            face.el.classList.toggle('is-quiet', quiet);
            face.el.classList.toggle('is-on', open && speaking.has(participant.identity));
            wanted.push(face.el);
        });
        [...faces.keys()].forEach((key) => {
            if (!people.some((p) => p.identity === key)) faces.delete(key);
        });
        // Si tocca il DOM solo se è cambiato chi c'è: le cornici animate non ripartono.
        if (wanted.length !== ui.body.children.length || wanted.some((el, i) => ui.body.children[i] !== el)) ui.body.replaceChildren(...wanted);
        paintSub();
    }

    function paintSpeakers() {
        if (state.phase !== 'live' || !room) return;
        const speaking = new Set(room.activeSpeakers.map((p) => p.identity));
        faces.forEach((face, identity) => {
            face.el.classList.toggle('is-on', speaking.has(identity) && face.mute.hidden);
        });
    }

    // ── Comandi in basso ───────────────────────────────────────────────────

    function paintFoot() {
        if (state.phase === 'over') return void K.clear(ui.foot);
        const label = prefs.ptt ? t('vw_ptt') : t(state.mic ? 'vw_mic_off' : 'vw_mic_on');
        micBtn.title = label;
        micBtn.setAttribute('aria-label', label);
        micBtn.setAttribute('aria-pressed', String(state.mic));
        micBtn.classList.toggle('is-off', !state.mic && !prefs.ptt);
        micBtn.classList.toggle('is-live', state.mic && prefs.ptt);
        micBtn.disabled = !room || state.phase === 'start';
        // Si cambia solo la classe: togliere l'icona mentre la si preme farebbe perdere il clic.
        micIcon.className = 'fa-solid ' + (state.mic ? 'fa-microphone' : 'fa-microphone-slash');
        // Con le impostazioni aperte in basso c'è «Fatto»: deve restare lì.
        if (!micBtn.isConnected && !state.settings) ui.foot.replaceChildren(micBtn, gearBtn, endBtn);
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
                if (attempt >= 3 || mine !== turn || state.phase === 'over' || old.mediaStreamTrack.readyState !== 'live') throw error;
                track = new LK.LocalAudioTrack(old.mediaStreamTrack.clone(), capture());
                for (let i = 0; i < 40 && live.state !== LK.ConnectionState.Connected; i += 1) await wait(250);
            } finally {
                waiting = false;
                live.off(LK.RoomEvent.Reconnected, mark);
            }
        }
    }

    const micTrack = () => room && room.localParticipant.getTrackPublication(LK.Track.Source.Microphone);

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

    async function setMic(on) {
        if (!room || state.phase === 'over' || state.micBusy || on === state.mic) return;
        state.micBusy = true;
        try {
            const live = room;
            const pub = micTrack();
            if (on && !(pub && pub.track)) await publish(live, await LK.createLocalAudioTrack(capture()), turn);
            else await live.localParticipant.setMicrophoneEnabled(on);
            if (room !== live) return;
            state.mic = on;
            note('mic', null);
            if (on) note('staff', null);
        } catch (error) {
            state.mic = false;
            micProblem(error);
        } finally {
            state.micBusy = false;
        }
        paintFoot();
        paintPeople();
        tell();
        // «Premi per parlare»: il tasto può essere stato lasciato mentre il microfono partiva.
        if (prefs.ptt && state.mic !== held) setMic(held);
    }

    let held = false;
    const hold = (on) => {
        if (held === on) return;
        held = on;
        setMic(on);
    };
    micBtn.addEventListener('click', () => {
        if (!prefs.ptt) setMic(!state.mic);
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

    // ── Suoni ──────────────────────────────────────────────────────────────

    let ctx = null;
    /** Note brevi, disegnate dal browser: [[frequenza, inizio, durata], ...]. */
    function play(notesList, volume) {
        try {
            ctx = ctx || new AudioContext();
            if (ctx.state === 'suspended') ctx.resume().catch(() => {});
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
        state.phase = 'start';
        state.leaving = false;
        state.mic = false;
        state.since = 0;
        notes.clear();
        faces.clear();
        note('line', null);
        K.clear(ui.body);
        paintSub();
        paintFoot();
        paintPeople();

        if (!LK || !LK.isBrowserSupported()) return over(t('vw_old'));

        // Il permesso del microfono si chiede subito, mentre ci si collega. Nella voce globale
        // si entra a microfono spento: lì lo chiede il primo clic sul microfono.
        const wantMic = !isGlobal;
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
        if (isPrivate) {
            // Ricaricare la pagina riporta in questa chiamata, non ne fa partire un'altra.
            history.replaceState(null, '', '?c=' + C.id + '&k=' + state.call);
        }

        const live = room = new LK.Room({
            audioCaptureDefaults: capture(),
            audioOutput: prefs.out ? { deviceId: prefs.out } : undefined,
            // 32 kbit bastano per la voce. Con tante persone la copia di riserva (red) raddoppierebbe
            // quello che esce dal portatile: nella voce globale si lascia stare.
            publishDefaults: { audioPreset: { maxBitrate: 32000 }, dtx: true, red: !isGlobal }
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
            ringTone(true);
            ringTimer = setTimeout(() => {
                if (state.phase === 'ringing') over(t('vw_no_answer'), 'vw_again');
            }, Number(pass.call.ring || 45) * 1000);
        } else {
            state.phase = 'live';
            state.since = Number(pass.call.since) ? Math.min(Date.now(), began) : Date.now();
        }
        applyHidden();
        paintSub();
        paintFoot();
        paintPeople();
        tell();

        if (!track) return;
        const ready = await track;
        if (mine !== turn || state.phase === 'over') return ready.stop && ready.stop();
        if (!ready.stop) return micProblem(ready);
        try {
            await publish(live, ready, mine);
            if (mine !== turn) return ready.stop();
            state.mic = true;
            if (prefs.ptt) await setMic(false);
        } catch (error) {
            ready.stop();
            if (mine !== turn) return;
            micProblem(error);
        }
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
            if (!isGlobal && !state.hidden.has(uid(p))) beepIn();
            paintPeople();
            tell();
        });
        on(E.ParticipantDisconnected, (p) => {
            faces.delete(p.identity);
            ui.sounds.querySelectorAll('[data-sid="' + p.sid + '"]').forEach((el) => el.remove());
            if (isPrivate) {
                // Ha chiuso: il sito cancella la stanza e lo dice «Disconnected». Se invece ha solo
                // perso la linea, qui torna entro pochi secondi.
                paintPeople();
                setTimeout(() => {
                    if (mine === turn && state.phase === 'live' && !live.remoteParticipants.size) over(t('vw_ended'), 'vw_again', true);
                }, 5000);
                return;
            }
            if (!isGlobal && !state.hidden.has(uid(p))) beepOut();
            paintPeople();
            tell();
        });
        on(E.TrackPublished, (pub, p) => {
            if (state.hidden.has(uid(p))) pub.setSubscribed(false);
        });
        on(E.TrackSubscribed, (track, pub, p) => {
            if (track.kind !== 'audio') return;
            const sound = track.attach();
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
        on(E.ActiveSpeakersChanged, paintSpeakers);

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
                state.mic = false;
                setMic(true);
            }, 2500);
        });
        on(E.AudioPlaybackStatusChanged, () => note('sound', live.canPlaybackAudio ? null : {
            icon: 'fa-solid fa-volume-xmark', text: t('vw_note_sound'), label: t('vw_note_sound_on'), onClick: () => live.startAudio()
        }));
        on(E.Disconnected, (reason) => {
            // In entrata non è una linea caduta: ci pensa chi aspetta connect(), con «Voce non disponibile».
            if (state.phase !== 'over' && state.phase !== 'start' && !state.leaving) dropped(reason);
        });
    }

    /** Chiusa da fuori: perché? */
    async function dropped(reason) {
        const R = LK.DisconnectReason;
        if (reason === R.DUPLICATE_IDENTITY) return over(t('vw_elsewhere'));
        if (reason === R.PARTICIPANT_REMOVED) return over(t('vw_removed'), 'vw_back');
        if (reason === R.ROOM_DELETED || reason === R.ROOM_CLOSED) {
            if (isGlobal) return over(t('vw_closed'));
            if (!isPrivate) return over(t('vw_ended'), '', true);
            const waiting = state.phase === 'ringing';
            const id = state.call;
            over(t('vw_ended'), 'vw_again', !waiting);
            if (waiting) {
                try {
                    const data = await K.api('/api/voice/call.php', { body: { action: 'state', call: id } });
                    over(t(data.call.status === 'declined' ? 'vw_declined' : 'vw_no_answer'), 'vw_again');
                } catch (_) {
                    /* resta «Chiamata finita» */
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
        K.clear(ui.body);
        K.clear(ui.foot);
        ui.sub.textContent = t('vw_ended');
        // Un attimo perché il saluto a LiveKit parta prima che la finestra sparisca.
        setTimeout(closeWindow, 200);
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
            const pub = micTrack();
            if (pub && pub.track) await pub.track.restartTrack(capture());
            await openMeter(bars);
        };
        const mic = picker('audioinput', 'in', restart);
        const out = LK.supportsAudioOutputSelection && LK.supportsAudioOutputSelection()
            ? picker('audiooutput', 'out', (id) => room && room.switchActiveDevice('audiooutput', id || 'default')) : null;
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

    // ── Le altre pagine del sito ───────────────────────────────────────────

    const MARK = 'cripsum.voce';
    const bus = 'BroadcastChannel' in window ? new BroadcastChannel(MARK) : null;

    /** Racconta la chiamata alle altre schede: loro mostrano la barra piccola. */
    function tell() {
        const on = state.phase === 'ringing' || state.phase === 'live';
        try {
            if (on) localStorage.setItem(MARK, String(Date.now()));
            else localStorage.removeItem(MARK);
        } catch (_) {
            /* senza memoria la barra compare solo nelle pagine già aperte */
        }
        if (!bus) return;
        bus.postMessage(on ? {
            t: 'state', kind: C.kind, id: C.id, title: C.title, phase: state.phase, since: isGlobal ? 0 : state.since, mic: state.mic, ptt: !!prefs.ptt,
            face: isPrivate ? { id: C.peer.id, f: C.peer.c && C.peer.c.f } : null, img: C.avatar || ''
        } : { t: 'end' });
    }
    if (bus) {
        bus.onmessage = (event) => {
            const command = event.data && event.data.t;
            if (command === 'hi') tell();
            else if (command === 'mic') setMic(!state.mic);
            else if (command === 'leave' && state.phase !== 'over') hangUp();
            else if (command === 'focus') window.focus();
        };
    }
    window.addEventListener('pagehide', () => {
        if (state.phase === 'over' || state.phase === 'start') return;
        state.phase = 'over';
        tell();
        if (room) room.disconnect();
    });
    window.addEventListener('pageshow', (event) => {
        if (event.persisted) window.location.reload();
    });
    window.addEventListener('resize', paintPeople, { passive: true });

    // ── Avvio ──────────────────────────────────────────────────────────────

    if (C.error) {
        ui.title.textContent = C.title || 'Cripsum™';
        over(C.error);
    } else {
        enter();
    }
})();
