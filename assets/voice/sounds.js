/**
 * Cripsum™ — i suoni brevi della chiamata (call.js).
 *
 * Li disegna il browser, non c'è nessun file da scaricare. Ogni suono ha il suo
 * contrario: sale quando qualcosa si accende o qualcuno entra, scende quando
 * finisce. Microfono e webcam sono più corti e più piano, capitano più spesso.
 */
window.CallSounds = (() => {
    'use strict';

    // Ogni nota: [frequenza, quando parte, quanto dura], in hertz e secondi.
    const SOUNDS = {
        join: { level: 0.12, notes: [[523.25, 0, 0.18], [783.99, 0.09, 0.26]] },
        leave: { level: 0.12, notes: [[783.99, 0, 0.16], [523.25, 0.09, 0.22]] },
        micOn: { level: 0.08, notes: [[587.33, 0, 0.08], [880, 0.055, 0.13]] },
        micOff: { level: 0.08, notes: [[587.33, 0, 0.08], [392, 0.055, 0.15]] },
        deafOn: { level: 0.1, notes: [[493.88, 0, 0.1], [369.99, 0.065, 0.1], [246.94, 0.13, 0.19]] },
        deafOff: { level: 0.1, notes: [[246.94, 0, 0.1], [369.99, 0.065, 0.1], [493.88, 0.13, 0.19]] },
        liveOn: { level: 0.11, notes: [[659.25, 0, 0.13], [830.61, 0.08, 0.13], [987.77, 0.16, 0.3]] },
        liveOff: { level: 0.11, notes: [[987.77, 0, 0.13], [830.61, 0.08, 0.13], [659.25, 0.16, 0.26]] },
        camOn: { level: 0.07, notes: [[987.77, 0, 0.07], [1318.51, 0.06, 0.14]] },
        camOff: { level: 0.07, notes: [[1318.51, 0, 0.07], [987.77, 0.06, 0.14]] },
        ring: { level: 0.045, flat: true, notes: [[425, 0, 1]] } // il «tuu» di chi aspetta la risposta
    };

    const waves = new WeakMap(); // un timbro per AudioContext: una nota piena, non un fischio
    function wave(ctx) {
        if (!waves.has(ctx)) waves.set(ctx, ctx.createPeriodicWave(new Float32Array(5), new Float32Array([0, 1, 0.3, 0.12, 0.05])));
        return waves.get(ctx);
    }

    /** `volume`: 1 è quello normale. */
    function play(ctx, name, volume = 1) {
        const sound = SOUNDS[name];
        const level = sound.level * volume;
        sound.notes.forEach(([frequency, start, length]) => {
            const osc = ctx.createOscillator();
            const gain = ctx.createGain();
            const at = ctx.currentTime + start;
            const end = at + length;
            osc.frequency.value = frequency;
            gain.gain.setValueAtTime(0, at);
            if (sound.flat) {
                gain.gain.linearRampToValueAtTime(level, at + 0.02);
                gain.gain.setValueAtTime(level, end - 0.05);
            } else {
                // Come un tasto percosso: parte subito e si spegne da sola.
                osc.setPeriodicWave(wave(ctx));
                gain.gain.linearRampToValueAtTime(level, at + 0.006);
                gain.gain.exponentialRampToValueAtTime(level * 0.03, end - 0.01);
            }
            gain.gain.linearRampToValueAtTime(0, end);
            osc.connect(gain).connect(ctx.destination);
            osc.start(at);
            osc.stop(end + 0.02);
        });
    }

    return { play, names: Object.keys(SOUNDS) };
})();
