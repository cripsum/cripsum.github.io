/* Shop Godos — effetti profilo su canvas.
 *
 *   CripsumFx.mount(canvas, 'petali', { seed, density, still })  → handle { destroy() }
 *   CripsumFx.auto(root)  monta tutti i canvas[data-cosm-fx="nome"] dentro root
 *
 * Un solo requestAnimationFrame per tutti i canvas; particelle in un pool
 * (nessuna allocazione mentre gira); sprite disegnati una volta e poi solo
 * drawImage; densita' dei pixel al massimo 1,5. Si ferma a scheda nascosta e
 * quando il canvas non si vede; se i fotogrammi superano 22 ms dimezza da solo
 * le particelle fino a un quarto, poi ridisegna a 30 al secondo (e torna
 * indietro quando e' di nuovo fluido). Con movimento ridotto
 * disegna un fotogramma fermo. Le ricette sono dati: emettitori, non codice
 * a parte per ogni effetto.
 */
(function () {
    'use strict';
    if (window.CripsumFx) return;

    const DPR = Math.min(1.5, window.devicePixelRatio || 1);
    const TAU = Math.PI * 2;
    const REDUCED = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const PHONE = Math.min(window.innerWidth, window.innerHeight) < 600;
    const rngOf = (seed) => { let s = (seed >>> 0) || 1; return () => { s ^= s << 13; s >>>= 0; s ^= s >> 17; s ^= s << 5; s >>>= 0; return s / 4294967296; }; };

    /* ── Sprite ──────────────────────────────────────────────────────── */
    function sprite(w, h, draw) {
        const c = document.createElement('canvas');
        c.width = Math.ceil(w * DPR); c.height = Math.ceil(h * DPR);
        const g = c.getContext('2d'); g.scale(DPR, DPR); draw(g, w, h);
        return c;
    }
    const glow = (r, inner, outer) => sprite(r * 2, r * 2, (g) => {
        const gr = g.createRadialGradient(r, r, 0, r, r, r);
        gr.addColorStop(0, inner); gr.addColorStop(.35, outer); gr.addColorStop(1, 'rgba(0,0,0,0)');
        g.fillStyle = gr; g.fillRect(0, 0, r * 2, r * 2);
    });
    const S = {};
    function sprites() {
        if (S.ready) return S;
        S.petal = sprite(24, 30, (g) => {
            const gr = g.createLinearGradient(0, 0, 0, 30); gr.addColorStop(0, '#ffe6ec'); gr.addColorStop(1, '#ff9fb6');
            g.fillStyle = gr; g.beginPath();
            g.moveTo(12, 29); g.bezierCurveTo(1, 21, 2, 8, 10.5, 1.5); g.lineTo(12, 4); g.lineTo(13.5, 1.5); g.bezierCurveTo(22, 8, 23, 21, 12, 29); g.fill();
        });
        S.lantern = glow(16, 'rgba(255,224,170,.9)', 'rgba(255,201,138,.25)');
        S.ember = glow(6, 'rgba(255,240,200,1)', 'rgba(255,122,47,.55)');
        S.emberRed = glow(5, 'rgba(255,180,140,1)', 'rgba(227,18,47,.5)');
        S.mote = glow(5, 'rgba(255,246,224,.95)', 'rgba(255,217,138,.3)');
        S.snow = glow(4, 'rgba(255,255,255,1)', 'rgba(220,240,255,.55)');
        S.star = glow(3, 'rgba(234,255,251,1)', 'rgba(63,224,197,.4)');
        S.white = glow(3, 'rgba(255,255,255,1)', 'rgba(255,255,255,.35)');
        S.leaf = sprite(14, 10, (g) => {
            const gr = g.createLinearGradient(0, 0, 14, 10); gr.addColorStop(0, '#fff1c9'); gr.addColorStop(.45, '#d6a84f'); gr.addColorStop(.7, '#9c7a35'); gr.addColorStop(1, '#f0d79a');
            g.fillStyle = gr; g.beginPath(); g.moveTo(1, 3); g.lineTo(12, .5); g.lineTo(13.5, 7); g.lineTo(3, 9.5); g.closePath(); g.fill();
        });
        S.autumn = ['#e07a2f', '#c9a227', '#b5451b', '#d9622b'].map((c) => sprite(22, 16, (g) => {
            g.fillStyle = c; g.beginPath(); g.moveTo(1, 8); g.quadraticCurveTo(10, -3, 21, 8); g.quadraticCurveTo(10, 19, 1, 8); g.fill();
            g.strokeStyle = 'rgba(60,20,5,.45)'; g.lineWidth = .8; g.beginPath(); g.moveTo(1, 8); g.lineTo(21, 8); g.stroke();
        }));
        S.confetti = ['#ff6b9a', '#ffd166', '#6ee7b7', '#60a5fa', '#f5f5f7', '#ff9f43'];
        S.coin = new Image(); S.coin.src = (window.COSM_COIN || '/img/godos.png');
        // Hanami: tre forme di petalo (con l'intaglio, tondo, arricciato), chiaro e intenso; i lontani sfocati.
        const petalShape = (g, k) => {
            g.beginPath();
            if (k === 0) { g.moveTo(12, 29); g.bezierCurveTo(1, 21, 2, 8, 10.5, 1.5); g.lineTo(12, 4.5); g.lineTo(13.5, 1.5); g.bezierCurveTo(22, 8, 23, 21, 12, 29); }
            else if (k === 1) { g.moveTo(12, 29); g.bezierCurveTo(0, 22, 1, 4, 12, 2); g.bezierCurveTo(23, 4, 24, 22, 12, 29); }
            else { g.moveTo(11, 29); g.bezierCurveTo(-1, 18, 5, 3, 14, 2); g.quadraticCurveTo(18, 9, 15, 12); g.bezierCurveTo(22, 16, 20, 25, 11, 29); }
            g.fill();
        };
        const petalFill = (g, deep) => { const gr = g.createLinearGradient(0, 30, 0, 0); gr.addColorStop(0, deep ? '#ef6f92' : '#ff9fb6'); gr.addColorStop(.55, '#ffc7d4'); gr.addColorStop(1, '#fff4f7'); return gr; };
        S.hanamiPetal = [false, true].flatMap((deep) => [0, 1, 2].map((k) => sprite(24, 30, (g) => {
            g.fillStyle = petalFill(g, deep); petalShape(g, k);
            g.strokeStyle = 'rgba(194,64,95,.35)'; g.lineWidth = .6; g.beginPath(); g.moveTo(12, 27); g.quadraticCurveTo(11, 16, 12, 7); g.stroke();
        })));
        S.hanamiFar = [0, 1, 2].map((k) => sprite(24, 30, (g) => { g.filter = 'blur(1.6px)'; g.fillStyle = petalFill(g, false); g.translate(0, 0); petalShape(g, k); }));
        S.blossom = sprite(28, 28, (g) => { hanamiFlower(g, 14, 14, 12, 0, false); });
        S.moon = sprite(160, 160, (g) => {
            const halo = g.createRadialGradient(80, 80, 0, 80, 80, 80);
            halo.addColorStop(0, 'rgba(255,244,226,.14)'); halo.addColorStop(.32, 'rgba(255,244,226,.05)'); halo.addColorStop(1, 'rgba(0,0,0,0)');
            g.fillStyle = halo; g.fillRect(0, 0, 160, 160);
            const disc = g.createRadialGradient(72, 72, 2, 80, 80, 22); disc.addColorStop(0, '#fffaf0'); disc.addColorStop(1, '#efd9bf');
            g.fillStyle = disc; g.beginPath(); g.arc(80, 80, 22, 0, TAU); g.fill();
            g.fillStyle = 'rgba(200,175,155,.12)'; g.beginPath(); g.arc(73, 77, 5, 0, TAU); g.fill(); g.beginPath(); g.arc(88, 86, 3.4, 0, TAU); g.fill();
        });
        S.ready = true;
        return S;
    }

    /* ── Ricette ──────────────────────────────────────────────────────── */
    const R = {};

    R.petali = {
        n: 44, extra: 7,
        init(p, r, W, H, first) { p.z = .45 + r() * .55; p.x = r() * W; p.y = first ? r() * H : -20; p.vy = (18 + r() * 26) * p.z; p.rot = r() * TAU; p.vr = (r() - .5) * 2.4; p.ph = r() * TAU; p.vp = 1.5 + r() * 2.5; p.s = (.42 + r() * .38) * p.z; },
        step(p, dt, W, H, t, r) { const wind = Math.sin(t * .35) * 26 + Math.sin(t * 1.3 + p.ph) * 8; p.x += (wind * p.z + 6) * dt; p.y += p.vy * dt; p.rot += p.vr * dt; p.ph += p.vp * dt; if (p.y > H + 24 || p.x > W + 30) { this.init(p, r, W, H, false); p.x = r() * W * 1.1 - 40; } },
        draw(g, p) { g.globalAlpha = .35 + p.z * .6; g.translate(p.x, p.y); g.rotate(p.rot); g.scale(p.s, p.s * Math.cos(p.ph)); g.drawImage(S.petal, -12, -15, 24, 30); },
        extraInit(p, r, W, H) { p.x = r() * W; p.y = H * (.3 + r() * .7); p.vy = -(4 + r() * 7); p.ph = r() * TAU; p.s = .6 + r() * .8; },
        extraStep(p, dt, W, H, t, r) { p.y += p.vy * dt; p.x += Math.sin(t * .6 + p.ph) * 6 * dt; if (p.y < -30) { p.y = H + 20; p.x = r() * W; } },
        extraDraw(g, p, t) { g.globalCompositeOperation = 'lighter'; g.globalAlpha = .35 + Math.sin(t * 1.4 + p.ph) * .2; g.drawImage(S.lantern, p.x - 16 * p.s, p.y - 16 * p.s, 32 * p.s, 32 * p.s); },
    };

    R.braci = {
        n: 70, extra: 16,
        init(p, r, W, H, first) { p.x = r() * W; p.y = first ? r() * H : H + 8; p.vy = -(26 + r() * 60); p.ph = r() * TAU; p.life = 0; p.max = 2.5 + r() * 4; if (first) p.life = r() * p.max; p.s = .5 + r() * .8; p.red = r() < .35; },
        step(p, dt, W, H, t, r) { p.life += dt; p.y += p.vy * dt; p.x += Math.sin(t * 2 + p.ph) * 14 * dt + 4 * dt; if (p.life > p.max || p.y < -10) this.init(p, r, W, H, false); },
        draw(g, p, t) { const k = p.life / p.max; g.globalCompositeOperation = 'lighter'; g.globalAlpha = Math.max(0, (1 - k)) * (.6 + Math.sin(t * 18 + p.ph) * .35); const s = 12 * p.s * (1 - k * .5); g.drawImage(p.red ? S.emberRed : S.ember, p.x - s / 2, p.y - s / 2, s, s); },
        extraInit(p, r, W, H) { p.x = r() * W; p.y = r() * H; p.vy = -(8 + r() * 12); p.s = 1 + r() * 1.6; p.ph = r() * TAU; },
        extraStep(p, dt, W, H, t, r) { p.y += p.vy * dt; p.x += Math.sin(t * .8 + p.ph) * 10 * dt; if (p.y < -6) { p.y = H + 6; p.x = r() * W; } },
        extraDraw(g, p) { g.globalAlpha = .28; g.fillStyle = '#8a8180'; g.fillRect(p.x, p.y, p.s, p.s * .7); },
    };

    R.foglia = {
        n: 26, extra: 34,
        init(p, r, W, H, first) { p.z = .5 + r() * .5; p.x = r() * W; p.y = first ? r() * H : -14; p.vy = (10 + r() * 18) * p.z; p.rot = r() * TAU; p.vr = (r() - .5) * 1.6; p.ph = r() * TAU; p.vp = 1.2 + r() * 2; p.s = (.8 + r() * .9) * p.z; },
        step(p, dt, W, H, t, r) { p.y += p.vy * dt; p.x += Math.sin(t * .7 + p.ph) * 12 * dt; p.rot += p.vr * dt; p.ph += p.vp * dt; if (p.y > H + 16) this.init(p, r, W, H, false); },
        draw(g, p) { const c = Math.cos(p.ph); g.translate(p.x, p.y); g.rotate(p.rot); g.scale(p.s, p.s * c); g.globalAlpha = .55 + p.z * .45; g.drawImage(S.leaf, -7, -5, 14, 10); if (Math.abs(c) < .25) { g.globalCompositeOperation = 'lighter'; g.globalAlpha = (.25 - Math.abs(c)) * 3; g.drawImage(S.mote, -8, -8, 16, 16); } },
        extraInit(p, r, W, H) { p.x = r() * W; p.y = r() * H; p.ph = r() * TAU; p.s = .5 + r(); p.vx = (r() - .5) * 6; p.vy = (r() - .5) * 6; },
        extraStep(p, dt, W, H) { p.x = (p.x + p.vx * dt + W) % W; p.y = (p.y + p.vy * dt + H) % H; },
        extraDraw(g, p, t) { g.globalCompositeOperation = 'lighter'; g.globalAlpha = .25 + Math.sin(t * 1.1 + p.ph) * .2; const s = 6 * p.s; g.drawImage(S.mote, p.x - s / 2, p.y - s / 2, s, s); },
    };

    const snow = (n, layers) => ({
        n,
        init(p, r, W, H, first) { p.l = layers[Math.floor(r() * layers.length)]; const L = [[.8, 14], [1.6, 30], [2.8, 56]][p.l]; p.s = L[0] * (.7 + r() * .6); p.vy = L[1] * (.8 + r() * .4); p.x = r() * W; p.y = first ? r() * H : -6; p.ph = r() * TAU; },
        step(p, dt, W, H, t, r) { p.y += p.vy * dt; p.x += (Math.sin(t * .5 + p.ph) * (4 + p.l * 6) + 3) * dt; if (p.y > H + 6) this.init(p, r, W, H, false); },
        draw(g, p) { g.globalAlpha = [.35, .6, .9][p.l]; const s = p.s * 4; g.drawImage(S.snow, p.x - s / 2, p.y - s / 2, s, s); },
    });
    R.neve = snow(120, [0, 0, 0, 1, 1, 2]);
    R.neveleggera = snow(38, [0, 1, 1]);

    R.nebbia = {
        n: 80, extra: 7,
        init(p, r, W, H) { p.x = r() * W; p.y = r() * H; p.ph = r() * TAU; p.sp = .6 + r() * 1.8; p.s = .6 + r() * 1.2; },
        step() {},
        draw(g, p, t) { g.globalCompositeOperation = 'lighter'; g.globalAlpha = .2 + (Math.sin(t * p.sp + p.ph) * .5 + .5) * .7; const s = 6 * p.s; g.drawImage(S.star, p.x - s / 2, p.y - s / 2, s, s); },
        extraInit(p, r, W, H) { p.x = r() * W; p.y = r() * H; p.rad = 120 + r() * 220; p.vx = 4 + r() * 8; p.a = .05 + r() * .07; p.hue = r() < .7 ? '63,224,197' : '234,255,251'; },
        extraStep(p, dt, W) { p.x += p.vx * dt; if (p.x - p.rad > W) p.x = -p.rad; },
        extraDraw(g, p) { const gr = g.createRadialGradient(p.x, p.y, 0, p.x, p.y, p.rad); gr.addColorStop(0, `rgba(${p.hue},${p.a})`); gr.addColorStop(1, 'rgba(0,0,0,0)'); g.globalCompositeOperation = 'lighter'; g.fillStyle = gr; g.fillRect(p.x - p.rad, p.y - p.rad, p.rad * 2, p.rad * 2); },
        frame(g, W, H, t) { shootingStar(g, W, H, t, 7, '234,255,251'); },
    };

    function shootingStar(g, W, H, t, every, rgb) {
        const k = (t % every) / every; if (k > .16) return;
        const r = rngOf(Math.floor(t / every) * 977 + 13);
        const sx = W * (.1 + r() * .6), sy = H * (.05 + r() * .3), len = 120 + r() * 80;
        const q = k / .16, x0 = sx + q * W * .4, y0 = sy + q * H * .18;
        const gr = g.createLinearGradient(x0 - len, y0 - len * .45, x0, y0); gr.addColorStop(0, `rgba(${rgb},0)`); gr.addColorStop(1, `rgba(${rgb},${.9 * (1 - q)})`);
        g.globalCompositeOperation = 'lighter'; g.strokeStyle = gr; g.lineWidth = 1.4; g.beginPath(); g.moveTo(x0 - len, y0 - len * .45); g.lineTo(x0, y0); g.stroke();
    }

    R.stellecadenti = {
        n: 70,
        init(p, r, W, H) { p.x = r() * W; p.y = r() * H * .85; p.ph = r() * TAU; p.sp = .3 + r() * 1.2; p.s = .4 + r() * .9; },
        step() {},
        draw(g, p, t) { g.globalAlpha = .25 + (Math.sin(t * p.sp + p.ph) * .5 + .5) * .55; const s = 5 * p.s; g.drawImage(S.white, p.x - s / 2, p.y - s / 2, s, s); },
        frame(g, W, H, t) { shootingStar(g, W, H, t, 4.2, '255,255,255'); shootingStar(g, W, H, t + 2.3, 6.1, '255,240,220'); },
    };

    R.eclissi = {
        n: 70,
        init(p, r, W, H, first) { p.a = r() * TAU; p.d = first ? r() : 0; p.v = .03 + r() * .05; p.s = .5 + r() * .9; },
        step(p, dt, W, H, t, r) { p.d += p.v * dt; if (p.d > 1) this.init(p, r, W, H, false); p.a += .01 * dt; },
        draw(g, p, t, W, H) { const cx = W * (this.cx ?? .5), cy = H * (this.cy ?? .4), R0 = Math.min(W, H) * .2, R1 = Math.max(W, H) * .75; const rr = R0 + (R1 - R0) * p.d; g.globalCompositeOperation = 'lighter'; g.globalAlpha = Math.sin(p.d * Math.PI) * .55; const s = 7 * p.s; g.drawImage(S.mote, cx + Math.cos(p.a) * rr - s / 2, cy + Math.sin(p.a) * rr - s / 2, s, s); },
    };

    R.caustiche = {
        n: 22,
        init(p, r, W, H) { p.x = r() * W; p.y = r() * H; p.ph = r() * TAU; p.h = Math.floor(r() * 360); },
        step() {},
        draw(g, p, t) { const a = Math.max(0, Math.sin(t * 1.3 + p.ph)); if (a < .6) return; g.globalCompositeOperation = 'lighter'; g.globalAlpha = (a - .6) * 2; g.fillStyle = `hsl(${(p.h + t * 40) % 360} 90% 80%)`; g.beginPath(); g.arc(p.x, p.y, 1.6, 0, TAU); g.fill(); },
        frame(g, W, H, t) {
            g.globalCompositeOperation = 'lighter'; g.lineWidth = 1.2;
            for (let k = 0; k < 9; k++) {
                g.strokeStyle = `rgba(255,255,255,${.05 + (k % 3) * .02})`;
                g.beginPath();
                for (let x = -20; x <= W + 20; x += 16) {
                    const y = H * (k / 8) + Math.sin(x * .012 + t * .5 + k) * 26 + Math.sin(x * .031 - t * .8 + k * 2) * 9;
                    if (x < 0) g.moveTo(x, y); else g.lineTo(x, y);
                }
                g.stroke();
            }
        },
    };

    const GLYPHS = '01アイウエオカ#$<>/\\';
    R.segnale = {
        n: 16,
        init(p, r, W, H, first) { p.x = (Math.floor(r() * 30) / 30) * W; p.y = first ? r() * H : -10; p.vy = 18 + r() * 30; p.c = GLYPHS.charAt(Math.floor(r() * GLYPHS.length)); p.t = 0; },
        step(p, dt, W, H, t, r) { p.y += p.vy * dt; p.t += dt; if (p.t > .4) { p.t = 0; p.c = GLYPHS.charAt(Math.floor(r() * GLYPHS.length)); } if (p.y > H + 10) this.init(p, r, W, H, false); },
        draw(g, p) { g.globalAlpha = .28; g.fillStyle = '#c8ff2e'; g.font = '12px Consolas, monospace'; g.fillText(p.c, p.x, p.y); },
        frame(g, W, H, t) {
            g.globalAlpha = .05; g.fillStyle = '#ffffff';
            for (let y = 0; y < H; y += 3) g.fillRect(0, y, W, 1);
            const k = (t * .8) % 1; if (k > .14) return;
            const rr = rngOf(Math.floor(t * .8) * 7919 + 3);
            for (let i = 0; i < 5; i++) { g.globalAlpha = .12 + rr() * .22; g.fillStyle = ['#c8ff2e', '#ff2d55', '#ffffff'][Math.floor(rr() * 3)]; g.fillRect(rr() * W, rr() * H, 30 + rr() * 160, 4 + rr() * 22); }
        },
    };

    R.aurora = {
        n: 50,
        init(p, r, W, H) { p.x = r() * W; p.y = r() * H * .6; p.ph = r() * TAU; },
        step() {},
        draw(g, p, t) { g.globalAlpha = .3 + Math.sin(t + p.ph) * .25; g.drawImage(S.snow, p.x, p.y, 3, 3); },
        frame(g, W, H, t) {
            g.globalCompositeOperation = 'lighter';
            for (const [c, a, o] of [['48,209,140', .3, 0], ['120,255,200', .22, 1.7], ['255,120,180', .12, 3.1]]) {
                for (let x = 0; x < W; x += 6) {
                    const y = H * .32 + Math.sin(x * .006 + t * .25 + o) * 40 + Math.sin(x * .017 + t * .4 + o) * 14;
                    const h = 90 + Math.sin(x * .01 + t * .3 + o) * 40;
                    const gr = g.createLinearGradient(0, y - h, 0, y);
                    gr.addColorStop(0, `rgba(${c},0)`); gr.addColorStop(.8, `rgba(${c},${a * (.6 + Math.sin(x * .02 + t + o) * .4)})`); gr.addColorStop(1, `rgba(${c},0)`);
                    g.fillStyle = gr; g.fillRect(x, y - h, 6, h);
                }
            }
        },
    };

    R.jackpot = {
        n: 22, extra: 18, poster: .55,
        init(p, r, W, H, first) { p.x = r() * W; p.y = first ? -r() * H * 2 : -30 - r() * H; p.vy = 110 + r() * 120; p.ph = r() * TAU; p.vp = 4 + r() * 5; p.s = .7 + r() * .6; p.rot = (r() - .5) * .6; },
        step(p, dt, W, H, t, r) { p.y += p.vy * dt; p.ph += p.vp * dt; if (p.y > H + 30 && (t % 9) < .1) this.init(p, r, W, H, false); },
        draw(g, p) { if (!S.coin.complete || !S.coin.naturalWidth || p.y < -30 || p.y > 4000) return; g.translate(p.x, p.y); g.rotate(p.rot); g.scale(p.s * Math.cos(p.ph), p.s); g.globalAlpha = .95; g.drawImage(S.coin, -12, -12, 24, 24); },
        extraInit(p, r, W, H) { p.x = r() * W; p.y = r() * H; p.ph = r() * TAU; },
        extraStep() {},
        extraDraw(g, p, t) { const a = Math.max(0, Math.sin(t * 2 + p.ph)); if (a < .7) return; g.globalCompositeOperation = 'lighter'; g.globalAlpha = (a - .7) * 3; g.drawImage(S.mote, p.x - 5, p.y - 5, 10, 10); },
    };

    R.lucciole = {
        n: 26,
        init(p, r, W, H) { p.x = r() * W; p.y = H * (.35 + r() * .65); p.ph = r() * TAU; p.vx = (r() - .5) * 14; p.vy = (r() - .5) * 10; },
        step(p, dt, W, H, t) { p.x += (p.vx + Math.sin(t * .9 + p.ph) * 9) * dt; p.y += (p.vy + Math.cos(t * .7 + p.ph) * 7) * dt; if (p.x < -10) p.x = W + 10; if (p.x > W + 10) p.x = -10; if (p.y < H * .25) p.vy = Math.abs(p.vy); if (p.y > H) p.vy = -Math.abs(p.vy); },
        draw(g, p, t) { g.globalCompositeOperation = 'lighter'; g.globalAlpha = Math.max(0, Math.sin(t * 1.2 + p.ph)) * .9; g.drawImage(S.lantern, p.x - 9, p.y - 9, 18, 18); },
    };

    R.pioggianeon = {
        n: 70,
        init(p, r, W, H, first) { p.x = r() * W; p.y = first ? r() * H : -60 - r() * 80; p.vy = 300 + r() * 220; p.len = 20 + r() * 40; p.c = r() < .55 ? '255,79,154' : '255,159,67'; p.a = .18 + r() * .3; },
        step(p, dt, W, H, t, r) { p.y += p.vy * dt; if (p.y - p.len > H) this.init(p, r, W, H, false); },
        draw(g, p) {
            g.globalCompositeOperation = 'lighter';
            const gr = g.createLinearGradient(0, p.y - p.len, 0, p.y); gr.addColorStop(0, `rgba(${p.c},0)`); gr.addColorStop(1, `rgba(${p.c},${p.a})`);
            g.fillStyle = gr; g.fillRect(p.x, p.y - p.len, 1.4, p.len);
        },
    };

    R.foglie = {
        n: 22,
        init(p, r, W, H, first) { p.z = .55 + r() * .45; p.x = r() * W; p.y = first ? r() * H : -20; p.vy = (16 + r() * 20) * p.z; p.rot = r() * TAU; p.vr = (r() - .5) * 2; p.ph = r() * TAU; p.vp = .8 + r() * 1.4; p.k = Math.floor(r() * 4); p.s = (.7 + r() * .6) * p.z; },
        step(p, dt, W, H, t, r) { p.y += p.vy * dt; p.x += (Math.sin(t * .6 + p.ph) * 28 + 8) * dt; p.rot += p.vr * dt; p.ph += p.vp * dt; if (p.y > H + 20 || p.x > W + 30) { this.init(p, r, W, H, false); p.x = r() * W - 30; } },
        draw(g, p) { g.translate(p.x, p.y); g.rotate(p.rot); g.scale(p.s, p.s * Math.cos(p.ph)); g.globalAlpha = .5 + p.z * .45; g.drawImage(S.autumn[p.k], -11, -8, 22, 16); },
    };

    R.coriandoli = {
        n: 60,
        init(p, r, W, H, first) { p.x = r() * W; p.y = first ? r() * H : -10; p.vy = 22 + r() * 30; p.rot = r() * TAU; p.vr = (r() - .5) * 3; p.ph = r() * TAU; p.vp = 3 + r() * 4; p.c = S.confetti[Math.floor(r() * S.confetti.length)]; p.round = r() < .3; p.w = 4 + r() * 4; p.h = 6 + r() * 6; },
        step(p, dt, W, H, t, r) { p.y += p.vy * dt; p.x += Math.sin(t * .9 + p.ph) * 10 * dt; p.rot += p.vr * dt; p.ph += p.vp * dt; if (p.y > H + 12) this.init(p, r, W, H, false); },
        draw(g, p) { g.translate(p.x, p.y); g.rotate(p.rot); g.scale(Math.cos(p.ph), 1); g.globalAlpha = .75; g.fillStyle = p.c; if (p.round) { g.beginPath(); g.arc(0, 0, p.w * .6, 0, TAU); g.fill(); } else g.fillRect(-p.w / 2, -p.h / 2, p.w, p.h); },
    };

    R.fulmini = {
        n: 0, poster: .19,
        init() {}, step() {}, draw() {},
        frame(g, W, H, t) {
            const every = 5.5, k = (t % every) / every;
            if (k > .07) return;
            const r = rngOf(Math.floor(t / every) * 613 + 7);
            const left = r() < .5, x0 = left ? W * (.03 + r() * .12) : W * (.85 + r() * .12);
            const q = k / .07, alpha = q < .2 ? q / .2 : q < .35 ? .4 : q < .5 ? 1 : 1 - (q - .5) / .5;
            g.globalCompositeOperation = 'lighter';
            const fl = g.createRadialGradient(x0, H * .2, 0, x0, H * .2, W * .5); fl.addColorStop(0, `rgba(190,225,255,${.16 * alpha})`); fl.addColorStop(1, 'rgba(0,0,0,0)');
            g.fillStyle = fl; g.fillRect(0, 0, W, H);
            const pts = [[x0, -10]]; let x = x0, y = -10;
            while (y < H * .7) { y += 20 + r() * 40; x += (r() - .5) * 46; pts.push([x, y]); }
            for (const [w, a] of [[7, .18], [2, .95]]) {
                g.strokeStyle = `rgba(220,240,255,${a * alpha})`; g.lineWidth = w; g.lineJoin = 'bevel';
                g.beginPath(); pts.forEach(([px, py], i) => (i ? g.lineTo(px, py) : g.moveTo(px, py))); g.stroke();
            }
        },
    };

    R.pixelrain = {
        n: 46,
        init(p, r, W, H, first) { p.col = Math.floor(r() * (W / 8)); p.y = first ? r() * H : -8 - r() * 60; p.vy = 40 + r() * 70; p.c = r() < .6 ? '48,209,88' : '255,214,10'; p.a = .25 + r() * .35; p.len = 1 + Math.floor(r() * 4); },
        step(p, dt, W, H, t, r) { p.y += p.vy * dt; if (p.y - p.len * 8 > H) this.init(p, r, W, H, false); },
        draw(g, p) { const y = Math.floor(p.y / 8) * 8; for (let k = 0; k < p.len; k++) { g.globalAlpha = p.a * (1 - k / (p.len + 1)); g.fillStyle = `rgb(${p.c})`; g.fillRect(p.col * 8, y - k * 8, 7, 7); } },
    };

    // Stormo: uccelli che seguono un punto che si muove piano, con un po' di
    // separazione: si muovono insieme senza ammucchiarsi.
    R.stormo = {
        n: 28,
        init(p, r, W, H) { p.x = W * (.3 + r() * .4); p.y = H * (.2 + r() * .3); p.vx = (r() - .5) * 40; p.vy = (r() - .5) * 20; p.ph = r() * TAU; p.s = .7 + r() * .6; },
        step(p, dt, W, H, t) {
            const tx = W * (.5 + Math.sin(t * .13) * .38), ty = H * (.32 + Math.sin(t * .21) * .18);
            p.vx += (tx - p.x) * .9 * dt + Math.sin(t * 1.7 + p.ph) * 18 * dt;
            p.vy += (ty - p.y) * .9 * dt + Math.cos(t * 1.3 + p.ph) * 12 * dt;
            const sp = Math.hypot(p.vx, p.vy), max = 90;
            if (sp > max) { p.vx *= max / sp; p.vy *= max / sp; }
            p.x += p.vx * dt; p.y += p.vy * dt; p.ph += dt * 9;
        },
        draw(g, p) {
            const a = Math.atan2(p.vy, p.vx), flap = Math.sin(p.ph) * 3.5 * p.s, w = 6 * p.s;
            g.translate(p.x, p.y); g.rotate(a);
            g.globalAlpha = .62; g.strokeStyle = '#f5f5f7'; g.lineWidth = 1.3; g.lineCap = 'round';
            g.beginPath(); g.moveTo(-w, -w * .6 - flap); g.quadraticCurveTo(-w * .3, 0, 0, 0); g.quadraticCurveTo(-w * .3, 0, -w, w * .6 + flap); g.stroke();
        },
        sep(ps, dt) {
            for (let i = 0; i < ps.length; i++) for (let j = i + 1; j < ps.length; j++) {
                const a = ps[i], b = ps[j], dx = a.x - b.x, dy = a.y - b.y, d2 = dx * dx + dy * dy;
                if (d2 < 220 && d2 > .01) { const f = 40 * dt / Math.sqrt(d2); a.vx += dx * f; a.vy += dy * f; b.vx -= dx * f; b.vy -= dy * f; }
            }
        },
    };

    /* ── Hanami (Sakura Notturna): notte, luna, due rami in fiore dagli angoli, petali su tre piani, folate ── */
    function hanamiFlower(g, x, y, s, rot, deep) {
        g.save(); g.translate(x, y); g.rotate(rot);
        for (let i = 0; i < 5; i++) {
            g.save(); g.rotate(i * TAU / 5);
            const gr = g.createLinearGradient(0, 0, 0, -s); gr.addColorStop(0, deep ? '#ef6f92' : '#ff9fb6'); gr.addColorStop(.6, '#ffc9d6'); gr.addColorStop(1, '#fff4f7');
            g.fillStyle = gr; g.beginPath(); g.moveTo(0, 0); g.bezierCurveTo(-s * .58, -s * .3, -s * .52, -s * .95, -s * .13, -s); g.lineTo(0, -s * .85); g.lineTo(s * .13, -s); g.bezierCurveTo(s * .52, -s * .95, s * .58, -s * .3, 0, 0); g.fill();
            g.restore();
        }
        g.fillStyle = '#c2405f'; g.beginPath(); g.arc(0, 0, s * .22, 0, TAU); g.fill();
        g.fillStyle = '#ffe08a';
        for (let i = 0; i < 7; i++) { const a = i * TAU / 7 + .3; g.beginPath(); g.arc(Math.cos(a) * s * .36, Math.sin(a) * s * .36, s * .065, 0, TAU); g.fill(); }
        g.restore();
    }
    function hanamiBranch(w, h, seed) {
        const r = rngOf(seed);
        // Il disegno ha un margine sotto e a destra: i fiori in fondo ai rami non vengono tagliati.
        return sprite(w * 1.15, h * 1.35, (g) => {
            const flowers = [];
            const k0 = Math.max(.6, Math.min(1.4, w / 560));
            const limb = (x, y, a, len, wid, depth) => {
                const segs = 7; let px = x, py = y;
                for (let i = 0; i < segs; i++) {
                    const k = i / segs; a += (r() - .5) * .32;
                    const nx = px + Math.cos(a) * len / segs, ny = py + Math.sin(a) * len / segs, lw = Math.max(1, wid * (1 - k * .72));
                    g.lineCap = 'round';
                    g.strokeStyle = '#3b2129'; g.lineWidth = lw; g.beginPath(); g.moveTo(px, py); g.lineTo(nx, ny); g.stroke();
                    g.strokeStyle = 'rgba(200,160,175,.4)'; g.lineWidth = Math.max(.6, lw * .24); g.beginPath(); g.moveTo(px, py - lw * .32); g.lineTo(nx, ny - lw * .32); g.stroke();
                    if (depth > 0 && i > 0 && r() < .38) limb(nx, ny, a + (r() < .5 ? -1 : 1) * (.45 + r() * .55), len * (.32 + r() * .26), lw * .62, depth - 1);
                    if (k > .3 && r() < .42) flowers.push([nx + (r() - .5) * 22 * k0, ny + (r() - .5) * 16 * k0]);
                    px = nx; py = ny;
                }
                for (let i = 0; i < 3; i++) flowers.push([px + (r() - .5) * 26 * k0, py + (r() - .5) * 18 * k0]);
            };
            limb(-14, h * .1, .26, w * 1.02, 15 * k0, 3);
            limb(w * .03, -8, 1.05, h * .95, 9 * k0, 2);
            flowers.forEach(([x, y]) => hanamiFlower(g, x, y, (6 + r() * 7) * k0, r() * TAU, r() < .3));
            for (let i = 0; i < 10 && flowers.length; i++) {
                const [x, y] = flowers[Math.floor(r() * flowers.length)];
                g.fillStyle = '#e45f86'; g.beginPath(); g.ellipse(x + 11 * k0, y + 7 * k0, 2.6 * k0, 3.8 * k0, r() * 3, 0, TAU); g.fill();
            }
        });
    }
    R.hanami = {
        n: 72, extra: 7, poster: 3,
        init(p, r, W, H, first) {
            const L = r(); p.l = L < .42 ? 0 : L < .84 ? 1 : 2; // piano: lontano, medio, vicino
            p.z = [.32, .62, 1][p.l];
            const fromBranch = r() < .7, left = r() < .5;
            p.x = fromBranch ? (left ? r() * W * .46 : W - r() * W * .46) : r() * W;
            p.y = first ? r() * H : (fromBranch ? r() * H * .28 : -24);
            p.vy = (13 + r() * 21) * (.6 + p.z * .7); p.vx = (r() - .35) * 10;
            p.rot = r() * TAU; p.vr = (r() - .5) * 2.6; p.ph = r() * TAU; p.vp = 1.2 + r() * 2.8;
            p.s = (.32 + r() * .26) * (.55 + p.z); p.k = Math.floor(r() * 3); p.deep = r() < .3;
        },
        step(p, dt, W, H, t, r) {
            // una folata ogni 11 s: il vento sale per 3 s e i petali girano.
            const cyc = t % 11, gust = cyc < 3 ? Math.sin(cyc / 3 * Math.PI) : 0;
            const wind = Math.sin(t * .27) * 10 + gust * 115 + Math.sin(t * 1.1 + p.ph) * 6;
            p.x += (p.vx + wind * (.4 + p.z * .8)) * dt + Math.sin(t * .9 + p.ph) * 12 * dt;
            p.y += (p.vy - gust * 30 * Math.sin(p.ph + t * 2)) * dt;
            p.rot += (p.vr + gust * 3) * dt; p.ph += p.vp * dt;
            if (p.y > H + 30 || p.x > W + 40 || p.x < -60) this.init(p, r, W, H, false);
        },
        draw(g, p) {
            const spr = p.l === 0 ? S.hanamiFar[p.k] : S.hanamiPetal[p.k + (p.deep ? 3 : 0)];
            g.globalAlpha = [.45, .78, .96][p.l];
            g.translate(p.x, p.y); g.rotate(p.rot); g.scale(p.s, p.s * Math.cos(p.ph));
            g.drawImage(spr, -12, -15, 24, 30);
        },
        extraInit(p, r, W, H, first) { p.x = r() * W; p.y = first ? r() * H * .8 : -30; p.vy = 15 + r() * 12; p.rot = r() * TAU; p.vr = (r() - .5) * 1.2; p.s = .6 + r() * .5; p.ph = r() * TAU; },
        extraStep(p, dt, W, H, t, r) { p.y += p.vy * dt; p.x += Math.sin(t * .5 + p.ph) * 14 * dt; p.rot += p.vr * dt; if (p.y > H + 30) this.extraInit(p, r, W, H, false); },
        extraDraw(g, p) { g.globalAlpha = .92; g.translate(p.x, p.y); g.rotate(p.rot); g.scale(p.s, p.s); g.drawImage(S.blossom, -14, -14, 28, 28); },
        frame(g, W, H, t) {
            const key = Math.round(W) + 'x' + Math.round(H);
            if (this._key !== key) {
                this._key = key;
                this._bw = Math.min(760, Math.max(220, W * .5)); this._bh = Math.min(440, Math.max(150, H * .42));
                this._branch = hanamiBranch(this._bw, this._bh, 91);
                this._branch2 = hanamiBranch(this._bw * .92, this._bh * .9, 137); // due rami diversi, non uno specchiato
            }
            const mr = Math.min(W, H) * .1, mx = W * .78, my = H * .15;
            g.drawImage(S.moon, mx - mr * 1.8, my - mr * 1.8, mr * 3.6, mr * 3.6);
            g.save(); g.rotate(Math.sin(t * .5) * .012); g.drawImage(this._branch, 0, 0, this._bw * 1.15, this._bh * 1.35); g.restore();
            g.save(); g.translate(W, 0); g.scale(-1, 1); g.rotate(Math.sin(t * .43 + 1) * .012); g.drawImage(this._branch2, 0, 0, this._bw * .92 * 1.15, this._bh * .9 * 1.35); g.restore();
        },
    };

    /* ── Motore ───────────────────────────────────────────────────────── */
    const live = new Set();
    let raf = 0, last = 0, slow = 0, fast = 0, half = false, tick = 0;
    const io = 'IntersectionObserver' in window ? new IntersectionObserver((entries) => {
        entries.forEach((e) => { if (e.target._cosmFx) e.target._cosmFx.visible = e.isIntersecting; });
    }) : null;

    function makeState(canvas, name, opts) {
        const recipe = Object.assign(Object.create(R[name]), opts.recipe || {});
        const st = { canvas, g: canvas.getContext('2d'), recipe, W: 1, H: 1, r: rngOf(opts.seed || 7), ps: [], xs: [], t: 0, limit: 1, visible: true };
        const density = (opts.density ?? 1) * (PHONE ? .55 : 1);
        st.resize = () => {
            const rect = canvas.getBoundingClientRect();
            st.W = Math.max(1, rect.width); st.H = Math.max(1, rect.height);
            canvas.width = Math.round(st.W * DPR); canvas.height = Math.round(st.H * DPR);
        };
        st.resize();
        st.ps = Array.from({ length: Math.round(recipe.n * density) }, () => { const p = {}; recipe.init(p, st.r, st.W, st.H, true); return p; });
        st.xs = Array.from({ length: Math.round((recipe.extra || 0) * density) }, () => { const p = {}; recipe.extraInit(p, st.r, st.W, st.H, true); return p; });
        return st;
    }
    function stepState(s, dt) {
        const { recipe, W, H, r } = s; s.t += dt;
        const n = Math.ceil(s.ps.length * s.limit);
        for (let i = 0; i < n; i++) recipe.step(s.ps[i], dt, W, H, s.t, r);
        if (recipe.sep) recipe.sep(s.ps, dt);
        if (recipe.extraStep) for (const p of s.xs) recipe.extraStep(p, dt, W, H, s.t, r);
    }
    function drawState(s) {
        const { g, recipe, W, H } = s;
        g.setTransform(DPR, 0, 0, DPR, 0, 0); g.clearRect(0, 0, W, H);
        if (recipe.frame) { g.save(); recipe.frame(g, W, H, s.t, s.r); g.restore(); }
        if (recipe.extraDraw) for (const p of s.xs) { g.save(); recipe.extraDraw(g, p, s.t, W, H); g.restore(); }
        const n = Math.ceil(s.ps.length * s.limit);
        for (let i = 0; i < n; i++) { g.save(); recipe.draw(g, s.ps[i], s.t, W, H); g.restore(); }
    }
    function loop(now) {
        const ms = now - last; last = now;
        const dt = Math.min(.05, ms / 1000 || .016);
        if (!document.hidden) {
            // Qualita' che si adatta: sopra i 22 ms per mezzo secondo si dimezza.
            // Gia' al minimo e ancora lenti: si muove sempre, si ridisegna un
            // fotogramma si' e uno no (sfondo a 30 al secondo). Si risale al contrario.
            if (ms > 22) { slow++; fast = 0; } else if (ms < 15) { fast++; slow = 0; }
            const lower = slow > 30, raise = fast > 180;
            if (lower && [...live].every((s) => s.limit <= .25)) half = true;
            const wasHalf = half;
            if (raise && half) half = false;
            tick++;
            for (const s of live) {
                if (lower) s.limit = Math.max(.25, s.limit / 2);
                if (raise && !wasHalf) s.limit = Math.min(1, s.limit * 1.5);
                if (!s.visible) continue;
                stepState(s, dt);
                if (!half || tick % 2 === 0) drawState(s);
            }
            if (lower) slow = 0;
            if (raise) fast = 0;
        }
        raf = live.size ? requestAnimationFrame(loop) : 0;
    }

    function mount(canvas, name, opts = {}) {
        if (!canvas || !R[name]) return null;
        if (canvas._cosmFx) canvas._cosmFx.destroy();
        sprites();
        const s = makeState(canvas, name, opts);
        const handle = {
            state: s,
            destroy() { live.delete(s); if (io) io.unobserve(canvas); if (ro) ro.disconnect(); canvas._cosmFx = null; },
        };
        canvas._cosmFx = s;
        s.destroy = handle.destroy;
        // poster: l'istante in cui l'effetto si vede (Jackpot e Fulmini a 4 s sarebbero vuoti).
        const poster = R[name].poster;
        const still = opts.still != null ? (poster ?? opts.still) : (REDUCED ? (poster ?? 4) : null);
        const start = () => {
            if (still != null) { for (let k = 0; k < still * 60; k++) stepState(s, 1 / 60); drawState(s); return; }
            live.add(s);
            if (io) io.observe(canvas);
            if (!raf) { last = performance.now(); raf = requestAnimationFrame(loop); }
        };
        const ro = 'ResizeObserver' in window ? new ResizeObserver(() => { s.resize(); if (still != null) drawState(s); }) : null;
        if (ro) ro.observe(canvas);
        if (name === 'jackpot' && !S.coin.complete) { S.coin.addEventListener('load', start, { once: true }); S.coin.addEventListener('error', start, { once: true }); }
        else start();
        return handle;
    }

    function auto(root = document) {
        return [...root.querySelectorAll('canvas[data-cosm-fx]')].map((c) => mount(c, c.dataset.cosmFx, { seed: +(c.dataset.seed || 7) }));
    }

    window.CripsumFx = { mount, auto, names: Object.keys(R) };
})();
