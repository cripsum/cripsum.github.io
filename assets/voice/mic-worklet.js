/**
 * Cripsum™ — la voce passa di qui a pezzi di 10 millisecondi: RNNoise toglie i
 * rumori (ventole, tastiera, strada), la soglia chiude il microfono quando non si
 * parla. Lo carica mic.js.
 */
const FRAME = 480; // 10 ms a 48 kHz, la misura di RNNoise
const HOLD = 30;   // pezzi in cui resta aperto dopo l'ultima parola

class CripsumMic extends AudioWorkletProcessor {
    constructor({ processorOptions: options }) {
        super();
        this.alive = true;
        this.strong = options.strong;
        this.gate = options.gate;
        this.wasm = options.wasm;
        this.fill = 0;
        this.frame = new Float32Array(FRAME);
        // Coda d'uscita: parte con 10 ms di silenzio, così non resta mai senza.
        this.queue = new Float32Array(FRAME * 4);
        this.from = 0;
        this.size = FRAME;
        this.gain = this.gate === null ? 1 : 0;
        this.open = 0;
        if (this.strong) this.start();
        this.port.onmessage = ({ data }) => {
            if (data.stop) this.alive = false;
            if (data.strong && !this.rnn) this.start();
            if ('strong' in data) this.strong = data.strong;
            if ('gate' in data) this.gate = data.gate;
        };
    }

    start() {
        try {
            let memory = null;
            const { exports: lib } = new WebAssembly.Instance(new WebAssembly.Module(this.wasm), {
                env: {
                    emscripten_memcpy_big: (to, from, size) => {
                        new Uint8Array(memory.buffer).copyWithin(to, from, from + size);
                        return to;
                    },
                    emscripten_resize_heap: () => 0,
                    __assert_fail: () => {
                        throw new Error('rnnoise');
                    }
                }
            });
            memory = lib.memory;
            lib.emscripten_stack_init();
            lib.__wasm_call_ctors();
            const at = lib.malloc(FRAME * 4);
            this.rnn = { run: lib.rnnoise_process_frame, state: lib.rnnoise_create(0), at, samples: new Float32Array(memory.buffer, at, FRAME) };
        } catch (_) {
            this.rnn = null; // la voce passa com'è
        }
    }

    work() {
        const frame = this.frame;
        if (this.strong && this.rnn) {
            const { run, state, at, samples } = this.rnn;
            for (let i = 0; i < FRAME; i += 1) samples[i] = frame[i] * 32768;
            run(state, at, at);
            for (let i = 0; i < FRAME; i += 1) frame[i] = samples[i] / 32768;
        }
        let to = 1;
        if (this.gate !== null) {
            let sum = 0;
            for (let i = 0; i < FRAME; i += 1) sum += frame[i] * frame[i];
            this.open = 10 * Math.log10(sum / FRAME + 1e-12) > this.gate ? HOLD : Math.max(0, this.open - 1);
            to = this.open ? 1 : Math.max(0, this.gain - 0.1); // si apre subito, si chiude in un decimo di secondo
        }
        const tail = this.from + this.size;
        for (let i = 0; i < FRAME; i += 1) this.queue[(tail + i) % this.queue.length] = frame[i] * (this.gain + (to - this.gain) * (i / FRAME));
        this.size += FRAME;
        this.gain = to;
    }

    process([input], [output]) {
        const out = output[0];
        const voice = input[0];
        for (let i = 0; i < out.length; i += 1) {
            this.frame[this.fill] = voice ? voice[i] : 0;
            this.fill += 1;
            if (this.fill === FRAME) {
                this.fill = 0;
                this.work();
            }
        }
        for (let i = 0; i < out.length; i += 1) out[i] = this.queue[(this.from + i) % this.queue.length];
        this.from = (this.from + out.length) % this.queue.length;
        this.size -= out.length;
        return this.alive;
    }
}

registerProcessor('cripsum-mic', CripsumMic);
