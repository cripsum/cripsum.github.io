/* GODO! — gli effetti sonori del tavolo, sintetizzati con la Web Audio API
 * (nessun file da scaricare). Leggeri e «tattili»: un clic di carta, uno
 * strappo, un colpo sordo, un accordo.
 *
 *   GODOSFX.play('play' | 'draw' | 'deal' | 'wild' | 'reverse' | 'skip' | 'stack' |
 *                'godo' | 'caught' | 'ko' | 'win' | 'lose' | 'hover' | 'tick' | 'shuffle' | 'turn' | 'error' |
 *                'magnet' | 'clack' | 'glass' | 'peek' | 'thud' | 'pop' | 'fuse' | 'splash' (le carte Caos), arg, pan)
 *   GODOSFX.ding(pan), clink(pan), purr(pan), mew(pan)   gli oggetti del tavolo (world.js)
 *   GODOSFX.ambient('bar' | 'club' | 'salotto' | null)    il sottofondo della stanza (acceso di default)
 *   GODOSFX.music(url | null)                            la musica della stanza caricata dallo staff, in loop
 *   GODOSFX.volume(0..1), GODOSFX.mute(bool)
 *
 * pan: da -1 (sinistra) a 1 (destra), cosi' i suoni degli avversari arrivano dal loro posto.
 * Il contesto audio parte al primo tocco della pagina (i browser lo vogliono
 * cosi'). Volume, muto e sottofondo stanno nelle preferenze di GODO (localStorage).
 */
