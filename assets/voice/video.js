/**
 * Cripsum™ — webcam e schermo condiviso, dentro la finestra della chiamata (call.js).
 *
 * Viaggiano come la voce: dal browser al server della voce, e da lì a chi guarda.
 * Ognuno riceve la copia adatta a quanto è grande il riquadro sul suo schermo;
 * se nessuno guarda, chi manda smette di mandare.
 */
window.CallVideo = (deps) => {
    'use strict';

    const K = window.ChatKit;
    const LK = window.LivekitClient;
    const { h, icon, t } = K;
    const { touch, prefs, savePrefs, lang } = deps;
    const S = LK.Track.Source;
    const media = navigator.mediaDevices || {};

    K.extend({
        vw_share: { it: 'Condividi lo schermo', en: 'Share your screen' },
        vw_share_on: { it: 'Stai mostrando lo schermo', en: 'You are sharing your screen' },
        vw_share_again: { it: 'Cambia schermo o qualità', en: 'Change screen or quality' },
        vw_share_stop: { it: 'Ferma la condivisione', en: 'Stop sharing' },
        vw_share_go: { it: 'Scegli cosa mostrare', en: 'Choose what to show' },
        vw_share_fail: { it: 'La condivisione non è partita. Riprova.', en: 'Sharing did not start. Try again.' },
        vw_share_system: { it: 'Il computer non lascia al browser vedere lo schermo: si sblocca dalle impostazioni sulla privacy del sistema.', en: 'The computer does not let the browser see the screen: unblock it in the system privacy settings.' },
        vw_quality: { it: 'Qualità', en: 'Quality' },
        vw_fps: { it: 'Fotogrammi al secondo', en: 'Frames per second' },
        vw_what: { it: 'Cosa mostri', en: 'What you show' },
        vw_what_motion: { it: 'Giochi e video', en: 'Games and video' },
        vw_what_text: { it: 'Testo e programmi', en: 'Text and apps' },
        vw_with_audio: { it: 'Manda anche l\'audio', en: 'Send the sound too' },
        vw_need: { it: 'Servono {n} Mbit/s in upload', en: 'You need {n} Mbit/s of upload' },
        vw_cam_on: { it: 'Accendi la webcam', en: 'Turn the webcam on' },
        vw_cam_off: { it: 'Spegni la webcam', en: 'Turn the webcam off' },
        vw_cam: { it: 'Webcam', en: 'Webcam' },
        vw_cam_pick: { it: 'Scegli la webcam', en: 'Choose the webcam' },
        vw_cam_flip: { it: 'Gira la fotocamera', en: 'Flip the camera' },
        vw_cam_blocked: { it: 'Il browser blocca la webcam. Si sblocca dall\'icona a sinistra dell\'indirizzo.', en: 'The browser blocks the webcam. Unblock it from the icon to the left of the address.' },
        vw_cam_missing: { it: 'Nessuna webcam trovata.', en: 'No webcam found.' },
        vw_cam_busy: { it: 'La webcam non parte: forse la usa un altro programma.', en: 'The webcam does not start: another program may be using it.' },
        vw_cam_fail: { it: 'La webcam non è partita. Riprova.', en: 'The webcam did not start. Try again.' },
        vw_live_of: { it: 'Schermo di {name}', en: '{name}\'s screen' },
        vw_live_mine: { it: 'Il tuo schermo', en: 'Your screen' },
        vw_live_unable: { it: 'Questo browser non riesce a mostrare lo schermo condiviso.', en: 'This browser cannot show the shared screen.' },
        vw_live_volume: { it: 'Volume della stream', en: 'Stream volume' },
        vw_live_mute: { it: 'Togli l\'audio alla stream', en: 'Mute the stream' },
        vw_live_unmute: { it: 'Riattiva l\'audio della stream', en: 'Unmute the stream' },
        vw_live_close: { it: 'Chiudi la stream', en: 'Close the stream' },
        vw_live_watch: { it: 'Guarda', en: 'Watch' },
        vw_live_more: { it: 'Opzioni della stream', en: 'Stream options' },
        vw_live_open: { it: 'Apri le stream da sole', en: 'Open streams on their own' },
        vw_zoom_off: { it: 'Torna alla misura intera', en: 'Back to full view' },
        vw_viewers: { it: 'Stanno guardando: {n}', en: 'Watching: {n}' },
        vw_pip: { it: 'Finestra staccata', en: 'Picture in picture' },
        vw_full: { it: 'Schermo intero', en: 'Full screen' }
    });

    // ── Qualità ────────────────────────────────────────────────────────────

    const SIZES = { 720: [1280, 720], 1080: [1920, 1080], 1440: [2560, 1440] };
    const LABEL = { 720: '720p', 1080: '1080p', 1440: '2K' };
    // Mbit/s a 30 e a 60 fotogrammi. Uno schermo ha più dettagli di un viso.
    const SCREEN = { 720: [2.5, 4], 1080: [4.5, 7], 1440: [8, 12] };
    const CAM = { 720: [1.7, 2.6], 1080: [3, 4.5], 1440: [6, 9] };
    const rate = (table, q, fps) => table[q][fps > 30 ? 1 : 0];

    const screen = prefs.live = Object.assign({ q: 1080, fps: 60, text: false, audio: true }, prefs.live);
    const cam = prefs.cam = Object.assign({ id: '', q: 720, fps: 30, back: false }, prefs.cam);
    [screen, cam].forEach((p) => {
        if (!SIZES[p.q]) p.q = 720;
        p.fps = p.fps === 60 ? 60 : 30;
    });

    /** Quello che si cattura davvero può essere più piccolo di quello chiesto: uno schermo 1080p resta 1080p. */
    function realQuality(track, wanted) {
        const got = track.getSettings ? track.getSettings() : {};
        const long = Math.max(got.width || 0, got.height || 0);
        const short = Math.min(got.width || 0, got.height || 0);
        if (!long) return wanted;
        return Math.min(wanted, long >= 2400 || short >= 1350 ? 1440 : (long >= 1800 || short >= 1000 ? 1080 : 720));
    }

    // ── H.264 della scheda video ───────────────────────────────────────────
    //
    // A 1080p e 2K a 60 fotogrammi ci arriva solo la scheda video. I browser le
    // passano il lavoro con H.264 «Main»; lasciati fare, trattano la versione
    // base, che va sul processore e non ce la fa. Vale solo per le tracce qui dentro.

    const heavy = new WeakMap(); // traccia → kbit/s da cui partire: senza, i primi venti secondi sono sgranati
    const codecs = () => (window.RTCRtpSender && RTCRtpSender.getCapabilities && RTCRtpSender.getCapabilities('video') || { codecs: [] }).codecs;
    const isH264 = (codec) => codec.mimeType.toLowerCase() === 'video/h264';
    const canH264 = codecs().some(isH264);

    if (window.RTCPeerConnection && !window.RTCPeerConnection.cripsum) {
        const PC = window.RTCPeerConnection.prototype;
        const { createOffer, setRemoteDescription } = PC;
        window.RTCPeerConnection.cripsum = true;
        const sending = (pc) => pc.getTransceivers().filter((row) => row.sender.track && heavy.has(row.sender.track));
        PC.createOffer = function (...args) {
            const all = codecs();
            const main = all.filter((codec) => isH264(codec) && /packetization-mode=1/.test(codec.sdpFmtpLine || '') && /profile-level-id=4d00/i.test(codec.sdpFmtpLine || ''));
            if (main.length) {
                sending(this).forEach((row) => {
                    try {
                        row.setCodecPreferences([...main, ...all.filter((codec) => !isH264(codec))]);
                    } catch (_) {
                        /* resta la scelta del browser */
                    }
                });
            }
            return createOffer.apply(this, args);
        };
        PC.setRemoteDescription = function (description, ...rest) {
            const start = description && description.type === 'answer' ? Math.max(0, ...sending(this).map((row) => heavy.get(row.sender.track))) : 0;
            if (start) {
                const sdp = description.sdp.replace(/a=fmtp:\d+ [^\r\n]*profile-level-id[^\r\n]*/g, (line) => line.replace(/;x-google-start-bitrate=\d+/g, '') + ';x-google-start-bitrate=' + start);
                return setRemoteDescription.call(this, { type: description.type, sdp }, ...rest);
            }
            return setRemoteDescription.call(this, description, ...rest);
        };
    }

    // ── Pezzi comuni ───────────────────────────────────────────────────────

    /** Scelta a pezzi: uno solo è acceso. options: [valore, testo] */
    function pieces(label, options, value, onPick) {
        const buttons = options.map(([key, text]) => h('button', {
            type: 'button', role: 'radio', 'aria-checked': String(key === value),
            onClick: () => {
                buttons.forEach((b, i) => b.setAttribute('aria-checked', String(options[i][0] === key)));
                onPick(key);
            }
        }, text));
        const box = h('div', { class: 'vq__row' }, h('span', { class: 'vs__label' }, label), h('div', { class: 'vq__set', role: 'radiogroup', 'aria-label': label }, buttons));
        return { el: box, limit: (ok) => buttons.forEach((b, i) => (b.disabled = !ok(options[i][0]))) };
    }

    const me = () => deps.room() && deps.room().localParticipant;
    const mine = (source) => {
        const pub = me() && me().getTrackPublication(source);
        return pub && pub.track ? pub : null;
    };
    async function drop(source) {
        const pub = mine(source);
        if (pub) await me().unpublishTrack(pub.track, true).catch(() => {});
    }

    /** Si può mandare video in questa stanza? Nella voce globale lo decide lo staff. */
    function allowed() {
        const rules = me() && me().permissions;
        return !!rules && rules.canPublish && (!rules.canPublishSources.length || rules.canPublishSources.includes(1)); // 1 = webcam
    }

    /** Il tasto dello schermo non c'è sui telefoni: il sistema non lo permette. */
    const canShare = !touch && !!media.getDisplayMedia;
    const canCam = !!media.getUserMedia;

    // ── Schermo ────────────────────────────────────────────────────────────

    let starting = false;

    async function askShare() {
        const p = Object.assign({}, screen);
        const need = h('span');
        const paint = () => (need.textContent = t('vw_need', { n: rate(SCREEN, p.q, p.fps).toLocaleString(lang) }));
        const pick = (key) => (value) => {
            p[key] = value;
            paint();
        };
        const sound = h('input', { type: 'checkbox' });
        sound.checked = p.audio;
        sound.addEventListener('change', () => (p.audio = sound.checked));
        paint();
        const body = h('div', { class: 'vq' },
            pieces(t('vw_quality'), [[720, '720p'], [1080, '1080p'], [1440, '2K']], p.q, pick('q')).el,
            pieces(t('vw_fps'), [[30, '30'], [60, '60']], p.fps, pick('fps')).el,
            pieces(t('vw_what'), [[false, t('vw_what_motion')], [true, t('vw_what_text')]], p.text, pick('text')).el,
            h('label', { class: 'ck-switch' }, h('span', null, t('vw_with_audio')), sound, h('i')),
            h('p', { class: 'vq__need' }, icon('fa-solid fa-arrow-up-from-bracket'), need));
        const go = await K.dialog({
            title: t('vw_share'), body,
            actions: [{ label: t('cancel'), value: null, kind: 'ghost' }, { label: t('vw_share_go'), value: true, kind: 'primary' }]
        });
        if (!go) return;
        Object.assign(screen, p);
        savePrefs();
        return share(p);
    }

    async function share(p) {
        const room = deps.room();
        if (!room || starting) return;
        const [width, height] = SIZES[p.q];
        // Con tutto lo schermo il computer manda ogni suono, comprese le voci della chiamata: gli altri si
        // sentirebbero due volte. Dove il browser le sa togliere si manda, altrove si manda solo l'audio di una scheda.
        const own = !!(media.getSupportedConstraints && media.getSupportedConstraints().restrictOwnAudio);
        let stream;
        starting = true;
        try {
            stream = await media.getDisplayMedia({
                video: { width: { max: width }, height: { max: height }, frameRate: { ideal: p.fps, max: p.fps } },
                audio: p.audio ? Object.assign({ echoCancellation: false, noiseSuppression: false, autoGainControl: false, channelCount: 2 }, own ? { restrictOwnAudio: true } : {}) : false,
                systemAudio: p.audio && own ? 'include' : 'exclude',
                windowAudio: p.audio ? 'window' : 'exclude',
                surfaceSwitching: 'include', selfBrowserSurface: 'exclude', monitorTypeSurfaces: 'include'
            });
        } catch (error) {
            starting = false;
            if (/system/i.test(error.message || '')) K.toast(t('vw_share_system'), 'error');
            else if (!['NotAllowedError', 'AbortError'].includes(error.name)) K.toast(t('vw_share_fail'), 'error'); // ha chiuso la scelta: niente da dire
            return;
        }
        const [video, sound] = [stream.getVideoTracks()[0], stream.getAudioTracks()[0]];
        const quit = () => stream.getTracks().forEach((track) => track.stop());
        try {
            if (deps.room() !== room || !allowed()) return quit();
            await stopShare(); // quella di prima, se sta cambiando schermo
            video.contentHint = p.text ? 'text' : 'motion';
            video.addEventListener('ended', () => stopShare(video)); // «Interrompi condivisione» del browser
            const q = realQuality(video, p.q);
            const mbit = rate(SCREEN, q, p.fps);
            if (canH264) heavy.set(video, Math.round(mbit * 500));
            await room.localParticipant.publishTrack(new LK.LocalVideoTrack(video, undefined, true), {
                source: S.ScreenShare, name: 'schermo-' + q + '-' + p.fps,
                videoCodec: canH264 ? 'h264' : 'vp8', backupCodec: false,
                simulcast: q > 720, screenShareSimulcastLayers: [new LK.VideoPreset(1280, 720, 2e6, 30)],
                screenShareEncoding: { maxBitrate: mbit * 1e6, maxFramerate: p.fps },
                // Se non ce la fa: nei giochi cala la nitidezza, con il testo cala il movimento.
                degradationPreference: p.text ? 'maintain-resolution' : 'maintain-framerate'
            });
            if (sound && deps.room() === room && video.readyState === 'live') {
                await room.localParticipant.publishTrack(new LK.LocalAudioTrack(sound, undefined, true), {
                    source: S.ScreenShareAudio, audioPreset: { maxBitrate: 160000 }, forceStereo: true, dtx: false, red: false
                });
            }
            if (deps.room() !== room || video.readyState !== 'live') quit();
        } catch (_) {
            quit();
            if (deps.room() === room) {
                await stopShare();
                K.toast(t('vw_share_fail'), 'error');
            }
        } finally {
            starting = false;
            deps.changed();
        }
    }

    /** `only`: ferma solo se è ancora quella traccia. */
    async function stopShare(only) {
        const pub = mine(S.ScreenShare);
        if (only && pub && pub.track.mediaStreamTrack !== only) return;
        await drop(S.ScreenShareAudio);
        await drop(S.ScreenShare);
        deps.changed();
    }

    function shareButton(anchor) {
        if (!mine(S.ScreenShare)) return askShare();
        K.menu(anchor, [
            { label: t('vw_share_again'), icon: 'fa-solid fa-display', onSelect: askShare },
            { label: t('vw_share_stop'), icon: 'fa-solid fa-xmark', danger: true, onSelect: () => stopShare() }
        ], { sheet: touch });
    }

    // ── Webcam ─────────────────────────────────────────────────────────────

    const camOptions = (p) => {
        const [width, height] = SIZES[p.q];
        const which = touch ? { facingMode: p.back ? 'environment' : 'user' } : { deviceId: p.id || undefined };
        return Object.assign({ resolution: { width, height, frameRate: p.fps } }, which);
    };
    const camProblem = (error) => t(['NotAllowedError', 'SecurityError'].includes(error && error.name) ? 'vw_cam_blocked'
        : (['NotFoundError', 'OverconstrainedError'].includes(error && error.name) ? 'vw_cam_missing' : 'vw_cam_busy'));

    async function cameras() {
        try {
            return (await media.enumerateDevices()).filter((d) => d.kind === 'videoinput' && d.deviceId && d.label);
        } catch (_) {
            return [];
        }
    }
    const cameraMenu = (anchor, list, onPick) => K.menu(anchor, [{ deviceId: '', label: t('vw_default') }, ...list].map((d) => ({
        label: d.label, icon: (cam.id || '') === d.deviceId ? 'fa-solid fa-check' : '', onSelect: () => onPick(d.deviceId)
    })), { sheet: touch });

    /** L'anteprima: la webcam non parte mai da sola, nemmeno se prima era accesa. */
    async function askCam() {
        const view = h('video', { class: 'vq__view' });
        view.muted = view.autoplay = view.playsInline = true;
        const problem = h('p', { class: 'vq__problem', hidden: true });
        const name = h('span', null, t('vw_default'));
        let track = null;
        let opening = 0;

        const quality = pieces(t('vw_quality'), [[720, '720p'], [1080, '1080p'], [1440, '2K']], cam.q, (value) => again({ q: value }));
        const frames = pieces(t('vw_fps'), [[30, '30'], [60, '60']], cam.fps, (value) => again({ fps: value }));
        const close = () => {
            opening += 1;
            if (track) track.stop();
            track = null;
        };
        async function again(change) {
            Object.assign(cam, change || {});
            savePrefs();
            close();
            const turn = opening;
            let next;
            try {
                next = await LK.createLocalVideoTrack(camOptions(cam));
            } catch (error) {
                if (turn !== opening) return;
                problem.textContent = camProblem(error);
                problem.hidden = false;
                view.srcObject = null;
                return;
            }
            if (turn !== opening) return next.stop();
            track = next;
            problem.hidden = true;
            track.attach(view);
            view.classList.toggle('is-back', touch && cam.back);
            const can = track.mediaStreamTrack.getCapabilities ? track.mediaStreamTrack.getCapabilities() : {};
            const most = (key) => (can[key] && can[key].max) || Infinity;
            quality.limit((q) => q === 720 || Math.max(most('width'), most('height')) >= SIZES[q][0]);
            frames.limit((fps) => fps === 30 || most('frameRate') >= 50);
            const found = (await cameras()).find((d) => d.deviceId === (cam.id || track.mediaStreamTrack.getSettings().deviceId));
            if (turn === opening && found) name.textContent = found.label;
        }

        const body = h('div', { class: 'vq' },
            h('div', { class: 'vq__box' }, view, problem,
                touch ? h('button', { type: 'button', class: 'vq__flip', title: t('vw_cam_flip'), 'aria-label': t('vw_cam_flip'), onClick: () => again({ back: !cam.back }) }, icon('fa-solid fa-camera-rotate')) : null),
            touch ? null : h('button', {
                type: 'button', class: 'vs__pick', 'aria-haspopup': 'menu', 'aria-label': t('vw_cam_pick'),
                onClick: async (event) => cameraMenu(event.currentTarget, await cameras(), (id) => again({ id }))
            }, name, icon('fa-solid fa-chevron-down')),
            quality.el, frames.el);
        again();
        const go = await K.dialog({
            title: t('vw_cam'), body,
            actions: [{ label: t('cancel'), value: null, kind: 'ghost' }, { label: t('vw_cam_on'), value: true, kind: 'primary', onClick: () => (track ? undefined : false) }]
        });
        const chosen = track;
        track = null;
        opening += 1;
        if (chosen) chosen.detach(view);
        if (!go || !chosen) return void (chosen && chosen.stop());
        return sendCam(chosen);
    }

    async function sendCam(track) {
        const room = deps.room();
        try {
            if (!room || !allowed()) return track.stop();
            await drop(S.Camera);
            const q = realQuality(track.mediaStreamTrack, cam.q);
            const big = canH264 && (q > 720 || cam.fps > 30);
            const mbit = rate(CAM, q, cam.fps);
            if (big) heavy.set(track.mediaStreamTrack, Math.round(mbit * 500));
            await room.localParticipant.publishTrack(track, {
                source: S.Camera, name: 'webcam', videoCodec: big ? 'h264' : 'vp8', backupCodec: false, simulcast: true,
                videoEncoding: { maxBitrate: mbit * 1e6, maxFramerate: cam.fps },
                videoSimulcastLayers: big ? [LK.VideoPresets.h360, LK.VideoPresets.h720].slice(0, q > 720 ? 2 : 1) : [LK.VideoPresets.h180, LK.VideoPresets.h360]
            });
            if (deps.room() !== room) track.stop();
        } catch (_) {
            track.stop();
            if (deps.room() === room) K.toast(t('vw_cam_fail'), 'error');
        } finally {
            deps.changed();
        }
    }

    async function stopCam() {
        await drop(S.Camera);
        deps.changed();
    }

    /** A webcam accesa si cambia al volo; da spenta vale per la prossima volta. */
    async function useCam(change) {
        Object.assign(cam, change);
        savePrefs();
        const pub = mine(S.Camera);
        if (!pub) return;
        try {
            await pub.track.restartTrack(camOptions(cam));
        } catch (error) {
            K.toast(camProblem(error), 'error');
            await stopCam();
        }
        deps.changed();
    }
    const pickCam = async (anchor) => cameraMenu(anchor, await cameras(), (id) => useCam({ id }));
    const flip = () => useCam({ back: !cam.back });

    // ── Il riquadro di uno schermo ─────────────────────────────────────────

    /** Il browser mette in pausa un video tolto dalla pagina (impostazioni aperte) o uscito dal riquadro del telefono. */
    const roll = (video) => video.paused && video.srcObject && !document.hidden && video.play().catch(() => {});

    /** Mette una traccia in un <video>, e toglie quella di prima. */
    function plug(video, track) {
        if (video.cripsumTrack === track) return void roll(video);
        if (video.cripsumTrack) video.cripsumTrack.detach(video);
        video.cripsumTrack = track;
        if (track) track.attach(video);
        else video.srcObject = null;
        video.muted = true; // il suono passa a parte, con il suo volume
    }

    // ── Ingrandire una stream ──────────────────────────────────────────────
    //
    // Con la rotella il punto sotto al mouse resta fermo, trascinando ci si sposta; su telefono con
    // due dita. Il <video> cresce davvero, invece di essere disegnato più grande: così LiveKit
    // chiede da sé la copia più nitida, e la lascia quando si torna alla misura intera.

    const MOST = 6;

    /** box: il riquadro che taglia. can(): adesso si può? turned(z): quanto è ingrandita. */
    function lens(el, box, video, can, turned) {
        let z = 1;                     // adesso
        let to = 1;                    // dove sta andando
        let mid = { x: 0.5, y: 0.5 };  // il punto dell'immagine che sta al centro
        let pin = null;                // il punto che resta fermo mentre cambia la misura
        let frame = 0;
        let moved = false;
        const fingers = new Map();

        /** L'immagine a misura intera dentro al riquadro, senza le bande nere. */
        const fit = () => {
            const [W, H] = [box.clientWidth || 1, box.clientHeight || 1];
            const k = Math.min(W / (video.videoWidth || 16), H / (video.videoHeight || 9));
            return { W, H, w: (video.videoWidth || 16) * k, h: (video.videoHeight || 9) * k };
        };
        const hold = (at, room, size) => (size <= room ? 0.5 : Math.min(1 - room / size / 2, Math.max(room / size / 2, at)));

        function draw() {
            const { W, H, w, h: hh } = fit();
            if (pin) mid = { x: pin.u - (pin.x - W / 2) / (w * z), y: pin.v - (pin.y - H / 2) / (hh * z) };
            mid = { x: hold(mid.x, W, w * z), y: hold(mid.y, H, hh * z) };
            Object.assign(video.style, z === 1 ? { width: '', height: '', left: '', top: '' } : {
                width: W * z + 'px', height: H * z + 'px',
                left: W / 2 - W * z / 2 + (0.5 - mid.x) * w * z + 'px', top: H / 2 - H * z / 2 + (0.5 - mid.y) * hh * z + 'px'
            });
        }
        function step() {
            z = Math.abs(to - z) < 0.004 * to ? to : z + (to - z) * 0.28;
            draw();
            if (z !== to) frame = requestAnimationFrame(step);
            else pin = null;
        }
        /** Ingrandisce a `next`, tenendo fermo il punto x,y dello schermo. `now`: senza scivolare. */
        function go(next, x, y, now) {
            const { W, H, w, h: hh } = fit();
            const area = box.getBoundingClientRect();
            const [px, py] = x === undefined ? [W / 2, H / 2] : [x - area.left, y - area.top];
            pin = { x: px, y: py, u: mid.x + (px - W / 2) / (w * z), v: mid.y + (py - H / 2) / (hh * z) };
            to = Math.min(MOST, next < 1.03 ? 1 : next);
            el.classList.toggle('is-zoom', to > 1);
            turned(to);
            cancelAnimationFrame(frame);
            if (now || K.reducedMotion()) z = to;
            step();
        }
        function pan(dx, dy) {
            if (z !== to) go(to, undefined, undefined, true);
            const { w, h: hh } = fit();
            mid = { x: mid.x - dx / (w * z), y: mid.y - dy / (hh * z) };
            draw();
        }

        const outside = (event) => !!event.target.closest('.vl, .vl__corner');
        el.addEventListener('wheel', (event) => {
            if (!can() || outside(event)) return;
            const size = event.deltaY * (event.deltaMode === 1 ? 33 : (event.deltaMode === 2 ? 300 : 1));
            // Due dita che si allargano sul touchpad arrivano come rotella con Ctrl, a passi piccoli.
            const force = event.ctrlKey && Math.abs(size) < 50 ? 0.012 : 0.0022;
            const next = Math.max(1, to * Math.exp(-Math.max(-150, Math.min(150, size)) * force));
            if (to === 1 && next === 1 && !event.ctrlKey) return; // già intera: la rotella scorre la pagina
            event.preventDefault();
            go(next, event.clientX, event.clientY);
        }, { passive: false });

        el.addEventListener('pointerdown', (event) => {
            if (event.button || !can() || outside(event)) return;
            if (!fingers.size) moved = false;
            fingers.set(event.pointerId, { x: event.clientX, y: event.clientY });
            if (to > 1) el.setPointerCapture(event.pointerId); // anche se il mouse esce subito dal riquadro
        });
        el.addEventListener('pointermove', (event) => {
            const was = fingers.get(event.pointerId);
            if (!was) return;
            if (!event.buttons) return void fingers.delete(event.pointerId); // lasciato fuori dal riquadro
            const is = { x: event.clientX, y: event.clientY };
            const other = [...fingers].find(([id]) => id !== event.pointerId);
            if (!moved && (other || to > 1)) {
                if (Math.hypot(is.x - was.x, is.y - was.y) < 4) return;
                moved = true;
                fingers.forEach((_, id) => el.hasPointerCapture(id) || el.setPointerCapture(id));
                el.classList.add('is-drag');
            }
            if (!moved) return;
            fingers.set(event.pointerId, is);
            if (other) {
                const o = other[1];
                const wide = (a) => Math.max(20, Math.hypot(a.x - o.x, a.y - o.y));
                go(Math.max(1, z * wide(is) / wide(was)), (is.x + o.x) / 2, (is.y + o.y) / 2, true);
                pan((is.x - was.x) / 2, (is.y - was.y) / 2);
            } else pan(is.x - was.x, is.y - was.y);
        });
        const lift = (event) => {
            fingers.delete(event.pointerId);
            if (!fingers.size) el.classList.remove('is-drag');
        };
        el.addEventListener('pointerup', lift);
        el.addEventListener('pointercancel', lift);
        // Un trascinamento non è un clic. Un clic da ingrandita torna alla misura intera, non alla griglia.
        el.addEventListener('click', (event) => {
            if (outside(event)) return;
            const dragged = moved && event.detail > 0; // detail 0: da tastiera
            moved = false;
            if (!dragged && to === 1) return;
            event.stopPropagation();
            if (!dragged) go(1);
        }, true);

        const again = () => to > 1 && z === to && draw();
        video.addEventListener('resize', again);
        if ('ResizeObserver' in window) new ResizeObserver(again).observe(box);
        return { whole: () => to > 1 && go(1) };
    }

    const round = (name, label, onClick) => h('button', { type: 'button', class: 'vl__btn', title: label, 'aria-label': label, onClick }, icon(name));

    /** who: { id, mine, name, label } — label è il nome già disegnato con il suo stile. */
    function buildLive(who, onHit) {
        const video = h('video');
        video.muted = video.autoplay = video.playsInline = true;
        video.addEventListener('pause', () => video.isConnected && roll(video));
        const el = h('div', { class: 'vp is-live' });
        const still = h('canvas', { class: 'vl__still' }); // l'ultima immagine, quando si chiude
        const box = h('span', { class: 'vl__box' }, video);
        const zoomed = h('button', { type: 'button', class: 'vl__pill vl__zoom', hidden: true, title: t('vw_zoom_off'), 'aria-label': t('vw_zoom_off'), onClick: () => view.whole() });
        const quality = h('span', { class: 'vl__pill is-wide' });
        const count = h('span');
        const eyes = h('span', { class: 'vl__pill is-wide' }, icon('fa-solid fa-eye'), count);
        // Su telefono nella barra non c'è posto per il cursore: il tasto apre il menu, che ce l'ha.
        const speaker = round('fa-solid fa-volume-high', t('vw_live_mute'), () => (touch && !document.fullscreenElement ? deps.menu(who.identity, speaker) : deps.hush(who.id)));
        const range = deps.slide(t('vw_live_volume'), (value) => deps.setVolume(who.id, value), 'vl__range is-wide');
        const pip = document.pictureInPictureEnabled && !touch ? round('fa-regular fa-window-restore', t('vw_pip'), () => {
            (document.pictureInPictureElement === video ? document.exitPictureInPicture() : video.requestPictureInPicture()).catch(() => {});
        }) : null;
        if (pip) pip.classList.add('is-wide');
        const full = round('fa-solid fa-expand', t('vw_full'), () => fullScreen(face));
        const shut = () => {
            if (document.fullscreenElement === el) document.exitFullscreen().catch(() => {});
            if (document.pictureInPictureElement === video) document.exitPictureInPicture().catch(() => {});
            deps.watch(who.identity, false);
        };
        const note = h('p', { class: 'vl__note', hidden: true }, t('vw_live_unable'));
        const silent = h('i', { class: 'vl__silent fa-solid fa-volume-xmark', hidden: true });
        const hit = h('button', { type: 'button', class: 'vp__hit', onClick: onHit });
        el.append(box, still, note, h('span', { class: 'vl__watch', 'aria-hidden': 'true' }, icon('fa-solid fa-play'), t('vw_live_watch')), hit, h('div', { class: 'vl' },
            h('b', { class: 'vl__live' }, 'LIVE'), h('span', { class: 'vl__name' }, who.label), silent,
            h('span', { class: 'vl__tools' }, quality, eyes, zoomed, speaker, range.el, pip, full, who.mine ? null : round('fa-solid fa-xmark', t('vw_live_close'), shut))));
        // Da piccola: chiudi, e il resto nel menu. Lo stesso menu col tasto destro, anche in grande.
        if (!who.mine) {
            const more = round('fa-solid fa-ellipsis', t('vw_live_more'), () => deps.menu(who.identity, more));
            more.setAttribute('aria-haspopup', 'menu');
            const close = round('fa-solid fa-xmark', t('vw_live_close'), shut);
            close.classList.add('is-close');
            el.append(h('span', { class: 'vl__corner' }, more, close));
            el.addEventListener('contextmenu', (event) => {
                if (document.fullscreenElement) return;
                event.preventDefault();
                deps.menu(who.identity, { x: event.clientX, y: event.clientY });
            });
        }
        const view = lens(el, box, video, () => !el.classList.contains('is-shut') && (el.classList.contains('is-stage') || document.fullscreenElement === el), (z) => {
            zoomed.hidden = z === 1;
            zoomed.textContent = Math.round(z * 100) + '%';
        });
        el.addEventListener('fullscreenchange', () => document.fullscreenElement === el || el.classList.contains('is-stage') || view.whole());
        video.addEventListener('loadeddata', () => el.classList.remove('is-wait'));

        // A schermo intero la barra sparisce quando il mouse sta fermo.
        let idle = null;
        const wake = () => {
            el.classList.remove('is-idle');
            clearTimeout(idle);
            idle = setTimeout(() => el.classList.toggle('is-idle', document.fullscreenElement === el), 2500);
        };
        ['pointermove', 'pointerdown', 'fullscreenchange'].forEach((name) => el.addEventListener(name, wake));

        const face = {
            live: true, el, hit, video, name: who.name,
            whole: () => document.fullscreenElement === el || view.whole(),
            /** Prima di chiudere: resta l'ultima immagine, in piccolo. */
            freeze() {
                view.whole();
                if (!video.videoWidth) return;
                still.width = 480;
                still.height = Math.round(480 * video.videoHeight / video.videoWidth);
                still.getContext('2d').drawImage(video, 0, 0, still.width, still.height);
            },
            paint({ pub, sound, viewers, open }) {
                // Riaperta: l'immagine ferma resta finché non arriva quella vera.
                if (open && el.classList.contains('is-shut')) el.classList.add('is-wait');
                el.classList.toggle('is-shut', !open);
                plug(video, (open && pub.track) || null);
                const [, q, fps] = /^schermo-(720|1080|1440)-(30|60)$/.exec(pub.trackName || '') || [];
                quality.textContent = q ? LABEL[q] + ' ' + fps : '';
                quality.hidden = !q;
                count.textContent = String(viewers);
                eyes.title = t('vw_viewers', { n: viewers });
                speaker.hidden = range.el.hidden = who.mine || !sound;
                const volume = deps.volume(who.id);
                range.set(volume);
                silent.hidden = !open || who.mine || !sound || volume > 0;
                speaker.firstChild.className = 'fa-solid ' + (volume ? 'fa-volume-high' : 'fa-volume-xmark');
                speaker.title = t(touch ? 'vw_live_more' : (volume ? 'vw_live_mute' : 'vw_live_unmute'));
                speaker.setAttribute('aria-label', speaker.title);
            },
            unable: () => (note.hidden = false),
            /** Da piccolo a grande, o ritorno: la barra compare e il video le fa posto, senza scatti. */
            turn(stage, how) {
                const under = 'calc(100% - ' + (window.innerWidth < 680 ? 46 : 54) + 'px)';
                const bar = el.querySelector('.vl');
                return [
                    box.animate(stage ? [{ height: '100%' }, { height: under }] : [{ height: under }, { height: '100%' }], how),
                    bar.animate([{ opacity: 0 }, { opacity: 1 }], { duration: 200, delay: 110, easing: 'linear', fill: 'backwards' })
                ];
            }
        };
        return face;
    }

    function fullScreen(face) {
        if (document.fullscreenElement) return void document.exitFullscreen().catch(() => {});
        if (face.el.requestFullscreen) {
            face.el.requestFullscreen().then(() => touch && layDown(), () => {});
        } else if (face.video.webkitEnterFullscreen) face.video.webkitEnterFullscreen(); // iPhone: solo il video, non il riquadro
    }
    /** Su telefono lo schermo intero si gira da sé; dove non si può resta com'è. */
    function layDown() {
        const turn = window.screen.orientation && window.screen.orientation.lock;
        if (turn) window.screen.orientation.lock('landscape').catch(() => {});
    }

    // ── Il telefono resta acceso mentre si guarda ──────────────────────────

    let lamp = null;
    let wanted = false;
    async function awake(on) {
        wanted = on;
        if (!on && lamp) {
            lamp.release().catch(() => {});
            lamp = null;
        } else if (on && !lamp && navigator.wakeLock && !document.hidden) {
            lamp = 'attesa';
            lamp = await navigator.wakeLock.request('screen').catch(() => null);
            if (!lamp) return;
            lamp.addEventListener('release', () => (lamp = null));
            if (!wanted) awake(false);
        }
    }
    document.addEventListener('visibilitychange', () => {
        if (document.hidden) return;
        if (wanted) awake(true);
        deps.changed(); // su telefono, a pagina coperta, i video si fermano
    });

    // ── Com'è messa la mia stream ──────────────────────────────────────────

    /** «1920×1080, 58 fps», e chi la frena. Null se non sto mostrando niente. */
    async function report() {
        const pub = mine(S.ScreenShare);
        if (!pub || !pub.track.sender) return null;
        let best = null;
        (await pub.track.sender.getStats()).forEach((row) => {
            if (row.type === 'outbound-rtp' && row.frameWidth && row.framesPerSecond && (!best || row.frameWidth > best.frameWidth)) best = row;
        });
        return best ? { text: best.frameWidth + '×' + best.frameHeight + ', ' + Math.round(best.framesPerSecond) + ' fps', why: best.qualityLimitationReason || '' } : { text: '', why: '' };
    }

    return {
        S, allowed, canShare, canCam, pieces, plug, buildLive, fullScreen, awake, report,
        shareButton, stopShare, stopCam, askCam, pickCam, flip,
        sharing: () => !!mine(S.ScreenShare), camOn: () => !!mine(S.Camera),
        busy: () => starting, // sta partendo, o cambiando, lo schermo condiviso
        mirrored: () => !(touch && cam.back)
    };
};
