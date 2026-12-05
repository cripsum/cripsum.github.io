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
        // R6: corona dell'eclissi, cielo al tramonto dello stormo, lucciole, stelle colorate e a croce.
        S.coronaGlow = glow(128, 'rgba(255,236,190,.55)', 'rgba(255,200,120,.16)');
        S.coronaRay = sprite(512, 48, (g) => {
            const gr = g.createLinearGradient(0, 0, 512, 0);
            gr.addColorStop(0, 'rgba(255,246,224,.9)'); gr.addColorStop(.18, 'rgba(255,217,138,.45)'); gr.addColorStop(.55, 'rgba(255,190,110,.12)'); gr.addColorStop(1, 'rgba(255,190,110,0)');
            g.fillStyle = gr; g.beginPath(); g.moveTo(0, 0); g.quadraticCurveTo(200, 20, 512, 23.5); g.lineTo(512, 24.5); g.quadraticCurveTo(200, 28, 0, 48); g.closePath(); g.fill();
        });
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

    /* Aura dell'Eclissi (R6): prima qualche puntino. Ora la corona: una luce calda che respira dietro la
       card, raggi lunghi di lunghezza diversa che girano piano e si allungano, il pulviscolo che scorre
       lungo i raggi, e ogni 9 s il «diamante» che si accende sul bordo. */
    R.eclissi = {
        n: 90, poster: 3,
        geo(W, H) { return { cx: W * (this.cx ?? .5), cy: H * (this.cy ?? .4), R0: Math.min(W, H) * .2, R1: Math.hypot(W, H) * .55 }; },
        rays() {
            if (!this._rays) { const r = rngOf(41); this._rays = Array.from({ length: 44 }, (_, i) => ({ a: i / 44 * TAU + (r() - .5) * .16, l: .3 + Math.pow(r(), .7) * .7, h: 7 + r() * 26, al: .1 + r() * .22, ph: r() * TAU })); }
            return this._rays;
        },
        init(p, r, W, H, first) { p.ray = Math.floor(r() * 44); p.j = (r() - .5) * .05; p.d = first ? r() : 0; p.v = .025 + r() * .045; p.s = .5 + r() * 1.1; },
        step(p, dt, W, H, t, r) { p.d += p.v * dt; if (p.d > 1) this.init(p, r, W, H, false); },
        frame(g, W, H, t) {
            const { cx, cy, R0, R1 } = this.geo(W, H), breath = .5 + .5 * Math.sin(t * .55), spin = t * .012;
            g.globalCompositeOperation = 'lighter';
            g.globalAlpha = .3 + .16 * breath; const gs = R0 * (4.6 + .6 * breath); g.drawImage(S.coronaGlow, cx - gs / 2, cy - gs / 2, gs, gs);
            g.translate(cx, cy);
            for (const ry of this.rays()) {
                const len = R1 * ry.l * (.9 + .14 * Math.sin(t * .4 + ry.ph));
                g.save(); g.rotate(ry.a + spin); g.globalAlpha = ry.al * (.7 + .3 * breath);
                g.drawImage(S.coronaRay, R0 * .55, -ry.h / 2, len, ry.h); g.restore();
            }
            const k = (t % 9) / 9;
            if (k < .14) {
                const q = Math.sin(k / .14 * Math.PI), a = -.9 + (Math.floor(t / 9) % 3) * .5, x = Math.cos(a) * R0 * 1.15, y = Math.sin(a) * R0 * .75, z = 40 + q * 60;
                g.globalAlpha = q; g.drawImage(S.coronaGlow, x - z / 2, y - z / 2, z, z);
                g.globalAlpha = q * .9; g.drawImage(S.spark, x - 14, y - 14, 28, 28);
            }
        },
        draw(g, p, t, W, H) {
            const { cx, cy, R0, R1 } = this.geo(W, H), ry = this.rays()[p.ray], a = ry.a + t * .012 + p.j;
            const rr = R0 * .9 + (R1 * ry.l - R0 * .9) * p.d;
            g.globalCompositeOperation = 'lighter'; g.globalAlpha = Math.sin(p.d * Math.PI) * .75; const z = 7 * p.s;
            g.drawImage(S.mote, cx + Math.cos(a) * rr - z / 2, cy + Math.sin(a) * rr - z / 2, z, z);
        },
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