(function () {
    'use strict';
    const prefs = window.GODO ? window.GODO.prefs : { vol: 0.6, mute: false };
    let ctx = null;
    let master = null;
    let noiseBuf = null;
    let pan = 0;

    function ensure() {
        if (!ctx) {
            const AC = window.AudioContext || window.webkitAudioContext;
            if (!AC) return null;
            ctx = new AC();
            master = ctx.createGain();
            master.connect(ctx.destination);
            const len = ctx.sampleRate * 2;
            noiseBuf = ctx.createBuffer(1, len, ctx.sampleRate);
            const data = noiseBuf.getChannelData(0);
            for (let i = 0; i < len; i++) data[i] = Math.random() * 2 - 1;
        }
        master.gain.value = prefs.mute ? 0 : Math.max(0, Math.min(1, prefs.vol)) * 0.9;
        if (ctx.state === 'suspended') ctx.resume();
        return ctx;
    }
    ['pointerdown', 'keydown'].forEach((ev) => window.addEventListener(ev, () => { ensure(); if (amb.want && !amb.on) ambient(amb.want); }, { once: true, passive: true }));

    /** L'uscita di un suono: col panner stereo se il suono arriva da un posto. */
    function out(c, node, p) {
        const v = p === undefined ? pan : p;
        if (v && c.createStereoPanner) {
            const sp = c.createStereoPanner();
            sp.pan.value = Math.max(-1, Math.min(1, v));
            node.connect(sp);
            sp.connect(master);
            return;
        }
        node.connect(master);
    }

    function tone(o) {
        const c = ensure();
        if (!c || prefs.mute) return;
        const t0 = c.currentTime + (o.delay || 0);
        const osc = c.createOscillator();
        const g = c.createGain();
        osc.type = o.type || 'sine';
        osc.frequency.setValueAtTime(o.f || 440, t0);
        if (o.f2) osc.frequency.exponentialRampToValueAtTime(Math.max(20, o.f2), t0 + (o.dur || 0.15));
        const vol = o.vol || 0.2;
        g.gain.setValueAtTime(0.0001, t0);
        g.gain.exponentialRampToValueAtTime(vol, t0 + (o.attack || 0.006));
        g.gain.exponentialRampToValueAtTime(0.0001, t0 + (o.dur || 0.15));
        osc.connect(g);
        out(c, g, o.pan);
        osc.start(t0);
        osc.stop(t0 + (o.dur || 0.15) + 0.02);
    }

    function noise(o) {
        const c = ensure();
        if (!c || prefs.mute) return;
        const t0 = c.currentTime + (o.delay || 0);
        const src = c.createBufferSource();
        src.buffer = noiseBuf;
        const f = c.createBiquadFilter();
        f.type = o.filter || 'bandpass';
        f.frequency.setValueAtTime(o.freq || 2000, t0);
        if (o.freq2) f.frequency.exponentialRampToValueAtTime(o.freq2, t0 + (o.dur || 0.1));
        f.Q.value = o.q || 1.2;
        const g = c.createGain();
        g.gain.setValueAtTime(0.0001, t0);
        g.gain.exponentialRampToValueAtTime(o.vol || 0.2, t0 + (o.attack || 0.005));
        g.gain.exponentialRampToValueAtTime(0.0001, t0 + (o.dur || 0.1));
        src.connect(f);
        f.connect(g);
        out(c, g, o.pan);
        src.start(t0, Math.random() * 1.5);
        src.stop(t0 + (o.dur || 0.1) + 0.02);
    }

    const SOUNDS = {
        hover() { tone({ type: 'triangle', f: 1700, dur: 0.025, vol: 0.025 }); },
        tick() { tone({ type: 'square', f: 1200, dur: 0.03, vol: 0.04 }); },
        turn() { tone({ type: 'sine', f: 660, dur: 0.12, vol: 0.12 }); tone({ type: 'sine', f: 990, dur: 0.16, vol: 0.1, delay: 0.08 }); },
        play() { noise({ freq: 3200, dur: 0.06, vol: 0.28, q: 0.8 }); tone({ type: 'triangle', f: 520, f2: 260, dur: 0.09, vol: 0.14 }); },
        draw() { noise({ freq: 1800, freq2: 4200, dur: 0.14, vol: 0.16, q: 0.7 }); },
        deal() { noise({ freq: 2600, dur: 0.04, vol: 0.12, q: 1 }); },
        wild() {
            [523, 659, 784, 1047].forEach((f, i) => tone({ type: 'triangle', f, dur: 0.32, vol: 0.09, delay: i * 0.05 }));
            noise({ freq: 600, freq2: 5000, dur: 0.35, vol: 0.08, q: 0.5 });
        },
        reverse() { tone({ type: 'sawtooth', f: 300, f2: 900, dur: 0.18, vol: 0.06 }); tone({ type: 'sawtooth', f: 900, f2: 300, dur: 0.18, vol: 0.06, delay: 0.17 }); },
        skip() { tone({ type: 'sine', f: 160, f2: 70, dur: 0.22, vol: 0.35 }); noise({ freq: 400, dur: 0.08, vol: 0.12 }); },
        stack(n) {
            const k = Math.min(12, Math.max(1, Math.round((n || 2) / 2)));
            tone({ type: 'sawtooth', f: 180 + k * 45, f2: 260 + k * 60, dur: 0.22, vol: 0.09 });
            tone({ type: 'square', f: 90 + k * 20, dur: 0.18, vol: 0.06 });
        },
        godo() { [784, 988, 1175, 1568].forEach((f, i) => tone({ type: 'sine', f, dur: 0.4, vol: 0.12, delay: i * 0.07 })); },
        caught() { tone({ type: 'sawtooth', f: 140, dur: 0.35, vol: 0.12 }); tone({ type: 'square', f: 110, dur: 0.35, vol: 0.06 }); },
        ko() { tone({ type: 'sine', f: 120, f2: 35, dur: 0.6, vol: 0.4 }); noise({ freq: 300, freq2: 80, dur: 0.5, vol: 0.25, filter: 'lowpass' }); },
        shuffle() { for (let i = 0; i < 8; i++) noise({ freq: 2200 + i * 150, dur: 0.05, vol: 0.09, delay: i * 0.045 }); },
        win() { [523, 659, 784, 1047, 1319].forEach((f, i) => tone({ type: 'triangle', f, dur: 0.5, vol: 0.13, delay: i * 0.09 })); },
        lose() { [392, 330, 262].forEach((f, i) => tone({ type: 'triangle', f, dur: 0.4, vol: 0.1, delay: i * 0.12 })); },
        error() { tone({ type: 'square', f: 220, dur: 0.09, vol: 0.06 }); },
        // Le carte Caos: la calamita che tira e la carta che ci si attacca, lo specchio, la lente, il pacco, la bomba.
        magnet() { tone({ type: 'sine', f: 95, f2: 190, dur: 0.42, vol: 0.16, attack: 0.08 }); tone({ type: 'triangle', f: 190, f2: 380, dur: 0.42, vol: 0.05, attack: 0.1 }); },
        clack() { noise({ freq: 2400, dur: 0.035, vol: 0.3, q: 1.6 }); tone({ type: 'triangle', f: 880, f2: 420, dur: 0.07, vol: 0.12 }); },
        glass() { [1760, 2637, 3520].forEach((f, i) => tone({ type: 'sine', f, dur: 0.5 - i * 0.1, vol: 0.07 - i * 0.015, delay: i * 0.012 })); noise({ freq: 5200, dur: 0.05, vol: 0.12, q: 0.8 }); },
        peek() { tone({ type: 'sine', f: 520, f2: 780, dur: 0.3, vol: 0.07, attack: 0.05 }); tone({ type: 'sine', f: 780, f2: 620, dur: 0.35, vol: 0.05, delay: 0.28, attack: 0.05 }); },
        thud() { tone({ type: 'sine', f: 150, f2: 70, dur: 0.16, vol: 0.28 }); noise({ freq: 500, dur: 0.06, vol: 0.12, filter: 'lowpass' }); },
        pop() { tone({ type: 'sine', f: 260, f2: 620, dur: 0.1, vol: 0.18 }); noise({ freq: 1400, freq2: 500, dur: 0.16, vol: 0.1, q: 0.6 }); },
        fuse() { noise({ filter: 'highpass', freq: 3800, dur: 0.75, vol: 0.06, q: 0.6, attack: 0.1 }); },
        splash() { noise({ freq: 900, freq2: 260, dur: 0.16, vol: 0.22, q: 0.8 }); tone({ type: 'sine', f: 240, f2: 110, dur: 0.14, vol: 0.14 }); },
    };

    // ── Il sottofondo della stanza: tutto sintetizzato, molto basso, in loop ──
    const amb = { want: null, on: null, nodes: [], timers: [] };
    function stopAmbient() {
        amb.timers.forEach((t) => clearTimeout(t));
        amb.timers = [];
        amb.nodes.forEach((n) => { try { n.stop ? n.stop() : n.disconnect(); } catch (e) { /* gia' fermo */ } });
        amb.nodes = [];
        amb.on = null;
    }
    /** Un rumore continuo filtrato (chiacchiericcio, pioggia, frigorifero). */
    function bed(c, bus, o) {
        const src = c.createBufferSource();
        src.buffer = noiseBuf;
        src.loop = true;
        const f = c.createBiquadFilter();
        f.type = o.filter || 'bandpass';
        f.frequency.value = o.freq;
        f.Q.value = o.q || 0.7;
        const g = c.createGain();
        g.gain.value = o.vol;
        src.connect(f);
        f.connect(g);
        g.connect(bus);
        src.start(0, Math.random() * 1.5);
        amb.nodes.push(src);
        return g;
    }
    function every(min, max, fn) {
        const loop = () => {
            if (!amb.on) return;
            fn();
            amb.timers.push(setTimeout(loop, min + Math.random() * (max - min)));
        };
        amb.timers.push(setTimeout(loop, min + Math.random() * (max - min)));
    }
    function ambient(room) {
        amb.want = room || null;
        if (!room) {
            stopAmbient();
            return;
        }
        const c = ensure();
        if (!c) return;
        if (amb.on === room) return;
        stopAmbient();
        amb.on = room;
        const bus = c.createGain();
        bus.gain.setValueAtTime(0, c.currentTime);
        bus.gain.linearRampToValueAtTime(1, c.currentTime + 2);
        bus.connect(master);
        amb.nodes.push({ stop: () => bus.disconnect() });
        if (room === 'bar') {
            // chiacchiericcio lontano che sale e scende, qualche bicchiere
            const a = bed(c, bus, { freq: 520, q: 0.6, vol: 0.05 });
            const b = bed(c, bus, { freq: 1150, q: 1.1, vol: 0.022 });
            every(1200, 2600, () => {
                const t = c.currentTime;
                a.gain.linearRampToValueAtTime(0.03 + Math.random() * 0.04, t + 1.2);
                b.gain.linearRampToValueAtTime(0.01 + Math.random() * 0.025, t + 1.2);
            });
            every(4000, 11000, () => tone({ type: 'sine', f: 2300 + Math.random() * 900, dur: 0.35, vol: 0.022, pan: Math.random() * 1.6 - 0.8 }));
        } else if (room === 'club') {
            // pioggia sulla vetrata e un accordo basso lontano
            bed(c, bus, { filter: 'highpass', freq: 2600, q: 0.5, vol: 0.035 });
            every(70, 240, () => noise({ freq: 3500 + Math.random() * 2500, dur: 0.02, vol: 0.008 + Math.random() * 0.02, q: 2, pan: Math.random() * 2 - 1 }));
            [55, 82.4, 110.2].forEach((f) => {
                const o = c.createOscillator();
                o.type = 'sawtooth';
                o.frequency.value = f;
                const lp = c.createBiquadFilter();
                lp.type = 'lowpass';
                lp.frequency.value = 240;
                const g = c.createGain();
                g.gain.value = 0.006;
                o.connect(lp);
                lp.connect(g);
                g.connect(bus);
                o.start();
                amb.nodes.push(o);
            });
        } else {
            // l'orologio, il frigorifero in cucina
            bed(c, bus, { filter: 'lowpass', freq: 170, q: 0.8, vol: 0.05 });
            const hum = c.createOscillator();
            hum.frequency.value = 50;
            const hg = c.createGain();
            hg.gain.value = 0.006;
            hum.connect(hg);
            hg.connect(bus);
            hum.start();
            amb.nodes.push(hum);
            let tick = false;
            every(1000, 1000, () => {
                tick = !tick;
                tone({ type: 'square', f: tick ? 1900 : 1500, dur: 0.014, vol: 0.016, pan: 0.5 });
            });
        }
    }

    // ── La musica della stanza: un file caricato dallo staff (pannello GODO!), in loop e piano sotto gli effetti ──
    // Una traccia sola alla volta: cambiando stanza quella di prima sfuma e si ferma, la nuova sale. Ogni traccia ha
    // la sua sfumatura (el._fade): con un timer solo per tutte, la salita della nuova cancellava la discesa della
    // vecchia, che restava accesa a meta' volume, e a ogni cambio di stanza se ne aggiungeva un'altra.
    const mus = { el: null, url: null, pending: false, old: new Set() };
    const musVol = () => (prefs.mute ? 0 : Math.max(0, Math.min(1, prefs.vol)) * 0.42);
    function fadeTo(el, target, ms, done) {
        clearInterval(el._fade);
        const from = el.volume;
        const t0 = Date.now();
        el._fade = setInterval(() => {
            const k = Math.min(1, (Date.now() - t0) / ms);
            el.volume = Math.max(0, Math.min(1, from + (target - from) * k));
            if (k >= 1) {
                clearInterval(el._fade);
                el._fade = 0;
                if (done) done();
            }
        }, 50);
    }
    /** Ferma del tutto una traccia (anche se stava ancora caricando). */
    function stopTrack(el) {
        clearInterval(el._fade);
        el._fade = 0;
        mus.old.delete(el);
        try {
            el.pause();
            el.removeAttribute('src');
            el.load();
        } catch (e) { /* gia' ferma */ }
    }
    function music(url) {
        url = url || null;
        if (url === mus.url) return;
        const prev = mus.el;
        mus.url = url;
        mus.el = null;
        mus.pending = false;
        // Due cambi di fila: quelle che stavano ancora sfumando si fermano subito.
        mus.old.forEach((el) => stopTrack(el));
        if (prev) {
            if (prev.paused) stopTrack(prev);
            else {
                mus.old.add(prev);
                fadeTo(prev, 0, 700, () => stopTrack(prev));
            }
        }
        if (!url) return;
        const el = new Audio(url);
        el.loop = true;
        el.preload = 'auto';
        el.volume = 0;
        mus.el = el;
        el.play().then(() => {
            // Il file e' arrivato dopo un altro cambio di stanza: questa non deve piu' suonare.
            if (mus.el !== el) {
                stopTrack(el);
                return;
            }
            mus.pending = false;
            fadeTo(el, musVol(), 1600);
        }).catch(() => {
            if (mus.el === el) mus.pending = true; // il browser vuole un tocco prima: riparte al primo
        });
    }
    ['pointerdown', 'keydown'].forEach((ev) => window.addEventListener(ev, () => {
        const el = mus.el;
        if (mus.pending && el) {
            mus.pending = false;
            el.play().then(() => {
                if (mus.el !== el) stopTrack(el);
                else fadeTo(el, musVol(), 1600);
            }).catch(() => { if (mus.el === el) mus.pending = true; });
        }
    }, { passive: true }));

    window.GODOSFX = {
        play(name, arg, p) {
            try {
                pan = p || 0;
                if (SOUNDS[name]) SOUNDS[name](arg);
            } catch (e) { /* niente audio: niente di grave */ }
            pan = 0;
        },
        ding(p) { tone({ type: 'sine', f: 2637, dur: 1.1, vol: 0.12, pan: p }); tone({ type: 'sine', f: 3951, dur: 0.6, vol: 0.05, pan: p }); },
        clink(p) { tone({ type: 'sine', f: 3100 + Math.random() * 500, dur: 0.4, vol: 0.06, pan: p }); tone({ type: 'sine', f: 4700, dur: 0.18, vol: 0.025, pan: p }); },
        purr(p) { for (let i = 0; i < 6; i++) noise({ filter: 'lowpass', freq: 160, dur: 0.12, vol: 0.12, delay: i * 0.11, pan: p, attack: 0.04 }); },
        mew(p) { tone({ type: 'triangle', f: 620, f2: 880, dur: 0.18, vol: 0.08, pan: p }); tone({ type: 'triangle', f: 880, f2: 520, dur: 0.3, vol: 0.08, delay: 0.17, pan: p }); },
        ambient(room) { try { ambient(room); } catch (e) { /* niente audio */ } },
        music(url) { try { music(url); } catch (e) { /* niente musica */ } },
        /** Per le prove del banco: che musica c'e' e se suona. */
        musicState: () => ({ url: mus.url, playing: !!(mus.el && !mus.el.paused), volume: mus.el ? Math.round(mus.el.volume * 100) / 100 : 0, waiting: mus.pending,
            fading: [...mus.old].filter((el) => !el.paused).length }),
        volume(v) { prefs.vol = v; if (master) master.gain.value = prefs.mute ? 0 : v * 0.9; if (mus.el) { clearInterval(mus.el._fade); mus.el.volume = musVol(); } },
        mute(m) { prefs.mute = !!m; if (master) master.gain.value = m ? 0 : prefs.vol * 0.9; if (mus.el) { clearInterval(mus.el._fade); mus.el.volume = musVol(); } },
    };
})();
