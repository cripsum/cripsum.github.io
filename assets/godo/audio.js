/* GODO! — gli effetti sonori del tavolo, sintetizzati con la Web Audio API
 * (nessun file da scaricare). Leggeri e «tattili»: un clic di carta, uno
 * strappo, un colpo sordo, un accordo.
 *
 *   GODOSFX.play('play' | 'draw' | 'deal' | 'wild' | 'reverse' | 'skip' | 'stack' |
 *                'godo' | 'caught' | 'ko' | 'win' | 'lose' | 'hover' | 'tick' | 'shuffle' | 'turn' | 'error', arg)
 *   GODOSFX.volume(0..1), GODOSFX.mute(bool)
 *
 * Il contesto audio parte al primo tocco della pagina (i browser lo vogliono
 * cosi'). Volume e muto stanno nelle preferenze di GODO (localStorage).
 */
(function () {
    'use strict';
    const prefs = window.GODO ? window.GODO.prefs : { vol: 0.6, mute: false };
    let ctx = null;
    let master = null;
    let noiseBuf = null;

    function ensure() {
        if (!ctx) {
            const AC = window.AudioContext || window.webkitAudioContext;
            if (!AC) return null;
            ctx = new AC();
            master = ctx.createGain();
            master.connect(ctx.destination);
            const len = ctx.sampleRate;
            noiseBuf = ctx.createBuffer(1, len, ctx.sampleRate);
            const data = noiseBuf.getChannelData(0);
            for (let i = 0; i < len; i++) data[i] = Math.random() * 2 - 1;
        }
        master.gain.value = prefs.mute ? 0 : Math.max(0, Math.min(1, prefs.vol)) * 0.9;
        if (ctx.state === 'suspended') ctx.resume();
        return ctx;
    }
    ['pointerdown', 'keydown'].forEach((ev) => window.addEventListener(ev, () => ensure(), { once: true, passive: true }));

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
        g.connect(master);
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
        g.gain.exponentialRampToValueAtTime(o.vol || 0.2, t0 + 0.005);
        g.gain.exponentialRampToValueAtTime(0.0001, t0 + (o.dur || 0.1));
        src.connect(f);
        f.connect(g);
        g.connect(master);
        src.start(t0, Math.random() * 0.5);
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
    };

    window.GODOSFX = {
        play(name, arg) {
            try {
                if (SOUNDS[name]) SOUNDS[name](arg);
            } catch (e) { /* niente audio: niente di grave */ }
        },
        volume(v) { prefs.vol = v; if (master) master.gain.value = prefs.mute ? 0 : v * 0.9; },
        mute(m) { prefs.mute = !!m; if (master) master.gain.value = m ? 0 : prefs.vol * 0.9; },
    };
})();
