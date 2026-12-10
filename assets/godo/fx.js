/* GODO! — gli effetti sul canvas 2D sopra il tavolo (pointer-events: none):
 * particelle colorate, onde d'urto dei jolly, scintille, coriandoli della
 * vittoria. Il resto (carte, posti, testi) e' DOM: qui solo cio' che sarebbe
 * troppo pesante come elementi.
 *
 *   GODOFX.burst(x, y, colors, n)    esplosione di particelle (giocata)
 *   GODOFX.wave(x, y, color, r)      onda d'urto (jolly, bomba)
 *   GODOFX.sparks(x, y, color, n)    scintille (cambio giro, specchio)
 *   GODOFX.confetti(n)               coriandoli (vittoria)
 *   GODOFX.crack(x, y)               crepa cremisi (KO)
 *
 * Il ciclo di disegno gira solo finche' c'e' qualcosa da disegnare; con
 * «Riduci movimento» gli effetti sono quasi spenti.
 */
(function () {
    'use strict';
    const canvas = document.getElementById('gdt-fx');
    if (!canvas) return;
    const ctx = canvas.getContext('2d');
    const reduced = () => window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches;
    const COLORS = { r: '#E52521', b: '#1E64D8', g: '#229A48', y: '#F2C21A', k: '#f5f5f7', w: '#ffffff', gold: '#E5B443' };
    let parts = [];
    let waves = [];
    let cracks = [];
    let running = false;
    let dpr = 1;
    let last = 0;

    function resize() {
        dpr = Math.max(0.5, Math.min(2, window.devicePixelRatio || 1));
        canvas.width = Math.round(window.innerWidth * dpr);
        canvas.height = Math.round(window.innerHeight * dpr);
        canvas.style.width = window.innerWidth + 'px';
        canvas.style.height = window.innerHeight + 'px';
    }
    resize();
    window.addEventListener('resize', resize);

    /**
     * Pulisce tutto il canvas, in pixel veri. La pulizia va fatta senza la scala del dpr: con lo zoom del
     * browser sotto il 100% (dpr 0,8) un clearRect scalato copriva solo l'80% in alto a sinistra e fuori
     * restavano le scie (gli anelli dell'onda del +4 su tutto lo schermo).
     */
    function clear() {
        ctx.setTransform(1, 0, 0, 1, 0, 0);
        ctx.clearRect(0, 0, canvas.width, canvas.height);
    }

    const col = (c) => COLORS[c] || c || '#fff';
    const rnd = (a, b) => a + Math.random() * (b - a);

    function start() {
        if (running) return;
        running = true;
        last = performance.now();
        requestAnimationFrame(frame);
    }

    function frame(now) {
        const dt = Math.min(0.05, (now - last) / 1000);
        last = now;
        clear();
        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
        for (const w of waves) {
            w.t += dt;
            const k = w.t / w.life;
            const r = w.r * (0.15 + 0.85 * (1 - Math.pow(1 - k, 3)));
            ctx.beginPath();
            ctx.arc(w.x, w.y, r, 0, Math.PI * 2);
            ctx.strokeStyle = w.color;
            ctx.globalAlpha = Math.max(0, 1 - k) * 0.85;
            ctx.lineWidth = Math.max(1, w.width * (1 - k));
            ctx.stroke();
        }
        waves = waves.filter((w) => w.t < w.life);
        for (const c of cracks) {
            c.t += dt;
            const k = Math.min(1, c.t / 0.25);
            ctx.globalAlpha = Math.max(0, 1 - Math.max(0, c.t - 0.9) / 0.6);
            ctx.strokeStyle = '#ff2d3c';
            ctx.lineWidth = 2.4;
            ctx.lineCap = 'round';
            for (const line of c.lines) {
                ctx.beginPath();
                ctx.moveTo(c.x, c.y);
                const n = Math.max(1, Math.round(line.length * k));
                for (let i = 0; i < n; i++) ctx.lineTo(c.x + line[i][0], c.y + line[i][1]);
                ctx.stroke();
            }
        }
        cracks = cracks.filter((c) => c.t < 1.5);
        for (const p of parts) {
            p.t += dt;
            p.vx *= Math.pow(p.drag, dt * 60);
            p.vy = p.vy * Math.pow(p.drag, dt * 60) + p.g * dt * 60;
            p.x += p.vx * dt * 60;
            p.y += p.vy * dt * 60;
            p.rot += p.vr * dt;
            const k = p.t / p.life;
            ctx.globalAlpha = Math.max(0, 1 - k * k);
            ctx.fillStyle = p.color;
            if (p.shape === 'rect') {
                ctx.save();
                ctx.translate(p.x, p.y);
                ctx.rotate(p.rot);
                ctx.scale(1, Math.abs(Math.cos(p.rot * 1.7)) + 0.2);
                ctx.fillRect(-p.size, -p.size * 0.5, p.size * 2, p.size);
                ctx.restore();
            } else {
                ctx.beginPath();
                ctx.arc(p.x, p.y, p.size * (1 - k * 0.6), 0, Math.PI * 2);
                ctx.fill();
            }
        }
        parts = parts.filter((p) => p.t < p.life && p.y < window.innerHeight + 40);
        ctx.globalAlpha = 1;
        if (parts.length || waves.length || cracks.length) {
            requestAnimationFrame(frame);
        } else {
            running = false;
            clear();
        }
    }

    function burst(x, y, colors, n = 26, speed = 5) {
        if (reduced()) n = Math.min(4, n);
        const list = (Array.isArray(colors) ? colors : [colors]).map(col);
        for (let i = 0; i < n; i++) {
            const a = rnd(0, Math.PI * 2);
            const s = rnd(speed * 0.35, speed);
            parts.push({ x, y, vx: Math.cos(a) * s, vy: Math.sin(a) * s - 1, g: 0.12, drag: 0.94, size: rnd(2, 4.5), life: rnd(0.5, 0.95), t: 0, rot: 0, vr: 0, color: list[i % list.length] });
        }
        start();
    }

    function wave(x, y, color, r = 260, width = 10) {
        waves.push({ x, y, r: reduced() ? r * 0.4 : r, width, t: 0, life: reduced() ? 0.3 : 0.75, color: col(color) });
        start();
    }

    function sparks(x, y, color, n = 14) {
        if (reduced()) n = 3;
        for (let i = 0; i < n; i++) {
            const a = rnd(0, Math.PI * 2);
            const s = rnd(3, 8);
            parts.push({ x, y, vx: Math.cos(a) * s, vy: Math.sin(a) * s, g: 0.05, drag: 0.9, size: rnd(1.2, 2.4), life: rnd(0.25, 0.5), t: 0, rot: 0, vr: 0, color: col(color) });
        }
        start();
    }

    function confetti(n = 140) {
        if (reduced()) n = 20;
        const list = ['r', 'b', 'g', 'y', 'w', 'gold'].map(col);
        for (let i = 0; i < n; i++) {
            parts.push({ x: rnd(0, window.innerWidth), y: rnd(-120, -10), vx: rnd(-1.6, 1.6), vy: rnd(1, 3.5), g: 0.035, drag: 0.995, size: rnd(3, 6), life: rnd(2.6, 4.2), t: 0,
                rot: rnd(0, 6), vr: rnd(-6, 6), shape: 'rect', color: list[i % list.length] });
        }
        start();
    }

    function crack(x, y) {
        const lines = [];
        const n = reduced() ? 3 : 7;
        for (let i = 0; i < n; i++) {
            const pts = [];
            let a = (i / n) * Math.PI * 2 + rnd(-0.3, 0.3);
            let px = 0;
            let py = 0;
            for (let k = 0; k < 7; k++) {
                a += rnd(-0.5, 0.5);
                const step = rnd(8, 16);
                px += Math.cos(a) * step;
                py += Math.sin(a) * step;
                pts.push([px, py]);
            }
            lines.push(pts);
        }
        cracks.push({ x, y, lines, t: 0 });
        start();
    }

    window.GODOFX = { burst, wave, sparks, confetti, crack, resize };
})();
