/**
 * Cripsum™ — il microfono prima che parta: rumori di fondo e soglia (call.js).
 *
 * Il lavoro lo fa mic-worklet.js, sul filo audio del browser, con RNNoise
 * (vendor/rnnoise.wasm). Niente esce da qui: la voce ripulita va a LiveKit al
 * posto di quella del microfono. Se il browser non ce la fa si resta con la sua
 * riduzione normale.
 */
window.CallMic = (() => {
    'use strict';

    const urls = (window.VOICE_CALL && window.VOICE_CALL.mic) || {};
    let ctx = null;      // a 48 kHz, come vuole RNNoise: non è quello dei suoni della pagina
    let loading = null;
    let wasm = null;
    let broken = !('AudioWorkletNode' in window && window.MediaStreamAudioDestinationNode && urls.worklet);

    async function load() {
        ctx = new AudioContext({ sampleRate: 48000, latencyHint: 'interactive' });
        const bytes = fetch(urls.wasm).then((response) => (response.ok ? response.arrayBuffer() : Promise.reject(new Error('wasm'))));
        await ctx.audioWorklet.addModule(urls.worklet);
        wasm = await bytes;
    }

    /** Pronto a lavorare? Serve anche che il browser abbia già acceso l'audio della pagina: altrimenti uscirebbe silenzio. */
    async function ready() {
        if (broken) return false;
        try {
            await (loading = loading || load());
            if (ctx.state !== 'running') await Promise.race([ctx.resume(), new Promise((done) => setTimeout(done, 400))]);
        } catch (_) {
            broken = true;
        }
        return !broken && ctx.state === 'running';
    }

    /** Un passaggio per LiveKit (LocalAudioTrack.setProcessor). tune: { strong, gate } — gate in dB, o null. */
    class Cleaner {
        constructor(tune) {
            this.name = 'cripsum-mic';
            this.options = tune;
        }

        async init({ track }) {
            this.source = track;
            this.input = ctx.createMediaStreamSource(new MediaStream([track]));
            this.node = new AudioWorkletNode(ctx, 'cripsum-mic', {
                numberOfInputs: 1, numberOfOutputs: 1, outputChannelCount: [1],
                processorOptions: { wasm, strong: !!this.options.strong, gate: this.options.gate }
            });
            this.out = ctx.createMediaStreamDestination();
            this.out.channelCount = 1;
            this.input.connect(this.node).connect(this.out);
            this.processedTrack = this.out.stream.getAudioTracks()[0];
        }

        async restart(options) {
            await this.destroy();
            await this.init(options);
        }

        async destroy() {
            if (!this.node) return;
            this.input.disconnect();
            this.node.port.postMessage({ stop: true });
            this.node.disconnect();
            this.processedTrack.stop();
            this.node = null;
        }

        tune(options) {
            this.options = options;
            if (this.node) this.node.port.postMessage({ strong: !!options.strong, gate: options.gate });
        }
    }

    return {
        ready, Cleaner,
        context: () => ctx,
        /** L'audio della pagina è partito dopo: si può rifare il microfono come lo si voleva. */
        whenReady(done) {
            if (broken || !ctx || ctx.state === 'running') return;
            const look = () => {
                if (ctx.state !== 'running') return;
                ctx.removeEventListener('statechange', look);
                done();
            };
            ctx.addEventListener('statechange', look);
        }
    };
})();
