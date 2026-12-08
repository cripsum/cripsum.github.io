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

    /* Braci (Caos Cremisi, R10): la scena del Set. In basso una terra bruciata: una cresta di roccia nera con le crepe
       di lava che pulsano (due reti di crepe che si accendono a turno), il calore che sale e fa tremolare l'aria sopra
       (la luce dell'orizzonte disegnata a fette spostate), il fumo rosso scuro che sale piano dal suolo e si allarga.
       Dalle crepe salgono le braci su tre piani: nascono bianche-gialle, si fanno arancio, poi rosse e si spengono;
       salgono in un'aria che gira (mai dritte), con la scia e lo sfarfallio. Cenere grigia che cade girando, ogni tanto
       con un bordo ancora acceso. Ogni 10 s una vampata: le crepe si accendono, il calore sale piu' in alto e un fiotto
       di braci schizza verso l'alto. Colori del Set: nero, cremisi, arancio; niente altro. */
    const CC_HOT = [[255, 246, 214], [255, 190, 96], [255, 122, 47], [227, 18, 47], [90, 8, 16]];
    const ccTemp = (k) => { // 0 = appena nata (bianca-gialla), 1 = spenta (rosso scuro)
        const f = Math.min(.999, Math.max(0, k)) * (CC_HOT.length - 1), i = Math.floor(f), u = f - i, a = CC_HOT[i], b = CC_HOT[i + 1];
        return [Math.round(a[0] + (b[0] - a[0]) * u), Math.round(a[1] + (b[1] - a[1]) * u), Math.round(a[2] + (b[2] - a[2]) * u)];
    };
    // La terra: la cresta di roccia (con un filo di luce sul bordo) e le crepe, in due reti che pulsano a turno.
    function ccGround(W, gh, seed) {
        const r = rngOf(seed), N = 49, top = [];
        let y = gh * .45;
        for (let i = 0; i < N; i++) { y += (r() - .5) * gh * .22; y = Math.max(gh * .12, Math.min(gh * .7, y)); top.push([W * i / (N - 1), y]); }
        const path = (g) => { g.beginPath(); g.moveTo(0, gh); top.forEach(([x, yy]) => g.lineTo(x, yy)); g.lineTo(W, gh); g.closePath(); };
        const rock = sprite(W, gh, (g) => {
            path(g);
            const gr = g.createLinearGradient(0, 0, 0, gh); gr.addColorStop(0, '#1a0a0a'); gr.addColorStop(.35, '#0d0606'); gr.addColorStop(1, '#040203');
            g.fillStyle = gr; g.fill();
            // la grana della roccia: piccole schegge piu' chiare e piu' scure
            g.save(); path(g); g.clip();
            for (let i = 0; i < W * gh / 90; i++) { g.fillStyle = r() < .5 ? 'rgba(60,24,22,.35)' : 'rgba(0,0,0,.45)'; g.fillRect(r() * W, r() * gh, 1 + r() * 2.5, 1 + r() * 1.5); }
            g.restore();
            g.beginPath(); top.forEach(([x, yy], i) => (i ? g.lineTo(x, yy) : g.moveTo(x, yy)));
            g.strokeStyle = 'rgba(255,110,60,.35)'; g.lineWidth = 1.2; g.stroke();
        });
        // le crepe: rami che scendono dal bordo e si dividono, disegnati con il loro bagliore
        const net = (sd) => sprite(W, gh, (g) => {
            const rr = rngOf(sd);
            g.save(); path(g); g.clip();
            const crack = (x, yy, a, len, w, depth) => {
                const pts = [[x, yy]];
                for (let s = 0; s < 4; s++) { a += (rr() < .5 ? -1 : 1) * (.35 + rr() * .55); a = Math.max(.15, Math.min(Math.PI - .15, a)); const l = len / 4 * (.6 + rr() * .8); x += Math.cos(a) * l; yy += Math.sin(a) * l; pts.push([x, yy]); if (depth > 0 && rr() < .35) crack(x, yy, a + (rr() < .5 ? -1 : 1) * (.7 + rr() * .6), len * .5, w * .6, depth - 1); } // spezzate, con angoli vivi
                const line = () => { g.beginPath(); pts.forEach(([px, py], i) => (i ? g.lineTo(px, py) : g.moveTo(px, py))); };
                g.lineCap = 'round'; g.lineJoin = 'round';
                g.filter = 'blur(4px)'; line(); g.strokeStyle = 'rgba(227,18,47,.5)'; g.lineWidth = w * 5; g.stroke(); g.filter = 'none';
                line(); g.strokeStyle = 'rgba(255,122,47,.85)'; g.lineWidth = w * 1.3; g.stroke();
                line(); g.strokeStyle = 'rgba(255,226,170,.95)'; g.lineWidth = Math.max(.6, w * .55); g.stroke();
            };
            for (let i = 0; i < Math.max(4, W / 170); i++) { const k = Math.floor(rr() * N), [x, yy] = top[k]; crack(x, yy + 1, Math.PI / 2 + (rr() - .5) * 1.6, gh * (.35 + rr() * .45), 1.1 + rr() * 1.1, 2); }
            g.restore();
        });
        return { rock, a: net(seed + 1), b: net(seed + 2), top, gh };
    }
    function ccSmoke(seed) { // un pennacchio di fumo: tanti batuffoli piccoli su una colonna che sale e piega; rosso alla base (lo illumina il fuoco), grigio scuro in alto
        const r = rngOf(seed);
        return sprite(80, 180, (g) => {
            let x = 40, w = 9;
            for (let i = 0; i < 46; i++) {
                const k = i / 45, y = 172 - k * 160;
                x += (r() - .5) * 5 + Math.sin(k * 5 + seed) * 1.2; w = 8 + k * 22;
                const px = x + (r() - .5) * w * .8, rr = w * (.45 + r() * .5), gr = g.createRadialGradient(px, y, 0, px, y, rr);
                const c = k < .35 ? [120, 30, 26] : [58, 40, 40], al = (.07 + (1 - k) * .05) * (k < .08 ? k / .08 : 1);
                gr.addColorStop(0, `rgba(${c[0]},${c[1]},${c[2]},${al})`); gr.addColorStop(1, `rgba(${c[0]},${c[1]},${c[2]},0)`);
                g.fillStyle = gr; g.fillRect(0, 0, 80, 180);
            }
        });
    }
    R.braci = {
        n: 96, extra: 30, poster: 3.2,
        geo(W, H) { const tile = H < 420, phone = !tile && W < 760; return { gh: Math.round(H * (tile ? .24 : phone ? .1 : .13)), tile }; },
        flare(t) { const c = t % 10; return c < 2.4 ? Math.sin(c / 2.4 * Math.PI) : 0; },
        init(p, r, W, H, first) {
            const L = r(); p.l = L < .45 ? 0 : L < .85 ? 1 : 2; // lontane, medie, vicine
            const gh = (this._gh || H * .13);
            p.x = r() * W; p.y = first ? H - gh * .5 - r() * H * .9 : H - gh * (.25 + r() * .5);
            p.life = first ? r() * 3 : 0; p.max = 2.6 + r() * 3.4; p.ph = r() * TAU; p.ph2 = r() * TAU;
            p.vy = -(28 + r() * 46) * [.55, .85, 1.2][p.l]; p.s = [1.4, 2.4, 3.6][p.l] * (.75 + r() * .5); p.tr = [];
        },
        step(p, dt, W, H, t, r) {
            const fl = this.flare(t);
            p.life += dt;
            // un'aria che gira: lo spostamento dipende da dove si trova la brace (niente moto dritto)
            const vx = Math.sin(p.y * .012 + t * .7 + p.ph) * 26 + Math.sin(p.x * .008 - t * .4) * 12 + 6;
            p.tr.unshift([p.x, p.y]); if (p.tr.length > 5) p.tr.pop();
            p.x += vx * dt; p.y += p.vy * (1 + fl * 1.3) * dt;
            if (p.life > p.max || p.y < -20) this.init(p, r, W, H, false);
        },
        draw(g, p, t) {
            const k = p.life / p.max, c = ccTemp(k * 1.05), fl = 1 - Math.pow(k, 3);
            const flick = .62 + .38 * Math.sin(t * (14 + p.ph * 3) + p.ph2) * Math.sin(t * 5.3 + p.ph);
            const a = Math.max(0, fl * flick) * [.45, .75, 1][p.l];
            if (a <= .01) return;
            g.globalCompositeOperation = 'lighter';
            if (p.l > 0 && p.tr.length > 2) { // la scia
                const [x0, y0] = p.tr[p.tr.length - 1];
                const lg = g.createLinearGradient(x0, y0, p.x, p.y); lg.addColorStop(0, `rgba(${c[0]},${c[1]},${c[2]},0)`); lg.addColorStop(1, `rgba(${c[0]},${c[1]},${c[2]},${a * .55})`);
                g.strokeStyle = lg; g.lineWidth = p.s * .6; g.lineCap = 'round'; g.beginPath(); g.moveTo(x0, y0); p.tr.forEach(([x, y]) => g.lineTo(x, y)); g.lineTo(p.x, p.y); g.stroke();
            }
            const z = p.s * 4.2;
            g.globalAlpha = a * .5; g.drawImage(k < .5 ? S.ember : S.emberRed, p.x - z / 2, p.y - z / 2, z, z);
            g.globalAlpha = a; g.fillStyle = `rgb(${c[0]},${c[1]},${c[2]})`; g.beginPath(); g.arc(p.x, p.y, p.s * .55, 0, TAU); g.fill();
        },
        // la cenere: scaglie grigie che cadono girando, qualcuna con il bordo ancora acceso
        extraInit(p, r, W, H, first) { p.x = r() * W; p.y = first ? r() * H * .85 : -10; p.vy = 9 + r() * 14; p.vx = (r() - .5) * 8; p.rot = r() * TAU; p.vr = (r() - .5) * 2; p.ph = r() * TAU; p.vp = 1 + r() * 2; p.s = 2 + r() * 3.5; p.hot = r() < .25; },
        extraStep(p, dt, W, H, t, r) { p.x += (p.vx + Math.sin(t * .6 + p.ph) * 10) * dt; p.y += p.vy * dt; p.rot += p.vr * dt; p.ph += p.vp * dt; if (p.y > H - (this._gh || 0) * .4 || p.x < -10 || p.x > W + 10) this.extraInit(p, r, W, H, false); },
        extraDraw(g, p) {
            g.translate(p.x, p.y); g.rotate(p.rot); g.scale(1, Math.cos(p.ph));
            g.globalAlpha = .55; g.fillStyle = '#5a5250';
            g.beginPath(); g.moveTo(-p.s, -p.s * .4); g.lineTo(p.s * .3, -p.s * .7); g.lineTo(p.s, p.s * .2); g.lineTo(-p.s * .2, p.s * .6); g.closePath(); g.fill();
            if (p.hot) { g.globalCompositeOperation = 'lighter'; g.globalAlpha = .55 + .35 * Math.sin(p.ph * 3); g.strokeStyle = '#ff7a2f'; g.lineWidth = .8; g.stroke(); }
        },
        frame(g, W, H, t) {
            t = Math.max(0, t);
            const { gh } = this.geo(W, H);
            if (gh < 6 || W < 12) return; // canvas schiacciato (tessera nascosta, ridimensionamento)
            this._gh = gh;
            const key = Math.round(W) + 'x' + gh;
            if (this._key !== key) {
                this._key = key; this._gd = ccGround(Math.round(W), gh, 13);
                this._sm = [ccSmoke(3), ccSmoke(9), ccSmoke(21)];
                const hb = Math.round(gh * 2.6); // la luce del calore sopra la terra, da disegnare a fette
                this._heat = sprite(W, hb, (c) => {
                    const gr = c.createLinearGradient(0, hb, 0, 0); gr.addColorStop(0, 'rgba(255,90,40,.42)'); gr.addColorStop(.25, 'rgba(227,18,47,.2)'); gr.addColorStop(.6, 'rgba(160,10,30,.06)'); gr.addColorStop(1, 'rgba(120,8,20,0)');
                    c.fillStyle = gr; c.fillRect(0, 0, W, hb);
                });
                this._hb = hb;
            }
            const fl = this.flare(t), y0 = H - gh;
            // 1. il fumo rosso scuro: batuffoli che salgono dal suolo, si allargano e svaniscono (deterministici nel tempo)
            const r = rngOf(31);
            for (let i = 0; i < Math.max(6, Math.round(W / 130)); i++) {
                const x0 = r() * W, per = 10 + r() * 8, off = r() * per, sk = Math.floor(r() * 3), sz0 = (60 + r() * 50) * (W < 760 ? .7 : 1), drift = (r() - .5) * 50;
                const u = ((t + off) % per) / per, x = x0 + drift * u + Math.sin(t * .3 + i) * 10, z = sz0 * (1 + u * .9), zh = z * 2.25, y = y0 + gh * .25 - u * H * .18 - zh;
                g.globalAlpha = Math.sin(u * Math.PI); g.drawImage(this._sm[sk], x - z / 2, y, z, zh);
            }
            // 2. il calore: la luce sopra la terra a fette spostate (l'aria che tremola), piu' alta nella vampata
            g.globalCompositeOperation = 'lighter';
            const hb = this._hb, sl = 28, hh = hb * (1 + fl * .7), top = H - gh * .35 - hh, src = this._heat.height;
            const Y = (i) => Math.round(top + hh * i / sl), SY = (i) => Math.round(src * i / sl);
            g.globalAlpha = Math.min(1, .85 + fl * .4);
            for (let i = 0; i < sl; i++) {
                const off = Math.sin(t * 3.1 + i * .65) * (2 + i / sl * 5) + Math.sin(t * 1.7 + i * 1.3) * 2, a = Y(i), b = Y(i + 1);
                if (b > a && SY(i + 1) > SY(i)) g.drawImage(this._heat, 0, SY(i), this._heat.width, SY(i + 1) - SY(i), Math.round(off) - 10, a, W + 20, b - a); // piu' largo della pagina: spostate, le fette non lasciano tacche ai lati
            }
            // 3. la terra e le crepe che pulsano a turno
            g.globalCompositeOperation = 'source-over'; g.globalAlpha = 1;
            g.drawImage(this._gd.rock, 0, y0, W, gh);
            g.globalCompositeOperation = 'lighter';
            const pa = .55 + .45 * Math.sin(t * .9), pb = .55 + .45 * Math.sin(t * .9 + 2.4);
            g.globalAlpha = Math.min(1, pa * .8 + fl * .6); g.drawImage(this._gd.a, 0, y0, W, gh);
            g.globalAlpha = Math.min(1, pb * .8 + fl * .6); g.drawImage(this._gd.b, 0, y0, W, gh);
            // 4. la vampata: un fiotto di braci che schizza su da un punto della cresta (a turno)
            if (fl > 0) {
                const n = Math.floor(t / 10), rr = rngOf(100 + n % 7), bx = W * (.15 + rr() * .7), c = (t % 10);
                for (let i = 0; i < 46; i++) {
                    const a = -Math.PI / 2 + (rr() - .5) * .8, v = 160 + rr() * 260, d = rr() * .5, tt = c - d, life = 1 + rr() * .8;
                    if (tt <= 0 || tt > life) continue;
                    const x = bx + Math.cos(a) * v * tt + Math.sin(tt * 4 + i) * 10, y = y0 + gh * .2 + Math.sin(a) * v * tt + 120 * tt * tt, col = ccTemp(tt / life);
                    g.globalAlpha = (1 - tt / life) * .9; g.fillStyle = `rgb(${col[0]},${col[1]},${col[2]})`; g.beginPath(); g.arc(x, y, 1.6, 0, TAU); g.fill();
                    const z = 9; g.globalAlpha *= .5; g.drawImage(S.ember, x - z / 2, y - z / 2, z, z);
                }
            }
        },
    };

    /* Foglia d'Oro (Oro Imperiale, R10): la scena del Set. In alto, ai due angoli, due drappi di velluto rosso
       raccolti a festone: le pieghe con la luce sulle creste, il bordo di passamaneria d'oro intrecciato e le frange
       che ondeggiano, una nappa d'oro che pende dove il drappo e' fissato. Dall'alto cade la foglia d'oro su tre
       piani: scaglie strappate e stropicciate (cinque forme, con le pieghe) che girano su se stesse e mandano un
       lampo quando si voltano verso la luce; le lontane piccole e sfocate. Pulviscolo d'oro che brilla nell'aria.
       Ogni 11 s una corrente d'aria: le foglie piegano di lato, le frange e le nappe si muovono di piu'. Ogni tanto
       una foglia grande e stropicciata scende piano, girando. Colori: rosso lacca, oro e crema, niente altro. */
    const AU_DARK = '#7a5a20', AU_MID = '#d6a84f', AU_LIGHT = '#fff1c9';
    // Una scaglia di foglia d'oro: un poligono strappato con le pieghe (scure con un filo di luce accanto).
    function goldFlake(w, h, seed, mode) {
        const r = rngOf(seed);
        const pts = []; const n = 9 + Math.floor(r() * 4);
        for (let i = 0; i < n; i++) { const a = i / n * TAU + (r() - .5) * .4, k = .62 + r() * .38; pts.push([w / 2 + Math.cos(a) * w / 2 * k, h / 2 + Math.sin(a) * h / 2 * k]); }
        const creases = Array.from({ length: mode === 'big' ? 6 : 2 + Math.floor(r() * 2) }, () => [r() * w, r() * h, r() * w, r() * h]);
        return sprite(w, h, (g) => {
            if (mode === 'far') g.filter = 'blur(1.2px)';
            g.beginPath(); pts.forEach(([x, y], i) => (i ? g.lineTo(x, y) : g.moveTo(x, y))); g.closePath();
            if (mode === 'lit') { g.fillStyle = '#ffe6a6'; g.fill(); return; } // il lampo: oro chiaro, mai bianco
            const gr = g.createLinearGradient(0, 0, w, h);
            gr.addColorStop(0, AU_LIGHT); gr.addColorStop(.3, '#efcf86'); gr.addColorStop(.55, AU_MID); gr.addColorStop(.8, '#a87c2c'); gr.addColorStop(1, '#e9c87a');
            g.fillStyle = gr; g.fill();
            if (mode === 'far') return;
            g.save(); g.clip();
            for (const [x0, y0, x1, y1] of creases) {
                g.lineWidth = mode === 'big' ? 1.4 : .9; g.strokeStyle = 'rgba(90,60,14,.55)'; g.beginPath(); g.moveTo(x0, y0); g.lineTo(x1, y1); g.stroke();
                g.lineWidth = mode === 'big' ? .9 : .6; g.strokeStyle = 'rgba(255,246,214,.7)'; g.beginPath(); g.moveTo(x0 + 1, y0 + 1); g.lineTo(x1 + 1, y1 + 1); g.stroke();
            }
            g.restore();
            g.lineWidth = .7; g.strokeStyle = 'rgba(122,90,32,.6)'; g.stroke(); // il bordo strappato
        });
    }
    // Il drappo di sinistra (quello di destra e' lo stesso specchiato): un festone di velluto fissato in due punti
    // (l'angolo e la punta interna) con le pieghe che si allargano nel mezzo e si stringono ai fissaggi, e la cascata
    // che scende lungo il bordo con le pieghe verticali. Bordo di passamaneria d'oro. Restituisce lo sprite e il
    // bordo basso (dove pendono le frange; l'ultimo punto e' il fissaggio interno, dove pende la nappa).
    function goldDrape(dw, dh, seed) {
        const r = rngOf(seed), N = 8, cw = dw * .17, sag = dh * .64, S_ = 44;
        const C = (k, s) => [cw * .6 + s * (dw - cw * .6), sag * Math.pow(k / N, .85) * Math.pow(Math.sin(Math.PI * s), .85) * (1 - .18 * s) - 2];
        const swag = Array.from({ length: S_ + 1 }, (_, i) => C(N, i / S_));
        const cas = [[0, dh * 1.12], [cw, dh * .78]]; // il fondo della cascata, tagliato in diagonale
        const edge = [...Array.from({ length: 9 }, (_, i) => [cas[0][0] + (cas[1][0] - cas[0][0]) * i / 8, cas[0][1] + (cas[1][1] - cas[0][1]) * i / 8]),
            ...swag.filter(([x]) => x > cw + 2)];
        const cv = sprite(dw, dh * 1.25, (g) => {
            // 1. il festone: le fasce fra una piega e l'altra, cresta in luce e fondo in ombra
            for (let k = 0; k < N; k++) {
                g.beginPath();
                for (let i = 0; i <= S_; i++) { const [x, y] = C(k, i / S_); if (i) g.lineTo(x, y); else g.moveTo(x, y); }
                for (let i = S_; i >= 0; i--) { const [x, y] = C(k + 1, i / S_); g.lineTo(x, y); }
                g.closePath();
                const [, ya] = C(k, .5), [, yb] = C(k + 1, .5);
                const gr = g.createLinearGradient(0, ya, 0, yb);
                gr.addColorStop(0, '#2a0508'); gr.addColorStop(.3, '#4a0f14'); gr.addColorStop(.66, k % 2 ? '#6e1620' : '#7e1d28'); gr.addColorStop(1, '#300609');
                g.fillStyle = gr; g.fill();
            }
            // ai fissaggi la stoffa e' raccolta e piu' scura; il riflesso del velluto lungo le creste
            g.save(); g.beginPath(); swag.forEach(([x, y], i) => (i ? g.lineTo(x, y) : g.moveTo(x, y))); g.lineTo(dw, -2); g.lineTo(cw * .6, -2); g.closePath(); g.clip();
            const ends = g.createLinearGradient(cw * .6, 0, dw, 0);
            ends.addColorStop(0, 'rgba(0,0,0,.55)'); ends.addColorStop(.22, 'rgba(0,0,0,0)'); ends.addColorStop(.78, 'rgba(0,0,0,0)'); ends.addColorStop(1, 'rgba(0,0,0,.55)');
            g.fillStyle = ends; g.fillRect(0, 0, dw, dh);
            const top = g.createLinearGradient(0, 0, 0, sag * .45); top.addColorStop(0, 'rgba(0,0,0,.5)'); top.addColorStop(1, 'rgba(0,0,0,0)');
            g.fillStyle = top; g.fillRect(0, 0, dw, sag);
            g.filter = 'blur(2px)'; g.globalCompositeOperation = 'lighter';
            for (let k = 1; k < N; k++) {
                g.beginPath(); for (let i = 4; i <= S_ - 4; i++) { const [x, y] = C(k + .62, i / S_); if (i > 4) g.lineTo(x, y); else g.moveTo(x, y); }
                g.strokeStyle = `rgba(255,128,128,${.05 + r() * .05})`; g.lineWidth = 2.5; g.stroke();
            }
            g.restore();
            // 2. la cascata lungo il bordo: pieghe verticali, piu' scura verso l'esterno
            g.beginPath(); g.moveTo(0, -2); g.lineTo(cw, -2); g.lineTo(cas[1][0], cas[1][1]); g.lineTo(cas[0][0], cas[0][1]); g.closePath();
            const pl = g.createLinearGradient(0, 0, cw, 0);
            for (let i = 0; i <= 4; i++) { const o = i / 4; pl.addColorStop(Math.min(1, o), i % 2 ? '#7a1b26' : '#2c0609'); if (i < 4) pl.addColorStop(o + .125, '#4a0f14'); }
            g.fillStyle = pl; g.fill();
            const cs = g.createLinearGradient(0, 0, 0, dh * 1.12); cs.addColorStop(0, 'rgba(0,0,0,.45)'); cs.addColorStop(.35, 'rgba(0,0,0,0)'); cs.addColorStop(1, 'rgba(0,0,0,.25)');
            g.fillStyle = cs; g.fill();
            g.strokeStyle = 'rgba(0,0,0,.5)'; g.lineWidth = 2; g.beginPath(); g.moveTo(cw, -2); g.lineTo(cas[1][0], cas[1][1]); g.stroke(); // l'ombra della cascata sul festone
            // 3. la passamaneria: un cordone d'oro intrecciato lungo il fondo del festone e della cascata
            const line = (pts) => { g.beginPath(); pts.forEach(([x, y], i) => (i ? g.lineTo(x, y) : g.moveTo(x, y))); };
            const au = g.createLinearGradient(0, 0, dw, dh); au.addColorStop(0, '#b8893a'); au.addColorStop(.4, AU_LIGHT); au.addColorStop(.7, AU_MID); au.addColorStop(1, '#9c7128');
            g.lineCap = 'round'; g.lineJoin = 'round';
            for (const pts of [swag.filter(([x]) => x > cw - 4), [cas[0], cas[1], [cw, -2]]]) {
                line(pts); g.strokeStyle = '#3a2508'; g.lineWidth = 7; g.stroke();
                line(pts); g.strokeStyle = au; g.lineWidth = 5; g.stroke();
                line(pts); g.setLineDash([2.2, 2.6]); g.strokeStyle = 'rgba(90,60,14,.75)'; g.lineWidth = 5; g.stroke(); g.setLineDash([]);
                line(pts); g.strokeStyle = 'rgba(255,248,226,.5)'; g.lineWidth = 1; g.stroke();
            }
        });
        return { cv, edge, dw, dh };
    }
    R.foglia = {
        n: 78, extra: 1, poster: 3,
        sprites() {
            if (this._fl) return this._fl;
            this._fl = {
                leaf: [0, 1, 2, 3, 4].map((k) => goldFlake(30, 24, 11 + k * 7)),
                lit: [0, 1, 2, 3, 4].map((k) => goldFlake(30, 24, 11 + k * 7, 'lit')),
                far: [0, 1, 2].map((k) => goldFlake(30, 24, 11 + k * 7, 'far')),
                big: goldFlake(96, 74, 5, 'big'), bigLit: goldFlake(96, 74, 5, 'lit'),
            };
            return this._fl;
        },
        wind(t) { const c = t % 11, gust = c < 3.2 ? Math.sin(c / 3.2 * Math.PI) : 0; return { gust, w: Math.sin(t * .23) * 8 + gust * 90 }; },
        init(p, r, W, H, first) {
            const L = r(); p.l = L < .45 ? 0 : L < .85 ? 1 : 2; // lontane, medie, vicine
            p.z = [.35, .65, 1][p.l];
            p.x = r() * W; p.y = first ? r() * H : -20 - r() * 40;
            p.vy = [13, 21, 32][p.l] * (.8 + r() * .4); p.vx = (r() - .4) * 8;
            p.rot = r() * TAU; p.vr = (r() - .5) * 1.8; p.ph = r() * TAU; p.vp = 1.1 + r() * 2.4; p.sw = r() * TAU;
            p.s = [10, 17, 26][p.l] * (.8 + r() * .45); p.k = Math.floor(r() * 5);
        },
        step(p, dt, W, H, t, r) {
            const { gust, w } = this.wind(t);
            p.x += (p.vx + w * (.35 + p.z * .75) + Math.sin(t * .9 + p.sw) * 14) * dt;
            p.y += (p.vy - gust * 12 * Math.sin(p.sw + t * 2.2)) * dt;
            p.rot += (p.vr + gust * 2.4) * dt; p.ph += (p.vp + gust * 2) * dt;
            if (p.y > H + 30 || p.x > W + 50 || p.x < -60) this.init(p, r, W, H, false);
        },
        draw(g, p, t, W) {
            const F = this.sprites(), c = Math.cos(p.ph), D = this._d;
            if (p.l === 0 && D && p.y < D.dh * 1.1 && (p.x < D.dw || p.x > W - D.dw)) return; // le lontane passano dietro i drappi
            g.translate(p.x, p.y); g.rotate(p.rot); g.scale(p.s / 30, (p.s / 30) * c);
            g.globalAlpha = [.45, .82, 1][p.l];
            g.drawImage(p.l === 0 ? F.far[p.k % 3] : F.leaf[p.k], -15, -12, 30, 24);
            if (p.l === 0) return;
            // il lampo: quando la scaglia si volta verso la luce (in alto a sinistra)
            const spec = Math.pow(Math.max(0, c), 10) * (.5 + .5 * Math.cos(p.rot + .7));
            if (spec > .02) {
                g.globalAlpha = spec * .62; g.drawImage(F.lit[p.k], -15, -12, 30, 24); g.globalCompositeOperation = 'lighter';
                if (p.l === 2 && spec > .4) { g.setTransform(DPR, 0, 0, DPR, 0, 0); g.globalAlpha = (spec - .4) * .55; const z = p.s * 1.4; g.drawImage(S.mote, p.x - z / 2, p.y - z / 2, z, z); }
            }
        },
        // la foglia grande: ogni tanto, una alla volta
        extraInit(p, r, W, H, first) { p.on = false; p.next = first ? 4 + r() * 3 : 0; },
        extraStep(p, dt, W, H, t, r) {
            if (!p.on) {
                if (t >= p.next) { p.on = true; p.x = W * (.15 + r() * .7); p.y = -60; p.rot = r() * TAU; p.vr = (r() - .5) * .9; p.ph = r() * TAU; p.vp = .7 + r() * .6; p.sw = r() * TAU; p.s = Math.min(92, Math.max(54, Math.min(W, H) * .085)); }
                return;
            }
            const { gust, w } = this.wind(t);
            p.x += (Math.sin(t * .55 + p.sw) * 26 + w * .5) * dt; p.y += (19 - gust * 8) * dt; p.rot += (p.vr + gust) * dt; p.ph += p.vp * dt;
            if (p.y > H + 80) { p.on = false; p.next = t + 9 + r() * 7; }
        },
        extraDraw(g, p) {
            if (!p.on) return;
            const F = this.sprites(), c = Math.cos(p.ph), k = p.s / 96;
            g.translate(p.x, p.y); g.rotate(p.rot); g.scale(k, k * (.35 + .65 * Math.abs(c)) * Math.sign(c || 1));
            g.globalAlpha = .96; g.drawImage(F.big, -48, -37, 96, 74);
            const spec = Math.pow(Math.max(0, c), 6) * (.5 + .5 * Math.cos(p.rot + .7));
            if (spec > .02) { g.globalAlpha = spec * .6; g.drawImage(F.bigLit, -48, -37, 96, 74); }
        },
        frame(g, W, H, t) {
            t = Math.max(0, t);
            const tile = H < 420, phone = !tile && W < 760;
            const dw = Math.round(tile ? W * .36 : phone ? W * .44 : Math.min(560, W * .3)), dh = Math.round(tile ? H * .4 : phone ? H * .15 : Math.min(260, H * .27));
            if (dw < 12 || dh < 12) return; // canvas schiacciato (tessera nascosta, ridimensionamento): niente drappi di 0 px
            const key = dw + 'x' + dh;
            if (this._key !== key) { this._key = key; this._d = goldDrape(dw, dh, 3); this._d2 = goldDrape(Math.round(dw * .94), Math.round(dh * 1.06), 8); }
            const { gust } = this.wind(t);
            // 1. il pulviscolo d'oro, in tutta la pagina: va piano con l'aria e brilla a turno
            const r = rngOf(77);
            g.globalCompositeOperation = 'lighter';
            for (let i = 0; i < 70; i++) {
                const x0 = r() * W, y0 = r() * H, v = 3 + r() * 6, ph = r() * TAU, z = 2 + r() * 3.5, tw = 1.2 + r() * 2.4;
                const x = ((x0 + t * v * (1 + gust * 3)) % (W + 20) + W + 20) % (W + 20) - 10, y = y0 + Math.sin(t * .3 + ph) * 12 - t * 1.5 % H;
                const yy = ((y % H) + H) % H, a = .22 + .55 * Math.pow(.5 + .5 * Math.sin(t * tw + ph), 3);
                g.globalAlpha = a; g.drawImage(S.mote, x - z / 2, yy - z / 2, z, z);
            }
            // 2. i due drappi, con le frange e la nappa
            g.globalCompositeOperation = 'source-over'; g.globalAlpha = 1;
            [[this._d, 1, 0], [this._d2, -1, 1.7]].forEach(([D, side, off]) => {
                g.save();
                if (side < 0) { g.translate(W, 0); g.scale(-1, 1); }
                g.rotate(Math.sin(t * .37 + off) * .006 + gust * .004); // il drappo respira appena
                g.drawImage(D.cv, 0, 0, D.dw, D.dh * 1.25);
                // le frange: fili d'oro che pendono dal cordone e ondeggiano, un po' di piu' con la corrente
                const len = Math.max(8, D.dh * .085);
                for (const [col, lw, dx] of [['rgba(58,37,8,.8)', 1.4, .6], ['rgba(232,195,116,.95)', .9, 0]]) {
                    g.beginPath();
                    for (let i = 1; i < D.edge.length - 1; i++) {
                        const [x0, y0] = D.edge[i], [x1, y1] = D.edge[i + 1];
                        for (let j = 0; j < 4; j++) {
                            const x = x0 + (x1 - x0) * j / 4, y = y0 + (y1 - y0) * j / 4 + 2, s = i / D.edge.length;
                            const sway = Math.sin(t * 1.4 + s * 9 + j) * .1 + gust * .35 * Math.sin(t * 3 + s * 5), L = len * (.85 + .15 * Math.sin(i * 7 + j));
                            g.moveTo(x + dx, y); g.lineTo(x + dx + Math.sin(sway) * L, y + Math.cos(sway) * L);
                        }
                    }
                    g.strokeStyle = col; g.lineWidth = lw; g.stroke();
                }
                // la nappa: il cordone dal punto in cui il drappo e' fissato, la testa d'oro e il fiocco
                const [ax, ay] = D.edge[D.edge.length - 1], sw = Math.sin(t * 1.1 + off) * .09 + gust * .22 * Math.sin(t * 2.3 + off);
                const cl = D.dh * .42, hx = ax + Math.sin(sw) * cl, hy = ay + Math.cos(sw) * cl;
                g.strokeStyle = '#c99a44'; g.lineWidth = 1.6; g.beginPath(); g.moveTo(ax, ay); g.quadraticCurveTo(ax + Math.sin(sw) * cl * .4, ay + cl * .55, hx, hy); g.stroke();
                const hs = Math.max(5, D.dh * .045);
                const hg = g.createRadialGradient(hx - hs * .3, hy - hs * .3, 0, hx, hy, hs * 1.2); hg.addColorStop(0, AU_LIGHT); hg.addColorStop(.6, AU_MID); hg.addColorStop(1, AU_DARK);
                g.fillStyle = hg; g.beginPath(); g.ellipse(hx, hy + hs * .4, hs * .75, hs, sw, 0, TAU); g.fill();
                g.save(); g.translate(hx, hy + hs * 1.2); g.rotate(sw * .6);
                for (let j = -6; j <= 6; j++) { const x = j / 6 * hs * .8; g.strokeStyle = j % 2 ? 'rgba(201,154,68,.95)' : 'rgba(255,233,180,.95)'; g.lineWidth = .9; g.beginPath(); g.moveTo(x * .55, 0); g.lineTo(x, hs * 2.6 + Math.sin(j) * 1.2); g.stroke(); }
                g.restore();
                g.restore();
            });
        },
    };

    /* Neve Profonda (Gelo Artico, R10): la scena del Set. La pagina gela dai bordi (6 dicembre: al posto delle montagne):
       la brina a rami che cresce da tutti e quattro i lati con il velo azzurro del ghiaccio, i ghiaccioli che pendono dal
       bordo in alto (con la luce che ci scorre dentro), negli angoli la brina piu' fitta. La neve su tre piani:
       i fiocchi lontani piccoli e sfocati, quelli medi morbidi, i vicini cristalli veri a sei punte (quattro disegni)
       che girano piano e brillano. Negli angoli in alto cresce la brina a rami e poi respira. Ogni 10 s una raffica: i
       fiocchi turbinano e i cristalli girano piu' in fretta. Colori del Set: bianco, azzurro ghiaccio, blu notte. */
    function geCrystal(sz, seed) { // un fiocco a sei punte con i rami (dendrite), simmetrico
        const r = rngOf(seed);
        const arms = []; for (let k = 0; k < 3; k++) arms.push([.25 + r() * .5, .18 + r() * .22, .55 + r() * .25]);
        return sprite(sz, sz, (g) => {
            const c = sz / 2, L = sz * .46;
            g.translate(c, c); g.lineCap = 'round';
            for (const [lw, col] of [[sz * .07, 'rgba(143,220,255,.35)'], [sz * .035, 'rgba(255,255,255,.95)']]) {
                g.strokeStyle = col; g.lineWidth = lw;
                for (let i = 0; i < 6; i++) {
                    g.save(); g.rotate(i * Math.PI / 3);
                    g.beginPath(); g.moveTo(0, 0); g.lineTo(0, -L); g.stroke();
                    for (const [at, len, ang] of arms) { const y = -L * at, l = L * len; g.beginPath(); g.moveTo(0, y); g.lineTo(Math.sin(ang) * l, y - Math.cos(ang) * l); g.moveTo(0, y); g.lineTo(-Math.sin(ang) * l, y - Math.cos(ang) * l); g.stroke(); }
                    g.restore();
                }
            }
            const core = g.createRadialGradient(0, 0, 0, 0, 0, sz * .12); core.addColorStop(0, 'rgba(255,255,255,1)'); core.addColorStop(1, 'rgba(255,255,255,0)');
            g.fillStyle = core; g.fillRect(-sz / 2, -sz / 2, sz, sz);
        });
    }
    function geFrost(sz, seed, corner) { // la brina in un angolo: rami che partono dal bordo e si dividono
        const r = rngOf(seed);
        return sprite(sz, sz, (g) => {
            g.lineCap = 'round';
            const branch = (x, y, a, len, w, d) => {
                const x2 = x + Math.cos(a) * len, y2 = y + Math.sin(a) * len;
                g.strokeStyle = `rgba(234,252,255,${.25 + w * .12})`; g.lineWidth = w; g.beginPath(); g.moveTo(x, y); g.lineTo(x2, y2); g.stroke();
                if (d <= 0 || len < 3) return;
                const n = 2 + Math.floor(r() * 2);
                for (let i = 1; i <= n; i++) {
                    const k = i / (n + 1), bx = x + (x2 - x) * k, by = y + (y2 - y) * k;
                    branch(bx, by, a + Math.PI / 3, len * (.35 + r() * .2) * (1 - k * .4), w * .6, d - 1);
                    branch(bx, by, a - Math.PI / 3, len * (.35 + r() * .2) * (1 - k * .4), w * .6, d - 1);
                }
                branch(x2, y2, a + (r() - .5) * .3, len * .6, w * .75, d - 1);
            };
            const base = corner === 'r' ? Math.PI * .75 : Math.PI * .25;
            for (let i = 0; i < 7; i++) {
                const along = r(), x = corner === 'r' ? sz - (r() < .5 ? 0 : along * sz * .9) : (r() < .5 ? 0 : along * sz * .9);
                const y = x === 0 || x === sz ? along * sz * .9 : 0;
                branch(x, y, base + (r() - .5) * .8, sz * (.18 + r() * .16), 2.2, 3);
            }
            const fade = g.createRadialGradient(corner === 'r' ? sz : 0, 0, 0, corner === 'r' ? sz : 0, 0, sz);
            fade.addColorStop(0, 'rgba(0,0,0,0)'); fade.addColorStop(.7, 'rgba(0,0,0,0)'); fade.addColorStop(1, 'rgba(0,0,0,1)');
            g.globalCompositeOperation = 'destination-out'; g.fillStyle = fade; g.fillRect(0, 0, sz, sz);
        });
    }
    // Il ghiaccio sui quattro bordi: il velo azzurro che sfuma verso il centro, la brina a rami che entra dai lati, i
    // granelli che brillano. Disegnato una volta per misura.
    function geEdgeFrost(W, H, seed) {
        const r = rngOf(seed), e = Math.min(W, H) * .11;
        return sprite(W, H, (g) => {
            for (const [x0, y0, x1, y1] of [[0, 0, 0, e], [0, H, 0, H - e], [0, 0, e, 0], [W, 0, W - e, 0]]) { // il velo, piu' fitto in basso
                const gr = g.createLinearGradient(x0, y0, x1, y1), a = y0 === H ? .3 : .2;
                gr.addColorStop(0, `rgba(205,238,252,${a})`); gr.addColorStop(.45, `rgba(170,222,245,${a * .35})`); gr.addColorStop(1, 'rgba(170,222,245,0)');
                g.fillStyle = gr; g.fillRect(0, 0, W, H);
            }
            g.lineCap = 'round';
            const branch = (x, y, a, len, w, d) => {
                const x2 = x + Math.cos(a) * len, y2 = y + Math.sin(a) * len;
                g.strokeStyle = `rgba(234,252,255,${.12 + w * .16})`; g.lineWidth = w; g.beginPath(); g.moveTo(x, y); g.lineTo(x2, y2); g.stroke();
                if (d <= 0 || len < 3) return;
                for (let i = 1; i <= 4; i++) { // tante piume corte ai lati, piu' corte verso la punta: brina, non bastoncini
                    const k = i / 5, bx = x + (x2 - x) * k, by = y + (y2 - y) * k, l = len * (.22 + r() * .14) * (1 - k * .55);
                    branch(bx, by, a + Math.PI / 3, l, w * .55, d - 1);
                    branch(bx, by, a - Math.PI / 3, l, w * .55, d - 1);
                }
                branch(x2, y2, a + (r() - .5) * .35, len * .58, w * .72, d - 1);
            };
            const sides = [[W, (u) => [u, H], -Math.PI / 2, 1.25], [W, (u) => [u, 0], Math.PI / 2, .8], [H, (u) => [0, u], 0, .9], [H, (u) => [W, u], Math.PI, .9]];
            for (const [len, at, a, k] of sides) { // i rami entrano dai lati, a gruppi (non a pettine)
                for (let u = r() * 20; u < len; u += 14 + r() * 30) {
                    const [x, y] = at(u);
                    branch(x, y, a + (r() - .5) * .7, e * (.22 + r() * .42) * k, 1.3 + r() * .7, 3);
                }
            }
            for (let i = 0; i < (W + H) * .35; i++) { // i granelli di ghiaccio lungo i bordi
                const side = Math.floor(r() * 4), d = Math.pow(r(), 2.2) * e * 1.3, u = r();
                const [x, y] = side === 0 ? [u * W, H - d] : side === 1 ? [u * W, d] : side === 2 ? [d, u * H] : [W - d, u * H];
                g.fillStyle = `rgba(240,252,255,${.25 + r() * .55})`; const z = .6 + r() * 1.4; g.fillRect(x, y, z, z);
            }
        });
    }
    // I ghiaccioli che pendono dal bordo in alto: lunghezze diverse (ogni tanto uno lungo), luce a sinistra, ombra a destra,
    // la crosta di ghiaccio da cui partono. Restituisce lo sprite e dove sono (per la luce che ci scorre dentro).
    function geIcicles(W, h, seed) {
        const r = rngOf(seed), list = [];
        for (let x = 6 + r() * 10; x < W - 4; x += 7 + r() * 16) {
            const long = r() < .12, L = h * (long ? .7 + r() * .3 : .14 + r() * .38), w = (long ? 7 : 3.5) + r() * 5;
            list.push([x, L, w]);
        }
        const spr = sprite(W, h, (g) => {
            for (const [x, L, w] of list) {
                const tip = x + (r() - .5) * w * .4;
                g.beginPath(); g.moveTo(x - w / 2, 0); g.quadraticCurveTo(x - w * .32, L * .55, tip, L); g.quadraticCurveTo(x + w * .3, L * .5, x + w / 2, 0); g.closePath();
                const gr = g.createLinearGradient(x - w / 2, 0, x + w / 2, 0);
                gr.addColorStop(0, 'rgba(250,254,255,.92)'); gr.addColorStop(.35, 'rgba(200,236,250,.55)'); gr.addColorStop(.7, 'rgba(150,205,230,.38)'); gr.addColorStop(1, 'rgba(110,170,205,.6)');
                g.fillStyle = gr; g.fill();
                const v = g.createLinearGradient(0, 0, 0, L); v.addColorStop(0, 'rgba(255,255,255,0)'); v.addColorStop(.85, 'rgba(255,255,255,0)'); v.addColorStop(1, 'rgba(255,255,255,.5)');
                g.fillStyle = v; g.fill(); // la punta piu' chiara
                g.strokeStyle = 'rgba(255,255,255,.75)'; g.lineWidth = .8; g.beginPath(); g.moveTo(x - w * .28, 1); g.quadraticCurveTo(x - w * .2, L * .5, tip - w * .05, L * .92); g.stroke();
            }
            g.beginPath(); g.moveTo(0, 0); // la crosta: bordo ondulato bianco-azzurro
            for (let x = 0; x <= W; x += 8) g.lineTo(x, 3 + Math.sin(x * .07) * 1.6 + r() * 2.2);
            g.lineTo(W, 0); g.closePath();
            const cr = g.createLinearGradient(0, 0, 0, 7); cr.addColorStop(0, 'rgba(240,252,255,.95)'); cr.addColorStop(1, 'rgba(200,236,250,.7)');
            g.fillStyle = cr; g.fill();
        });
        return { spr, list };
    }
    R.neve = {
        n: 150, extra: 16, poster: 3.5,
        wind(t) { const c = t % 10, gust = c < 3 ? Math.sin(c / 3 * Math.PI) : 0; return { gust, w: Math.sin(t * .21) * 8 + gust * 70 }; },
        init(p, r, W, H, first) {
            const L = r(); p.l = L < .5 ? 0 : 1; // lontani, medi (i vicini sono i cristalli, extra)
            p.x = r() * W; p.y = first ? r() * H : -8; p.ph = r() * TAU; p.s = [1.3, 2.4][p.l] * (.7 + r() * .6); p.vy = [16, 30][p.l] * (.8 + r() * .4);
        },
        step(p, dt, W, H, t, r) { const { w, gust } = this.wind(t); p.y += (p.vy - gust * 10 * Math.sin(p.ph + t)) * dt; p.x += (w * (.4 + p.l * .5) + Math.sin(t * .6 + p.ph) * (5 + p.l * 6)) * dt; if (p.y > H + 6 || p.x > W + 20 || p.x < -20) this.init(p, r, W, H, false); },
        draw(g, p) { g.globalAlpha = [.45, .75][p.l]; const s = p.s * 4; g.drawImage(S.snow, p.x - s / 2, p.y - s / 2, s, s); },
        extraInit(p, r, W, H, first) { p.x = r() * W; p.y = first ? r() * H : -20; p.ph = r() * TAU; p.rot = r() * TAU; p.vr = (r() - .5) * .8; p.s = 10 + r() * 10; p.vy = 26 + r() * 18; p.k = Math.floor(r() * 4); },
        extraStep(p, dt, W, H, t, r) { const { w, gust } = this.wind(t); p.y += p.vy * dt; p.x += (w * 1.1 + Math.sin(t * .5 + p.ph) * 14) * dt; p.rot += (p.vr + gust * 2.2) * dt; if (p.y > H + 20 || p.x > W + 30 || p.x < -30) this.extraInit(p, r, W, H, false); },
        extraDraw(g, p, t) {
            if (!this._cr) return;
            g.translate(p.x, p.y); g.rotate(p.rot); g.globalAlpha = .9;
            g.drawImage(this._cr[p.k], -p.s / 2, -p.s / 2, p.s, p.s);
            const tw = Math.sin(t * 2.3 + p.ph); if (tw > .85) { g.globalCompositeOperation = 'lighter'; g.globalAlpha = (tw - .85) * 5; g.drawImage(S.spark, -p.s * .6, -p.s * .6, p.s * 1.2, p.s * 1.2); }
        },
        frame(g, W, H, t) {
            t = Math.max(0, t);
            if (W < 12 || H < 12) return; // canvas schiacciato
            const tile = H < 420, key = Math.round(W) + 'x' + Math.round(H);
            if (this._key !== key) {
                this._key = key;
                this._cr = [3, 8, 15, 22].map((sd) => geCrystal(48, sd));
                this._edge = geEdgeFrost(Math.round(W), Math.round(H), 7);
                this._ich = Math.round(Math.min(H * (tile ? .2 : .13), 120)); this._ic = geIcicles(Math.round(W), this._ich, 11);
                this._fz = Math.round(Math.min(W, H) * (tile ? .45 : .3)); this._frL = geFrost(this._fz, 4, 'l'); this._frR = geFrost(this._fz, 9, 'r');
            }
            // 1. il ghiaccio sui bordi: cresce nei primi 3 s insieme alla brina, poi respira piano
            const grow = Math.min(1, t / 3), ease = 1 - Math.pow(1 - grow, 3), br = .78 + .12 * Math.sin(t * .4);
            g.globalAlpha = ease * (.85 + .15 * Math.sin(t * .4 + 1)); g.drawImage(this._edge, 0, 0, W, H);
            // i ghiaccioli scendono dal bordo e ogni tanto una luce ci scorre dentro fino alla punta
            const ih = this._ich * (.35 + .65 * ease);
            g.globalAlpha = ease; g.drawImage(this._ic.spr, 0, 0, W, ih);
            g.globalCompositeOperation = 'lighter';
            this._ic.list.forEach(([x, L], i) => {
                if (i % 5 !== 2) return;
                const c = (t * .35 + i * .137) % 1; if (c > .3) return;
                const k = c / .3, y = L * (ih / this._ich) * k; g.globalAlpha = Math.sin(k * Math.PI) * .8 * ease;
                g.drawImage(S.spark, x - 5, y - 5, 10, 10);
            });
            g.globalCompositeOperation = 'source-over';
            // 2. la brina negli angoli in alto: cresce nei primi 3 s, poi respira
            const z = this._fz * (.4 + .6 * ease);
            g.globalAlpha = br * grow; g.drawImage(this._frL, 0, 0, z, z); g.drawImage(this._frR, W - z, 0, z, z);
            g.globalAlpha = 1;
        },
    };
    /* Neve Leggera (R10): una nevicata quieta di notte. Un fascio di luce calda scende dall'alto a sinistra (come un
       lampione fuori dalla pagina): i fiocchi che lo attraversano si accendono. Tre piani: lontani minuti, medi morbidi,
       vicinissimi grandi e sfocati (dischi con il bordo) che passano piano davanti. Ogni 12 s un soffio d'aria. */
    R.neveleggera = {
        n: 70, extra: 8, poster: 3,
        beam(W, H) { return { x0: W * .12, x1: W * .02, x2: W * .62, w0: W * .05 }; },
        init(p, r, W, H, first) { const L = r(); p.l = L < .55 ? 0 : 1; p.x = r() * W; p.y = first ? r() * H : -8; p.ph = r() * TAU; p.s = [1.4, 2.6][p.l] * (.7 + r() * .6); p.vy = [12, 22][p.l] * (.8 + r() * .4); },
        step(p, dt, W, H, t, r) { const c = t % 12, gust = c < 3 ? Math.sin(c / 3 * Math.PI) : 0; p.y += p.vy * dt; p.x += (Math.sin(t * .4 + p.ph) * (4 + p.l * 5) + gust * 30 + 2) * dt; if (p.y > H + 8 || p.x > W + 20) this.init(p, r, W, H, false); },
        lit(p, W, H) { const k = p.y / H, cx = W * .12 + (W * .4 - W * .12) * k, hw = W * (.04 + .22 * k); return Math.max(0, 1 - Math.abs(p.x - cx) / hw); },
        draw(g, p, t, W, H) {
            const L = this.lit(p, W, H), s = p.s * 4 * (1 + L * .3);
            g.globalAlpha = [.45, .75][p.l] * (1 + L * .4); g.drawImage(L > .2 ? S.mote : S.snow, p.x - s / 2, p.y - s / 2, s, s);
        },
        extraInit(p, r, W, H, first) { p.x = r() * W; p.y = first ? r() * H : -60; p.s = 26 + r() * 30; p.vy = 30 + r() * 20; p.ph = r() * TAU; },
        extraStep(p, dt, W, H, t, r) { p.y += p.vy * dt; p.x += Math.sin(t * .3 + p.ph) * 12 * dt; if (p.y > H + 60) this.extraInit(p, r, W, H, false); },
        extraDraw(g, p, t, W, H) {
            const L = this.lit(p, W, H);
            if (!this._bok) this._bok = sprite(64, 64, (c) => { const gr = c.createRadialGradient(32, 32, 0, 32, 32, 30); gr.addColorStop(0, 'rgba(255,255,255,.18)'); gr.addColorStop(.8, 'rgba(255,255,255,.22)'); gr.addColorStop(.93, 'rgba(255,255,255,.38)'); gr.addColorStop(1, 'rgba(255,255,255,0)'); c.fillStyle = gr; c.fillRect(0, 0, 64, 64); });
            g.globalAlpha = .35 + L * .4; g.drawImage(this._bok, p.x - p.s / 2, p.y - p.s / 2, p.s, p.s);
        },
        frame(g, W, H, t) {
            if (W < 12 || H < 12) return;
            // il fascio di luce: disegnato una volta, sfocato (i bordi sfumano), piu' largo in basso
            const key = Math.round(W) + 'x' + Math.round(H);
            if (this._bk !== key) {
                this._bk = key; const w = Math.max(8, Math.round(W / 3)), h = Math.max(8, Math.round(H / 3));
                this._beam = sprite(w, h, (c) => {
                    c.filter = 'blur(' + Math.max(4, Math.round(w * .025)) + 'px)';
                    c.beginPath(); c.moveTo(w * .08, -10); c.lineTo(w * .16, -10); c.lineTo(w * .62, h + 10); c.lineTo(w * .18, h + 10); c.closePath();
                    const gr = c.createLinearGradient(0, 0, 0, h); gr.addColorStop(0, 'rgba(255,236,200,.2)'); gr.addColorStop(.6, 'rgba(255,236,200,.06)'); gr.addColorStop(1, 'rgba(255,236,200,0)');
                    c.fillStyle = gr; c.fill();
                });
            }
            g.globalCompositeOperation = 'lighter'; g.globalAlpha = .9 + .1 * Math.sin(t * .5); g.drawImage(this._beam, 0, 0, W, H); g.globalAlpha = 1; g.globalCompositeOperation = 'source-over';
        },
    };

    /* Nebbia Cosmica (Abisso Cosmico, R10): la scena del Set. Una nebulosa dipinta con densita' vera (rumore frattale con
       il dominio deformato, due strati: le nubi grandi e i filamenti), colorata dal teal scuro al bianco-acqua, con le
       corsie di polvere scura che la attraversano; si muove pianissimo e i due strati scorrono a velocita' diverse.
       Lontano, una galassia a spirale (due bracci di stelle, il nucleo caldo) inclinata che gira piano. Stelle su tre
       piani in parallasse che tremolano; ogni 14 s una cometa con la chioma e la coda che si curva. Il centro della
       pagina resta piu' limpido: la card non ci affoga. Colori del Set: nero, teal, bianco-acqua (niente viola). */
    function abNoise(seed) { // rumore a valori su griglia, interpolato morbido; fbm con il dominio deformato
        const r = rngOf(seed), N = 64, v = new Float32Array(N * N);
        for (let i = 0; i < v.length; i++) v[i] = r();
        const at = (x, y) => v[((y % N + N) % N) * N + ((x % N + N) % N)];
        const sm = (k) => k * k * (3 - 2 * k);
        const n = (x, y) => { const xi = Math.floor(x), yi = Math.floor(y), fx = sm(x - xi), fy = sm(y - yi);
            const a = at(xi, yi), b = at(xi + 1, yi), c = at(xi, yi + 1), d = at(xi + 1, yi + 1); return a + (b - a) * fx + (c - a) * fy + (a - b - c + d) * fx * fy; };
        return (x, y, oct) => { let s = 0, amp = .5, f = 1; for (let o = 0; o < oct; o++) { s += n(x * f, y * f) * amp; f *= 2.03; amp *= .5; } return s; };
    }
    function abNebula(w, h, seed, fine) {
        const fb = abNoise(seed), dust = abNoise(seed + 9), c = document.createElement('canvas');
        c.width = w; c.height = h;
        const g = c.getContext('2d'), img = g.createImageData(w, h), d = img.data, sc = fine ? 7.5 / w : 4 / w;
        const st = (a, b, x) => { const k = Math.min(1, Math.max(0, (x - a) / (b - a))); return k * k * (3 - 2 * k); };
        for (let y = 0; y < h; y++) for (let x = 0; x < w; x++) {
            const px = x * sc, py = y * sc, wx = fb(px + 5.2, py + 1.3, 3) * 2.2, wy = fb(px + 1.7, py + 9.2, 3) * 2.2;
            const den = fb(px + wx, py + wy, 5), lane = dust(px * 1.6 + wy, py * 1.6, 4);
            let a = st(fine ? .52 : .44, fine ? .8 : .78, den) * (fine ? .55 : .7) * (1 - st(.5, .7, lane) * .85);
            const hi = st(.62, .86, den);
            const i = (y * w + x) * 4;
            d[i] = 11 + (52 + 171 * hi) * Math.min(1, a * 2.2); d[i + 1] = 59 + (165 + 31 * hi) * Math.min(1, a * 2.2); d[i + 2] = 56 + (141 + 54 * hi) * Math.min(1, a * 2.2);
            d[i + 3] = Math.round(255 * a);
        }
        g.putImageData(img, 0, 0);
        return c;
    }
    function abGalaxy(sz, seed) {
        const r = rngOf(seed);
        return sprite(sz, sz, (g) => {
            const c = sz / 2;
            const core = g.createRadialGradient(c, c, 0, c, c, sz * .16); core.addColorStop(0, 'rgba(255,246,226,.95)'); core.addColorStop(.35, 'rgba(234,255,251,.45)'); core.addColorStop(1, 'rgba(63,224,197,0)');
            g.fillStyle = core; g.fillRect(0, 0, sz, sz);
            const haze = g.createRadialGradient(c, c, 0, c, c, sz * .48); haze.addColorStop(0, 'rgba(63,224,197,.16)'); haze.addColorStop(1, 'rgba(63,224,197,0)');
            g.fillStyle = haze; g.fillRect(0, 0, sz, sz);
            for (let i = 0; i < 1700; i++) {
                const arm = i % 2 ? Math.PI : 0, t = Math.pow(r(), .62), th = t * 2.5 * Math.PI + arm + (r() - .5) * (.35 + t * .5); // un giro e un quarto: bracci, non anelli
                const rad = sz * (.03 + t * .44), sp = sz * (.02 + t * .06);
                const x = c + Math.cos(th) * rad + (r() - .5) * sp, y = c + Math.sin(th) * rad + (r() - .5) * sp;
                const warm = t < .25 && r() < .5;
                g.fillStyle = warm ? `rgba(255,236,206,${.75 - t * .5})` : `rgba(${r() < .6 ? '234,255,251' : '63,224,197'},${.85 - t * .6})`;
                const s = (.4 + r() * .9) * sz / 180; g.fillRect(x, y, s, s);
            }
        });
    }
    R.nebbia = {
        n: 180, poster: 3,
        geo(W, H) { const tile = H < 420, phone = !tile && W < 760; return { tile, phone }; },
        init(p, r, W, H) {
            const L = r(); p.l = L < .55 ? 0 : L < .88 ? 1 : 2;
            p.x = r() * W; p.y = r() * H; p.ph = r() * TAU; p.w = .8 + r() * 2.4;
            p.s = [1.4, 2.2, 3.4][p.l] * (.75 + r() * .5); p.a = [.42, .66, .92][p.l] * (.7 + r() * .3);
            const c = r(); p.c = c < .7 ? 0 : c < .9 ? 1 : 2;
        },
        step(p, dt, W) { p.x -= [1, 2.2, 4][p.l] * dt; if (p.x < -6) p.x += W + 12; },
        draw(g, p, t) {
            const tw = .55 + .45 * Math.sin(t * p.w + p.ph);
            g.globalCompositeOperation = 'lighter'; g.globalAlpha = p.a * tw; const z = p.s * 2;
            g.drawImage(p.c === 0 ? S.white : p.c === 1 ? S.star : S.starWarm, p.x - z / 2, p.y - z / 2, z, z);
            if (p.l === 2 && tw > .85) { g.globalAlpha = (tw - .85) * 4; g.drawImage(S.spark, p.x - 7, p.y - 7, 14, 14); }
        },
        frame(g, W, H, t) {
            t = Math.max(0, t);
            if (W < 12 || H < 12) return; // canvas schiacciato
            const { tile, phone } = this.geo(W, H);
            const key = Math.round(W / 40) + 'x' + Math.round(H / 40);
            if (this._key !== key) {
                this._key = key;
                const k = Math.min(1, 380 / Math.max(W, H));
                this._a = abNebula(Math.max(40, Math.round(W * k)), Math.max(30, Math.round(H * k)), 17, false);
                this._b = abNebula(Math.max(40, Math.round(W * k * 1.2)), Math.max(30, Math.round(H * k * 1.2)), 31, true);
                this._gz = Math.round(Math.min(W, H) * (tile ? .5 : phone ? .3 : .26)); this._gal = abGalaxy(this._gz, 5);
            }
            g.imageSmoothingEnabled = true; g.imageSmoothingQuality = 'high';
            // 1. la nebulosa: due strati che scorrono piano, a velocita' diverse
            g.globalCompositeOperation = 'lighter';
            const dx = Math.sin(t * .03) * W * .03, dy = Math.cos(t * .025) * H * .02, s1 = 1.08 + Math.sin(t * .02) * .02;
            g.globalAlpha = .9; g.drawImage(this._a, -W * .04 + dx, -H * .04 + dy, W * s1, H * s1);
            g.globalAlpha = .75; g.drawImage(this._b, -W * .06 - dx * 1.8, -H * .05 - dy * 1.6, W * 1.12, H * 1.12);
            // il centro resta piu' limpido
            g.globalCompositeOperation = 'destination-out';
            const cl = g.createRadialGradient(W / 2, H * .46, 0, W / 2, H * .46, Math.min(W, H) * (tile ? .3 : .42));
            cl.addColorStop(0, 'rgba(0,0,0,.65)'); cl.addColorStop(1, 'rgba(0,0,0,0)');
            g.globalAlpha = 1; g.fillStyle = cl; g.fillRect(0, 0, W, H);
            // 2. la galassia lontana, inclinata, che gira piano
            g.globalCompositeOperation = 'lighter';
            const gx = tile ? W * .78 : phone ? W * .24 : W * .84, gy = tile ? H * .32 : phone ? H * .1 : H * .2, gz = this._gz;
            g.save(); g.translate(gx, gy); g.rotate(-.45); g.scale(1, .42); g.rotate(t * .02);
            g.globalAlpha = .85; g.drawImage(this._gal, -gz / 2, -gz / 2, gz, gz); g.restore();
            // 3. la cometa, ogni 14 s: la chioma, la coda che si curva e la polvere che resta indietro
            const cyc = t % 14;
            if (cyc < 3.2) {
                const k = cyc / 3.2, n = Math.floor(t / 14), side = n % 2 ? -1 : 1, x0 = side > 0 ? -60 : W + 60, x1 = side > 0 ? W * .7 : W * .3;
                const y0 = H * (.08 + (n % 3) * .07), y1 = H * (.42 + (n % 3) * .05);
                const e = k * k * (3 - 2 * k), x = x0 + (x1 - x0) * e, y = y0 + (y1 - y0) * e, fade = Math.sin(k * Math.PI);
                const ang = Math.atan2(y1 - y0, x1 - x0), L = Math.min(W, H) * .32;
                for (let i = 0; i < 26; i++) { // la coda: tanti tratti che si allargano e piegano
                    const u = i / 26, bx = x - Math.cos(ang - u * .18 * side) * L * u, by = y - Math.sin(ang - u * .18 * side) * L * u;
                    g.globalAlpha = fade * (1 - u) * .22; const z = 6 + u * 26; g.drawImage(S.star, bx - z / 2, by - z / 2, z, z);
                }
                g.globalAlpha = fade; g.drawImage(S.white, x - 6, y - 6, 12, 12);
                g.globalAlpha = fade * .6; g.drawImage(S.star, x - 14, y - 14, 28, 28);
            }
            g.globalAlpha = 1; g.globalCompositeOperation = 'source-over';
        },
    };

    /* Stelle Cadenti (R10): un cielo d'estate vero. La Via Lattea in diagonale (migliaia di stelle fitte verso il centro
       della fascia, la nebbia chiara, le corsie di polvere scure), stelle su tre piani che tremolano (di piu' vicino
       all'orizzonte), in basso la sagoma di colline e alberi con un filo di luce. Le stelle cadenti: ogni 3-6 s una, con la
       testa bianca, un accenno di verde e la coda che si spegne; ogni 15 s uno sciame da un punto solo. */
    function scMilky(W, H) {
        return sprite(W, H, (g) => {
            const r = rngOf(31), L = Math.hypot(W, H);
            g.translate(W * .55, H * .32); g.rotate(-.52);
            const band = (x) => H * .12 * (1 + .5 * Math.sin(x * .004 + 1.3));
            for (let i = 0; i < 70; i++) { // la nebbia chiara
                const x = (r() - .5) * L, y = (r() - .5) * band(x) * 1.2, rad = H * (.05 + r() * .09), gr = g.createRadialGradient(x, y, 0, x, y, rad);
                gr.addColorStop(0, `rgba(236,232,222,${.03 + r() * .03})`); gr.addColorStop(1, 'rgba(236,232,222,0)'); g.fillStyle = gr; g.fillRect(x - rad, y - rad, rad * 2, rad * 2);
            }
            for (let i = 0; i < 2600; i++) { // le stelle, fitte al centro della fascia
                const x = (r() - .5) * L, gauss = (r() + r() + r() - 1.5) / 1.5, y = gauss * band(x), a = .25 + r() * .6 * (1 - Math.abs(gauss));
                g.fillStyle = r() < .15 ? `rgba(255,236,210,${a})` : `rgba(240,244,255,${a})`; const s = r() < .05 ? 1.4 : .7; g.fillRect(x, y, s, s);
            }
            g.globalCompositeOperation = 'destination-out';
            for (let i = 0; i < 26; i++) { // le corsie di polvere
                const x = (r() - .5) * L * .8, y = (r() - .5) * band(x) * .5, rad = H * (.02 + r() * .05), gr = g.createRadialGradient(x, y, 0, x, y, rad);
                gr.addColorStop(0, 'rgba(0,0,0,.55)'); gr.addColorStop(1, 'rgba(0,0,0,0)'); g.fillStyle = gr; g.fillRect(x - rad, y - rad, rad * 2, rad * 2);
            }
        });
    }
    function scHills(W, h) {
        const r = rngOf(7);
        return sprite(W, h, (g) => {
            g.beginPath(); g.moveTo(0, h);
            let y = h * .55;
            for (let x = 0; x <= W; x += 6) {
                y = Math.max(h * .25, Math.min(h * .8, y + (r() - .5) * 5)); g.lineTo(x, y);
                if (r() < .05) { const th = h * (.15 + r() * .25), tw = 6 + r() * 8; g.lineTo(x + tw * .5, y - th); g.lineTo(x + tw, y); } // un albero
            }
            g.lineTo(W, h); g.closePath(); g.fillStyle = '#050608'; g.fill();
            g.strokeStyle = 'rgba(200,210,230,.08)'; g.lineWidth = 1; g.stroke();
        });
    }
    R.stellecadenti = {
        n: 150, poster: 3.4,
        init(p, r, W, H) { const L = r(); p.l = L < .55 ? 0 : L < .88 ? 1 : 2; p.x = r() * W; p.y = r() * H * .85; p.ph = r() * TAU; p.w = .8 + r() * 2.4; p.s = [1.3, 2.1, 3.2][p.l] * (.75 + r() * .5); p.a = [.4, .65, .9][p.l]; p.c = r() < .2 ? 1 : 0; },
        step() {},
        draw(g, p, t, W, H) {
            const low = p.y / H, tw = 1 - (.2 + .5 * low * low) * (.5 + .5 * Math.sin(t * p.w * (1 + low) + p.ph));
            g.globalCompositeOperation = 'lighter'; g.globalAlpha = p.a * tw; const z = p.s * 2;
            g.drawImage(p.c ? S.starWarm : S.white, p.x - z / 2, p.y - z / 2, z, z);
        },
        meteor(g, W, H, t, every, off, seed, x0f, y0f, ang) {
            const tt = (t + off) % every; if (tt > .9) return;
            const r = rngOf(Math.floor((t + off) / every) * 977 + seed), k = tt / .9;
            const x0 = W * (x0f ?? (.1 + r() * .8)), y0 = H * (y0f ?? (.05 + r() * .35)), a = ang ?? (.35 + r() * .5) * (r() < .5 ? 1 : -1) + Math.PI / 2 * 0, sp = Math.min(W, H) * (.5 + r() * .4);
            const dir = ang ?? (r() < .5 ? .5 + r() * .4 : Math.PI - .5 - r() * .4);
            const x = x0 + Math.cos(dir) * sp * k, y = y0 + Math.sin(dir) * sp * k, len = sp * .35 * Math.sin(Math.min(1, k * 1.4) * Math.PI / 2), fade = Math.sin(k * Math.PI);
            const tx = x - Math.cos(dir) * len, ty = y - Math.sin(dir) * len;
            const lg = g.createLinearGradient(tx, ty, x, y); lg.addColorStop(0, 'rgba(255,255,255,0)'); lg.addColorStop(.75, `rgba(210,255,230,${.35 * fade})`); lg.addColorStop(1, `rgba(255,255,255,${fade})`);
            g.globalCompositeOperation = 'lighter'; g.strokeStyle = lg; g.lineWidth = 1.6; g.lineCap = 'round'; g.globalAlpha = 1;
            g.beginPath(); g.moveTo(tx, ty); g.lineTo(x, y); g.stroke();
            g.globalAlpha = fade; g.drawImage(S.white, x - 4, y - 4, 8, 8); void a;
        },
        frame(g, W, H, t) {
            t = Math.max(0, t);
            if (W < 12 || H < 12) return;
            const key = Math.round(W) + 'x' + Math.round(H);
            if (this._key !== key) { this._key = key; this._mw = scMilky(Math.round(W), Math.round(H)); this._hh = Math.round(H * (H < 420 ? .22 : .14)); this._hl = scHills(Math.round(W), this._hh); }
            g.globalCompositeOperation = 'lighter'; g.globalAlpha = .95; g.drawImage(this._mw, 0, 0, W, H);
            const glow = g.createLinearGradient(0, H - this._hh * 1.6, 0, H); glow.addColorStop(0, 'rgba(200,190,170,0)'); glow.addColorStop(1, 'rgba(200,190,170,.07)');
            g.globalAlpha = 1; g.fillStyle = glow; g.fillRect(0, H - this._hh * 1.6, W, this._hh * 1.6);
            this.meteor(g, W, H, t, 4.2, 0, 13); this.meteor(g, W, H, t, 5.7, 2.3, 29); this.meteor(g, W, H, t, 6.9, 4.1, 41);
            if (t % 15 < 2) for (let i = 0; i < 5; i++) this.meteor(g, W, H, t % 15 < 2 ? t - i * .25 : t, 15, 0, 100 + i, .75, .12, .55 + i * .12 + Math.PI * .5 * 0 + .9); // lo sciame: da un punto solo
            g.globalCompositeOperation = 'source-over'; g.globalAlpha = 1; g.drawImage(this._hl, 0, H - this._hh, W, this._hh);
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

    /* Segnale Corrotto (Cyber 2099, R10): la scena del Set. In basso una citta' lontana su due file di grattacieli
       (sagome nere con le finestre lime che si accendono e si spengono, le luci rosse sulle antenne che lampeggiano),
       davanti un pavimento a griglia in prospettiva che scorre verso di te. Dall'alto scendono colonne di dati con i
       caratteri veri: la testa chiara, la coda che sfuma, i caratteri che cambiano; vicino alla card sono piu' tenui.
       Righe di scansione leggerissime su tutto. Ogni 6 s il segnale si corrompe per un istante: la citta' si sdoppia in
       lime e rosso, qualche fetta scivola di lato, blocchi di datamosh. Colori del Set: nero, lime, rosso. */
    const CY_CH = 'アイウエオカキクケコサシスセソタチツテトナニヌネノ0123456789ABCDEF<>/#$%&*+=';
    function cyCity(W, h, seed, far) {
        const r = rngOf(seed), bs = [], wins = [], ant = [];
        let x = -10;
        while (x < W + 10) {
            const bw = (far ? 18 : 26) + r() * (far ? 34 : 52), bh = h * (far ? .35 + r() * .55 : .25 + r() * .7);
            bs.push([x, h - bh, bw, bh]);
            const cols = Math.max(1, Math.floor((bw - 6) / (far ? 5 : 7))), rows = Math.floor((bh - 8) / (far ? 6 : 8));
            for (let i = 0; i < cols; i++) for (let j = 0; j < rows; j++) if (r() < (far ? .35 : .45)) wins.push([x + 4 + i * (far ? 5 : 7), h - bh + 6 + j * (far ? 6 : 8), r()]);
            if (bh > h * (far ? .7 : .78) && r() < .7) ant.push([x + bw * (.3 + r() * .4), h - bh, r()]);
            x += bw + (r() < .3 ? r() * 10 : 0);
        }
        const cv = sprite(W, h, (g) => {
            for (const [bx, by, bw, bh] of bs) {
                const gr = g.createLinearGradient(0, by, 0, h); gr.addColorStop(0, far ? '#0d140c' : '#060806'); gr.addColorStop(1, far ? '#080b08' : '#030403');
                g.fillStyle = gr; g.fillRect(bx, by, bw, bh);
                g.fillStyle = far ? 'rgba(200,255,46,.08)' : 'rgba(200,255,46,.12)'; g.fillRect(bx, by, bw, 1); // il bordo del tetto
            }
            for (const [ax, ay] of ant) { g.strokeStyle = far ? '#121a10' : '#0a0e09'; g.lineWidth = 1.4; g.beginPath(); g.moveTo(ax, ay); g.lineTo(ax, ay - (far ? 10 : 16)); g.stroke(); }
        });
        return { cv, wins, ant, h, far };
    }
    R.segnale = {
        n: 34, poster: 3,
        geo(W, H) { const tile = H < 420, phone = !tile && W < 760; return { tile, phone, hz: H * (tile ? .62 : phone ? .82 : .78) }; },
        init(p, r, W, H, first) {
            const cw = W < 760 ? 13 : 16;
            p.x = Math.floor(r() * (W / cw)) * cw + cw / 2; p.y = first ? r() * H : -r() * H * .4;
            p.v = 40 + r() * 90; p.len = 8 + Math.floor(r() * 16); p.seed = Math.floor(r() * 1e6); p.cw = cw; p.z = .55 + r() * .45;
        },
        step(p, dt, W, H, t, r) { p.y += p.v * dt; if (p.y - p.len * p.cw > H) this.init(p, r, W, H, false); },
        draw(g, p, t, W, H) {
            const fs = p.cw * .9; g.font = `${Math.round(fs)}px "JetBrains Mono", Consolas, monospace`; g.textAlign = 'center';
            const cx = W / 2, cy = H * .45, near = Math.min(1, Math.hypot((p.x - cx) / (W * .28), (p.y - cy) / (H * .34)));
            const tick = Math.floor(t * 9);
            for (let i = 0; i < p.len; i++) {
                const y = p.y - i * p.cw * 1.05; if (y < -p.cw || y > H + p.cw) continue;
                const k = i / p.len, ch = CY_CH.charAt((p.seed + i * 31 + (i < 3 ? tick : Math.floor(tick / (3 + i % 4)))) % CY_CH.length);
                const roof = this._roof ? Math.min(1, Math.max(0, (this._roof - y) / 50)) : 1; // si spengono sopra i tetti: la citta' sta davanti
                g.globalAlpha = (i === 0 ? .95 : (1 - k) * .55) * p.z * (.25 + .75 * near) * roof; if (roof <= 0) continue;
                g.fillStyle = i === 0 ? '#f2ffd2' : '#c8ff2e';
                g.fillText(ch, p.x, y);
            }
        },
        frame(g, W, H, t) {
            t = Math.max(0, t);
            if (W < 12 || H < 12) return; // canvas schiacciato
            const { tile, phone, hz } = this.geo(W, H);
            const key = Math.round(W) + 'x' + Math.round(H);
            if (this._key !== key) {
                this._key = key;
                const ch = Math.max(20, hz * (tile ? .55 : .32));
                this._far = cyCity(Math.round(W), Math.round(ch), 7, true); this._near = cyCity(Math.round(W), Math.round(ch * .72), 19, false);
            }
            this._roof = hz - this._far.h * .55;
            const glitch = (t % 6) < .22, gk = Math.floor(t / 6);
            // 1. il cielo sopra l'orizzonte: un velo lime appena accennato, la foschia della citta'
            const sky = g.createLinearGradient(0, hz - H * .3, 0, hz);
            sky.addColorStop(0, 'rgba(200,255,46,0)'); sky.addColorStop(1, 'rgba(200,255,46,.07)');
            g.fillStyle = sky; g.fillRect(0, hz - H * .3, W, H * .3);
            // 2. la citta': due file, le finestre che si accendono, le antenne rosse; nel glitch si sdoppia in lime e rosso
            const city = (C, ox) => {
                const y0 = hz - C.h;
                g.globalCompositeOperation = 'source-over'; g.globalAlpha = 1; g.drawImage(C.cv, ox, y0, W, C.h);
                g.globalCompositeOperation = 'lighter';
                for (const [wx, wy, ph] of C.wins) {
                    const on = ((Math.floor(t * .35 + ph * 20) * 7919 + Math.floor(ph * 1e4)) % 10) < (C.far ? 6 : 7);
                    if (!on) continue;
                    g.globalAlpha = C.far ? .28 : .5; g.fillStyle = ph < .12 ? '#ff2d55' : '#c8ff2e'; g.fillRect(wx + ox, wy + y0, C.far ? 2 : 3, C.far ? 2 : 3);
                }
                for (const [ax, ay, ph] of C.ant) { const b = Math.sin(t * 3 + ph * 9) > .6; if (b) { g.globalAlpha = .9; g.drawImage(S.emberRed, ax + ox - 4, ay + y0 - (C.far ? 10 : 16) - 4, 8, 8); } }
            };
            city(this._far, 0); city(this._near, 0);
            if (glitch) {
                const rr = rngOf(gk * 31 + 5);
                g.globalCompositeOperation = 'lighter'; g.globalAlpha = .35;
                g.filter = 'none';
                g.drawImage(this._near.cv, -6, hz - this._near.h, W, this._near.h); // copia spostata: il bordo rosso
                for (let i = 0; i < 4; i++) { // le fette che scivolano
                    const sy = hz - this._far.h + rr() * this._far.h, sh = 4 + rr() * 14, off = (rr() - .5) * 60;
                    g.globalCompositeOperation = 'source-over'; g.globalAlpha = 1;
                    g.drawImage(this._far.cv, 0, (sy - (hz - this._far.h)) * DPR, W * DPR, sh * DPR, off, sy, W, sh);
                }
                g.globalCompositeOperation = 'lighter';
                for (let i = 0; i < 6; i++) { g.globalAlpha = .1 + rr() * .2; g.fillStyle = rr() < .5 ? '#c8ff2e' : '#ff2d55'; g.fillRect(rr() * W, rr() * H, 30 + rr() * 180, 3 + rr() * 16); }
            }
            // 3. il pavimento a griglia che scorre verso di te
            g.globalCompositeOperation = 'lighter';
            const gh = H - hz, vx = W / 2;
            for (let i = 0; i < 14; i++) { // le righe orizzontali: piu' fitte verso l'orizzonte, scorrono
                const u = ((i + (t * .6) % 1) / 14), y = hz + gh * u * u;
                g.globalAlpha = .06 + u * .3; g.fillStyle = '#c8ff2e'; g.fillRect(0, Math.round(y), W, 1);
            }
            g.strokeStyle = '#c8ff2e'; g.lineWidth = 1;
            for (let i = -16; i <= 16; i++) { // le linee che fuggono verso il centro dell'orizzonte
                const xb = vx + i * W / 10; g.globalAlpha = .16 - Math.abs(i) * .006;
                g.beginPath(); g.moveTo(vx + i * 6, hz); g.lineTo(xb, H); g.stroke();
            }
            const fade = g.createLinearGradient(0, hz, 0, hz + gh * .25); fade.addColorStop(0, 'rgba(7,8,7,.9)'); fade.addColorStop(1, 'rgba(7,8,7,0)');
            g.globalCompositeOperation = 'source-over'; g.globalAlpha = 1; g.fillStyle = fade; g.fillRect(0, hz, W, gh * .25);
            // 4. le righe di scansione, leggerissime
            g.globalAlpha = .035; g.fillStyle = '#ffffff';
            for (let y = 0; y < H; y += 3) g.fillRect(0, y, W, 1);
            g.globalAlpha = 1;
        },
    };

    /* Aurora Boreale (R10): la scena del Set. Un cielo artico con le stelle, tre tende d'aurora fatte di raggi verticali
       (verdi alla base, che sfumano nel rosa in cima) che ondeggiano e scorrono, la luce che corre lungo la tenda; in basso
       le montagne nere e il lago che riflette l'aurora increspato. Ogni 12 s una tempesta: le tende si accendono e danzano. */
    function auRay(h, top) { return sprite(4, h, (g) => { const gr = g.createLinearGradient(0, h, 0, 0); gr.addColorStop(0, 'rgba(200,255,220,.0)'); gr.addColorStop(.04, 'rgba(160,255,200,.9)'); gr.addColorStop(.25, 'rgba(48,209,140,.55)'); gr.addColorStop(.7, top); gr.addColorStop(1, 'rgba(255,120,180,0)'); g.fillStyle = gr; g.fillRect(0, 0, 4, h); }); }
    R.aurora = {
        n: 120, poster: 4,
        init(p, r, W, H) { p.x = r() * W; p.y = r() * H * .7; p.ph = r() * TAU; p.w = 1 + r() * 2; p.s = 1 + r() * 2.2; },
        step() {},
        draw(g, p, t) { g.globalCompositeOperation = 'lighter'; g.globalAlpha = .25 + .35 * (.5 + .5 * Math.sin(t * p.w + p.ph)); const z = p.s * 2; g.drawImage(S.white, p.x - z / 2, p.y - z / 2, z, z); },
        curtain(g, W, H, t, i, storm, hz) {
            const base = (x) => H * (.3 + i * .09) + Math.sin(x * .004 + t * (.18 + i * .05) + i * 2) * H * .06 + Math.sin(x * .011 - t * .3 + i) * H * .02;
            const N = Math.round(W / 5), ray = this._ray[i % 2];
            for (let k = 0; k < N; k++) {
                const x = (k / N) * W + Math.sin(t * .2 + k * .3) * 3, y = base(x), h = H * (.16 + .1 * Math.sin(k * .13 + t * .5 + i)) * (1 + storm * .35);
                const run = .5 + .5 * Math.sin(k * .09 - t * (1.6 + storm * 3) + i * 3); // la luce che corre lungo la tenda
                const a = (.08 + .18 * run * run) * (1 + storm * .9) * (i === 1 ? 1 : .75);
                if (y > hz) continue;
                g.globalAlpha = Math.min(1, a); g.drawImage(ray, x, y - h, 5, h);
            }
        },
        frame(g, W, H, t) {
            t = Math.max(0, t);
            if (W < 12 || H < 12) return;
            const key = Math.round(W) + 'x' + Math.round(H), hz = H * (H < 420 ? .72 : .78);
            if (this._key !== key) {
                this._key = key; const rh = Math.round(H * .3);
                this._ray = [auRay(rh, 'rgba(255,120,180,.35)'), auRay(rh, 'rgba(120,255,200,.25)')];
                const r = rngOf(9), mh = Math.round(H * .14);
                this._mt = sprite(Math.round(W), mh, (c) => { c.beginPath(); c.moveTo(0, mh); let y = mh * .5; for (let x = 0; x <= W; x += 8) { y = Math.max(mh * .05, Math.min(mh * .9, y + (r() - .5) * mh * .2)); c.lineTo(x, y); } c.lineTo(W, mh); c.closePath(); c.fillStyle = '#04070a'; c.fill(); });
                this._mh = mh; this._buf = document.createElement('canvas'); this._buf.width = Math.max(1, Math.round(W / 2)); this._buf.height = Math.max(1, Math.round(hz / 2)); // mezza risoluzione: l'aurora e' morbida
            }
            const c = t % 12, storm = c < 3.5 ? Math.sin(c / 3.5 * Math.PI) : 0;
            // le tende, disegnate su un foglio a parte (servono anche per il riflesso)
            const b = this._buf, bg = b.getContext('2d');
            bg.setTransform(1, 0, 0, 1, 0, 0); bg.globalCompositeOperation = 'source-over'; bg.globalAlpha = 1; bg.clearRect(0, 0, b.width, b.height);
            bg.setTransform(.5, 0, 0, .5, 0, 0); bg.globalCompositeOperation = 'lighter';
            for (let i = 0; i < 3; i++) this.curtain(bg, W, H, t, i, storm, hz);
            g.globalCompositeOperation = 'lighter'; g.globalAlpha = 1; g.drawImage(b, 0, 0, W, hz);
            // le montagne e il lago con il riflesso increspato
            g.globalCompositeOperation = 'source-over'; g.drawImage(this._mt, 0, hz - this._mh, W, this._mh);
            g.fillStyle = '#03060a'; g.fillRect(0, hz, W, H - hz);
            g.globalCompositeOperation = 'lighter'; g.globalAlpha = .35;
            const sl = 18, lh = H - hz;
            for (let s = 0; s < sl; s++) {
                const y0 = hz + lh * s / sl, off = Math.sin(t * 1.4 + s * .9) * (2 + s * .4), srcY = b.height * (1 - (s + 1) / sl * .7);
                g.drawImage(b, 0, srcY, b.width, b.height * .7 / sl, off, y0, W, lh / sl + .5);
            }
            g.globalAlpha = 1; g.globalCompositeOperation = 'source-over';
        },
    };

    /* Jackpot (Tesoro del Godo, R10): la scena del Set (6 dicembre: senza i mucchi di monete negli angoli in basso).
       Dall'alto cadono monete su tre
       piani che girano su se stesse mostrando il bordo (lo spessore si vede quando la moneta e' di taglio) e mandano un
       lampo quando la faccia guarda verso di te; pulviscolo d'oro nell'aria. Ogni 12 s il jackpot: una cascata di monete
       che si apre dall'alto al centro. Colori del Set: oro, verde scuro, nero. */
    function tgCoin(g, x, y, s, spin, rot, a) { // una moneta che gira: il bordo (spessore) dietro, la faccia schiacciata, il lampo
        const c = Math.cos(spin), w = Math.max(.06, Math.abs(c)), th = s * .1 * Math.abs(Math.sin(spin)), side = Math.sign(Math.sin(spin)) || 1;
        g.save(); g.translate(x, y); g.rotate(rot); g.globalAlpha = a;
        g.fillStyle = '#8a6418'; g.beginPath(); g.ellipse(side * th * .6, 0, s / 2 * w + th * .6, s / 2, 0, 0, TAU); g.fill();
        g.fillStyle = 'rgba(255,226,140,.6)'; g.fillRect(side * th * .6 - .5, -s / 2 * .9, 1, s * .9);
        g.scale(w, 1); g.drawImage(S.coin, -s / 2, -s / 2, s, s);
        const sp = Math.pow(Math.max(0, c), 10);
        if (sp > .05) { g.globalCompositeOperation = 'lighter'; g.globalAlpha = a * sp * .8; g.drawImage(S.mote, -s * .6, -s * .6, s * 1.2, s * 1.2); }
        g.restore();
    }
    R.jackpot = {
        n: 34, poster: 3,
        init(p, r, W, H, first) {
            const L = r(); p.l = L < .4 ? 0 : L < .8 ? 1 : 2;
            p.x = r() * W; p.y = first ? r() * H : -40 - r() * H * .4; p.vy = [40, 70, 110][p.l] * (.8 + r() * .4);
            p.s = [10, 18, 30][p.l] * (.8 + r() * .4); p.spin = r() * TAU; p.vs = (2 + r() * 4) * (r() < .5 ? -1 : 1); p.rot = (r() - .5) * .6; p.ph = r() * TAU;
        },
        step(p, dt, W, H, t, r) { p.y += p.vy * dt; p.x += Math.sin(t * .8 + p.ph) * 10 * dt; p.spin += p.vs * dt; if (p.y > H + 40) this.init(p, r, W, H, false); },
        draw(g, p) { if (!S.coin.complete || !S.coin.naturalWidth) return; tgCoin(g, p.x, p.y, p.s, p.spin, p.rot, [.5, .8, .97][p.l]); },
        frame(g, W, H, t) {
            t = Math.max(0, t);
            if (W < 12 || H < 12 || !S.coin.complete || !S.coin.naturalWidth) return;
            // 1. il pulviscolo d'oro
            const r = rngOf(19);
            g.globalCompositeOperation = 'lighter';
            for (let i = 0; i < 40; i++) {
                const x = (r() * W + t * (4 + r() * 6)) % W, y = (r() * H - t * (3 + r() * 5) % H + H) % H, z = 2 + r() * 3, a = .15 + .45 * Math.pow(.5 + .5 * Math.sin(t * (1 + r() * 2) + i), 3);
                g.globalAlpha = a; g.drawImage(S.mote, x - z / 2, y - z / 2, z, z);
            }
            // 2. il jackpot ogni 12 s: una cascata che si apre dall'alto al centro
            const c = t % 12;
            if (c < 2.6) {
                const n = Math.floor(t / 12), rr = rngOf(200 + n % 5);
                for (let i = 0; i < 70; i++) {
                    const d = rr() * .9, tt = c - d, a = -Math.PI / 2 + (rr() - .5) * 2.2, v = 120 + rr() * 260, s = 14 + rr() * 16, sp = rr() * TAU, vs = (4 + rr() * 6) * (rr() < .5 ? -1 : 1);
                    if (tt <= 0) continue;
                    const x = W * .5 + Math.cos(a) * v * tt * .9, y = -20 + Math.abs(Math.sin(a)) * v * tt * .2 + 420 * tt * tt;
                    if (y > H + 40) continue;
                    tgCoin(g, x, y, s, sp + vs * tt, 0, 1);
                }
                const fl = c < .5 ? Math.sin(c / .5 * Math.PI) : 0;
                if (fl > 0) { g.globalCompositeOperation = 'lighter'; g.globalAlpha = fl * .5; const z = Math.min(W, H) * .5; g.drawImage(S.mote, W / 2 - z / 2, -z / 2, z, z); }
            }
            g.globalAlpha = 1; g.globalCompositeOperation = 'source-over';
        },
    };

    /* Lucciole (R10): un prato d'estate di notte. In basso l'erba alta (fili che ondeggiano, i piu' vicini scuri e
       grandi), sopra le lucciole su tre piani che volano su curve morbide: ognuna si accende in fretta e si spegne piano
       con il suo ritmo, con l'alone caldo; ogni 10 s un'onda: si accendono in sequenza da sinistra a destra. */
    R.lucciole = {
        n: 90, poster: 3,
        init(p, r, W, H) { const L = r(); p.l = L < .4 ? 0 : L < .8 ? 1 : 2; p.x0 = r() * W; p.y0 = H * (.25 + r() * .65); p.ax = 20 + r() * 50; p.ay = 10 + r() * 30; p.fx = .1 + r() * .2; p.fy = .13 + r() * .25; p.ph = r() * TAU; p.per = 2.5 + r() * 3.5; p.off = r() * 6; },
        step() {},
        draw(g, p, t, W) {
            const x = p.x0 + Math.sin(t * p.fx + p.ph) * p.ax + Math.sin(t * p.fx * 2.3) * p.ax * .3, y = p.y0 + Math.sin(t * p.fy + p.ph * 1.7) * p.ay;
            const wave = (t % 10), wk = wave < 3 ? Math.max(0, 1 - Math.abs(wave / 3 - x / W) * 8) : 0; // l'onda che passa
            const u = ((t + p.off) % p.per) / p.per, blink = u < .08 ? u / .08 : Math.exp(-(u - .08) * 6);
            const a = Math.max(.12, blink, wk) * [.5, .8, 1][p.l], z = [20, 34, 54][p.l]; // da spenta resta un filo di luce
            if (a < .02) return;
            g.globalCompositeOperation = 'lighter';
            g.globalAlpha = a * .55; g.drawImage(S.lantern, x - z / 2, y - z / 2, z, z);
            g.globalAlpha = a; g.fillStyle = '#fff6c8'; g.beginPath(); g.arc(x, y, [1, 1.5, 2.2][p.l], 0, TAU); g.fill();
        },
        frame(g, W, H, t) {
            if (W < 12 || H < 12) return;
            const key = Math.round(W) + 'x' + Math.round(H);
            if (this._key !== key) { this._key = key; const r = rngOf(3); this._bl = Array.from({ length: Math.round(W / 6) }, () => [r() * W, .5 + r() * .5, r() * TAU, r() < .35]); }
            const base = H, gh = H * (H < 420 ? .3 : .2);
            const haze = g.createLinearGradient(0, base - gh * 1.5, 0, base); haze.addColorStop(0, 'rgba(60,80,40,0)'); haze.addColorStop(1, 'rgba(60,80,40,.18)');
            g.fillStyle = haze; g.fillRect(0, base - gh * 1.5, W, gh * 1.5);
            g.lineCap = 'round';
            for (const [x, k, ph, near] of this._bl) { // i fili d'erba
                const h = gh * k * (near ? 1.15 : .8), sway = Math.sin(t * .8 + ph + x * .01) * h * .12;
                g.strokeStyle = near ? '#040604' : '#0d140b'; g.lineWidth = near ? 2.4 : 1.4;
                g.beginPath(); g.moveTo(x, base); g.quadraticCurveTo(x + sway * .3, base - h * .6, x + sway, base - h); g.stroke();
            }
        },
    };

    /* Pioggia al Neon (R10): pioggia di notte in citta'. Le gocce su tre piani cadono un po' inclinate, accese di rosa da
       sinistra e d'arancio da destra (le insegne fuori dalla pagina); in basso l'asfalto bagnato con i riflessi colorati
       che tremano, i cerchi delle gocce e gli schizzi. Ogni 8 s uno scroscio piu' forte. */
    R.pioggianeon = {
        n: 170, poster: 3,
        init(p, r, W, H, first) { const L = r(); p.l = L < .45 ? 0 : L < .85 ? 1 : 2; p.x = r() * (W + 80) - 40; p.y = first ? r() * H : -40 - r() * 80; p.v = [520, 760, 1000][p.l] * (.85 + r() * .3); p.len = [10, 18, 30][p.l]; },
        step(p, dt, W, H, t, r) { const c = t % 8, heavy = c < 2 ? 1.35 : 1; p.y += p.v * heavy * dt; p.x += p.v * .12 * dt; if (p.y > H * .86 + (p.l * 20)) { this.init(p, r, W, H, false); } },
        draw(g, p, t, W) {
            const k = Math.min(1, Math.max(0, p.x / W)), col = k < .5 ? '255,79,154' : '255,159,67', mix = Math.abs(k - .5) * 2;
            g.globalCompositeOperation = 'lighter';
            g.strokeStyle = `rgba(${mix > .25 ? col : '240,230,240'},${[.22, .38, .55][p.l]})`; g.lineWidth = [.8, 1.1, 1.6][p.l];
            g.beginPath(); g.moveTo(p.x, p.y); g.lineTo(p.x - p.len * .12, p.y - p.len); g.stroke();
        },
        frame(g, W, H, t) {
            if (W < 12 || H < 12) return;
            const gy = H * .86, gh = H - gy;
            // l'asfalto bagnato con i riflessi delle insegne (strisce verticali che tremano)
            g.fillStyle = 'rgba(8,6,10,.85)'; g.fillRect(0, gy, W, gh);
            g.globalCompositeOperation = 'lighter';
            for (let i = 0; i < 14; i++) {
                const x = (i / 14) * W + Math.sin(i * 7.3) * 30, k = x / W, col = k < .5 ? '255,79,154' : '255,159,67', w = 10 + (i % 3) * 8;
                for (let s = 0; s < 16; s++) { // tante fette sottili: il riflesso trema e sfuma verso il basso
                    const y = gy + gh * s / 16, off = Math.sin(t * 3.2 + s * 1.3 + i) * (1 + s * .25), ww = w * (1 - s * .03), lg = g.createLinearGradient(x + off, 0, x + off + ww, 0);
                    lg.addColorStop(0, `rgba(${col},0)`); lg.addColorStop(.5, `rgba(${col},${(.16 - s * .009) * (.6 + .4 * Math.sin(t * .7 + i))})`); lg.addColorStop(1, `rgba(${col},0)`);
                    g.globalAlpha = 1; g.fillStyle = lg; g.fillRect(x + off, y, ww, gh / 16 + .5);
                }
            }
            // i cerchi delle gocce e gli schizzi
            const r = rngOf(Math.floor(t * 6));
            g.strokeStyle = 'rgba(255,220,235,.5)'; g.lineWidth = 1;
            for (let i = 0; i < 22; i++) {
                const rr = rngOf(i * 131 + 7), per = .7 + rr() * .6, u = ((t + rr() * per) % per) / per, x = rr() * W, y = gy + 6 + rr() * (gh - 10);
                g.globalAlpha = (1 - u) * .45; g.beginPath(); g.ellipse(x, y, 2 + u * 16, (2 + u * 16) * .25, 0, 0, TAU); g.stroke();
                if (u < .15) { g.globalAlpha = (1 - u / .15) * .6; g.fillStyle = '#ffe2ef'; for (let j = 0; j < 3; j++) g.fillRect(x + (j - 1) * 3, y - u * 40 - j * 2, 1.2, 1.2); }
            }
            void r; g.globalAlpha = 1; g.globalCompositeOperation = 'source-over';
        },
    };

    /* Foglie d'Autunno (R10): un ramo in alto a destra con le ultime foglie che tremano, foglie vere (acero, quercia,
       betulla, con le venature) su tre piani che scendono a pendolo girando su se stesse, un mucchio di foglie in basso.
       Ogni 9 s una folata le fa girare e volare di lato. */
    function fgLeaf(kind, col, seed) {
        const r = rngOf(seed);
        return sprite(40, 40, (g) => {
            g.translate(20, 22);
            const gr = g.createLinearGradient(-14, -14, 14, 14); gr.addColorStop(0, col[0]); gr.addColorStop(1, col[1]);
            g.fillStyle = gr; g.beginPath();
            if (kind === 0) { // acero: cinque lobi a punta
                for (let i = 0; i <= 10; i++) { const a = -Math.PI / 2 + (i / 10) * Math.PI * 2, rr = i % 2 ? 7 : 16 + r() * 2; const x = Math.cos(a) * rr, y = Math.sin(a) * rr * .95; if (i) g.lineTo(x, y); else g.moveTo(x, y); }
            } else if (kind === 1) { // quercia: lobi tondi
                g.moveTo(0, -16); for (let i = 0; i < 5; i++) { const y = -12 + i * 6; g.quadraticCurveTo(9, y - 2, 6, y + 3); } g.lineTo(0, 16); for (let i = 4; i >= 0; i--) { const y = -12 + i * 6; g.quadraticCurveTo(-9, y + 4, -6, y - 1); } g.closePath();
            } else { g.moveTo(0, -17); g.bezierCurveTo(11, -8, 10, 8, 0, 16); g.bezierCurveTo(-10, 8, -11, -8, 0, -17); } // betulla
            g.fill();
            g.strokeStyle = 'rgba(60,25,5,.45)'; g.lineWidth = .8; g.beginPath(); g.moveTo(0, 16); g.lineTo(0, -14);
            for (let i = 0; i < 4; i++) { const y = -8 + i * 5; g.moveTo(0, y + 3); g.lineTo(-6, y - 2); g.moveTo(0, y + 3); g.lineTo(6, y - 2); } g.stroke();
            g.strokeStyle = 'rgba(80,40,10,.8)'; g.lineWidth = 1.2; g.beginPath(); g.moveTo(0, 16); g.lineTo(0, 21); g.stroke();
        });
    }
    R.foglie = {
        n: 46, poster: 3,
        sprites() {
            if (!this._lv) { const cols = [['#f39a3d', '#b5451b'], ['#e9c14a', '#a8741c'], ['#d9542b', '#8a2412'], ['#c98a3a', '#6e4318']]; this._lv = []; for (let k = 0; k < 3; k++) for (let c = 0; c < 4; c++) this._lv.push(fgLeaf(k, cols[c], k * 10 + c)); }
            return this._lv;
        },
        wind(t) { const c = t % 9, gust = c < 2.8 ? Math.sin(c / 2.8 * Math.PI) : 0; return { gust, w: Math.sin(t * .25) * 10 + gust * 110 }; },
        init(p, r, W, H, first) { const L = r(); p.l = L < .4 ? 0 : L < .8 ? 1 : 2; p.x = r() < .4 ? W * (.6 + r() * .4) : r() * W; p.y = first ? r() * H : -30; p.vy = [18, 30, 44][p.l] * (.8 + r() * .4); p.ph = r() * TAU; p.sw = .9 + r() * .9; p.amp = 20 + r() * 40; p.spin = r() * TAU; p.vs = 1.5 + r() * 2.5; p.s = [12, 20, 32][p.l] * (.8 + r() * .4); p.k = Math.floor(r() * 12); },
        step(p, dt, W, H, t, r) { const { w, gust } = this.wind(t); p.y += p.vy * dt; p.x += (Math.cos(t * p.sw + p.ph) * p.amp * p.sw * .5 + w * (.4 + p.l * .4)) * dt; p.spin += (p.vs + gust * 4) * dt; if (p.y > H + 30 || p.x > W + 40 || p.x < -60) this.init(p, r, W, H, false); },
        draw(g, p, t) {
            const L = this.sprites(), sw = Math.sin(t * p.sw + p.ph); // il pendolo: la foglia si inclina dalla parte in cui va
            g.translate(p.x, p.y); g.rotate(sw * .7 + p.spin * .15); g.scale(p.s / 40, (p.s / 40) * Math.cos(p.spin));
            g.globalAlpha = [.55, .85, 1][p.l]; if (p.l === 0) g.filter = 'blur(1px)';
            g.drawImage(L[p.k], -20, -22, 40, 40); g.filter = 'none';
        },
        frame(g, W, H, t) {
            if (W < 12 || H < 12) return;
            const L = this.sprites(), key = Math.round(W) + 'x' + Math.round(H);
            if (this._key !== key) {
                this._key = key; const r = rngOf(5), bw = Math.min(W * .4, 420), bh = Math.min(H * .3, 220);
                this._br = sprite(bw, bh, (c) => { c.lineCap = 'round'; const limb = (x, y, a, len, w, d) => { const x2 = x + Math.cos(a) * len, y2 = y + Math.sin(a) * len; c.strokeStyle = '#2a1a10'; c.lineWidth = w; c.beginPath(); c.moveTo(x, y); c.quadraticCurveTo((x + x2) / 2 + (r() - .5) * 10, (y + y2) / 2 + 6, x2, y2); c.stroke(); if (d > 0) { limb(x2, y2, a + .5 + r() * .3, len * .6, w * .6, d - 1); limb(x2, y2, a - .3 - r() * .3, len * .55, w * .6, d - 1); } }; limb(bw + 4, 6, Math.PI * .95, bw * .55, 9, 3); });
                this._bw = bw; this._bh = bh; this._lf = Array.from({ length: 14 }, () => [bw * (.15 + r() * .75), bh * (.05 + r() * .5), Math.floor(r() * 12), r() * TAU]);
                const pw = Math.min(W * .45, 500), ph = Math.min(H * .1, 70); this._pile = sprite(pw, ph, (c) => { for (let i = 0; i < 160; i++) { const u = r(), x = pw * u, y = ph * (1 - Math.sin(u * Math.PI) * (.4 + r() * .5)) + r() * 8; c.save(); c.translate(x, y); c.rotate(r() * TAU); c.scale(.5 + r() * .4, (.5 + r() * .4) * .5); c.drawImage(L[Math.floor(r() * 12)], -20, -22, 40, 40); c.restore(); } });
                this._pw = pw; this._ph = ph;
            }
            const { gust } = this.wind(t);
            g.globalAlpha = 1; g.drawImage(this._pile, W * .02, H - this._ph * .9, this._pw, this._ph); g.drawImage(this._pile, W - this._pw * .8, H - this._ph * .8, this._pw * .8, this._ph * .8);
            g.save(); g.translate(W, 0); g.rotate(Math.sin(t * .6) * .01 + gust * .015); g.translate(-this._bw, 0);
            g.drawImage(this._br, 0, 0, this._bw, this._bh);
            for (const [x, y, k, ph] of this._lf) { g.save(); g.translate(x, y); g.rotate(Math.sin(t * 2.2 + ph) * (.15 + gust * .3)); g.drawImage(L[k], -9, -2, 18, 18); g.restore(); }
            g.restore();
        },
    };

    /* Coriandoli Lenti (R10): una festa al rallentatore. Coriandoli rettangolari e tondi con due facce (la faccia e il
       retro di un altro tono, il lampo quando girano verso la luce), stelle filanti che scendono arricciandosi, tre piani.
       Ogni 12 s due sparacoriandoli dagli angoli in basso. */
    R.coriandoli = {
        n: 110, extra: 7, poster: 3,
        init(p, r, W, H, first) { const L = r(); p.l = L < .35 ? 0 : L < .8 ? 1 : 2; p.x = r() * W; p.y = first ? r() * H : -20; p.vy = [16, 26, 38][p.l] * (.8 + r() * .4); p.c = Math.floor(r() * S.confetti.length); p.round = r() < .3; p.spin = r() * TAU; p.vs = 2 + r() * 3; p.rot = r() * TAU; p.vr = (r() - .5) * 2; p.s = [5, 8, 12][p.l] * (.8 + r() * .4); p.ph = r() * TAU; },
        step(p, dt, W, H, t, r) { p.y += p.vy * dt; p.x += Math.sin(t * 1.1 + p.ph) * 18 * dt; p.spin += p.vs * dt; p.rot += p.vr * dt; if (p.y > H + 20) this.init(p, r, W, H, false); },
        draw(g, p) {
            const c = Math.cos(p.spin), front = c > 0, col = S.confetti[p.c];
            g.translate(p.x, p.y); g.rotate(p.rot); g.scale(1, Math.max(.08, Math.abs(c)));
            g.globalAlpha = [.55, .85, 1][p.l]; g.fillStyle = col; if (!front) g.filter = 'brightness(.65)';
            if (p.round) { g.beginPath(); g.arc(0, 0, p.s * .5, 0, TAU); g.fill(); } else g.fillRect(-p.s * .6, -p.s * .35, p.s * 1.2, p.s * .7);
            g.filter = 'none';
            if (c > .92) { g.globalCompositeOperation = 'lighter'; g.globalAlpha = (c - .92) * 8; g.fillStyle = '#ffffff'; g.fillRect(-p.s * .6, -p.s * .35, p.s * 1.2, p.s * .7); }
        },
        extraInit(p, r, W, H, first) { p.x = r() * W; p.y = first ? r() * H : -80; p.vy = 22 + r() * 14; p.c = Math.floor(r() * S.confetti.length); p.ph = r() * TAU; p.len = 50 + r() * 40; },
        extraStep(p, dt, W, H, t, r) { p.y += p.vy * dt; p.x += Math.sin(t * .6 + p.ph) * 10 * dt; if (p.y > H + 100) this.extraInit(p, r, W, H, false); },
        extraDraw(g, p, t) { // la stella filante: un nastro che si arriccia, chiaro dove gira verso la luce
            g.lineCap = 'round';
            for (let i = 0; i < 18; i++) {
                const u = i / 18, u2 = (i + 1) / 18, x = p.x + Math.sin(u * 9 + t * 2 + p.ph) * 7, y = p.y + u * p.len, x2 = p.x + Math.sin(u2 * 9 + t * 2 + p.ph) * 7, y2 = p.y + u2 * p.len;
                const lit = .6 + .4 * Math.cos(u * 9 + t * 2 + p.ph);
                g.strokeStyle = S.confetti[p.c]; g.globalAlpha = .85 * lit + .15; g.lineWidth = 2.6 * (.4 + .6 * Math.abs(Math.cos(u * 9 + t * 2 + p.ph)));
                g.beginPath(); g.moveTo(x, y); g.lineTo(x2, y2); g.stroke();
            }
        },
        frame(g, W, H, t) {
            const c = t % 12; if (c > 2.6 || W < 12) return; // gli sparacoriandoli
            const n = Math.floor(t / 12), r = rngOf(50 + n % 7);
            for (const side of [0, 1]) for (let i = 0; i < 40; i++) {
                const a = -Math.PI / 2 + (side ? -.45 : .45) + (r() - .5) * .5, v = (500 + r() * 400) * Math.min(1, H / 700), d = r() * .1, tt = c - d, s = 5 + r() * 6, col = S.confetti[Math.floor(r() * S.confetti.length)], sp = r() * 10;
                if (tt <= 0) continue;
                const drag = (1 - Math.exp(-2.4 * tt)) / 2.4, x = (side ? W - 10 : 10) + Math.cos(a) * v * drag + Math.sin(tt * 3 + i) * 12, y = H + 10 + Math.sin(a) * v * drag + 40 * tt * tt;
                g.save(); g.translate(x, y); g.rotate(sp * tt); g.scale(1, Math.abs(Math.cos(sp * tt * 1.3)) + .1); g.globalAlpha = Math.min(1, (2.6 - c) / .6); g.fillStyle = col; g.fillRect(-s * .6, -s * .35, s * 1.2, s * .7); g.restore();
            }
        },
    };

    /* Fulmini Lontani (R10): un temporale all'orizzonte. In alto le nuvole basse (rumore frattale, grigio-blu scuro) che
       scorrono piano, sotto i veli di pioggia lontana; ogni 3-6 s un fulmine: il lampo dentro le nuvole che le illumina da
       dentro, a volte la saetta ramificata che scende, due o tre bagliori ravvicinati, l'eco sulle nuvole vicine. */
    R.fulmini = {
        n: 0, poster: 4.15,
        init() {}, step() {}, draw() {},
        bolt(g, x, y0, y1, seed, w) {
            const r = rngOf(seed), pts = [[x, y0]]; let cx = x;
            for (let y = y0 + 8 + r() * 10; y < y1; y += 8 + r() * 14) { cx += (r() - .5) * 26; pts.push([cx, y]); }
            const path = (p) => { g.beginPath(); p.forEach(([a, b], i) => (i ? g.lineTo(a, b) : g.moveTo(a, b))); };
            g.lineJoin = 'round'; g.lineCap = 'round';
            path(pts); g.strokeStyle = 'rgba(124,196,255,.45)'; g.lineWidth = w * 5; g.stroke();
            path(pts); g.strokeStyle = 'rgba(223,243,255,.95)'; g.lineWidth = w; g.stroke();
            for (let k = 2; k < pts.length - 2; k += 3) if (r() < .55) { // i rami
                const br = [pts[k]]; let bx = pts[k][0], by = pts[k][1];
                for (let s = 0; s < 4; s++) { bx += (r() - .5) * 20 + (r() < .5 ? -8 : 8); by += 10 + r() * 12; br.push([bx, by]); }
                path(br); g.strokeStyle = 'rgba(223,243,255,.6)'; g.lineWidth = w * .5; g.stroke();
            }
        },
        frame(g, W, H, t) {
            t = Math.max(0, t);
            if (W < 12 || H < 12) return;
            const key = Math.round(W / 40) + 'x' + Math.round(H / 40), ch = Math.round(H * (H < 420 ? .55 : .42));
            if (this._key !== key) {
                this._key = key;
                const fb = abNoise(77), w = Math.max(40, Math.round(W / 4)), h = Math.max(30, Math.round(ch / 4)), c = document.createElement('canvas'); c.width = w; c.height = h;
                const cg = c.getContext('2d'), img = cg.createImageData(w, h), d = img.data;
                for (let y = 0; y < h; y++) for (let x = 0; x < w; x++) {
                    const n = fb(x / w * 5, y / h * 3, 5), fall = Math.min(1, Math.max(0, (1 - y / h) * 1.6 - .1)), a = Math.min(1, Math.max(0, (n - .3) * 2.2)) * fall, i = (y * w + x) * 4, lit = n * .6;
                    d[i] = 28 + lit * 70; d[i + 1] = 34 + lit * 80; d[i + 2] = 46 + lit * 95; d[i + 3] = a * 235;
                }
                cg.putImageData(img, 0, 0); this._cl = c; this._ch = ch;
            }
            // 1. le nuvole che scorrono, e i veli di pioggia sotto
            const dx = W * (.06 + .05 * Math.sin(t * .03)); // le nuvole vanno avanti e indietro piano: un foglio solo, piu' largo, niente giunte
            g.globalAlpha = 1; g.drawImage(this._cl, -dx, 0, W * 1.15, this._ch);
            const rr = rngOf(5); g.strokeStyle = '#9fb7cf'; g.lineWidth = 1;
            for (let i = 0; i < 140; i++) { // la pioggia lontana: fili obliqui tenui sotto le nuvole, a banchi
                const bank = Math.floor(rr() * 5), bx = ((bank * .21 + t * .008) % 1) * W, x = bx + rr() * W * .14, y0 = this._ch * (.6 + rr() * .2), len = H * (.08 + rr() * .2), sp = ((t * (120 + rr() * 60) + rr() * 300) % (len * 2));
                g.globalAlpha = .07 + rr() * .07; g.beginPath(); g.moveTo(x - (y0 + sp) * .05, y0 + sp * .5); g.lineTo(x - (y0 + sp + 14) * .05, y0 + sp * .5 + 14); g.stroke();
            }
            // 2. il lampo: ogni 3-6 s, con due o tre bagliori ravvicinati
            const per = 3 + (Math.floor(t / 4.7) % 3), c = t % per, n = Math.floor(t / per), r = rngOf(n * 31 + 3);
            const bx = W * (.12 + r() * .76), strike = r() < .6, w = 1.2 + r() * .8;
            const flash = c < .55 ? Math.max(0, Math.sin(c / .12 * Math.PI)) * (c < .12 ? 1 : c < .3 ? .6 : .35) : 0;
            if (flash > 0) {
                g.save(); g.globalCompositeOperation = 'lighter';
                const gr = g.createRadialGradient(bx, this._ch * .5, 0, bx, this._ch * .5, W * .35); gr.addColorStop(0, `rgba(200,225,255,${.55 * flash})`); gr.addColorStop(1, 'rgba(200,225,255,0)');
                g.fillStyle = gr; g.fillRect(0, 0, W, this._ch * 1.3);
                g.globalAlpha = .55 * flash; g.drawImage(this._cl, -dx, 0, W * 1.15, this._ch); // le nuvole illuminate da dentro
                if (strike) { g.globalAlpha = Math.min(1, flash * 1.4); this.bolt(g, bx, this._ch * .3, H + 20, n * 7 + 1, w); g.globalCompositeOperation = 'source-over'; g.globalAlpha = .85; g.drawImage(this._cl, -dx, 0, W * 1.15, this._ch); } // il lampo nasce dentro la nuvola: la nuvola lo copre in cima
                g.restore();
            }
        },
    };

    /* Pioggia di Pixel (R10): un piccolo mondo a 8 bit. Il cielo nero con le stelle a pixel, le colline a gradini in
       basso, le nuvole quadrate che scorrono; dall'alto cadono blocchi a scatti (un passo per volta, con la scia) e si
       posano sul fondo; ogni 10 s la fila si riempie, lampeggia e sparisce. Tutto su una griglia, i pixel netti. */
    R.pixelrain = {
        n: 0, poster: 3,
        init() {}, step() {}, draw() {},
        frame(g, W, H, t) {
            t = Math.max(0, t);
            if (W < 12 || H < 12) return;
            const px = Math.max(3, Math.round(Math.min(W, H) / 120)), cw = Math.ceil(W / px), chh = Math.ceil(H / px);
            const key = cw + 'x' + chh;
            if (this._key !== key) {
                this._key = key; this._c = document.createElement('canvas'); this._c.width = cw; this._c.height = chh;
                const r = rngOf(4); this._hills = []; let y = chh * .85; for (let x = 0; x < cw; x++) { if (r() < .2) y += r() < .5 ? -1 : 1; y = Math.max(chh * .76, Math.min(chh * .9, y)); this._hills.push(Math.round(y)); }
                this._stars = Array.from({ length: Math.round(cw * chh / 260) }, () => [Math.floor(r() * cw), Math.floor(r() * chh * .7), r() * TAU]);
                this._cols = Array.from({ length: Math.round(cw / 6) }, () => ({ x: Math.floor(r() * cw), off: r() * 10, sp: .06 + r() * .1, c: r() < .6 ? '#30d158' : '#ffd60a', len: 3 + Math.floor(r() * 5) }));
            }
            const c = this._c, cg = c.getContext('2d'); cg.clearRect(0, 0, cw, chh);
            for (const [x, y, ph] of this._stars) { if (Math.sin(t * 1.5 + ph) > -.2) { cg.fillStyle = Math.sin(t * 1.5 + ph) > .8 ? '#ffffff' : '#4a5a4a'; cg.fillRect(x, y, 1, 1); } }
            for (let i = 0; i < 3; i++) { // le nuvole quadrate
                const x = Math.floor(((t * (1.5 + i) + i * 97) % (cw + 30)) - 20), y = 6 + i * 9;
                cg.fillStyle = 'rgba(140,160,150,.35)'; cg.fillRect(x, y, 14, 3); cg.fillRect(x + 3, y - 2, 8, 2); cg.fillRect(x + 1, y + 3, 11, 1);
            }
            const floor = (x) => this._hills[Math.max(0, Math.min(cw - 1, x))];
            const cyc = t % 10, clear = cyc > 9.2, filled = Math.min(1, cyc / 9);
            for (const C of this._cols) { // i blocchi che cadono a scatti, con la scia
                const step = Math.floor((t + C.off) / C.sp), y = step % (chh + C.len * 2) - C.len;
                for (let k = 0; k < C.len; k++) { const yy = y - k; if (yy < 0 || yy >= floor(C.x) - 1) continue; cg.globalAlpha = k === 0 ? 1 : (1 - k / C.len) * .6; cg.fillStyle = k === 0 ? '#ffffff' : C.c; cg.fillRect(C.x, yy, 1, 1); }
            }
            cg.globalAlpha = 1;
            for (let x = 0; x < cw; x++) { // le colline a gradini, la fila che si riempie
                const y = floor(x); cg.fillStyle = '#0e3a1c'; cg.fillRect(x, y, 1, chh - y); cg.fillStyle = '#30d158'; cg.fillRect(x, y, 1, 1);
                if (x / cw < filled && !clear) { cg.fillStyle = (x % 5 === 0) ? '#ffd60a' : '#1f8a3c'; cg.fillRect(x, y - 1, 1, 1); }
                if (clear && Math.floor(t * 12) % 2 === 0) { cg.fillStyle = '#ffffff'; cg.fillRect(x, y - 1, 1, 1); }
            }
            g.imageSmoothingEnabled = false; g.globalAlpha = .95; g.drawImage(c, 0, 0, cw * px, chh * px); g.imageSmoothingEnabled = true; g.globalAlpha = 1;
        },
    };

    /* Stormo (R10): un tramonto e uno stormo che vola come un solo animale. Il cielo dal caldo dell'orizzonte al blu
       ardesia in alto, il sole basso dietro le colline, gli alberi in sagoma. Lo stormo: 260 uccelli veri (due ali che
       battono, piu' piccoli i lontani) che inseguono una forma che si allunga, si piega e si ripiega; l'onda passa dentro
       lo stormo perche' ognuno arriva al suo posto con un po' di ritardo. */
    function stormoShape(W, H, t) {
        return {
            cx: W * (.5 + Math.sin(t * .071) * .32 + Math.sin(t * .17) * .06), cy: H * (.3 + Math.sin(t * .097 + 1) * .1),
            rot: Math.sin(t * .05) * 1.2 + t * .02, sx: Math.min(W, 900) * (.14 + .07 * Math.sin(t * .23)), sy: Math.min(H, 700) * (.05 + .035 * Math.sin(t * .31 + 2)),
            bend: Math.sin(t * .19) * .9,
        };
    }
    R.stormo = {
        n: 260, poster: 3,
        init(p, r) { const a = r() * TAU, d = Math.pow(r(), .7); p.u = Math.cos(a) * d; p.v = Math.sin(a) * d; p.z = .5 + r() * .5; p.ph = r() * TAU; p.fl = 8 + r() * 5; p.lag = r() * 1.2; p.x = null; },
        step(p, dt, W, H, t) {
            const F = stormoShape(W, H, t - p.lag), cs = Math.cos(F.rot), sn = Math.sin(F.rot);
            const u = p.u * F.sx, v = p.v * F.sy + F.bend * p.u * p.u * F.sx * .5;
            const tx = F.cx + u * cs - v * sn, ty = F.cy + u * sn + v * cs;
            if (p.x === null) { p.x = tx; p.y = ty; }
            p.x += (tx - p.x) * Math.min(1, dt * 2.5); p.y += (ty - p.y) * Math.min(1, dt * 2.5); p.ph += p.fl * dt;
        },
        draw(g, p) {
            const s = 5 * p.z, f = Math.sin(p.ph) * .9;
            g.globalAlpha = .55 + p.z * .45; g.strokeStyle = '#0a0a0b'; g.lineWidth = .9 + p.z * .6; g.lineCap = 'round';
            g.beginPath(); g.moveTo(p.x - s, p.y - f * s * .8); g.quadraticCurveTo(p.x - s * .4, p.y - f * s * .2 - s * .3, p.x, p.y); g.quadraticCurveTo(p.x + s * .4, p.y - f * s * .2 - s * .3, p.x + s, p.y - f * s * .8); g.stroke();
        },
        frame(g, W, H, t) {
            if (W < 12 || H < 12) return;
            const key = Math.round(W) + 'x' + Math.round(H);
            if (this._key !== key) {
                this._key = key; const r = rngOf(12), th = Math.round(H * .24);
                this._tr = sprite(Math.round(W), th, (c) => {
                    const trees = []; c.beginPath(); c.moveTo(0, th); let y = th * .74;
                    for (let x = 0; x <= W; x += 5) { y = Math.max(th * .64, Math.min(th * .86, y + (r() - .5) * 3)); c.lineTo(x, y); if (r() < .05) trees.push([x, y, th * (.2 + r() * .32)]); }
                    c.lineTo(W, th); c.closePath(); c.fillStyle = '#0a0a0b'; c.fill();
                    for (const [x, y, h] of trees) { // gli alberi: il tronco e una chioma fatta di tre tondi
                        const rr = h * .32; c.fillRect(x - 1.2, y - h * .55, 2.4, h * .55 + 2);
                        for (const [dx, dy, k] of [[0, -h + rr, 1], [-rr * .7, -h + rr * 1.5, .8], [rr * .7, -h + rr * 1.5, .8]]) { c.beginPath(); c.arc(x + dx, y + dy, rr * k, 0, Math.PI * 2); c.fill(); }
                    }
                });
                this._th = th;
            }
            const sky = g.createLinearGradient(0, 0, 0, H);
            sky.addColorStop(0, 'rgba(40,52,64,.55)'); sky.addColorStop(.55, 'rgba(150,90,70,.35)'); sky.addColorStop(.82, 'rgba(255,150,90,.42)'); sky.addColorStop(1, 'rgba(255,190,120,.5)');
            g.globalAlpha = 1; g.fillStyle = sky; g.fillRect(0, 0, W, H);
            const sx = W * .72, sy = H - this._th * .3, sr = Math.min(W, H) * .07;
            const sun = g.createRadialGradient(sx, sy, 0, sx, sy, sr * 4); sun.addColorStop(0, 'rgba(255,236,200,.95)'); sun.addColorStop(.25, 'rgba(255,200,140,.5)'); sun.addColorStop(1, 'rgba(255,160,100,0)');
            g.fillStyle = sun; g.fillRect(sx - sr * 4, sy - sr * 4, sr * 8, sr * 8);
            g.drawImage(this._tr, 0, H - this._th, W, this._th);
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
    const SM_IMG = /^\/img\/cosmetici\/[a-z0-9][a-z0-9._-]{0,150}\.(png|apng|gif|webp|jpe?g|svg)$/;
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
        // Varianti di colore: la tinta del pezzo sul canvas (come cosmetics.js, tint)
        const tintM = /^\s*(-?\d{1,3})\s*,\s*(\d{1,3})\s*$/.exec(String(opts.tint != null ? opts.tint : canvas.dataset.tint || ''));
        canvas.style.filter = tintM && (+tintM[1] !== 0 || +tintM[2] !== 100) ? `hue-rotate(${Math.max(-180, Math.min(180, +tintM[1]))}deg) saturate(${Math.max(20, Math.min(300, +tintM[2]))}%)` : '';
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
