/* Shop Godos — effetti profilo su canvas.
 *
 *   CripsumFx.mount(canvas, 'petali', { seed, density, still })  → handle { destroy() }
 *   CripsumFx.auto(root)  monta tutti i canvas[data-cosm-fx="nome"] dentro root
 *   CripsumFx.mount(canvas, 'su_misura', { design })  R8: particelle con le
 *     immagini caricate dal pannello, o un video dietro la card (design.k);
 *     senza opts.design legge canvas.dataset.fxd (JSON).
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
        // R6: il bagliore dell'eclissi (in R10 e' il primo raggio), cielo al tramonto dello stormo, lucciole, stelle colorate e a croce.
        S.coronaGlow = glow(128, 'rgba(255,236,190,.55)', 'rgba(255,200,120,.16)');
        S.dusk = glow(128, 'rgba(255,176,132,.30)', 'rgba(255,128,118,.10)');
        S.fireCore = glow(8, 'rgba(255,252,220,1)', 'rgba(255,214,120,.55)');
        S.fireHalo = glow(48, 'rgba(255,220,140,.32)', 'rgba(255,190,110,.08)');
        S.starWarm = glow(3, 'rgba(255,240,220,1)', 'rgba(255,200,150,.35)');
        S.starBlue = glow(3, 'rgba(225,238,255,1)', 'rgba(150,190,255,.35)');
        S.spark = sprite(18, 18, (g) => {
            const h = g.createLinearGradient(0, 9, 18, 9); h.addColorStop(0, 'rgba(255,255,255,0)'); h.addColorStop(.5, 'rgba(255,255,255,.9)'); h.addColorStop(1, 'rgba(255,255,255,0)');
            g.fillStyle = h; g.fillRect(0, 8.4, 18, 1.2);
            const v = g.createLinearGradient(9, 0, 9, 18); v.addColorStop(0, 'rgba(255,255,255,0)'); v.addColorStop(.5, 'rgba(255,255,255,.9)'); v.addColorStop(1, 'rgba(255,255,255,0)');
            g.fillStyle = v; g.fillRect(8.4, 0, 1.2, 18);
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

    /* Stelle Cadenti (R6): prima pochi puntini. Ora un cielo vero: stelle di tre colori e grandezze, le
       piu' luminose a croce, la Via Lattea in diagonale (disegnata una volta per misura), e stelle cadenti
       con la testa luminosa e la scia che cresce e si spegne, in direzioni diverse. */
    function milkyWay(W, H) {
        const w = Math.max(1, Math.round(W / 2)), h = Math.max(1, Math.round(H / 2)), r = rngOf(4242);
        return sprite(w, h, (g) => {
            const ax = Math.cos(-.5), ay = Math.sin(-.5), L = Math.hypot(w, h);
            for (let i = 0; i < 26; i++) { // la nube
                const u = (r() - .5) * L, v = (r() + r() + r() - 1.5) * h * .1;
                const x = w / 2 + ax * u - ay * v, y = h / 2 + ay * u + ax * v, rad = 30 + r() * 70;
                const gr = g.createRadialGradient(x, y, 0, x, y, rad);
                gr.addColorStop(0, `rgba(${r() < .3 ? '255,226,200' : '200,214,255'},${.035 + r() * .04})`); gr.addColorStop(1, 'rgba(0,0,0,0)');
                g.fillStyle = gr; g.fillRect(x - rad, y - rad, rad * 2, rad * 2);
            }
            g.fillStyle = '#ffffff';
            for (let i = 0; i < 900; i++) { // la polvere di stelle
                const u = (r() - .5) * L, v = (r() + r() + r() + r() - 2) * h * .09;
                g.globalAlpha = .12 + r() * .4; g.fillRect(w / 2 + ax * u - ay * v, h / 2 + ay * u + ax * v, .6, .6);
            }
        });
    }
    function meteor(g, W, H, t, every, off, seed, bright) {
        const tt = t + off, k = (tt % every) / every; if (k > .2) return;
        const r = rngOf(Math.floor(tt / every) * 977 + seed);
        const right = r() < .7;
        const sx = W * (right ? .05 + r() * .55 : .4 + r() * .55), sy = H * (.04 + r() * .35), ang = (right ? .42 : Math.PI - .42) + (r() - .5) * .3;
        const dist = Math.min(W, 1400) * (.35 + r() * .2), len = (140 + r() * 120) * bright;
        const q = k / .2, e = 1 - Math.pow(1 - q, 1.6);
        const x = sx + Math.cos(ang) * dist * e, y = sy + Math.sin(ang) * dist * e;
        const fade = q < .12 ? q / .12 : 1 - Math.pow((q - .12) / .88, 2);
        const tl = len * Math.min(1, q * 3), tx = x - Math.cos(ang) * tl, ty = y - Math.sin(ang) * tl;
        g.globalCompositeOperation = 'lighter';
        const gr = g.createLinearGradient(tx, ty, x, y);
        gr.addColorStop(0, 'rgba(255,255,255,0)'); gr.addColorStop(.7, `rgba(200,225,255,${.35 * fade})`); gr.addColorStop(1, `rgba(255,255,255,${.95 * fade})`);
        g.strokeStyle = gr; g.lineCap = 'round';
        g.lineWidth = 3.2 * bright; g.globalAlpha = .35; g.beginPath(); g.moveTo(tx, ty); g.lineTo(x, y); g.stroke();
        g.lineWidth = 1.3 * bright; g.globalAlpha = 1; g.stroke();
        const hs = 10 * bright; g.globalAlpha = fade; g.drawImage(S.white, x - hs / 2, y - hs / 2, hs, hs);
    }
    R.stellecadenti = {
        n: 150, poster: 5,
        init(p, r, W, H) { p.x = r() * W; p.y = r() * H; p.ph = r() * TAU; p.sp = .4 + r() * 1.6; const b = r(); p.s = b < .9 ? .35 + r() * .55 : 1 + r() * .8; p.big = b >= .965; p.c = r() < .15 ? 1 : r() < .2 ? 2 : 0; },
        step() {},
        frame(g, W, H, t) {
            if (!this._mw || this._mw.w !== W || this._mw.h !== H) this._mw = { w: W, h: H, c: milkyWay(W, H) };
            g.globalAlpha = .9; g.drawImage(this._mw.c, 0, 0, W, H);
            meteor(g, W, H, t, 4.6, 0, 13, 1); meteor(g, W, H, t, 7.3, 2.9, 29, .8); meteor(g, W, H, t, 13.7, 8.1, 61, 1.5);
        },
        draw(g, p, t) {
            const tw = Math.sin(t * p.sp + p.ph) * .5 + .5, s = 5 * p.s;
            g.globalAlpha = .25 + tw * (p.big ? .75 : .5);
            g.drawImage(p.c === 1 ? S.starWarm : p.c === 2 ? S.starBlue : S.white, p.x - s / 2, p.y - s / 2, s, s);
            if (p.big) { g.globalCompositeOperation = 'lighter'; g.globalAlpha = .3 + tw * .6; const k = 14 + tw * 6; g.drawImage(S.spark, p.x - k / 2, p.y - k / 2, k, k); }
        },
    };

    /* Aura dell'Eclissi (Eclissi, R10): la scena del Set. L'eclissi totale in alto, lontana dalla card: il disco
       nero della Luna con il bordo appena irregolare (le sue montagne), la corona fatta di filamenti sottili
       (i pennacchi lunghi sull'equatore che si allargano e poi si stringono in un gambo, quelli corti e dritti
       sui poli, la peluria fine tutto attorno), le protuberanze rosa sul bordo. Due corone con filamenti
       diversi si danno il cambio piano: i filamenti sembrano muoversi. Il cielo e' quello della totalita':
       stelle su tre piani che scorrono appena (vicino all'orizzonte tremolano di piu'), Venere ferma che non
       tremola, e in basso il tramonto a 360 gradi dietro due file di colline.
       Ogni 12 s la Luna scivola di un soffio: sul bordo si accendono le perle di Baily fra le sue montagne,
       si fondono nel lampo del primo raggio, la corona e le stelle si attenuano, l'orizzonte si scalda; poi
       la Luna torna a coprire tutto. Colori del Set: nero, oro, bianco caldo; il rosa solo nelle protuberanze. */
    // La corona alla misura vera (R = raggio del Sole in px CSS); axis = l'equatore.
    function eclCorona(R, seed, axis) {
        const E = Math.ceil(R * 4.6), wk = Math.max(.7, R / 40);
        return sprite(E * 2, E * 2, (g) => {
            const r = rngOf(seed);
            g.translate(E, E); g.globalCompositeOperation = 'lighter';
            // 1. la luce di base: forte sul bordo, cade in fretta; un po' allungata sull'equatore
            const k = g.createRadialGradient(0, 0, R * .96, 0, 0, R * 3.2);
            k.addColorStop(0, 'rgba(255,250,236,.8)'); k.addColorStop(.06, 'rgba(255,240,206,.42)'); k.addColorStop(.2, 'rgba(255,224,170,.14)');
            k.addColorStop(.5, 'rgba(255,214,150,.04)'); k.addColorStop(1, 'rgba(255,214,150,0)');
            g.fillStyle = k; g.beginPath(); g.arc(0, 0, R * 3.2, 0, TAU); g.fill();
            g.save(); g.rotate(axis); g.scale(1.9, .62);
            const k2 = g.createRadialGradient(0, 0, R * .9, 0, 0, R * 2.3);
            k2.addColorStop(0, 'rgba(255,236,196,.2)'); k2.addColorStop(.4, 'rgba(255,220,160,.06)'); k2.addColorStop(1, 'rgba(255,220,160,0)');
            g.fillStyle = k2; g.beginPath(); g.arc(0, 0, R * 2.3, 0, TAU); g.fill(); g.restore();
            // 2. i filamenti: piu' luminosi vicino al bordo (un solo gradiente per tutti)
            const fade = g.createRadialGradient(0, 0, R, 0, 0, E);
            fade.addColorStop(0, 'rgba(255,248,230,.6)'); fade.addColorStop(.12, 'rgba(255,236,200,.32)'); fade.addColorStop(.4, 'rgba(255,214,150,.1)'); fade.addColorStop(1, 'rgba(255,200,130,0)');
            g.strokeStyle = fade; g.lineCap = 'round';
            // i pennacchi a elmo: [centro, larghezza, lunghezza in raggi]
            const streamers = [[0, .5, 4.3], [Math.PI, .46, 3.9], [.72, .22, 2.6], [Math.PI + .92, .25, 3], [-.56, .18, 2.2], [Math.PI - .62, .2, 2.5]];
            for (const [c0, w, len] of streamers) {
                const nF = Math.round(70 * w / .5) + 16, c = c0 + axis;
                for (let i = 0; i < nF; i++) {
                    const u = r() * 2 - 1, uu = Math.sign(u) * Math.pow(Math.abs(u), .8);
                    const L = R * (1 + (len - 1) * (1 - Math.abs(uu) * .55) * (.55 + r() * .45)), wob = r() * TAU;
                    g.lineWidth = (.35 + r() * .7) * wk;
                    g.beginPath();
                    for (let s = 0; s <= 24; s++) {
                        const rr = R + (L - R) * s / 24, q = (rr - R) / R;
                        const bul = 1 + .35 * Math.sin(Math.min(1, q / 1.3) * Math.PI); // si allarga…
                        const stalk = q > 1.1 ? Math.max(.18, 1 - (q - 1.1) * .55) : 1; // …e si stringe nel gambo
                        const a = c + uu * w * bul * stalk + Math.sin(q * 1.7 + wob) * .006;
                        if (s) g.lineTo(Math.cos(a) * rr, Math.sin(a) * rr); else g.moveTo(Math.cos(a) * rr, Math.sin(a) * rr);
                    }
                    g.globalAlpha = .25 + r() * .5; g.stroke();
                }
            }
            // i pennacchi dei poli: corti, dritti, aperti come le linee di una calamita
            for (const pole of [axis + Math.PI / 2, axis - Math.PI / 2]) {
                for (let i = 0; i < 46; i++) {
                    const u = r() * 2 - 1, a0 = pole + u * .75, a1 = a0 + u * .22, L = R * (1.25 + r() * .75 * (1 - Math.abs(u) * .6)), m = (R + L) / 2 * 1.02;
                    g.lineWidth = (.3 + r() * .5) * wk; g.globalAlpha = .2 + r() * .4;
                    g.beginPath(); g.moveTo(Math.cos(a0) * R, Math.sin(a0) * R);
                    g.quadraticCurveTo(Math.cos((a0 + a1) / 2) * m, Math.sin((a0 + a1) / 2) * m, Math.cos(a1) * L, Math.sin(a1) * L); g.stroke();
                }
            }
            // la peluria fine tutto attorno
            for (let i = 0; i < 220; i++) {
                const a = r() * TAU, b = a + (r() - .5) * .04, L = R * (1.08 + r() * .5);
                g.lineWidth = .4 * wk; g.globalAlpha = .15 + r() * .3;
                g.beginPath(); g.moveTo(Math.cos(a) * R, Math.sin(a) * R); g.lineTo(Math.cos(b) * L, Math.sin(b) * L); g.stroke();
            }
            // 3. l'anello interno, il bordo che brucia
            g.globalAlpha = 1;
            const ring = g.createRadialGradient(0, 0, R * .98, 0, 0, R * 1.22);
            ring.addColorStop(0, 'rgba(255,252,240,.9)'); ring.addColorStop(.25, 'rgba(255,244,214,.42)'); ring.addColorStop(1, 'rgba(255,230,180,0)');
            g.fillStyle = ring; g.beginPath(); g.arc(0, 0, R * 1.22, 0, TAU); g.fill();
        });
    }
    // Le protuberanze: archi e lingue rosa appoggiati al bordo, ciascuna con il suo nucleo piu' chiaro.
    function eclProms(R, seed) {
        const E = Math.ceil(R * 1.4);
        return sprite(E * 2, E * 2, (g) => {
            const r = rngOf(seed);
            g.translate(E, E); g.lineCap = 'round';
            [[-2.3, 1], [-.35, 0], [1.2, 1], [2.55, 2]].forEach(([a, kind]) => {
                const h = R * (.11 + r() * .09);
                if (kind === 1) { // un arco con i due piedi sul bordo
                    const d = .07 + r() * .05, f1 = a - d, f2 = a + d, m = R + h * 1.6;
                    for (const [lw, col] of [[R * .05, 'rgba(255,92,118,.55)'], [R * .022, 'rgba(255,178,186,.85)']]) {
                        g.lineWidth = lw; g.strokeStyle = col; g.beginPath(); g.moveTo(Math.cos(f1) * R * .99, Math.sin(f1) * R * .99);
                        g.quadraticCurveTo(Math.cos(a) * m, Math.sin(a) * m, Math.cos(f2) * R * .99, Math.sin(f2) * R * .99); g.stroke();
                    }
                } else { // una lingua (o un ciuffo di tre) che sale e piega
                    for (let j = 0; j < (kind === 2 ? 3 : 1); j++) {
                        const aj = a + (j - 1) * .035, hj = h * (kind === 2 ? .55 + r() * .4 : 1.3), bend = (r() - .5) * .08;
                        for (const [lw, col] of [[R * .045, 'rgba(255,92,118,.5)'], [R * .018, 'rgba(255,186,192,.85)']]) {
                            g.lineWidth = lw; g.strokeStyle = col; g.beginPath(); g.moveTo(Math.cos(aj) * R * .99, Math.sin(aj) * R * .99);
                            g.quadraticCurveTo(Math.cos(aj + bend) * (R + hj * .6), Math.sin(aj + bend) * (R + hj * .6), Math.cos(aj + bend * 2.2) * (R + hj), Math.sin(aj + bend * 2.2) * (R + hj)); g.stroke();
                        }
                    }
                }
            });
        });
    }
    // Una fila di colline (la cresta con il bordo appena toccato dal tramonto) e l'altezza della cresta ogni 4 px.
    function eclRidge(W, H, h, seed, fill, rim) {
        const r = rngOf(seed), N = 65, pts = new Array(N).fill(0);
        let amp = 1;
        for (let step = 64; step >= 1; step >>= 1) { // spostamento del punto medio
            for (let i = step; i < N; i += step * 2) pts[i] = (pts[i - step] + pts[Math.min(N - 1, i + step)]) / 2 + (r() - .5) * amp;
            amp *= .56;
        }
        const min = Math.min(...pts), max = Math.max(...pts) || 1;
        const y = (i) => H - h * (.25 + .75 * (pts[i] - min) / (max - min || 1));
        const tops = new Float32Array(Math.ceil(W / 4) + 1);
        const cv = sprite(W, H, (g) => {
            g.beginPath(); g.moveTo(0, H);
            for (let i = 0; i < N; i++) g.lineTo(W * i / (N - 1), y(i));
            g.lineTo(W, H); g.closePath(); g.fillStyle = fill; g.fill();
            g.beginPath(); for (let i = 0; i < N; i++) { const x = W * i / (N - 1); if (i) g.lineTo(x, y(i)); else g.moveTo(x, y(i)); }
            g.strokeStyle = rim; g.lineWidth = 1; g.stroke();
        });
        for (let k = 0; k < tops.length; k++) { const f = Math.min(N - 1, k * 4 / W * (N - 1)), i = Math.floor(f), j = Math.min(N - 1, i + 1); tops[k] = y(i) + (y(j) - y(i)) * (f - i); }
        return { cv, tops };
    }
    const EC_N = (a, p) => .5 * Math.sin(9 * a + p[0]) + .3 * Math.sin(17 * a + p[1]) + .2 * Math.sin(31 * a + p[2]); // le montagne della Luna
    R.eclissi = {
        n: 200, poster: 3,
        geo(W, H) {
            // in alto a sinistra sul computer; sui telefoni in alto a destra; nelle tessere dello shop al centro
            const tile = H < 420, phone = !tile && W < 760; // le tessere dello shop sono basse, i telefoni alti
            const R = tile ? Math.min(W, H) * .1 : Math.max(18, Math.min(54, Math.min(W, H) * (phone ? .05 : .055)));
            return { R, cx: tile ? W * .5 : phone ? W * .8 : W * .2, cy: tile ? H * .34 : phone ? H * .1 : H * .22, axis: -.38 };
        },
        init(p, r, W, H) {
            const L = r(); p.l = L < .55 ? 0 : L < .88 ? 1 : 2; // stelle lontane, medie, vicine
            p.x = r() * W; p.y = r() * H * .92; p.ph = r() * TAU; p.w = 1.4 + r() * 2.6;
            p.s = [1.7, 2.6, 3.8][p.l] * (.75 + r() * .5); p.a = [.5, .72, .95][p.l] * (.7 + r() * .3);
            p.c = r() < .2 ? 1 : r() < .25 ? 2 : 0; // bianca, calda, azzurrina (poche)
        },
        step(p, dt, W) { p.x -= [1.1, 2.2, 3.6][p.l] * dt; if (p.x < -4) p.x += W + 8; },
        frame(g, W, H, t) {
            t = Math.max(0, t);
            const Gm = this.geo(W, H), { R, cx, cy, axis } = Gm;
            const key = Math.round(W) + 'x' + Math.round(H) + ':' + Math.round(R * 4);
            if (this._key !== key) {
                this._key = key;
                this._corA = eclCorona(R, 41, axis); this._corB = eclCorona(R, 77, axis); this._prom = eclProms(R, 9);
                const hk = H < 420 ? 1.3 : 1;
                this._far = eclRidge(W, H, H * .17 * hk, 21, 'rgb(30,24,24)', 'rgba(255,170,104,.34)'); // la piu' lontana, nella foschia del tramonto
                this._mid = eclRidge(W, H, H * .115 * hk, 34, 'rgb(15,13,14)', 'rgba(255,186,120,.2)');
                this._near = eclRidge(W, H, H * .065 * hk, 58, 'rgb(6,6,7)', 'rgba(255,206,150,.1)');
                this._np = [1.3, 4.1, 2.2]; // le fasi delle montagne della Luna
            }
            // l'evento ogni 12 s: la Luna scivola, le perle, il primo raggio, poi torna a coprire
            const e = t % 12, ease = (k) => k * k * (3 - 2 * k);
            const d = e < 6 ? 0 : e < 7.4 ? ease((e - 6) / 1.4) * .052 : e < 8 ? .052 + (e - 7.4) / .6 * .004 : e < 9.4 ? (1 - ease((e - 8) / 1.4)) * .056 : 0;
            const phi = axis + 2.5 + Math.floor(t / 12) % 3 * .35; // il punto del bordo che si scopre, a turno
            const mx = cx - Math.cos(phi) * d * R, my = cy - Math.sin(phi) * d * R;
            // quanta luce esce: campioni sul bordo del Sole fuori dal profilo della Luna
            let best = 0, bx = cx, by = cy; const beads = [];
            if (d > 0) {
                for (let a = phi - 1.1; a <= phi + 1.1; a += .018) {
                    const px = cx + Math.cos(a) * R, py = cy + Math.sin(a) * R, b = Math.atan2(py - my, px - mx);
                    const ex = Math.hypot(px - mx, py - my) - R * (1.026 + .008 * EC_N(b, this._np));
                    if (ex > 0) { beads.push([px, py, ex / R]); if (ex > best) { best = ex; bx = px; by = py; } }
                }
            }
            const f = Math.min(1, best / (R * .022)); // 0 = totalita', 1 = il primo raggio pieno
            this._f = f; this._g = Gm;
            // 1. l'orizzonte: il tramonto tutto attorno, piu' caldo quando la luce torna
            const hz = g.createLinearGradient(0, H, 0, H * .6);
            hz.addColorStop(0, `rgba(255,150,86,${.24 + f * .1})`); hz.addColorStop(.4, `rgba(255,192,122,${.08 + f * .05})`); hz.addColorStop(1, 'rgba(255,214,150,0)');
            g.fillStyle = hz; g.fillRect(0, H * .6, W, H * .4);
            // 2. la corona: due disegni diversi che si danno il cambio, con un respiro lentissimo
            g.globalCompositeOperation = 'lighter';
            const E = this._corA.width / DPR, cz = 1 - f * .6, br = 1 + .012 * Math.sin(t * .2);
            [[this._corA, .62 + .2 * Math.sin(t * .31), .006 * Math.sin(t * .11)], [this._corB, .42 + .2 * Math.sin(t * .27 + 2), -.008 * Math.sin(t * .09 + 1)]].forEach(([cv, a, rot]) => {
                g.save(); g.translate(cx, cy); g.rotate(rot); g.scale(br, br); g.globalAlpha = a * cz; g.drawImage(cv, -E / 2, -E / 2, E, E); g.restore();
            });
            // 3. il Sole, solo quando la Luna si sposta
            if (d > 0) {
                const sd = g.createRadialGradient(cx, cy, 0, cx, cy, R);
                sd.addColorStop(0, '#fffaf0'); sd.addColorStop(.8, '#ffeccc'); sd.addColorStop(1, '#ffd79e');
                g.globalCompositeOperation = 'source-over'; g.globalAlpha = 1; g.fillStyle = sd; g.beginPath(); g.arc(cx, cy, R, 0, TAU); g.fill();
            }
            // 4. il primo raggio dietro la Luna: il bagliore, i raggi (nove, diversi: niente stella a quattro punte) e il
            // cielo che schiarisce. La Luna sta davanti: li copre dove passa.
            if (f > 0) {
                g.globalCompositeOperation = 'lighter';
                const z = R * (1.4 + f * 2.6);
                g.globalAlpha = f * .85; g.drawImage(S.coronaGlow, bx - z, by - z, z * 2, z * 2);
                const rr = rngOf(5);
                g.translate(bx, by); g.rotate(t * .05);
                for (let i = 0; i < 9; i++) {
                    const a = i / 9 * TAU + (rr() - .5) * .5, L = R * (1.2 + rr() * 2.6) * (.4 + .6 * f), w = 1 + rr() * 1.6;
                    const lg = g.createLinearGradient(0, 0, Math.cos(a) * L, Math.sin(a) * L);
                    lg.addColorStop(0, 'rgba(255,250,236,.9)'); lg.addColorStop(1, 'rgba(255,230,180,0)');
                    g.globalAlpha = f * (.35 + rr() * .4); g.strokeStyle = lg; g.lineWidth = w;
                    g.beginPath(); g.moveTo(0, 0); g.lineTo(Math.cos(a) * L, Math.sin(a) * L); g.stroke();
                }
                g.setTransform(DPR, 0, 0, DPR, 0, 0);
                g.globalAlpha = f * .05; g.fillStyle = '#fff1d6'; g.fillRect(0, 0, W, H);
            }
            // 5. la Luna con il bordo di montagne e la luce cenerina
            g.globalCompositeOperation = 'source-over'; g.globalAlpha = 1; g.fillStyle = '#040405';
            g.beginPath();
            for (let i = 0; i <= 240; i++) { const b = i / 240 * TAU, rm = R * (1.026 + .008 * EC_N(b, this._np)); if (i) g.lineTo(mx + Math.cos(b) * rm, my + Math.sin(b) * rm); else g.moveTo(mx + Math.cos(b) * rm, my + Math.sin(b) * rm); }
            g.closePath(); g.fill();
            const es = g.createRadialGradient(mx - R * .3, my - R * .25, 0, mx, my, R);
            es.addColorStop(0, 'rgba(150,146,140,.06)'); es.addColorStop(1, 'rgba(150,146,140,0)');
            g.fillStyle = es; g.beginPath(); g.arc(mx, my, R, 0, TAU); g.fill();
            // 6. le protuberanze (si spengono quando torna la luce) e la cromosfera rosa ai contatti
            g.globalCompositeOperation = 'lighter';
            const P = this._prom.width / DPR;
            g.globalAlpha = (.75 + .25 * Math.sin(t * .8)) * (1 - f * .8); g.drawImage(this._prom, cx - P / 2, cy - P / 2, P, P);
            if (d > .012) {
                const q = Math.min(1, (d - .012) / .014) * (1 - f * .7);
                g.globalAlpha = q * .7; g.strokeStyle = 'rgba(255,110,132,1)'; g.lineWidth = Math.max(1, R * .03);
                g.beginPath(); g.arc(cx, cy, R * 1.005, phi - .9, phi + .9); g.stroke();
            }
            // 7. le perle di Baily fra le montagne della Luna e il cuore del primo raggio, sopra il bordo
            g.globalCompositeOperation = 'lighter';
            for (const [px, py, ex] of beads) { const z = 4 + ex * R * 14; g.globalAlpha = Math.min(1, ex * 120) * (1 - f * .4); g.drawImage(S.white, px - z / 2, py - z / 2, z, z); }
            if (f > 0) { const z = R * .35 * (1 + f); g.globalAlpha = f; g.drawImage(S.white, bx - z, by - z, z * 2, z * 2); }
            // 8. Venere: ferma, non tremola (i pianeti non tremolano)
            const vx = cx + R * (cx < W / 2 ? 5.6 : -5.6), vy = cy + R * 2.6;
            if (vx > 0 && vx < W && vy < H * .8) { g.globalAlpha = .95 - f * .3; g.drawImage(S.starWarm, vx - 4, vy - 4, 8, 8); g.globalAlpha = .25; g.drawImage(S.white, vx - 7, vy - 7, 14, 14); }
            // 9. le colline davanti all'orizzonte
            g.globalCompositeOperation = 'source-over'; g.globalAlpha = 1;
            g.drawImage(this._far.cv, 0, 0, W, H); g.drawImage(this._mid.cv, 0, 0, W, H); g.drawImage(this._near.cv, 0, 0, W, H);
        },
        draw(g, p, t, W, H) {
            const Gm = this._g; if (!Gm) return;
            const top = this._far.tops[Math.max(0, Math.min(this._far.tops.length - 1, Math.round(p.x / 4)))];
            if (p.y > top - 3) return; // dietro le colline
            const dist = Math.hypot(p.x - Gm.cx, p.y - Gm.cy), near = Math.min(1, Math.max(0, (dist - Gm.R * 2.4) / (Gm.R * 2.4)));
            if (near <= 0) return; // nella corona non si vedono
            const low = Math.min(1, p.y / H), tw = 1 - (.25 + .5 * low * low) * (.5 + .5 * Math.sin(t * p.w * (1 + low) + p.ph)); // vicino all'orizzonte tremolano di piu'
            g.globalCompositeOperation = 'lighter';
            g.globalAlpha = p.a * tw * near * (1 - (this._f || 0) * .55) * (1 - low * .5);
            const z = p.s * 2;
            g.drawImage(p.c === 1 ? S.starWarm : p.c === 2 ? S.starBlue : S.white, p.x - z / 2, p.y - z / 2, z, z);
            if (p.l === 2 && tw > .8) { g.globalAlpha *= .5; g.drawImage(S.spark, p.x - 6, p.y - 6, 12, 12); }
        },
    };

    /* Caustiche (Prisma, R10): la scena del Set. Un prisma di vetro in piedi, sospeso in alto a sinistra, che
       ruota piano su se stesso: facce in luce e in ombra, gli spigoli dietro visti attraverso il vetro, il
       riflesso che scivola sulla faccia piu' esposta. Il raggio bianco entra, lo spettro esce e si apre sulla
       pagina come un ventaglio continuo che segue la rotazione; in basso la luce danza come sul fondo di
       una piscina (in prospettiva, colorata solo dove lo spettro la tocca) e il pulviscolo si accende quando
       attraversa la luce. I colori solo dove la luce si scompone: il resto e' vetro, perla e nero.
       Ogni 12 s il prisma gira un po' di piu': lo spettro spazza la pagina e si fa piu' intenso. */
    const PR_BANDS = [[255, 86, 112], [255, 150, 84], [255, 222, 112], [126, 226, 160], [92, 204, 255], [112, 138, 255], [176, 132, 255]];
    const PR_SPREAD = .2; // apertura del ventaglio disegnato (rad); quella vera respira fra .11 e .16
    function prismFan(L) {
        // Il ventaglio dello spettro, disegnato una volta per misura: bande che si fondono l'una nell'altra,
        // piu' vive vicino al prisma e larghe e tenui lontano, con qualche striatura di luce nell'aria.
        const h = Math.ceil(Math.tan(PR_SPREAD / 2) * L * 2) + 4;
        return sprite(L, h, (g) => {
            const cg = g.createConicGradient(-PR_SPREAD / 2, 0, h / 2), f = PR_SPREAD / TAU, n = PR_BANDS.length;
            cg.addColorStop(0, 'rgba(0,0,0,0)');
            PR_BANDS.forEach(([r, gg, b], i) => cg.addColorStop(f * (.08 + .84 * i / (n - 1)), `rgba(${r},${gg},${b},${i === 0 || i === n - 1 ? .26 : .36})`));
            cg.addColorStop(f, 'rgba(0,0,0,0)'); cg.addColorStop(1, 'rgba(0,0,0,0)');
            g.fillStyle = cg; g.fillRect(0, 0, L, h);
            const rr = rngOf(97);
            g.globalCompositeOperation = 'lighter';
            for (let i = 0; i < 30; i++) { // striature: luce nel pulviscolo
                const a = (rr() - .5) * PR_SPREAD * .8, len = L * (.25 + rr() * .7);
                const sg = g.createLinearGradient(0, h / 2, Math.cos(a) * len, h / 2 + Math.sin(a) * len);
                sg.addColorStop(0, 'rgba(255,255,255,0)'); sg.addColorStop(.3, `rgba(255,255,255,${.02 + rr() * .035})`); sg.addColorStop(1, 'rgba(255,255,255,0)');
                g.strokeStyle = sg; g.lineWidth = .6 + rr() * 1.6;
                g.beginPath(); g.moveTo(0, h / 2); g.lineTo(Math.cos(a) * len, h / 2 + Math.sin(a) * len); g.stroke();
            }
            g.globalCompositeOperation = 'destination-in';
            const fade = g.createRadialGradient(0, h / 2, 0, 0, h / 2, L);
            fade.addColorStop(0, 'rgba(0,0,0,.5)'); fade.addColorStop(.05, 'rgba(0,0,0,1)'); fade.addColorStop(.3, 'rgba(0,0,0,.72)'); fade.addColorStop(.7, 'rgba(0,0,0,.22)'); fade.addColorStop(1, 'rgba(0,0,0,0)');
            g.fillStyle = fade; g.fillRect(0, 0, L, h);
        });
    }
    let CAUSTIC = null;
    function causticTiles() {
        // Due mattonelle che si ripetono senza cuciture: la luce sul fondo di una piscina (i bordi delle celle di
        // Voronoi, deformati e morbidi, piu' o meno luminosi). Sovrapposte e mosse in direzioni diverse sembrano acqua.
        if (CAUSTIC) return CAUSTIC;
        const make = (seed, cells, warp) => {
            const T = 256, r = rngOf(seed), pts = [];
            for (let j = 0; j < cells; j++) for (let i = 0; i < cells; i++) pts.push([(i + .12 + r() * .76) / cells, (j + .12 + r() * .76) / cells]);
            const raw = document.createElement('canvas'); raw.width = raw.height = T;
            const rg = raw.getContext('2d'), img = rg.createImageData(T, T), d = img.data;
            for (let y = 0; y < T; y++) for (let x = 0; x < T; x++) {
                let u = x / T, v = y / T;
                u += warp * Math.sin(TAU * (2 * v + .13)) + warp * .6 * Math.sin(TAU * (3 * u + 5 * v)); // deformazione che si ripete
                v += warp * Math.sin(TAU * (2 * u + .71)) + warp * .6 * Math.sin(TAU * (4 * u - 3 * v));
                u -= Math.floor(u); v -= Math.floor(v);
                const ci = Math.floor(u * cells), cj = Math.floor(v * cells);
                let f1 = 9, f2 = 9;
                for (let dj = -1; dj <= 1; dj++) for (let di = -1; di <= 1; di++) {
                    let ii = ci + di, jj = cj + dj, ox = 0, oy = 0; // le celle oltre il bordo sono quelle dell'altro lato
                    if (ii < 0) { ii += cells; ox = -1; } else if (ii >= cells) { ii -= cells; ox = 1; }
                    if (jj < 0) { jj += cells; oy = -1; } else if (jj >= cells) { jj -= cells; oy = 1; }
                    const p = pts[jj * cells + ii], dd = Math.hypot(u - p[0] - ox, v - p[1] - oy);
                    if (dd < f1) { f2 = f1; f1 = dd; } else if (dd < f2) f2 = dd;
                }
                const e = (f2 - f1) * cells, light = .55 + .45 * Math.sin(TAU * (x / T + 2 * y / T) + 1.3) * Math.sin(TAU * (3 * x / T - y / T));
                const b = (Math.pow(Math.max(0, 1 - e / .1), 2.2) + Math.pow(Math.max(0, 1 - e / .42), 3) * .14) * light;
                const k = (y * T + x) * 4;
                d[k] = 255; d[k + 1] = 251; d[k + 2] = 242; d[k + 3] = Math.max(0, Math.min(255, b * 255));
            }
            rg.putImageData(img, 0, 0);
            const c = document.createElement('canvas'); c.width = c.height = T;
            const g = c.getContext('2d'); g.filter = 'blur(.9px)'; // morbide come luce, non righe disegnate
            for (const ox of [-T, 0, T]) for (const oy of [-T, 0, T]) g.drawImage(raw, ox, oy); // la sfocatura passa i bordi senza cuciture
            return c;
        };
        CAUSTIC = [make(311, 5, .045), make(733, 7, .035)];
        return CAUSTIC;
    }
    function prismBody(g, P) {
        // Il prisma in 3D: tre facce verticali e due triangoli, visti un po' dall'alto. Prima quello che sta dietro
        // (attraverso il vetro), poi le facce davanti con la loro luce, poi il triangolo in alto e gli spigoli.
        const { px, rho, hgt, phi, L } = P, tilt = .34, yT = P.py - hgt / 2, yB = P.py + hgt / 2;
        const V = [0, 1, 2].map((i) => { const a = phi + Math.PI / 2 + i * TAU / 3; return { a, x: px + Math.cos(a) * rho, d: Math.sin(a) * rho * tilt }; });
        const top = (v) => [v.x, yT + v.d], bot = (v) => [v.x, yB + v.d];
        const faces = [0, 1, 2].map((i) => {
            const j = (i + 1) % 3, n = V[i].a + Math.PI / 3, b = Math.max(0, -(Math.cos(n) * L[0] + Math.sin(n) * L[1]));
            return { i, j, n, vis: Math.sin(n) > .02, b };
        });
        const poly = (pts) => { g.beginPath(); pts.forEach(([x, y], k) => (k ? g.lineTo(x, y) : g.moveTo(x, y))); g.closePath(); };
        const line = (a, b, w, c) => { g.strokeStyle = c; g.lineWidth = w; g.beginPath(); g.moveTo(a[0], a[1]); g.lineTo(b[0], b[1]); g.stroke(); };
        g.lineCap = 'round'; g.lineJoin = 'round';
        // dietro: gli spigoli delle facce nascoste e il triangolo in basso, visti attraverso il vetro
        faces.filter((f) => !f.vis).forEach((f) => { line(top(V[f.i]), bot(V[f.i]), .8, 'rgba(244,241,234,.14)'); line(bot(V[f.i]), bot(V[f.j]), .8, 'rgba(244,241,234,.14)'); });
        // le facce davanti
        faces.filter((f) => f.vis).forEach((f) => {
            const a = V[f.i], b = V[f.j], pts = [top(a), top(b), bot(b), bot(a)];
            const gr = g.createLinearGradient(0, yT, 0, yB);
            gr.addColorStop(0, `rgba(244,241,234,${.09 + f.b * .22})`); gr.addColorStop(.45, `rgba(78,78,88,${.24 + f.b * .12})`); gr.addColorStop(1, `rgba(8,8,10,${.62 - f.b * .2})`);
            g.fillStyle = gr; poly(pts); g.fill();
            // il vetro ha spessore: verso gli spigoli la faccia scurisce un poco
            const eg = g.createLinearGradient(a.x, 0, b.x, 0);
            eg.addColorStop(0, 'rgba(0,0,0,.22)'); eg.addColorStop(.18, 'rgba(0,0,0,0)'); eg.addColorStop(.82, 'rgba(0,0,0,0)'); eg.addColorStop(1, 'rgba(0,0,0,.22)');
            g.fillStyle = eg; poly(pts); g.fill();
            if (f.b > .25) { // il riflesso che scivola sulla faccia piu' esposta
                const k0 = .18 + .5 * ((Math.sin(phi * 3) + 1) / 2), k1 = k0 + .16, lerp = (p, q, k) => [p[0] + (q[0] - p[0]) * k, p[1] + (q[1] - p[1]) * k];
                const sh = g.createLinearGradient(0, yT, 0, yB); sh.addColorStop(0, `rgba(255,255,255,${.3 * f.b})`); sh.addColorStop(.55, `rgba(255,255,255,${.1 * f.b})`); sh.addColorStop(1, 'rgba(255,255,255,0)');
                g.fillStyle = sh; poly([lerp(top(a), top(b), k0), lerp(top(a), top(b), k1), lerp(bot(a), bot(b), k1), lerp(bot(a), bot(b), k0)]); g.fill();
            }
        });
        // in alto: il triangolo, il piu' chiaro
        const tg = g.createLinearGradient(px - rho, yT - rho * tilt, px + rho, yT + rho * tilt);
        tg.addColorStop(0, 'rgba(244,241,234,.26)'); tg.addColorStop(1, 'rgba(244,241,234,.07)');
        g.fillStyle = tg; poly(V.map(top)); g.fill();
        // gli spigoli davanti: verticali, in basso e in alto (in alto il filo piu' nitido)
        const vis = faces.filter((f) => f.vis);
        const front = new Set(vis.flatMap((f) => [f.i, f.j]));
        front.forEach((k) => line(top(V[k]), bot(V[k]), 1.1, 'rgba(244,241,234,.62)'));
        vis.forEach((f) => line(bot(V[f.i]), bot(V[f.j]), 1, 'rgba(244,241,234,.38)'));
        g.strokeStyle = 'rgba(255,255,255,.92)'; g.lineWidth = 1.2; poly(V.map(top)); g.stroke();
        // lo spettro sullo spigolo da cui esce la luce: tre fili sottili, rosso fuori
        const out = [...front].sort((p, q) => V[q].x - V[p].x)[0];
        [[255, 86, 112, 2.4], [126, 226, 160, 1.4], [112, 138, 255, .5]].forEach(([r, gg, b, dx]) => {
            const lg = g.createLinearGradient(0, yT, 0, yB);
            lg.addColorStop(0, `rgba(${r},${gg},${b},0)`); lg.addColorStop(.3, `rgba(${r},${gg},${b},.55)`); lg.addColorStop(.75, `rgba(${r},${gg},${b},.45)`); lg.addColorStop(1, `rgba(${r},${gg},${b},0)`);
            g.strokeStyle = lg; g.lineWidth = .8; g.beginPath(); g.moveTo(V[out].x + dx, yT + V[out].d + 2); g.lineTo(V[out].x + dx, yB + V[out].d - 2); g.stroke();
        });
        return V.map(top).concat(V.map(bot)).filter((_, k) => k < 3 || front.has(k - 3));
    }
    R.caustiche = {
        n: 90, extra: 15, poster: 1.3,
        geo(W, H, t) {
            const s = Math.max(48, Math.min(124, Math.min(W, H) * .11)), rho = s * .5, hgt = s * 1.55;
            const cyc = t % 12, turn = cyc < 3 ? Math.sin(cyc / 3 * Math.PI) : 0;
            const phi = -.42 + Math.sin(t * .15) * .3 + turn * .28;
            const px = Math.max(s * 1.1, W * .14), py = Math.max(hgt * .8, H * .24) + Math.sin(t * .7) * 3;
            const aIn = .3, aOut = .38 + (phi + .42) * .28 + Math.sin(t * .23) * .02;
            const spread = .13 + Math.sin(t * .41) * .015 + turn * .03;
            return { s, rho, hgt, phi, px, py, turn, aIn, aOut, spread, L: [Math.cos(aIn), Math.sin(aIn)],
                entry: [px - rho * .62, py - hgt * .06], exit: [px + rho * .6, py + hgt * .03] };
        },
        init(p, r, W, H, first) {
            p.z = .3 + r() * .7; p.x = r() * W; p.y = first ? r() * H : H + 10; p.ph = r() * TAU;
            p.vy = -(3 + r() * 7) * p.z; p.vx = (r() - .5) * 4; p.s = .7 + r() * .9;
        },
        step(p, dt, W, H, t, r) {
            p.x += (p.vx + Math.sin(t * .4 + p.ph) * 4) * dt; p.y += (p.vy + Math.cos(t * .33 + p.ph) * 2) * dt;
            if (p.y < -10) { this.init(p, r, W, H, false); p.x = r() * W; }
            if (p.x < -10) p.x = W + 10; else if (p.x > W + 10) p.x = -10;
        },
        extraInit(p, r, W, H, first) {
            p.z = .45 + r() * .55; p.x = r() * W; p.y = first ? H * (.06 + r() * .62) : H * .7 + 12; p.ph = r() * TAU;
            p.vx = (r() - .5) * 5; p.vy = -(2 + r() * 4) * p.z; p.rot = r() * TAU; p.vr = (r() - .5) * .5; p.spin = r() * TAU; p.vs = .5 + r() * .9;
            p.s = (5 + r() * 7) * p.z; p.k = Math.floor(r() * 3); p.gl = 6 + r() * 9; p.go = r() * 20;
        },
        extraStep(p, dt, W, H, t, r) {
            p.x += (p.vx + Math.sin(t * .3 + p.ph) * 3) * dt; p.y += p.vy * dt; p.rot += p.vr * dt; p.spin += p.vs * dt;
            if (p.y < -16) { this.extraInit(p, r, W, H, false); p.x = r() * W; }
            if (p.x < -16) p.x = W + 16; else if (p.x > W + 16) p.x = -16;
        },
        extraDraw(g, p, t) {
            const Gm = this._g; if (!Gm) return;
            const SH = [[[0, -1], [.62, .35], [-.48, .55]], [[-.2, -1], [.7, -.25], [.3, .9], [-.75, .3]], [[0, -1], [.4, .1], [0, 1], [-.4, .1]]][p.k];
            const flat = Math.cos(p.spin), w = Math.max(.12, Math.abs(flat)); // di piatto e di taglio
            const dx = p.x - Gm.exit[0], dy = p.y - Gm.exit[1];
            let rel = Math.atan2(dy, dx) - Gm.aOut; rel = Math.atan2(Math.sin(rel), Math.cos(rel));
            const inFan = Math.hypot(dx, dy) > 8 && Math.abs(rel) < Gm.spread * .46;
            const col = inFan ? PR_BANDS[Math.min(PR_BANDS.length - 1, Math.max(0, Math.floor((rel / (Gm.spread * .92) + .5) * PR_BANDS.length)))] : [244, 241, 234];
            g.translate(p.x, p.y); g.rotate(p.rot); g.scale(p.s * w, p.s);
            g.beginPath(); SH.forEach(([x, y], i) => (i ? g.lineTo(x, y) : g.moveTo(x, y))); g.closePath();
            const lit = .5 + .5 * flat;
            g.globalAlpha = (inFan ? .42 : .12 + .14 * lit) * (.5 + p.z * .5);
            g.fillStyle = `rgb(${col[0]},${col[1]},${col[2]})`; g.fill();
            g.globalAlpha = (inFan ? .9 : .35 + .4 * lit) * (.45 + p.z * .55);
            g.lineWidth = 1.1 / (p.s * Math.max(w, .3)); g.strokeStyle = inFan ? `rgb(${col[0]},${col[1]},${col[2]})` : '#f4f1ea'; g.stroke();
            const k = ((t + p.go) % p.gl) / p.gl; // il lampo quando la faccia gira verso la luce
            if (k < .06) {
                const q = Math.sin(k / .06 * Math.PI);
                g.setTransform(DPR, 0, 0, DPR, 0, 0); g.globalCompositeOperation = 'lighter'; g.globalAlpha = q * (.6 + p.z * .4);
                const z = 8 + p.s * 1.6; g.drawImage(S.spark, p.x - z / 2, p.y - z / 2, z, z);
            }
        },
        frame(g, W, H, t) {
            t = Math.max(0, t);
            const Gm = this._g = this.geo(W, H, t);
            const key = Math.round(W) + 'x' + Math.round(H);
            if (this._key !== key) {
                this._key = key; this._L = Math.ceil(Math.hypot(W, H) * 1.05); this._fan = prismFan(this._L);
                this._cv = document.createElement('canvas'); this._cv.width = Math.max(1, Math.round(W * .5)); this._cv.height = Math.max(1, Math.round(H * .23)); // mezza risoluzione: le caustiche sono morbide
                S.prBand = PR_BANDS.map(([r, gg, b]) => glow(4, `rgba(${r},${gg},${b},1)`, `rgba(${r},${gg},${b},.35)`));
            }
            const flare = Gm.turn, fanH = this._fan.height / DPR;
            // 1. la luce sul fondo, in basso: due strati di caustiche, lo spettro che le tinge, poi in prospettiva
            const cv = this._cv, cg = cv.getContext('2d'), cw = cv.width, ch = cv.height, [ta, tb] = causticTiles();
            cg.setTransform(1, 0, 0, 1, 0, 0); cg.globalCompositeOperation = 'source-over'; cg.globalAlpha = 1; cg.clearRect(0, 0, cw, ch);
            cg.globalCompositeOperation = 'lighter';
            const layer = (tile, sc, vx, vy, a) => {
                const T = tile.width * sc, ox = ((t * vx) % T + T) % T, oy = ((t * vy) % T + T) % T;
                cg.globalAlpha = a;
                for (let y = -oy; y < ch; y += T) for (let x = -ox; x < cw; x += T) cg.drawImage(tile, x, y, T, T);
            };
            layer(ta, .95 + Math.sin(t * .2) * .05, 6, 2.4, .8); layer(tb, 1.3, -4.2, 3.6, .65);
            cg.globalCompositeOperation = 'source-atop';
            cg.save(); cg.scale(cw / W, ch / (H * .46)); cg.translate(0, -H * .54);
            cg.translate(Gm.exit[0], Gm.exit[1]); cg.rotate(Gm.aOut); cg.scale(1, Gm.spread / PR_SPREAD);
            cg.globalAlpha = 1; cg.drawImage(this._fan, 0, -fanH / 2, this._L, fanH); cg.drawImage(this._fan, 0, -fanH / 2, this._L, fanH);
            cg.restore();
            cg.globalCompositeOperation = 'destination-in';
            const mk = cg.createLinearGradient(0, 0, 0, ch); mk.addColorStop(0, 'rgba(0,0,0,0)'); mk.addColorStop(.5, 'rgba(0,0,0,.75)'); mk.addColorStop(1, 'rgba(0,0,0,1)');
            cg.globalAlpha = 1; cg.fillStyle = mk; cg.fillRect(0, 0, cw, ch);
            g.globalCompositeOperation = 'lighter'; g.globalAlpha = .13 + flare * .05;
            const N = 14, y0 = H * .54, hh = H * .46, f = (k) => Math.pow(k, 1.7); // piu' fitte in alto, verso l'orizzonte
            const Y = (i) => Math.round(y0 + hh * f(i / N)); // bordi interi: le fasce si toccano senza sovrapporsi (niente righe)
            for (let i = 0; i < N; i++) { const a = Y(i), b = Y(i + 1); if (b > a) g.drawImage(cv, 0, ch * i / N, cw, ch / N, 0, a, W, b - a); }
            // 2. il raggio che entra: un filo bianco con un alone appena accennato
            const bx0 = -40, by0 = Gm.entry[1] - (Gm.entry[0] - bx0) * Math.tan(Gm.aIn);
            const beam = g.createLinearGradient(bx0, by0, Gm.entry[0], Gm.entry[1]);
            beam.addColorStop(0, 'rgba(255,255,255,0)'); beam.addColorStop(.45, 'rgba(255,255,255,.35)'); beam.addColorStop(1, 'rgba(255,255,255,.9)');
            g.strokeStyle = beam; g.lineCap = 'round';
            g.lineWidth = 7; g.globalAlpha = .07; g.beginPath(); g.moveTo(bx0, by0); g.lineTo(Gm.entry[0], Gm.entry[1]); g.stroke();
            g.lineWidth = 1.3; g.globalAlpha = .85; g.stroke();
            // 3. lo spettro che si apre sulla pagina
            g.save(); g.translate(Gm.exit[0], Gm.exit[1]); g.rotate(Gm.aOut); g.scale(1, Gm.spread / PR_SPREAD);
            g.globalAlpha = .6 + flare * .4; g.drawImage(this._fan, 0, -fanH / 2, this._L, fanH);
            g.restore();
            // 4. il prisma; dentro, il raggio piegato
            g.globalCompositeOperation = 'source-over'; g.globalAlpha = 1;
            const tops = prismBody(g, Gm);
            g.globalCompositeOperation = 'lighter'; g.globalAlpha = .3; g.strokeStyle = '#fff'; g.lineWidth = 1;
            g.beginPath(); g.moveTo(Gm.entry[0], Gm.entry[1]); g.lineTo(Gm.exit[0], Gm.exit[1]); g.stroke();
            g.globalAlpha = .32 + flare * .45; const bz = 14 + flare * 20;
            g.drawImage(S.white, Gm.exit[0] - bz / 2, Gm.exit[1] - bz / 2, bz, bz);
            g.globalAlpha = .5; g.drawImage(S.white, Gm.entry[0] - 5, Gm.entry[1] - 5, 10, 10);
            // 5. una scintilla su un vertice ogni 4,5 s, a turno
            const k = (t % 4.5) / 4.5;
            if (k < .22 && tops.length) {
                const q = Math.sin(k / .22 * Math.PI), v = tops[Math.floor(t / 4.5) % tops.length], z = 10 + q * 18;
                g.globalAlpha = q; g.drawImage(S.spark, v[0] - z / 2, v[1] - z / 2, z, z);
                g.globalAlpha = q * .6; g.drawImage(S.white, v[0] - 4, v[1] - 4, 8, 8);
            }
        },
        draw(g, p, t) {
            // il pulviscolo: perla tenue nell'ombra, colorato dentro lo spettro, bianco dentro il raggio
            const Gm = this._g; if (!Gm) return;
            const dx = p.x - Gm.exit[0], dy = p.y - Gm.exit[1], d = Math.hypot(dx, dy);
            let rel = Math.atan2(dy, dx) - Gm.aOut; rel = Math.atan2(Math.sin(rel), Math.cos(rel));
            const z = p.z, tw = .6 + .4 * Math.sin(t * 1.7 + p.ph);
            let spr = S.white, a = .08 + z * .12, sz = (2.2 + z * 2.4) * p.s;
            if (d > 6 && Math.abs(rel) < Gm.spread * .46) {
                const bi = Math.min(PR_BANDS.length - 1, Math.max(0, Math.floor((rel / (Gm.spread * .92) + .5) * PR_BANDS.length)));
                spr = S.prBand[bi]; a = (.5 + z * .5) * tw * Math.max(.3, 1 - d / (this._L * .8)); sz *= 1.5;
            } else if (p.x < Gm.entry[0]) {
                const ly = Gm.entry[1] - (Gm.entry[0] - p.x) * Math.tan(Gm.aIn);
                if (Math.abs(p.y - ly) < 7) { a = .6 + z * .4; sz *= 1.4; }
            }
            g.globalCompositeOperation = 'lighter'; g.globalAlpha = a;
            g.drawImage(spr, p.x - sz / 2, p.y - sz / 2, sz, sz);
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

    /* Lucciole (R6): prima lucine che si vedevano appena. Ora ognuna ha il suo ritmo (si accende in
       fretta, si spegne piano, resta un filo di luce), un alone che illumina attorno, e vola su curve
       morbide invece che dritta; le vicine piu' grandi. */
    R.lucciole = {
        n: 56, poster: 2.6,
        init(p, r, W, H) { p.x = r() * W; p.y = H * (.3 + r() * .7); p.z = .5 + r() * .5; p.ax = r() * TAU; p.ay = r() * TAU; p.h = r() * TAU; p.sp = (8 + r() * 12) * p.z; p.per = 2 + r() * 2.4; p.off = r() * 10; },
        step(p, dt, W, H, t) {
            p.h += (Math.sin(t * .37 + p.ax) * .9 + Math.sin(t * 1.1 + p.ay) * .5) * dt;
            p.x += Math.cos(p.h) * p.sp * dt; p.y += Math.sin(p.h) * p.sp * .7 * dt;
            if (p.x < -20) p.x = W + 20; else if (p.x > W + 20) p.x = -20;
            if ((p.y < H * .22 && Math.sin(p.h) < 0) || (p.y > H + 10 && Math.sin(p.h) > 0)) p.h = -p.h;
        },
        draw(g, p, t) {
            const k = ((t + p.off) % p.per) / p.per, f = k < .08 ? k / .08 : k < .5 ? Math.pow(1 - (k - .08) / .42, 1.6) : 0, z = p.z;
            g.globalCompositeOperation = 'lighter';
            if (f > .02) { g.globalAlpha = f * .65; const hs = 96 * z; g.drawImage(S.fireHalo, p.x - hs / 2, p.y - hs / 2, hs, hs); }
            g.globalAlpha = .18 + f * .82; const cs = 19 * z; g.drawImage(S.fireCore, p.x - cs / 2, p.y - cs / 2, cs, cs);
        },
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
    /* Stormo (R6): prima 28 segnetti vicino alla card. Ora un vero stormo di 120 uccelli che vola come uno
       solo: la forma si allunga, gira e si ripiega (ogni uccello insegue il suo posto nella forma, con un
       po' di ritardo, cosi' l'onda passa attraverso lo stormo), il cielo al tramonto lo segue, le ali battono. */
    function stormoShape(W, H, t) {
        return {
            cx: W * (.5 + Math.sin(t * .071) * .34 + Math.sin(t * .17) * .06), cy: H * (.24 + Math.sin(t * .097 + 1) * .12),
            rot: Math.sin(t * .05) * 1.2 + t * .02, sx: Math.min(W, 900) * (.12 + .07 * Math.sin(t * .23)), sy: Math.min(H, 700) * (.045 + .03 * Math.sin(t * .31 + 2)),
        };
    }
    R.stormo = {
        n: 170, poster: 3,
        init(p, r) { const a = r() * TAU, d = Math.sqrt(r()); p.u = Math.cos(a) * d; p.v = Math.sin(a) * d; p.z = .55 + r() * .45; p.ph = r() * TAU; p.fl = 7 + r() * 4; p.x = null; p.y = null; p.vx = 0; p.vy = 0; },
        shape(W, H, t) { if (this._Ft !== t || !this._F) { this._Ft = t; this._F = stormoShape(W, H, t); } return this._F; },
        step(p, dt, W, H, t) {
            const F = this.shape(W, H, t), fold = Math.sin(p.u * 2.6 + t * .9) * .5;
            const ox = p.u * F.sx, oy = (p.v + fold) * F.sy, c = Math.cos(F.rot), sn = Math.sin(F.rot);
            const tx = F.cx + ox * c - oy * sn, ty = F.cy + ox * sn + oy * c;
            if (p.x == null) { p.x = tx; p.y = ty; }
            const k = Math.min(1, dt * (2.2 + p.z));
            p.vx += ((tx - p.x) * 2.2 - p.vx) * k; p.vy += ((ty - p.y) * 2.2 - p.vy) * k;
            p.x += p.vx * dt; p.y += p.vy * dt; p.ph += dt * p.fl;
        },
        frame(g, W, H, t) { const F = this.shape(W, H, t), z = Math.max(F.sx, 120) * 5.2; g.globalAlpha = .6; g.drawImage(S.dusk, F.cx - z / 2, F.cy - z * .35, z, z * .7); },
        draw(g, p) {
            const a = Math.hypot(p.vx, p.vy) > 2 ? Math.atan2(p.vy, p.vx) : 0, w = 4.2 * p.z, flap = Math.sin(p.ph) * w * .55;
            g.translate(p.x, p.y); g.rotate(a);
            g.globalAlpha = .45 + p.z * .4; g.strokeStyle = '#eef0f5'; g.lineWidth = .9 + p.z * .7; g.lineCap = 'round'; g.lineJoin = 'round';
            g.beginPath(); g.moveTo(-w * .7, -w - flap); g.quadraticCurveTo(-w * .1, -w * .2, 0, 0); g.quadraticCurveTo(-w * .1, w * .2, -w * .7, w + flap); g.stroke();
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
    // La luna alla misura vera (raggio r in px CSS): alone tenue, disco con il bordo che scurisce, mari, crateri.
    function hanamiMoon(r) {
        const R = r * 2.4;
        return sprite(R * 2, R * 2, (g) => {
            const halo = g.createRadialGradient(R, R, r * .9, R, R, R);
            halo.addColorStop(0, 'rgba(255,240,214,.16)'); halo.addColorStop(.35, 'rgba(255,240,214,.05)'); halo.addColorStop(1, 'rgba(0,0,0,0)');
            g.fillStyle = halo; g.fillRect(0, 0, R * 2, R * 2);
            const disc = g.createRadialGradient(R - r * .3, R - r * .32, r * .1, R, R, r);
            disc.addColorStop(0, '#fffdf6'); disc.addColorStop(.6, '#f5e8d0'); disc.addColorStop(1, '#e2cdaa');
            g.fillStyle = disc; g.beginPath(); g.arc(R, R, r, 0, TAU); g.fill();
            g.save(); g.beginPath(); g.arc(R, R, r, 0, TAU); g.clip();
            [[-.32, -.18, .34, .14], [.22, .26, .26, .12], [.3, -.34, .17, .1], [-.1, .4, .2, .08], [-.45, .25, .12, .1]].forEach(([dx, dy, rr, a]) => {
                const m = g.createRadialGradient(R + dx * r, R + dy * r, 0, R + dx * r, R + dy * r, rr * r);
                m.addColorStop(0, `rgba(176,150,124,${a})`); m.addColorStop(1, 'rgba(176,150,124,0)');
                g.fillStyle = m; g.fillRect(0, 0, R * 2, R * 2);
            });
            g.restore();
            g.strokeStyle = 'rgba(255,250,236,.5)'; g.lineWidth = Math.max(.6, r * .02); g.beginPath(); g.arc(R, R, Math.max(0, r - g.lineWidth / 2), 0, TAU); g.stroke();
        });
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
            const mr = Math.min(W, H) * .07, mx = W * .78, my = H * .15;
            // canvas schiacciato (ridimensionamento in corso, tessera nascosta): niente luna, niente arc() con raggio negativo
            if (mr >= 2) {
                if (this._mr !== mr) { this._mr = mr; this._moon = hanamiMoon(mr); } // nitida: disegnata alla misura vera
                g.drawImage(this._moon, mx - mr * 2.4, my - mr * 2.4, mr * 4.8, mr * 4.8);
            }
            g.save(); g.rotate(Math.sin(t * .5) * .012); g.drawImage(this._branch, 0, 0, this._bw * 1.15, this._bh * 1.35); g.restore();
            g.save(); g.translate(W, 0); g.scale(-1, 1); g.rotate(Math.sin(t * .43 + 1) * .012); g.drawImage(this._branch2, 0, 0, this._bw * .92 * 1.15, this._bh * .9 * 1.35); g.restore();
        },
    };

    /* ── Su misura (R8): le immagini del pannello come particelle ───────── */
    const SM_IMG = /^\/img\/cosmetici\/[a-z0-9][a-z0-9._-]{0,150}\.(png|gif|webp|jpe?g|svg)$/;
    const SM_VID = /^\/vid\/cosmetici\/[a-z0-9][a-z0-9._-]{0,150}\.(mp4|webm)$/;
    const num = (v, lo, hi, def) => (Number.isFinite(+v) ? Math.max(lo, Math.min(hi, Math.round(+v))) : def);
    R.su_misura = {
        n: 40, cfg: { mv: 'fall', sz: 28, ve: 5, ro: 3 }, imgs: [],
        init(p, r, W, H, first) {
            const c = this.cfg, sp = 10 + c.ve * 12;
            p.z = .55 + r() * .45; p.s = c.sz * (.7 + r() * .6) * p.z; p.k = Math.floor(r() * Math.max(1, this.imgs.length));
            p.rot = r() * TAU; p.vr = (r() - .5) * c.ro * .5; p.ph = r() * TAU;
            if (c.mv === 'rise') { p.x = r() * W; p.y = first ? r() * H : H + p.s; p.vx = 0; p.vy = -sp * p.z; }
            else if (c.mv === 'side') { p.x = first ? r() * W : -p.s; p.y = r() * H; p.vx = sp * p.z; p.vy = 0; }
            else if (c.mv === 'float') { const a = r() * TAU; p.x = r() * W; p.y = r() * H; p.vx = Math.cos(a) * sp * .35; p.vy = Math.sin(a) * sp * .35; }
            else { p.x = r() * W; p.y = first ? r() * H : -p.s; p.vx = 0; p.vy = sp * p.z; }
        },
        step(p, dt, W, H, t, r) {
            const c = this.cfg, m = p.s, sway = c.mv === 'float' ? 0 : Math.sin(t * .8 + p.ph) * 10;
            p.x += (p.vx + (c.mv === 'side' ? 0 : sway)) * dt; p.y += (p.vy + (c.mv === 'side' ? sway : 0)) * dt; p.rot += p.vr * dt;
            if (c.mv === 'float') {
                if (p.x < -m) p.x = W + m; else if (p.x > W + m) p.x = -m;
                if (p.y < -m) p.y = H + m; else if (p.y > H + m) p.y = -m;
                return;
            }
            const out = c.mv === 'rise' ? p.y < -m : c.mv === 'side' ? p.x > W + m : p.y > H + m;
            if (out) this.init(p, r, W, H, false);
        },
        draw(g, p) {
            const img = this.imgs[p.k];
            if (!img || !img.complete || !img.naturalWidth) return;
            const h = p.s * img.naturalHeight / img.naturalWidth;
            g.globalAlpha = .55 + p.z * .45; g.translate(p.x, p.y); g.rotate(p.rot); g.drawImage(img, -p.s / 2, -h / 2, p.s, h);
        },
    };
    function designOf(canvas, opts) {
        if (opts.design && typeof opts.design === 'object') return opts.design;
        try { return canvas.dataset.fxd ? JSON.parse(canvas.dataset.fxd) : null; } catch (e) { return null; }
    }
    /** Il video dietro la card: un <video> sopra il canvas, nello stesso posto. */
    function mountVideo(canvas, d, still) {
        const src = typeof d.src === 'string' && SM_VID.test(d.src) ? d.src : '';
        if (!src) return null;
        if (canvas._cosmVid) canvas._cosmVid.remove();
        const cs = getComputedStyle(canvas);
        const v = document.createElement('video');
        v.className = 'cosm-fx-vid';
        v.muted = true; v.loop = true; v.playsInline = true; v.preload = 'metadata';
        v.setAttribute('aria-hidden', 'true'); v.setAttribute('disablepictureinpicture', '');
        v.style.cssText = `position:${cs.position === 'fixed' ? 'fixed' : 'absolute'};inset:0;width:100%;height:100%;object-fit:cover;pointer-events:none;z-index:${cs.zIndex === 'auto' ? 0 : cs.zIndex};opacity:${num(d.op, 10, 100, 60) / 100}`;
        v.src = src;
        canvas.after(v);
        canvas._cosmVid = v;
        if (!still && !REDUCED) { v.autoplay = true; v.play().catch(() => {}); }
        return { state: null, destroy() { v.remove(); if (canvas._cosmVid === v) canvas._cosmVid = null; } };
    }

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
        const dt = Math.min(.05, Math.max(0, ms / 1000) || .016); // il primo fotogramma puo' arrivare con un orario di poco prima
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
        if (canvas._cosmVid) { canvas._cosmVid.remove(); canvas._cosmVid = null; }
        let wait = null;
        if (name === 'su_misura') {
            const d = designOf(canvas, opts);
            if (!d) return null;
            if (d.k === 'video') return mountVideo(canvas, d, opts.still != null);
            const imgs = (Array.isArray(d.sp) ? d.sp : []).filter((u) => typeof u === 'string' && SM_IMG.test(u)).slice(0, 3).map((u) => { const i = new Image(); i.decoding = 'async'; i.src = u; return i; });
            if (!imgs.length) return null;
            opts = Object.assign({}, opts, { recipe: { n: num(d.n, 5, 80, 40), imgs,
                cfg: { mv: ['fall', 'rise', 'side', 'float'].includes(d.mv) ? d.mv : 'fall', sz: num(d.sz, 8, 64, 28), ve: num(d.ve, 1, 10, 5), ro: num(d.ro, 0, 10, 3) } } });
            wait = imgs;
        }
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
        else if (wait && still != null) Promise.all(wait.map((i) => (i.complete ? null : new Promise((ok) => { i.onload = ok; i.onerror = ok; })))).then(() => { if (canvas._cosmFx === s) start(); });
        else start();
        return handle;
    }

    function auto(root = document) {
        return [...root.querySelectorAll('canvas[data-cosm-fx]')].map((c) => mount(c, c.dataset.cosmFx, { seed: +(c.dataset.seed || 7) })); // su misura: data-fxd
    }

    window.CripsumFx = { mount, auto, names: Object.keys(R) };
})();
