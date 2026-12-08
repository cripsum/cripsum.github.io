/* Shop Godos — le entrate del profilo.
 *
 *   CripsumEntrance.play('petali', { card, avatar })            sopra tutta la pagina
 *   CripsumEntrance.play('petali', { card, avatar, host })      dentro host (anteprime)
 *   CripsumEntrance.play('petali', { …, seek: .6 })             ferma a 0,6 s (foto)
 *   CripsumEntrance.once('petali', 'profilo-12', { card, avatar })  una volta per sessione
 *   CripsumEntrance.play('su_misura', { card, avatar, design })  R8: il file del pannello
 *     (immagine, GIF o video, fino a 4 s) e poi dissolvenza, zoom o tendina
 *
 * Durano 1-1,5 s; il contenuto vero e' gia' li' sotto e resta cliccabile: un
 * clic qualunque porta subito alla fine. Web Animations su transform,
 * opacity, clip-path + un canvas per le particelle. Con movimento ridotto:
 * dissolvenza di 200 ms.
 */
(function () {
    'use strict';
    if (window.CripsumEntrance) return;

    const EASE = 'cubic-bezier(.16,1,.3,1)';
    const REDUCED = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const COIN = new Image();
    COIN.src = window.COSM_COIN || '/img/godos.png';
    const rngOf = (seed) => { let s = seed >>> 0 || 1; return () => { s = (s * 1664525 + 1013904223) >>> 0; return s / 4294967296; }; };
    const el = (parent, cls, style = '') => { const d = document.createElement('div'); d.className = cls; if (style) d.setAttribute('style', style); parent.appendChild(d); return d; };

    function petal(g, s) {
        g.beginPath();
        g.moveTo(0, s); g.bezierCurveTo(-s * .9, s * .35, -s * .8, -s * .6, -s * .12, -s); g.lineTo(0, -s * .72); g.lineTo(s * .12, -s);
        g.bezierCurveTo(s * .8, -s * .6, s * .9, s * .35, 0, s); g.fill();
    }

    /* Petali di Hanami disegnati una volta: 3 forme × 2 tinte, a 64 px (si rimpiccioliscono, non si sgranano). */
    let PETALS = null;
    function hanamiPetals() {
        if (PETALS) return PETALS;
        const shape = (g, k) => {
            g.beginPath();
            if (k === 0) { g.moveTo(0, 26); g.bezierCurveTo(-24, 10, -20, -18, -4, -26); g.lineTo(0, -20); g.lineTo(4, -26); g.bezierCurveTo(20, -18, 24, 10, 0, 26); }
            else if (k === 1) { g.moveTo(0, 26); g.bezierCurveTo(-26, 12, -22, -24, 0, -26); g.bezierCurveTo(22, -24, 26, 12, 0, 26); }
            else { g.moveTo(-2, 26); g.bezierCurveTo(-26, 4, -12, -26, 6, -26); g.quadraticCurveTo(14, -12, 8, -6); g.bezierCurveTo(24, 2, 18, 20, -2, 26); }
            g.fill();
        };
        PETALS = [false, true].flatMap((deep) => [0, 1, 2].map((k) => {
            const c = document.createElement('canvas'); c.width = 64; c.height = 64;
            const g = c.getContext('2d'); g.translate(32, 32);
            const gr = g.createLinearGradient(0, -26, 0, 26); gr.addColorStop(0, '#fff6f8'); gr.addColorStop(.5, '#ffc6d3'); gr.addColorStop(1, deep ? '#ec6a8e' : '#ff9cb4');
            g.fillStyle = gr; shape(g, k);
            g.strokeStyle = 'rgba(194,64,95,.28)'; g.lineWidth = 1.2; g.beginPath(); g.moveTo(0, 22); g.quadraticCurveTo(-2, 0, 0, -16); g.stroke();
            return c;
        }));
        return PETALS;
    }

    /* Ingressi singoli (R10): curve, impulsi e rumore in comune; i petali sfocati per quelli vicini. */
    const ss = (a, b, x) => { const k = Math.min(1, Math.max(0, (x - a) / (b - a))); return k * k * (3 - 2 * k); };
    const easeIO = (x) => { x = Math.min(1, Math.max(0, x)); return x < .5 ? 4 * x * x * x : 1 - Math.pow(-2 * x + 2, 3) / 2; };
    const pulseE = (t, t0, amp, tau) => (t >= t0 ? amp * Math.exp(-(t - t0) / tau) : 0);
    function fbmE(seed) {
        const r = rngOf(seed), perm = Array.from({ length: 256 }, (_, i) => i), val = Array.from({ length: 256 }, () => r());
        for (let i = 255; i > 0; i--) { const j = Math.floor(r() * (i + 1)); [perm[i], perm[j]] = [perm[j], perm[i]]; }
        const h = (x, y) => val[perm[(perm[x & 255] + y) & 255]];
        const n = (x, y) => {
            const xi = Math.floor(x), yi = Math.floor(y), u = x - xi, v = y - yi, su = u * u * (3 - 2 * u), sv = v * v * (3 - 2 * v);
            const a = h(xi, yi), b = h(xi + 1, yi), c = h(xi, yi + 1), d = h(xi + 1, yi + 1);
            return a + (b - a) * su + (c - a) * sv + (a - b - c + d) * su * sv;
        };
        return (x, y, o) => { let s = 0, amp = .5, f = 1, tot = 0; for (let i = 0; i < o; i++) { s += n(x * f, y * f) * amp; tot += amp; amp *= .5; f *= 2; } return s / tot; };
    }
    let PETALS_SOFT = null;
    function softPetals() {
        if (PETALS_SOFT) return PETALS_SOFT;
        PETALS_SOFT = hanamiPetals().map((c) => { const o = document.createElement('canvas'); o.width = o.height = 64; const x = o.getContext('2d'); x.filter = 'blur(2.5px)'; x.drawImage(c, 0, 0); return o; });
        return PETALS_SOFT;
    }

    /* Particelle al tempo t, sempre uguali (seme fisso). G: geometria nel riquadro dell'entrata. */
    const BURSTS = {
        // Esplosione di Petali (R10): la foto sboccia. Un alone rosa tenue, poi una raffica di petali che esce a vortice su
        // tre piani (i lontani piccoli e lenti, i vicini grandi e sfocati), ognuno che gira su se stesso e mostra il rovescio
        // piu' scuro; il vento li porta e cadono piano; il polline d'oro brilla un attimo. Regia: E.petali (G.pe).
        petali(g, t, G) {
            const P = G.pe; if (!P) return;
            const sharp = hanamiPetals(), soft = softPetals();
            const bl = ss(.04, .14, t) * (1 - ss(.18, .75, t));
            if (bl > 0) { g.globalCompositeOperation = 'lighter'; const z = G.ar * (2 + t * 3); g.globalAlpha = bl * .55; g.drawImage(P.glow, G.cx - z, G.cy - z, z * 2, z * 2); g.globalCompositeOperation = 'source-over'; }
            for (let i = 0; i < P.list.length; i += (G.thin || 1)) {
                const p = P.list[i], tt = t - p.d; if (tt <= 0 || tt > p.life) continue;
                const d = G.ar * .55 + p.v * (1 - Math.exp(-2.3 * tt)) / 2.3, a = p.a + p.sw * (1 - Math.exp(-1.5 * tt));
                const x = G.cx + Math.cos(a) * d + p.wind * tt * tt + Math.sin(tt * 2.4 + p.ph) * 12 * G.k * Math.min(1, tt * 2);
                const y = G.cy + Math.sin(a) * d * .86 + p.g * tt * tt;
                const fl = p.f0 + p.vf * tt, cf = Math.cos(fl), al = Math.min(1, tt / .07) * Math.min(1, (p.life - tt) / .45) * p.al;
                g.save(); g.translate(x, y); g.rotate(p.r0 + p.vr * tt); g.scale(.85 + .15 * Math.sin(fl * .7), Math.max(.1, Math.abs(cf)));
                g.globalAlpha = al; g.drawImage((p.near ? soft : sharp)[p.k + (cf < 0 ? 3 : 0)], -p.s, -p.s, p.s * 2, p.s * 2); // il rovescio e' la tinta scura
                g.restore();
            }
            g.globalCompositeOperation = 'lighter'; // il polline d'oro
            for (const q of P.pollen) {
                const tt = t - q.d; if (tt <= 0 || tt > q.life) continue;
                const d = G.ar * .7 + q.v * (1 - Math.exp(-3 * tt)) / 3, z = q.s;
                g.globalAlpha = (1 - tt / q.life) * .8 * (.6 + .4 * Math.sin(tt * 30 + q.ph));
                g.drawImage(P.dot, G.cx + Math.cos(q.a) * d - z, G.cy + Math.sin(q.a) * d + 30 * G.k * tt * tt - z, z * 2, z * 2);
            }
            g.globalAlpha = 1; g.globalCompositeOperation = 'source-over';
        },
        // Dissolvenza (R10): il buio, un punto di luce calda che si accende sulla foto, poi la luce che si apre verso fuori
        // con il bordo morbido; il pulviscolo sospeso si accende quando il fronte di luce gli passa sopra. Regia: E.dissolvenza (G.ds).
        dissolvenza(g, t, G) {
            const P = G.ds; if (!P) return;
            const open = easeIO((t - .3) / 1.25), fe = (90 + 170 * open) * Math.max(.7, G.k), R = open * (P.maxR + fe);
            const dark = .96 * (1 - ss(1.3, 1.95, t)), c0 = dark * (1 - ss(.08, .45, t));
            if (dark > .002) { // il buio con il buco di luce (bordo morbido, sempre piu' largo mentre si apre)
                const Rt = R + fe, k0 = R / Rt, gr = g.createRadialGradient(G.cx, G.cy, 0, G.cx, G.cy, Rt);
                const at = (u, a) => gr.addColorStop(Math.min(1, k0 + (1 - k0) * u), `rgba(3,3,5,${a})`);
                gr.addColorStop(0, `rgba(3,3,5,${c0})`); at(0, c0); at(.3, c0 + (dark - c0) * .22); at(.62, c0 + (dark - c0) * .7); at(1, dark);
                g.fillStyle = gr; g.fillRect(0, 0, G.W, G.H);
            }
            g.globalCompositeOperation = 'lighter';
            const gl = ss(.04, .42, t) * (1 - ss(.55, 1.35, t));
            if (gl > 0) { const z = G.ar * (2.2 + open * 4); g.globalAlpha = gl * .5; g.drawImage(P.glow, G.cx - z, G.cy - z, z * 2, z * 2); }
            const rim = ss(.32, .5, t) * (1 - ss(1.05, 1.5, t));
            if (rim > 0 && R > 8) { // il fronte di luce, appena percettibile
                const gr = g.createRadialGradient(G.cx, G.cy, Math.max(0, R - fe * .6), G.cx, G.cy, R + fe * .4);
                gr.addColorStop(0, 'rgba(255,234,204,0)'); gr.addColorStop(.6, `rgba(255,234,204,${.07 * rim})`); gr.addColorStop(1, 'rgba(255,234,204,0)');
                g.globalAlpha = 1; g.fillStyle = gr; g.fillRect(0, 0, G.W, G.H);
            }
            const out = 1 - ss(1.45, 2.05, t);
            for (let i = 0; i < P.motes.length; i += (G.thin || 1)) { // il pulviscolo: tenue nella luce, acceso sul fronte
                const m = P.motes[i], x = m.x + Math.sin(t * m.f + m.ph) * m.a, y = m.y - t * m.v, d = Math.hypot(x - G.cx, y - G.cy);
                const lit = 1 - ss(R - fe * .2, R + fe * .5, d), front = Math.exp(-Math.pow((d - R) / (fe * .4), 2)) * ss(.3, .5, t);
                const a = Math.min(1, lit * .16 + front * .95) * m.b * out; if (a < .01) continue;
                const z = m.s * 1.7 * (1 + front * .6); g.globalAlpha = a; g.drawImage(P.mote, x - z, y - z, z * 2, z * 2);
            }
            g.globalAlpha = 1; g.globalCompositeOperation = 'source-over';
        },
        // Sipario (R10): il sipario di velluto vero. La luce di scena sul telo chiuso, la mantovana in alto con i festoni e
        // le nappe d'oro; i due teli si aprono alla greca (l'angolo in basso verso il centro sale e il telo si raccoglie di
        // lato), la frangia d'oro ondeggia; sotto c'e' la scena buia con la luce sulla card; poi tutto esce. Regia: E.sipario (G.si).
        sipario(g, t, G) {
            const P = G.si; if (!P) return;
            const W = G.W, H = G.H, k = Math.max(.7, G.k), op = easeIO((t - .32) / 1.05), gone = ss(1.4, 2.05, t);
            const st = .72 * (1 - ss(1.25, 2.1, t));
            if (st > 0) { // la scena buia e la luce sulla card
                const rr = Math.max(G.cw, G.ch) * .62, gr = g.createRadialGradient(G.kx, G.ky, rr * .4, G.kx, G.ky, rr * 1.9);
                gr.addColorStop(0, 'rgba(4,3,4,0)'); gr.addColorStop(1, `rgba(4,3,4,${st})`); g.fillStyle = gr; g.fillRect(0, 0, W, H);
            }
            const pw = W * .5 * (1 - op * .8) + 2, lift = H * .42 * op, shift = gone * (pw + 60 * k);
            const hem = (u) => H + 4 - lift * Math.pow(u, 1.7) + Math.sin(u * Math.PI) * 10 * k * op; // u: 0 al bordo fuori, 1 al centro
            for (const s of [0, 1]) {
                g.save();
                if (s) { g.translate(W, 0); g.scale(-1, 1); }
                g.translate(-shift, 0);
                const sh = g.createLinearGradient(pw, 0, pw + 40 * k, 0); // l'ombra che il telo butta sulla scena
                sh.addColorStop(0, `rgba(0,0,0,${.4 * (1 - gone)})`); sh.addColorStop(1, 'rgba(0,0,0,0)');
                g.fillStyle = sh; g.fillRect(pw, 0, 40 * k, hem(1) + 10);
                g.beginPath(); g.moveTo(-2, -2); g.lineTo(pw, -2);
                for (let i = 24; i >= 0; i--) { const u = i / 24; g.lineTo(u * pw, hem(u)); }
                g.closePath(); g.save(); g.clip();
                const N = P.folds, sway = (1 - op) * 2.5 * k;
                const xb = (j) => j / N * pw + (j > 0 && j < N ? Math.sin(t * 1.8 + j * 1.3) * sway : 0);
                for (let j = 0; j < N; j++) { const a = xb(j), b = xb(j + 1); g.drawImage(P.fold, a - .5, -2, b - a + 1, H + 12); }
                const hs = g.createLinearGradient(0, hem(1) - 60 * k, 0, H); hs.addColorStop(0, 'rgba(12,0,4,0)'); hs.addColorStop(1, `rgba(12,0,4,${.45 * op})`); // il telo raccolto si scurisce verso l'orlo
                g.fillStyle = hs; g.fillRect(0, 0, pw, H);
                g.restore();
                g.strokeStyle = '#d6a84f'; g.lineWidth = 1.6 * k; g.globalAlpha = .85; // il filo d'oro sul bordo dentro
                g.beginPath(); g.moveTo(pw - .8 * k, 0); g.lineTo(pw - .8 * k, hem(1) - 3 * k); g.stroke(); g.globalAlpha = 1;
                g.lineJoin = 'round'; g.lineCap = 'round'; // il gallone d'oro sull'orlo
                g.beginPath(); for (let i = 0; i <= 40; i++) { const u = i / 40; i ? g.lineTo(u * pw, hem(u) - 3 * k) : g.moveTo(0, hem(0) - 3 * k); }
                g.strokeStyle = '#7a5418'; g.lineWidth = 7 * k; g.stroke(); g.strokeStyle = '#e2b95e'; g.lineWidth = 2.6 * k; g.stroke();
                const M = Math.ceil(pw / (2.6 * k)), L = 12 * k; // la frangia: i fili pendono giu' e ondeggiano quando il telo si muove
                for (const [col, off] of [['#9c7226', 0], ['#ecc773', 1]]) {
                    g.strokeStyle = col; g.lineWidth = 1.1 * k; g.beginPath();
                    for (let i = off; i <= M; i += 2) { const u = i / M, x = u * pw, y = hem(u); const sw = Math.sin(t * 6 + i * .35) * .3 * Math.sin(Math.PI * Math.min(1, op * 1.4)) * L; g.moveTo(x, y); g.lineTo(x + sw, y + L); }
                    g.stroke();
                }
                g.restore();
            }
            g.globalCompositeOperation = 'lighter'; // la luce di scena sul telo chiuso e le luci di ribalta
            const sl = (1 - op) * (1 - gone);
            if (sl > .01) {
                const R = Math.min(W, H) * .6, gr = g.createRadialGradient(W / 2, H * .58, 0, W / 2, H * .58, R); gr.addColorStop(0, `rgba(255,196,150,${.16 * sl})`); gr.addColorStop(1, 'rgba(255,196,150,0)');
                g.fillStyle = gr; g.fillRect(0, 0, W, H);
                const fl = g.createLinearGradient(0, H, 0, H * .78); fl.addColorStop(0, `rgba(255,190,120,${.14 * sl})`); fl.addColorStop(1, 'rgba(255,190,120,0)');
                g.fillStyle = fl; g.fillRect(0, H * .78, W, H * .22);
            }
            g.globalCompositeOperation = 'source-over';
            // la mantovana: velluto a festoni, l'ombra sotto, il gallone e una nappa a ogni attacco; sale via per ultima
            const vh = Math.max(60, H * .13), vy = -ss(1.35, 1.95, t) * (vh + 50 * k), nS = Math.max(3, Math.round(W / (240 * k))), sw2 = W / nS, dip = vh * .32;
            g.save(); g.translate(0, vy);
            const edge = (m) => { m ? g.moveTo(W + 2, vh - dip) : g.lineTo(W + 2, vh - dip); for (let i = nS - 1; i >= 0; i--) g.quadraticCurveTo((i + .5) * sw2, vh + dip, i * sw2, vh - dip); };
            g.save(); // l'ombra sotto i festoni
            g.shadowColor = 'rgba(0,0,0,.55)'; g.shadowBlur = 18 * k; g.shadowOffsetY = 8 * k; g.fillStyle = 'rgba(0,0,0,.01)';
            g.beginPath(); g.moveTo(-2, -2); g.lineTo(W + 2, -2); edge(); g.lineTo(-2, vh - dip); g.closePath(); g.fill(); g.restore();
            g.beginPath(); g.moveTo(-2, -2); g.lineTo(W + 2, -2); edge(); g.lineTo(-2, vh - dip); g.closePath();
            g.save(); g.clip();
            g.fillStyle = '#3a0812'; g.fillRect(0, 0, W, vh + dip);
            for (let i = 0; i < nS; i++) for (let q = 0; q < 5; q++) { // i festoni: bande curve di velluto, dall'alto in giu' sempre piu' profonde
                const x0 = i * sw2, x1 = x0 + sw2, u = q / 4, yy = vh * (.05 + u * .62), cy = yy + 2 * dip * (.35 + u * .65), bw = vh * .2;
                const band = (off, col, w) => { g.strokeStyle = col; g.lineWidth = w; g.beginPath(); g.moveTo(x0 - 2, yy + off); g.quadraticCurveTo((x0 + x1) / 2, cy + off, x1 + 2, yy + off); g.stroke(); };
                band(0, '#5a0f1e', bw); band(-bw * .18, '#8e2236', bw * .4); band(-bw * .26, 'rgba(255,140,150,.22)', bw * .1); band(bw * .42, 'rgba(14,0,4,.55)', bw * .22);
            }
            const vs = g.createLinearGradient(0, 0, 0, vh * .5); vs.addColorStop(0, 'rgba(0,0,0,.45)'); vs.addColorStop(1, 'rgba(0,0,0,0)'); g.fillStyle = vs; g.fillRect(0, 0, W, vh * .5);
            g.restore();
            g.beginPath(); edge(true); g.strokeStyle = '#7a5418'; g.lineWidth = 6 * k; g.stroke(); g.strokeStyle = '#e2b95e'; g.lineWidth = 2.4 * k; g.stroke();
            for (let i = 0; i <= nS; i++) { // le nappe
                const x = i * sw2, y = vh - dip, a = Math.sin(t * 3 + i * 1.7) * .1 * (1 - op * .5) + Math.sin(Math.PI * Math.min(1, op * 1.4)) * .12;
                g.save(); g.translate(x, y); g.rotate(a);
                const tg = g.createLinearGradient(-6 * k, 0, 6 * k, 0); tg.addColorStop(0, '#8a6420'); tg.addColorStop(.45, '#f0cf7e'); tg.addColorStop(1, '#7a5418');
                g.strokeStyle = '#b8862f'; g.lineWidth = 1.4 * k; g.beginPath(); g.moveTo(0, 0); g.lineTo(0, 10 * k); g.stroke();
                g.fillStyle = tg; g.beginPath(); g.arc(0, 13 * k, 4 * k, 0, Math.PI * 2); g.fill();
                g.beginPath(); g.moveTo(-3 * k, 16 * k); g.lineTo(3 * k, 16 * k); g.lineTo(6 * k, 34 * k); g.lineTo(-6 * k, 34 * k); g.closePath(); g.fill();
                g.strokeStyle = 'rgba(90,60,14,.6)'; g.lineWidth = .8 * k; g.beginPath(); for (let f = -4; f <= 4; f += 2) { g.moveTo(f * .5 * k, 17 * k); g.lineTo(f * 1.3 * k, 34 * k); } g.stroke();
                g.restore();
            }
            g.restore();
        },
        // Tesoro del Godo (R10): le monete escono a fiotti dalla foto, girano in aria mostrando il bordo, cadono, rimbalzano
        // due volte sotto la card e si fermano ammucchiate li' (mai sul nome); il lampo d'oro; i luccichii sul mucchio.
        oro(g, t, G) {
            const P = G.tg; if (!P || !COIN.complete || !COIN.naturalWidth) return;
            const TAU = Math.PI * 2, sm = (a, b, x) => { const k = Math.min(1, Math.max(0, (x - a) / (b - a))); return k * k * (3 - 2 * k); };
            const out = 1 - sm(2.15, 2.6, t);
            const coin = (x, y, s, spin, a) => {
                const c = Math.cos(spin), w = Math.max(.08, Math.abs(c)), th = s * .1 * Math.abs(Math.sin(spin));
                g.save(); g.translate(x, y); g.globalAlpha = a;
                g.fillStyle = '#8a6418'; g.beginPath(); g.ellipse(th * .6, 0, s / 2 * w + th * .6, s / 2, 0, 0, TAU); g.fill();
                g.scale(w, 1); g.drawImage(COIN, -s / 2, -s / 2, s, s); g.restore();
            };
            for (const C of P.coins) {
                const tt = t - C.t0; if (tt <= 0) continue;
                let x, y, spin, flat = 0;
                if (tt < C.t1) { x = C.x0 + C.vx * tt; y = C.y0 + C.vy * tt + .5 * P.g * tt * tt; spin = C.sp + C.vs * tt; } // in volo
                else if (tt < C.t1 + C.b1) { const u = tt - C.t1; x = C.x0 + C.vx * C.t1 + C.vx * .35 * u; y = C.yf - (C.vb * u - .5 * P.g * u * u); spin = C.sp + C.vs * C.t1 + C.vs * .4 * u; } // il rimbalzo
                else { const u = Math.min(1, (tt - C.t1 - C.b1) / .25); x = C.xr; y = C.yf; spin = Math.PI / 2 * (1 - u); flat = u; } // si posa
                if (flat > 0) { // distesa sul mucchio: un'ellisse in prospettiva con lo spessore
                    const s = C.s, sq = 1 - flat * .64;
                    g.save(); g.globalAlpha = out; g.fillStyle = '#7a5614'; g.beginPath(); g.ellipse(x, y + s * .06 * flat, s / 2, s / 2 * sq, 0, 0, TAU); g.fill();
                    g.translate(x, y); g.scale(1, sq); g.drawImage(COIN, -s / 2, -s / 2, s, s); g.restore();
                } else coin(x, y, C.s, spin, out);
            }
            // il lampo d'oro dalla foto quando la card si scopre
            const fl = sm(.85, .98, t) * (1 - sm(.98, 1.5, t));
            if (fl > 0) { g.globalCompositeOperation = 'lighter'; g.globalAlpha = fl * .8; const z = G.ar * 5; g.drawImage(P.glow, G.cx - z / 2, G.cy - z / 2, z, z); g.globalCompositeOperation = 'source-over'; }
            // i luccichii sul mucchio
            if (t > 1.2) {
                g.globalCompositeOperation = 'lighter';
                P.glints.forEach(([x, y], i) => { const k = Math.sin(t * 6 + i * 1.7); if (k > .8) { g.globalAlpha = (k - .8) * 5 * out; const z = 12 * Math.max(.8, G.k); g.drawImage(P.glow, x - z / 2, y - z / 2, z, z); } });
                g.globalCompositeOperation = 'source-over';
            }
            g.globalAlpha = 1;
        },
        // Fulmine (R10): il temporale. Il buio e le nuvole basse che lampeggiano da dentro; il canale guida scende a scatti,
        // sottile, con i rami; quando tocca la foto parte la scarica di ritorno: il canale accecante, il lampo bianco su tutta
        // la pagina e la card che compare li'; due riaccensioni sullo stesso canale, le scintille dalla foto, gli archi
        // elettrici che corrono sul bordo, l'immagine del canale che resta negli occhi e sfuma. Regia: E.fulmine (G.fu).
        fulmine(g, t, G) {
            const P = G.fu; if (!P) return;
            const W = G.W, H = G.H, k = Math.max(.7, G.k), T0 = .46;
            const b = pulseE(t, T0, 1, .07) + pulseE(t, T0 + .13, .7, .05) + pulseE(t, T0 + .24, .45, .05);
            const pre = pulseE(t, .1, .5, .04) + pulseE(t, .19, .35, .035) + pulseE(t, .33, .6, .04);
            const cx = -P.cw * .05 - t * 14 * k;
            const veil = .93 * (1 - ss(T0 + .2, T0 + .6, t)) * Math.max(0, 1 - Math.min(1, b * 1.3));
            if (veil > 0) { // il buio e le nuvole
                g.globalAlpha = veil; g.fillStyle = '#04050a'; g.fillRect(0, 0, W, H);
                g.globalAlpha = Math.min(1, veil * 1.08); g.drawImage(P.cloud, cx, 0, P.cw, P.ch);
            }
            g.globalCompositeOperation = 'lighter';
            const inner = Math.min(1, pre + b * .8);
            if (inner > .01 && veil > .02 && t < T0) { // le nuvole accese da dentro
                g.globalAlpha = inner * veil; g.drawImage(P.cloudLit, cx, 0, P.cw, P.ch);
                const z = W * .35; g.globalAlpha = inner * .5 * veil; g.drawImage(P.glow, P.x0 - z, P.ch * .35 - z, z * 2, z * 2);
            }
            g.lineCap = 'round'; g.lineJoin = 'round';
            const line = (pts, n) => { g.beginPath(); g.moveTo(pts[0][0], pts[0][1]); for (let i = 1; i < n; i++) g.lineTo(pts[i][0], pts[i][1]); };
            const tree = (p, w, col, withBr) => {
                g.strokeStyle = col; g.lineWidth = w; line(P.main, Math.max(2, Math.ceil(P.main.length * p))); g.stroke();
                if (withBr) for (const B of P.br) { const q = Math.min(1, (p - B.s) / .22); if (q <= 0) continue; g.lineWidth = w * B.w; line(B.pts, Math.max(2, Math.ceil(B.pts.length * q))); g.stroke(); }
            };
            if (t > .2 && t < T0) { // il canale guida: scende a scatti, tenue e tremolante
                const p = Math.floor(Math.min(1, (t - .2) / (T0 - .22)) * 11) / 11;
                if (p > 0) { g.globalAlpha = .55 + .45 * Math.sin(t * 90); tree(p, 1.2 * k, 'rgba(190,215,255,.5)', true); }
            }
            if (b > .01) { // la scarica di ritorno: il lampo sulla pagina, poi il canale a strati, l'impatto sulla foto
                g.globalAlpha = Math.min(.5, b * .5); g.fillStyle = '#dfe9ff'; g.fillRect(0, 0, W, H);
                g.globalAlpha = Math.min(1, b); tree(1, 22 * k, 'rgba(110,150,255,.1)', true); tree(1, 9 * k, 'rgba(160,200,255,.3)', true); tree(1, 2.6 * k, '#ffffff', true);
                const z = G.ar * 1.5; g.drawImage(P.glow, P.tx - z, P.ty - z, z * 2, z * 2);
            }
            const ai = ss(T0, T0 + .03, t) * (1 - ss(T0 + .3, T0 + .95, t)) * .5; // l'immagine che resta negli occhi
            if (ai > .01) { g.globalAlpha = ai; tree(1, 3 * k, 'rgba(205,218,240,.8)', false); }
            for (const s of P.sparks) { // le scintille dalla foto
                const tt = t - T0 - s.d; if (tt <= 0 || tt > s.life) continue;
                const x = P.tx + s.vx * tt, y = P.ty + s.vy * tt + 700 * G.k * tt * tt, vy = s.vy + 1400 * G.k * tt;
                g.globalAlpha = 1 - tt / s.life; g.strokeStyle = s.c; g.lineWidth = s.w;
                g.beginPath(); g.moveTo(x, y); g.lineTo(x - s.vx * .025, y - vy * .025); g.stroke();
            }
            const ar = (1 - ss(T0 + .45, T0 + .85, t)) * ss(T0, T0 + .02, t);
            if (ar > 0) { // gli archi che corrono sul bordo della foto (cambiano 26 volte al secondo)
                const rr = rngOf(Math.floor(t * 26) + 7);
                for (let i = 0; i < 4; i++) {
                    const a0 = rr() * Math.PI * 2, span = .4 + rr() * .8, n = 9; g.beginPath();
                    for (let j = 0; j <= n; j++) { const a = a0 + span * j / n, rad = G.ar * 1.03 + (j % n ? (rr() - .5) * 7 * k : 0), x = G.cx + Math.cos(a) * rad, y = G.cy + Math.sin(a) * rad; j ? g.lineTo(x, y) : g.moveTo(x, y); }
                    g.globalAlpha = ar * (.5 + rr() * .5); g.strokeStyle = 'rgba(150,200,255,.5)'; g.lineWidth = 4 * k; g.stroke(); g.strokeStyle = '#f2f8ff'; g.lineWidth = 1.2 * k; g.stroke();
                }
            }
            g.globalAlpha = 1; g.globalCompositeOperation = 'source-over';
        },
        // Abisso Cosmico (R10): il salto. Le stelle si allungano in scie verso di te dal punto della foto, sempre piu'
        // veloci; il portale si apre sulla foto (un disco di luce che gira, il bordo bianco-acqua), lampo, la card esce
        // dal centro mentre il disco si allarga e svanisce; le scie rallentano e restano poche luci. Regia: E.portale (G.ab).
        portale(g, t, G) {
            const P = G.ab; if (!P) return;
            const TAU = Math.PI * 2, sm = (a, b, x) => { const k = Math.min(1, Math.max(0, (x - a) / (b - a))); return k * k * (3 - 2 * k); };
            const r = rngOf(9), maxR = Math.hypot(G.W, G.H) * .6;
            // la "strada" percorsa: la velocita' sale fino a 1,15 s e poi cala (z = quanto ci siamo avvicinati)
            const z = (tt) => { const a = Math.min(tt, 1.15), b = Math.max(0, tt - 1.15); return .15 * a + 1.9 * a * a * a + 1.1 * (1 - Math.exp(-2.5 * b)); };
            const zt = z(t), zp = z(Math.max(0, t - .07)), out = 1 - sm(2.05, 2.5, t);
            // 1. le scie
            g.globalCompositeOperation = 'lighter'; g.lineCap = 'round';
            for (let i = 0; i < 190; i++) {
                const a = r() * TAU, r0 = (.03 + r() * .5) * maxR, c = r(), w = .6 + r() * 1.2, born = r() * .25;
                if (t < born) continue;
                const rr = r0 * Math.exp(zt * 1.25), rp = r0 * Math.exp(zp * 1.25);
                if (rp > maxR * 1.2) continue;
                const x = G.cx + Math.cos(a) * rr, y = G.cy + Math.sin(a) * rr, xp = G.cx + Math.cos(a) * rp, yp = G.cy + Math.sin(a) * rp;
                const al = sm(born, born + .2, t) * out * Math.min(1, rr / (maxR * .08));
                g.strokeStyle = c < .7 ? `rgba(234,255,251,${al})` : `rgba(63,224,197,${al})`; g.lineWidth = w * (1 + Math.min(2, rr / maxR * 2));
                g.beginPath(); g.moveTo(xp, yp); g.lineTo(x, y); g.stroke();
            }
            // 2. il punto verso cui si corre (dove c'e' la foto)
            const pt = sm(.1, .5, t) * (1 - sm(.95, 1.25, t));
            if (pt > 0) { const zz = G.ar * (.6 + t); g.globalAlpha = pt; g.drawImage(P.glow, G.cx - zz, G.cy - zz, zz * 2, zz * 2); g.globalAlpha = 1; }
            // 3. il portale: il disco che gira, si apre sulla foto e poi si allarga oltre la pagina svanendo
            const open = sm(.95, 1.35, t), wide = sm(1.35, 2.3, t), dk = open * (1 - sm(1.8, 2.35, t));
            if (dk > 0) {
                const R = G.ar * (1.35 * open) + wide * maxR * 1.2, rot = t * 2.2;
                g.save(); g.translate(G.cx, G.cy); g.rotate(rot);
                for (let i = 0; i < 70; i++) { // i filamenti del disco: archi di raggio e lunghezza diversi
                    const rr = R * (.72 + r() * .55), a0 = r() * TAU, len = .4 + r() * 1.2, al = (.15 + r() * .35) * dk;
                    g.strokeStyle = r() < .6 ? `rgba(63,224,197,${al})` : `rgba(234,255,251,${al})`; g.lineWidth = (.8 + r() * 2.4) * Math.max(.8, G.k);
                    g.beginPath(); g.arc(0, 0, rr, a0, a0 + len); g.stroke();
                }
                g.restore();
                g.globalAlpha = dk; g.strokeStyle = '#eafffb'; g.lineWidth = Math.max(1.5, G.ar * .06); g.beginPath(); g.arc(G.cx, G.cy, R, 0, TAU); g.stroke();
                g.globalAlpha = dk * .5; g.lineWidth = Math.max(4, G.ar * .2); g.strokeStyle = '#3fe0c5'; g.stroke();
                g.globalAlpha = 1;
            }
            // 4. il lampo all'apertura
            const fl = sm(1.25, 1.36, t) * (1 - sm(1.36, 1.7, t));
            if (fl > 0) { const zz = G.ar * 4.5; g.globalAlpha = fl; g.drawImage(P.glow, G.cx - zz, G.cy - zz, zz * 2, zz * 2); g.globalAlpha = 1; }
            // 5. le luci che restano e girano piano verso fuori
            for (let i = 0; i < 46; i++) {
                const a0 = r() * TAU, v = (30 + r() * 90) * G.k, t0 = 1.35 + r() * .3, life = .8 + r() * .7, tt = t - t0;
                if (tt <= 0 || tt > life) continue;
                const a = a0 + tt * 1.4, rr = G.ar * 1.3 + v * tt, al = Math.sin(tt / life * Math.PI) * .9;
                g.fillStyle = `rgba(234,255,251,${al})`; g.beginPath(); g.arc(G.cx + Math.cos(a) * rr, G.cy + Math.sin(a) * rr, 1.3, 0, TAU); g.fill();
            }
        },
        // Cyber 2099 (R10): l'avvio. Il tubo che si accende (la riga che si apre al centro), il testo di avvio che scorre
        // con la barra di caricamento, il fil di ferro della card che si disegna (bordo, cerchio della foto, righe del
        // nome), la riga di scansione che riempie la card con lo scarto rosso e lime, il cursore che lampeggia.
        avvio(g, t, G) {
            const P = G.cy99; if (!P) return;
            const sm = (a, b, x) => { const k = Math.min(1, Math.max(0, (x - a) / (b - a))); return k * k * (3 - 2 * k); };
            const L = G.kx - G.cw / 2, T = G.ky - G.ch / 2;
            // 1. il tubo che si accende: una riga sottile che si allarga al centro, poi si apre in verticale e sparisce
            const on = sm(0, .12, t), open = sm(.12, .3, t), gone = sm(.26, .42, t);
            if (gone < 1) {
                const w = G.W * on, h = Math.max(2, G.H * open * .9);
                g.globalCompositeOperation = 'lighter'; // un bagliore tenue dentro, i due bordi netti che si allontanano
                g.globalAlpha = (1 - gone) * (.1 + .3 * (1 - open)); g.fillStyle = '#c8ff2e'; g.fillRect(G.W / 2 - w / 2, G.H / 2 - h / 2, w, h);
                g.globalAlpha = (1 - gone) * .95; g.fillStyle = '#f2ffd2'; g.fillRect(G.W / 2 - w / 2, G.H / 2 - h / 2 - 1, w, 2); g.fillRect(G.W / 2 - w / 2, G.H / 2 + h / 2 - 1, w, 2);
            }
            // 2. il testo di avvio, a macchina, con la barra
            const tv = 1 - sm(1.45, 1.75, t);
            if (t > .32 && tv > 0) {
                g.globalCompositeOperation = 'source-over';
                const fs = Math.max(11, Math.min(16, G.W / 70)), x0 = Math.max(16, G.W * .06), y0 = Math.max(28, G.H * .12);
                g.font = `600 ${fs}px "JetBrains Mono", Consolas, monospace`; g.textAlign = 'left';
                P.lines.forEach((ln, i) => {
                    const t0 = .34 + i * .11, n = Math.floor(Math.max(0, Math.min(1, (t - t0) / .1)) * ln.length);
                    if (n <= 0) return;
                    g.globalAlpha = tv * (i === P.lines.length - 1 ? 1 : .8); g.fillStyle = ln.startsWith('!') ? '#ff2d55' : '#c8ff2e';
                    g.fillText(ln.slice(0, n), x0, y0 + i * fs * 1.6);
                });
                const by = y0 + P.lines.length * fs * 1.6 + fs * .6, bw = Math.min(320, G.W * .4), prog = sm(.5, 1.2, t);
                g.globalAlpha = tv * .9; g.strokeStyle = '#c8ff2e'; g.lineWidth = 1; g.strokeRect(x0 + .5, by + .5, bw, fs * .8);
                g.fillStyle = '#c8ff2e'; for (let k = 0; k < Math.floor(prog * 24); k++) g.fillRect(x0 + 3 + k * (bw - 4) / 24, by + 3, (bw - 4) / 24 - 2, fs * .8 - 5);
                if (Math.floor(t * 4) % 2 === 0) { g.fillRect(x0 + bw + 8, by, fs * .55, fs * .8); }
            }
            // 3. il fil di ferro della card: bordo, cerchio della foto, le righe del nome e del titolo
            const wf = sm(.85, 1.35, t), wv = 1 - sm(1.75, 2.1, t);
            if (wf > 0 && wv > 0) {
                g.globalCompositeOperation = 'lighter'; g.globalAlpha = wv; g.strokeStyle = '#c8ff2e'; g.lineWidth = 1.2;
                const per = 2 * (G.cw + G.ch);
                g.setLineDash([per * wf, per]); g.strokeRect(L + .5, T + .5, G.cw - 1, G.ch - 1); g.setLineDash([]);
                g.beginPath(); g.arc(G.cx, G.cy, G.ar, -Math.PI / 2, -Math.PI / 2 + Math.PI * 2 * sm(.95, 1.4, t)); g.stroke();
                const lw = G.cw * .46 * sm(1.1, 1.45, t);
                g.fillStyle = '#c8ff2e'; g.globalAlpha = wv * .7;
                g.fillRect(G.cx - lw / 2, G.cy + G.ar * 1.45, lw, 2); g.fillRect(G.cx - lw * .3, G.cy + G.ar * 1.9, lw * .6, 2);
                // le tacche negli angoli
                g.globalAlpha = wv; const k = Math.min(18, G.cw * .08);
                [[L, T, 1, 1], [L + G.cw, T, -1, 1], [L, T + G.ch, 1, -1], [L + G.cw, T + G.ch, -1, -1]].forEach(([x, y, sx, sy]) => { g.fillRect(x - (sx < 0 ? 2 : 0), y - (sy < 0 ? k : 0), 2, k); g.fillRect(x - (sx < 0 ? k : 0), y - (sy < 0 ? 2 : 0), k, 2); });
            }
            // 4. la riga di scansione che riempie la card, con lo scarto rosso e lime
            const sc = sm(1.35, 1.95, t);
            if (sc > 0 && sc < 1) {
                const y = T + G.ch * sc;
                g.globalCompositeOperation = 'lighter'; g.globalAlpha = .9; g.fillStyle = '#f2ffd2'; g.fillRect(L - 6, y - 1, G.cw + 12, 2);
                g.globalAlpha = .35; g.fillStyle = '#c8ff2e'; g.fillRect(L - 6, y - 7, G.cw + 12, 6);
                g.globalAlpha = .3; g.fillStyle = '#ff2d55'; g.fillRect(L - 4 + Math.sin(t * 60) * 3, y + 1, G.cw + 8, 5);
            }
            g.globalAlpha = 1; g.globalCompositeOperation = 'source-over';
        },
        // Gelo Artico (R10): il vetro che gela dai bordi a rami, la card che si congela sotto, le crepe che partono dalla
        // foto, il ghiaccio che si spezza in schegge (ognuna con la sua brina, il filo di luce sul bordo e il riflesso) che
        // volano via e cadono, lo sbuffo di neve. La regia e' in E.cristallo (G.ge).
        cristallo(g, t, G) {
            const P = G.ge; if (!P) return;
            const TAU = Math.PI * 2, sm = (a, b, x) => { const k = Math.min(1, Math.max(0, (x - a) / (b - a))); return k * k * (3 - 2 * k); };
            const shatter = 1.32, maxR = Math.hypot(G.W, G.H);
            if (t < shatter) {
                // 1. la brina che cresce dai bordi: la lastra intera, scoperta da fuori verso dentro
                const grow = sm(0, .8, t); // copre tutto entro 0,8 s: niente buco scuro in mezzo troppo a lungo
                g.save(); g.globalAlpha = 1; g.drawImage(P.tex, 0, 0, G.W, G.H);
                g.globalCompositeOperation = 'destination-in';
                const rr = maxR * (1 - grow) * .6, mk = g.createRadialGradient(G.cx, G.cy, rr, G.cx, G.cy, rr + maxR * .12);
                mk.addColorStop(0, 'rgba(0,0,0,0)'); mk.addColorStop(1, 'rgba(0,0,0,1)'); g.fillStyle = mk; g.fillRect(0, 0, G.W, G.H);
                g.restore();
                // 2. le crepe: dalla foto verso fuori, a scatti di luce
                const ck = sm(1.02, 1.3, t);
                if (ck > 0) {
                    g.globalCompositeOperation = 'lighter'; g.lineJoin = 'round';
                    for (const ray of P.rays) {
                        const n = Math.max(1, Math.round(ray.length * ck));
                        g.beginPath(); for (let i = 0; i < n; i++) { const [x, y] = ray[i]; if (i) g.lineTo(x, y); else g.moveTo(x, y); }
                        g.strokeStyle = 'rgba(143,220,255,.5)'; g.lineWidth = 4; g.stroke();
                        g.strokeStyle = 'rgba(255,255,255,.95)'; g.lineWidth = 1.3; g.stroke();
                    }
                    g.globalCompositeOperation = 'source-over';
                }
                return;
            }
            // 3. le schegge: ognuna porta la sua brina, vola via dal centro girando e cade
            const tt = t - shatter, out = 1 - sm(.45, .95, tt);
            if (out > 0) {
                for (const S of P.shards) {
                    const dx = S.vx * tt, dy = S.vy * tt + 900 * G.k * tt * tt, rot = S.vr * tt;
                    g.save(); g.globalAlpha = out;
                    g.translate(S.cx + dx, S.cy + dy); g.rotate(rot); g.translate(-S.cx, -S.cy);
                    g.beginPath(); S.poly.forEach(([x, y], i) => (i ? g.lineTo(x, y) : g.moveTo(x, y))); g.closePath();
                    g.save(); g.clip(); g.drawImage(P.tex, 0, 0, G.W, G.H);
                    const sh = g.createLinearGradient(S.cx - 60, S.cy - 60, S.cx + 60, S.cy + 60); // il riflesso che gira con la scheggia
                    const q = .5 + .5 * Math.sin(rot * 3 + S.cx);
                    sh.addColorStop(0, 'rgba(255,255,255,0)'); sh.addColorStop(.5, `rgba(255,255,255,${.35 * q})`); sh.addColorStop(1, 'rgba(255,255,255,0)');
                    g.fillStyle = sh; g.fillRect(S.cx - 200, S.cy - 200, 400, 400);
                    g.restore();
                    g.strokeStyle = 'rgba(255,255,255,.85)'; g.lineWidth = 1.2; g.stroke(); // il filo di luce sul bordo
                    g.strokeStyle = 'rgba(143,220,255,.5)'; g.lineWidth = 3; g.globalCompositeOperation = 'lighter'; g.stroke();
                    g.restore();
                }
            }
            // 4. lo sbuffo di neve dalla foto, poi i fiocchi che scendono
            const r = rngOf(61);
            g.globalCompositeOperation = 'lighter';
            for (let i = 0; i < 130; i++) {
                const a = r() * TAU, v = (80 + r() * 280) * G.k, life = .9 + r() * .9, s = 1 + r() * 2.4, t0 = r() * .12, k = tt - t0;
                if (k <= 0 || k > life) continue;
                const dr = (1 - Math.exp(-3 * k)) / 3, x = G.cx + Math.cos(a) * v * dr + Math.sin(k * 2 + i) * 10, y = G.cy + Math.sin(a) * v * dr + 40 * G.k * k * k;
                g.globalAlpha = (1 - k / life) * .9; g.fillStyle = '#ffffff'; g.beginPath(); g.arc(x, y, s, 0, TAU); g.fill();
            }
            g.globalAlpha = 1; g.globalCompositeOperation = 'source-over';
        },
        // Eclissi (R10): tutto il cielo dell'eclissi sopra la foto, al tempo t (la regia e' in E.eclissi, G.ecl).
        // Il Sole con il morso della Luna, l'alone che si stringe con la falce, le stelle e Venere quando fa buio,
        // le perle di Baily fra le montagne della Luna, la corona che si apre, le protuberanze, il primo raggio
        // e la luce che torna e invade la pagina.
        eclissi(g, t, G) {
            const P = G.ecl; if (!P) return;
            const { R, sx, sy, ux, uy } = P, TAU = Math.PI * 2, Rm = R * 1.022;
            const sm = (a, b, x) => { const k = Math.min(1, Math.max(0, (x - a) / (b - a))); return k * k * (3 - 2 * k); };
            const s = eclMoonS(t), mx = sx + ux * s * R, my = sy + uy * s * R;
            const v = 1 - eclCovered(R, Rm, Math.abs(s) * R); // quanta luce del Sole resta
            const sunIn = sm(0, .2, t) * (1 - sm(1.98, 2.16, t)), dark = sm(.62, 1.15, t) * (1 - sm(1.98, 2.42, t)), out = 1 - sm(2, 2.46, t);
            // le perle: il bordo del Sole fuori dal profilo frastagliato della Luna
            let best = 0, bx = sx, by = sy; const beads = [];
            if (v > 0 && v < .2) {
                for (let a = 0; a < TAU; a += .021) {
                    const px = sx + Math.cos(a) * R, py = sy + Math.sin(a) * R, b = Math.atan2(py - my, px - mx);
                    const ex = Math.hypot(px - mx, py - my) - R * (1.022 + .012 * EC_NE(b));
                    if (ex > 0) { beads.push([px, py, ex / R]); if (ex > best) { best = ex; bx = px; by = py; } }
                }
            }
            const f = Math.min(1, best / (R * .02)) * (1 - sm(.05, .14, v)); // il lampo solo quando la falce e' un filo
            // 1. le stelle e Venere, quando fa buio
            if (dark > 0) {
                const r = rngOf(29);
                g.globalCompositeOperation = 'lighter';
                for (let i = 0; i < 80; i++) {
                    const x = r() * G.W, y = r() * G.H, z = .9 + r() * 1.8, ph = r() * TAU, w = 2 + r() * 3, d0 = .62 + r() * .3;
                    if (Math.hypot(x - sx, y - sy) < R * 2.6) continue;
                    g.fillStyle = `rgba(255,${236 + Math.round(r() * 19)},${214 + Math.round(r() * 41)},${(.35 + .5 * r()) * sm(d0, d0 + .25, t) * dark * (.7 + .3 * Math.sin(t * w + ph))})`;
                    g.beginPath(); g.arc(x, y, z / 2, 0, TAU); g.fill();
                }
                const vx = sx - R * 4.8, vy = sy - R * 1.5;
                g.globalAlpha = .6 * dark; g.drawImage(P.glow, vx - 6, vy - 6, 12, 12); g.globalAlpha = .9 * dark; g.fillStyle = '#fff4e2'; g.beginPath(); g.arc(vx, vy, 1.6, 0, TAU); g.fill(); g.globalAlpha = 1;
            }
            // 2. la corona: si apre quando la luce sparisce e se ne va quando torna
            const cor = (1 - sm(.004, .04, v)) * out * (1 - f * .6);
            if (cor > 0) {
                const open = sm(1.12, 1.5, t), E = P.corA.width / P.dpr, sc = .72 + .28 * (1 - Math.pow(1 - open, 3));
                g.globalCompositeOperation = 'lighter';
                [[P.corA, 1, t * .018], [P.corB, .55, -t * .012]].forEach(([cv, a, rot]) => {
                    g.save(); g.translate(sx, sy); g.rotate(rot); g.scale(sc, sc); g.globalAlpha = cor * a * (.35 + .65 * open); g.drawImage(cv, -E / 2, -E / 2, E, E); g.restore();
                });
                // all'apertura un anello piu' chiaro che si allarga e sparisce
                const ring = sm(1.15, 1.25, t) * (1 - sm(1.25, 1.6, t));
                if (ring > 0) { const z = R * (2.2 + open * 1.6); g.globalAlpha = ring * .5; g.drawImage(P.glow, sx - z, sy - z, z * 2, z * 2); }
            }
            // 3. il Sole (con il suo alone che si stringe insieme alla falce)
            if (v > 0 && out > 0) {
                g.globalCompositeOperation = 'lighter';
                const hz = R * (2.2 + 2.4 * v); g.globalAlpha = sunIn * out * (.2 + .55 * v); g.drawImage(P.glow, sx - hz, sy - hz, hz * 2, hz * 2);
                g.globalCompositeOperation = 'source-over'; g.globalAlpha = sunIn * out;
                const sd = g.createRadialGradient(sx, sy, 0, sx, sy, R);
                sd.addColorStop(0, '#fffaf0'); sd.addColorStop(.8, '#ffeccc'); sd.addColorStop(1, '#ffd79e');
                g.fillStyle = sd; g.beginPath(); g.arc(sx, sy, R, 0, TAU); g.fill();
            }
            // 4. il primo raggio dietro la Luna: bagliore e raggi (nove, diversi: niente stella a quattro punte)
            if (f > 0 && out > 0) {
                g.globalCompositeOperation = 'lighter';
                const z = R * (1.3 + f * 2.4); g.globalAlpha = f * .9 * out; g.drawImage(P.glow, bx - z, by - z, z * 2, z * 2);
                const rr = rngOf(5);
                g.save(); g.translate(bx, by); g.rotate(t * .25);
                for (let i = 0; i < 9; i++) {
                    const a = i / 9 * TAU + (rr() - .5) * .5, L = R * (1.1 + rr() * 2.4) * (.4 + .6 * f), w = 1 + rr() * 1.5;
                    const lg = g.createLinearGradient(0, 0, Math.cos(a) * L, Math.sin(a) * L);
                    lg.addColorStop(0, 'rgba(255,250,236,.9)'); lg.addColorStop(1, 'rgba(255,230,180,0)');
                    g.globalAlpha = f * out * (.35 + rr() * .4); g.strokeStyle = lg; g.lineWidth = w;
                    g.beginPath(); g.moveTo(0, 0); g.lineTo(Math.cos(a) * L, Math.sin(a) * L); g.stroke();
                }
                g.restore();
            }
            // 5. la Luna: davanti al Sole sempre, contro il cielo solo quando e' buio (di giorno non si vede)
            if (out > 0) {
                const moon = () => { g.beginPath(); for (let i = 0; i <= 200; i++) { const b = i / 200 * TAU, rm = R * (1.022 + .012 * EC_NE(b)); if (i) g.lineTo(mx + Math.cos(b) * rm, my + Math.sin(b) * rm); else g.moveTo(mx + Math.cos(b) * rm, my + Math.sin(b) * rm); } g.closePath(); };
                g.globalCompositeOperation = 'source-over'; g.fillStyle = '#040405';
                if (v > 0) { g.save(); g.beginPath(); g.arc(sx, sy, R + 1, 0, TAU); g.clip(); g.globalAlpha = sunIn * out; moon(); g.fill(); g.restore(); }
                g.globalAlpha = dark * out; moon(); g.fill();
                const es = g.createRadialGradient(mx - R * .3, my - R * .25, 0, mx, my, R);
                es.addColorStop(0, 'rgba(150,146,140,.07)'); es.addColorStop(1, 'rgba(150,146,140,0)');
                g.fillStyle = es; g.beginPath(); g.arc(mx, my, R, 0, TAU); g.fill();
            }
            // 6. le protuberanze in totalita' e la cromosfera rosa ai due contatti
            g.globalCompositeOperation = 'lighter';
            const pr = sm(1.14, 1.3, t) * (1 - sm(1.86, 2.02, t)) * out;
            if (pr > 0) { const Pz = P.prom.width / P.dpr; g.globalAlpha = pr * (.8 + .2 * Math.sin(t * 9)); g.drawImage(P.prom, sx - Pz / 2, sy - Pz / 2, Pz, Pz); }
            [[1.04, 1.3, Math.atan2(uy, ux)], [1.7, 1.96, Math.atan2(-uy, -ux)]].forEach(([a0, a1, dir]) => {
                const q = sm(a0, a0 + .06, t) * (1 - sm(a1 - .08, a1, t));
                if (q > 0) { g.globalAlpha = q * .75 * out; g.strokeStyle = 'rgba(255,110,132,1)'; g.lineWidth = Math.max(1, R * .035); g.beginPath(); g.arc(sx, sy, R * 1.006, dir - .85, dir + .85); g.stroke(); }
            });
            // 7. le perle e il cuore del primo raggio, sopra il bordo
            for (const [px, py, ex] of beads) { const z = 4 + ex * R * 14; g.globalAlpha = Math.min(1, ex * 120) * (1 - f * .4) * out; g.drawImage(P.glow, px - z / 2, py - z / 2, z, z); }
            if (f > 0) { const z = R * .32 * (1 + f); g.globalAlpha = f * out; g.drawImage(P.core, bx - z, by - z, z * 2, z * 2); }
            // 8. la luce che torna: dal punto del primo raggio si allarga sulla pagina e sfuma
            const fl = sm(1.94, 2.06, t) * (1 - sm(2.12, 2.62, t));
            if (fl > 0) {
                const z = R * (2 + sm(1.94, 2.62, t) * 16); g.globalAlpha = fl * .75;
                g.drawImage(P.glow, P.fx - z, P.fy - z, z * 2, z * 2);
            }
        },
        // Prisma (R10): la polvere di luce che sale nel fascio del proiettore e, quando il fascio arriva in cima,
        // il lampo che corre lungo il bordo alto della card e si sparpaglia in pochi punti di luce.
        rifrazione(g, t, G) {
            const P = G.holo; if (!P) return;
            const r = rngOf(17), cols = ['255,86,112', '255,214,110', '126,226,160', '92,204,255', '176,132,255', '244,241,234', '244,241,234', '244,241,234'];
            const ease = (k) => 1 - Math.pow(1 - k, 2.2);
            g.globalCompositeOperation = 'lighter';
            for (let i = 0; i < 70; i++) { // polvere nel fascio
                const t0 = .36 + r() * .95, life = .5 + r() * .4, u = r(), c = cols[Math.floor(r() * cols.length)], sz = 1.2 + r() * 1.4, top = r();
                const tt = t - t0; if (tt <= 0 || tt > life) continue;
                const k = ease(tt / life), xl = G.kx + (u - .5) * P.lensW, xc = P.L + u * (P.R - P.L);
                const x = xl + (xc - xl) * k, y = P.lensY + (P.T + (P.B - P.T) * (.15 + top * .85) - P.lensY) * k;
                g.fillStyle = `rgba(${c},${Math.sin(Math.min(1, tt / life) * Math.PI) * .85})`;
                g.fillRect(x - sz / 2, y - sz / 2, sz, sz);
            }
            const tf = t - 1.36; // il lampo sul bordo alto
            if (tf > 0 && tf < .55) {
                const q = 1 - tf / .55, w = (P.R - P.L) * (.55 + tf * 1.2);
                const lg = g.createLinearGradient(G.kx - w / 2, 0, G.kx + w / 2, 0);
                lg.addColorStop(0, 'rgba(255,255,255,0)'); lg.addColorStop(.5, `rgba(255,255,255,${.9 * q})`); lg.addColorStop(1, 'rgba(255,255,255,0)');
                g.fillStyle = lg; g.fillRect(G.kx - w / 2, P.T - 1, w, 2);
                for (let i = 0; i < 18; i++) {
                    const x0 = P.L + r() * (P.R - P.L), vx = (r() - .5) * 90 * G.k, vy = -(12 + r() * 40) * G.k, c = cols[Math.floor(r() * 5)], s = 1 + r() * 1.4;
                    g.fillStyle = `rgba(${c},${q * .9})`; g.fillRect(x0 + vx * tf - s / 2, P.T + vy * tf - s / 2, s, s);
                }
            }
        },
        // Oro Imperiale: pagliuzze d'oro che si allargano piano dalla foto.
        // Oro Imperiale (R10): l'alloro che cresce foglia dopo foglia attorno alla foto (i due rami dal fiocco in
        // basso fino alle punte), il lampo che lo percorre quando e' chiuso, le scaglie d'oro che saltano dal sigillo
        // e ricadono girando. La regia e' in E.proclama (G.au).
        proclama(g, t, G) {
            const P = G.au; if (!P) return;
            const TAU = Math.PI * 2, sm = (a, b, x) => { const k = Math.min(1, Math.max(0, (x - a) / (b - a))); return k * k * (3 - 2 * k); };
            const out = 1 - sm(2.15, 2.6, t);
            if (out > 0 && t > P.t0) {
                // i rami: crescono dal basso
                const grow = sm(P.t0, P.t0 + .6, t);
                g.lineCap = 'round'; g.globalAlpha = out;
                for (const B of P.branches) {
                    const a1 = B.a0 + B.dir * B.span * grow;
                    g.strokeStyle = '#5a3f10'; g.lineWidth = P.stem * 1.6; g.beginPath(); g.arc(G.cx, G.cy, P.R, B.a0, a1, B.dir < 0); g.stroke();
                    g.strokeStyle = '#d6a84f'; g.lineWidth = P.stem; g.beginPath(); g.arc(G.cx, G.cy, P.R, B.a0, a1, B.dir < 0); g.stroke();
                }
                // le foglie: ognuna spunta quando il ramo arriva da lei
                for (const L of P.leaves) {
                    const k = sm(L.t0, L.t0 + .2, t); if (k <= 0) continue;
                    const s = L.s * (1 - Math.pow(1 - k, 3));
                    g.save(); g.translate(L.x, L.y); g.rotate(L.a); g.scale(s, s); g.globalAlpha = out;
                    g.drawImage(L.dark ? P.leafD : P.leafL, 0, -5, 24, 10); g.restore();
                }
                for (const [x, y, t0] of P.berries) {
                    const k = sm(t0, t0 + .15, t); if (k <= 0) continue;
                    const rr = P.stem * 1.25 * k, bg = g.createRadialGradient(x - rr * .35, y - rr * .35, 0, x, y, rr);
                    bg.addColorStop(0, '#fff1c9'); bg.addColorStop(.6, '#d6a84f'); bg.addColorStop(1, '#7a5a20');
                    g.globalAlpha = out; g.fillStyle = bg; g.beginPath(); g.arc(x, y, rr, 0, TAU); g.fill();
                }
                // il fiocco rosso dove i rami si incrociano
                const bk = sm(P.t0, P.t0 + .25, t);
                if (bk > 0) { const z = P.bow.width / P.dpr * bk; g.globalAlpha = out; g.drawImage(P.bow, G.cx - z / 2, G.cy + P.R - z * .42, z, z); }
                // il lampo che percorre i rami appena chiusi, e le due punte che brillano
                const gl = sm(1.22, 1.55, t), q = Math.sin(gl * Math.PI);
                if (q > 0) {
                    g.globalCompositeOperation = 'lighter';
                    for (const B of P.branches) {
                        const a = B.a0 + B.dir * B.span * gl, x = G.cx + Math.cos(a) * P.R, y = G.cy + Math.sin(a) * P.R, z = G.ar * .7;
                        g.globalAlpha = q * out; g.drawImage(P.glow, x - z / 2, y - z / 2, z, z);
                    }
                    g.globalCompositeOperation = 'source-over';
                }
            }
            // le scaglie d'oro che saltano dal sigillo e ricadono
            const r = rngOf(41), tt0 = t - 1.64;
            if (tt0 > 0 && tt0 < 1.4) {
                const sx = G.cx, sy = G.cy + G.ar * 1.06;
                for (let i = 0; i < 44; i++) {
                    const a = -Math.PI / 2 + (r() - .5) * 2.6, v = (60 + r() * 150) * G.k, life = .8 + r() * .55, sz = (2.2 + r() * 3.2) * Math.max(.8, G.k), sp = (r() - .5) * 14, c = r();
                    const tt = tt0 - r() * .06; if (tt <= 0 || tt > life) continue;
                    const x = sx + Math.cos(a) * v * tt, y = sy + Math.sin(a) * v * tt + 260 * G.k * tt * tt;
                    g.save(); g.translate(x, y); g.rotate(sp * tt); g.scale(1, Math.cos(sp * tt * 1.3));
                    g.globalAlpha = Math.min(1, (life - tt) / .3);
                    g.fillStyle = c < .35 ? '#fff1c9' : c < .75 ? '#d6a84f' : '#a87c2c';
                    g.beginPath(); g.moveTo(-sz * .5, -sz * .3); g.lineTo(sz * .2, -sz * .55); g.lineTo(sz * .55, sz * .2); g.lineTo(-sz * .1, sz * .5); g.closePath(); g.fill();
                    g.restore();
                }
            }
        },
        // Caos Cremisi (R10): la crepa rovente che corre dalla foto ai bordi, le fibre che si tendono fra le due meta' e
        // si spezzano, le braci che escono dallo strappo e salgono girando, il fumo. La regia e' in E.lacerazione (G.cc).
        lacerazione(g, t, G) {
            const P = G.cc; if (!P) return;
            const TAU = Math.PI * 2, sm = (a, b, x) => { const k = Math.min(1, Math.max(0, (x - a) / (b - a))); return k * k * (3 - 2 * k); };
            // 1. la crepa: si accende dalla foto verso i bordi, sfarfalla, poi la prendono le due meta'
            const grow = sm(.1, .5, t), cr = (1 - sm(.58, .8, t)) * (t > .08 ? 1 : 0);
            if (cr > 0) {
                const lo = Math.max(0, Math.floor(P.ic - grow * P.pts.length)), hi = Math.min(P.pts.length - 1, Math.ceil(P.ic + grow * P.pts.length));
                const line = () => { g.beginPath(); for (let i = lo; i <= hi; i++) { const [x, y] = P.pts[i]; if (i > lo) g.lineTo(x, y); else g.moveTo(x, y); } };
                const fl = cr * (.8 + .2 * Math.sin(t * 40) * Math.sin(t * 17));
                g.globalCompositeOperation = 'lighter'; g.lineJoin = 'round'; g.lineCap = 'round';
                line(); g.strokeStyle = `rgba(227,18,47,${.45 * fl})`; g.lineWidth = 14 * G.k; g.stroke();
                line(); g.strokeStyle = `rgba(255,122,47,${.85 * fl})`; g.lineWidth = 4 * G.k; g.stroke();
                line(); g.strokeStyle = `rgba(255,240,210,${fl})`; g.lineWidth = 1.4; g.stroke();
                // scintille dove la crepa sta correndo
                for (const i of [lo, hi]) { const [x, y] = P.pts[i], z = 26 * G.k * fl; g.globalAlpha = grow < 1 ? fl : 0; g.drawImage(P.glow, x - z / 2, y - z / 2, z, z); }
                g.globalAlpha = 1;
            }
            // 2. le fibre fra le due meta': tese finche' reggono, poi si spezzano e pendono dai bordi
            const L = P.half(t, -1), Rr = P.half(t, 1);
            if (t > .52 && L.op > 0) {
                g.globalCompositeOperation = 'source-over'; g.lineCap = 'round';
                for (const F of P.fibers) {
                    const a = P.move(F.p, L), b = P.move(F.p, Rr), gap = Math.hypot(b[0] - a[0], b[1] - a[1]);
                    g.globalAlpha = L.op;
                    if (gap < F.snap) {
                        const mx = (a[0] + b[0]) / 2, my = (a[1] + b[1]) / 2 + gap * .15;
                        g.strokeStyle = 'rgba(70,24,22,.95)'; g.lineWidth = F.w; g.beginPath(); g.moveTo(a[0], a[1]); g.quadraticCurveTo(mx, my, b[0], b[1]); g.stroke();
                        g.globalCompositeOperation = 'lighter'; g.strokeStyle = 'rgba(255,110,50,.5)'; g.lineWidth = F.w * .5; g.stroke(); g.globalCompositeOperation = 'source-over';
                    } else {
                        const len = F.snap * .5 * Math.max(.25, 1 - (gap - F.snap) / 200);
                        for (const [p0, q] of [[a, b], [b, a]]) {
                            const dx = q[0] - p0[0], dy = q[1] - p0[1], d = Math.hypot(dx, dy) || 1, ex = p0[0] + dx / d * len * .7, ey = p0[1] + dy / d * len * .7 + len * .55;
                            g.strokeStyle = 'rgba(70,24,22,.95)'; g.lineWidth = F.w; g.beginPath(); g.moveTo(p0[0], p0[1]); g.quadraticCurveTo(p0[0] + dx / d * len * .5, p0[1] + dy / d * len * .5, ex, ey); g.stroke();
                            g.globalCompositeOperation = 'lighter'; g.fillStyle = 'rgba(255,150,70,.8)'; g.beginPath(); g.arc(ex, ey, F.w * .8, 0, TAU); g.fill(); g.globalCompositeOperation = 'source-over';
                        }
                    }
                }
                g.globalAlpha = 1;
            }
            // 3. il fumo dallo strappo: sale, si allarga, scuro con il fondo rosso
            const r = rngOf(53);
            for (let i = 0; i < 12; i++) {
                const [x0, y0] = P.pts[Math.floor(r() * P.pts.length)], t0 = .62 + r() * .5, life = 1.3 + r() * .7, tt = t - t0, z0 = (40 + r() * 50) * G.k, dr = (r() - .5) * 40;
                if (tt <= 0 || tt > life) continue;
                const u = tt / life, z = z0 * (1 + u * 1.6);
                g.globalCompositeOperation = 'source-over'; g.globalAlpha = Math.sin(u * Math.PI) * .75;
                g.drawImage(P.smoke, x0 + dr * u - z / 2, y0 - u * 160 * G.k - z / 2, z, z);
            }
            // 4. le braci: escono dallo strappo verso l'aperto, poi salgono in un'aria che gira e si spengono
            g.globalCompositeOperation = 'lighter';
            for (let i = 0; i < 140; i++) {
                const [x0, y0] = P.pts[Math.floor(r() * P.pts.length)], side = r() < .5 ? -1 : 1, t0 = .56 + r() * .45, life = .9 + r() * 1.1;
                const v = (60 + r() * 220) * G.k, a = Math.atan2(P.n[1] * side, P.n[0] * side) + (r() - .5) * 1.2, ph = r() * TAU, s = (1 + r() * 1.6) * Math.max(.8, G.k);
                const tt = t - t0; if (tt <= 0 || tt > life) continue;
                const drag = (1 - Math.exp(-2.2 * tt)) / 2.2; // la spinta iniziale si spegne, resta la salita
                const x = x0 + Math.cos(a) * v * drag + Math.sin(tt * 3 + ph) * 14 * G.k, y = y0 + Math.sin(a) * v * drag - 70 * G.k * tt * tt;
                const k = tt / life, c = ccTempE(k), fl = (1 - k * k) * (.7 + .3 * Math.sin(t * 23 + ph));
                g.globalAlpha = fl * .5; const z = s * 5; g.drawImage(P.glow, x - z / 2, y - z / 2, z, z);
                g.globalAlpha = fl; g.fillStyle = `rgb(${c[0]},${c[1]},${c[2]})`; g.beginPath(); g.arc(x, y, s * .6, 0, TAU); g.fill();
            }
            g.globalAlpha = 1;
        },
        // Sakura: una folata che entra da sinistra e gira attorno alla card su una spirale sola (niente salti),
        // un fiore che si apre attorno alla foto e si scioglie nella folata. Solo drawImage di sprite gia' pronti.
        hanami(g, t, G) {
            const P = hanamiPetals(), r = rngOf(53), n = G.small ? 96 : 170;
            const rx = Math.max(G.cw * .6, G.ar * 2.6), ry = Math.max(G.ch * .55, G.ar * 2.3);
            for (let i = 0; i < n; i++) {
                const delay = .16 + (i / n) * .62 + r() * .05, life = 1.5 + r() * .55, th0 = (r() - .5) * .55, rj = .86 + r() * .36;
                const sz = (11 + r() * 12) * Math.max(.8, Math.min(1.4, G.k)), rot0 = r() * 6.28, vr = (r() - .5) * 4.2, fs = 2.6 + r() * 3.4, k = Math.floor(r() * 6), drift = (r() - .5) * 60;
                const tt = t - delay; if (tt <= 0 || tt > life || (G.thin && i % G.thin)) continue;
                const u = tt / life, e = 1 - Math.pow(1 - Math.min(1, u * 1.55), 3);
                const th = Math.PI + th0 + u * 2.05 * Math.PI;
                const R = (2.7 - 1.7 * e) * rj + Math.max(0, u - .68) * 1.6;
                const x = G.kx + Math.cos(th) * rx * R + drift * u * u;
                const y = G.ky + Math.sin(th) * ry * R + 260 * G.k * Math.max(0, u - .6) ** 2;
                if (x < -sz || x > G.W + sz || y < -sz || y > G.H + sz) continue; // fuori dallo schermo: niente da disegnare
                g.save();
                g.globalAlpha = Math.min(1, u / .1) * Math.min(1, (1 - u) / .28);
                g.translate(x, y); g.rotate(rot0 + vr * tt + th * .3); g.scale(1, Math.cos(fs * tt + i * .7));
                g.drawImage(P[k], -sz / 2, -sz / 2, sz, sz);
                g.restore();
            }
            // Il fiore: cinque petali grandi che si aprono attorno alla foto (.32–.78 s), poi volano via (.9–1.5 s).
            // Due giri di petali: i cinque grandi e, appena dopo, cinque piu' piccoli sfalsati.
            [[.3, 1.7, 1.55, 0, 3], [.42, 1.18, 1.3, Math.PI / 5, 1]].forEach(([start, size, dist, off, k0], ring) => {
                const open = Math.min(1, Math.max(0, (t - start) / .5)), fly = Math.max(0, (t - .92 - ring * .08) / .62);
                if (open <= 0 || fly >= 1) return;
                const eo = 1 - Math.pow(1 - open, 4), ps = G.ar * size;
                for (let i = 0; i < 5; i++) {
                    const ang = -Math.PI / 2 + off + i * Math.PI * 2 / 5 + (1 - eo) * .9 + fly * (ring ? -.9 : .8);
                    const d = G.ar * (.4 + (dist - .4) * eo) + fly * fly * G.ar * 3.4;
                    g.save();
                    g.globalAlpha = Math.min(1, open * 1.5) * (1 - fly * fly);
                    g.translate(G.cx + Math.cos(ang) * d, G.cy + Math.sin(ang) * d + fly * fly * 70 * G.k);
                    g.rotate(ang + Math.PI / 2 + fly * (ring ? -2 : 2.4));
                    g.scale(.35 + .65 * eo, (.35 + .65 * eo) * (1 - fly * .5));
                    g.drawImage(P[(i + ring) % 2 ? 3 + k0 % 3 : k0 % 3], -ps / 2, -ps / 2, ps, ps);
                    g.restore();
                }
            });
        },
    };

    /* ── Le entrate: (ctx) → durata in ms ──────────────────────────────── */
    const E = {};

    // Dissolvenza (R10): il buio copre la pagina; sulla foto si accende un punto di luce calda, poi la luce si apre verso
    // fuori con il bordo morbido e accende il pulviscolo sospeso al suo passaggio; la card esce dal buio mettendosi a
    // fuoco e il contenuto sale piano, uno dopo l'altro. Il buio e la luce sono nel canvas (BURSTS.dissolvenza).
    E.dissolvenza = ({ card, A, burst, G }) => {
        const r = rngOf(13), W = G.W, H = G.H, k = Math.max(.8, G.k);
        const maxR = Math.max(Math.hypot(G.cx, G.cy), Math.hypot(W - G.cx, G.cy), Math.hypot(G.cx, H - G.cy), Math.hypot(W - G.cx, H - G.cy));
        const motes = Array.from({ length: G.small ? 70 : 130 }, () => {
            const a = r() * Math.PI * 2, d = Math.pow(r(), .6) * maxR * .8;
            return { x: G.cx + Math.cos(a) * d, y: G.cy + Math.sin(a) * d * .8, s: (.7 + r() * 1.4) * Math.min(1.25, k), b: .35 + r() * .65, a: (4 + r() * 10) * G.k, f: .5 + r() * 1.2, ph: r() * 6, v: (4 + r() * 10) * G.k };
        });
        G.ds = { maxR, motes,
            glow: eclGlow(64, [[0, 'rgba(255,240,214,.9)'], [.2, 'rgba(255,226,186,.45)'], [.55, 'rgba(255,210,160,.1)'], [1, 'rgba(255,210,160,0)']]),
            mote: eclGlow(8, [[0, 'rgba(255,248,232,1)'], [.3, 'rgba(255,236,204,.55)'], [1, 'rgba(255,226,186,0)']]) };
        A(card, [{ opacity: 0, filter: 'blur(14px) brightness(1.15)', transform: 'scale(.985)' }, { opacity: 1, filter: 'blur(0px) brightness(1)', transform: 'none' }], { duration: 1150, delay: 280, easing: EASE });
        [...card.children].filter((ch) => !ch.classList.contains('cosm-k-l')).forEach((ch, i) => A(ch, [{ opacity: 0, transform: 'translateY(10px)' }, { opacity: 1, transform: 'none' }], { duration: 700, delay: 480 + Math.min(i, 8) * 80, easing: EASE }));
        burst('dissolvenza');
        return 2100;
    };

    // Sipario (R10): il sipario di velluto rosso con la mantovana, le nappe e la frangia d'oro, disegnato nel canvas
    // (BURSTS.sipario). Qui la piega del velluto (un periodo: la luce di taglio, il fondo scuro, il pelo) e la card che si
    // accende con le luci di scena.
    E.sipario = ({ card, A, burst, G }) => {
        const END = 2200, at = (ms) => Math.min(1, ms / END);
        const fold = eclSprite(48, 256, (c, w, h) => {
            for (let x = 0; x < w; x++) {
                const u = x / w, l = Math.pow(.5 + .5 * Math.cos((u - .32) * Math.PI * 2), 1.5), sp = Math.pow(l, 10);
                c.fillStyle = `rgb(${Math.round(34 + 108 * l + 70 * sp)},${Math.round(4 + 18 * l + 40 * sp)},${Math.round(12 + 30 * l + 40 * sp)})`; c.fillRect(x, 0, 1.2, h);
            }
            const v = c.createLinearGradient(0, 0, 0, h); v.addColorStop(0, 'rgba(0,0,0,.5)'); v.addColorStop(.16, 'rgba(0,0,0,0)'); v.addColorStop(.8, 'rgba(0,0,0,0)'); v.addColorStop(1, 'rgba(0,0,0,.35)');
            c.fillStyle = v; c.fillRect(0, 0, w, h);
            const r = rngOf(23); for (let i = 0; i < 260; i++) { c.fillStyle = r() < .5 ? 'rgba(255,190,200,.05)' : 'rgba(0,0,0,.08)'; c.fillRect(r() * w, r() * h, .8, 3 + r() * 10); }
        });
        G.si = { fold, folds: Math.max(5, Math.round(G.W * .5 / (64 * Math.max(.7, G.k)))) };
        A(card, [{ transform: 'scale(.965)', filter: 'brightness(.55)' }, { transform: 'scale(.965)', filter: 'brightness(.55)', offset: at(420) }, { transform: 'none', filter: 'brightness(1)', offset: at(1500) }, { transform: 'none', filter: 'brightness(1)' }], { duration: END, easing: 'cubic-bezier(.45,0,.25,1)' });
        burst('sipario');
        return END;
    };

    // Cyber 2099 (R10): l'avvio di sistema. Schermo nero dal primo fotogramma, il tubo che si accende con la riga che si
    // apre, il testo di avvio a macchina con la barra di caricamento, il fil di ferro della card che si disegna, la riga di
    // scansione che riempie la card dall'alto con lo scarto rosso e lime, un ultimo tremolio, il nero che se ne va.
    E.avvio = ({ fx, card, A, burst, lang, G }) => {
        const END = 2500, at = (ms) => Math.min(1, ms / END);
        G.cy99 = { lines: lang === 'en'
            ? ['> cripsum://boot --profile', '> mounting avatar ......... ok', '> decrypting name .......... ok', '! kernel: integrity 98%', '> render']
            : ['> cripsum://boot --profilo', '> monto la foto ............ ok', '> decifro il nome .......... ok', '! kernel: integrita\' 98%', '> render'] };
        const crt = el(fx, 'cosm-ent-crt');
        A(crt, [{ opacity: 1 }, { opacity: 1, offset: at(1250) }, { opacity: 0, offset: at(1650) }, { opacity: 0 }], { duration: END, easing: 'ease-in-out' }); // si spegne prima della scansione: la card si riempie sulla pagina
        // la card si riempie dall'alto dietro la riga di scansione (e il nero davanti si apre alla stessa altezza)
        A(card, [{ clipPath: 'inset(0 0 100% 0)' }, { clipPath: 'inset(0 0 100% 0)', offset: at(1350) }, { clipPath: 'inset(0 0 0% 0)', offset: at(1950) }, { clipPath: 'inset(0 0 0% 0)' }], { duration: END, easing: 'cubic-bezier(.45,0,.55,1)' });
        A(card, [{ transform: 'none' }, { transform: 'none', offset: at(1950) }, { transform: 'translateX(3px)', offset: at(2000) }, { transform: 'translateX(-2px)', offset: at(2060) }, { transform: 'none', offset: at(2120) }, { transform: 'none' }], { duration: END });
        const ghost = el(fx, 'cosm-ent-ghost');
        A(ghost, [{ opacity: 0 }, { opacity: 0, offset: at(1940) }, { opacity: .45, transform: 'translateX(-4px)', offset: at(2000) }, { opacity: .25, transform: 'translateX(3px)', offset: at(2060) }, { opacity: 0, offset: at(2160) }, { opacity: 0 }], { duration: END });
        burst('avvio');
        return END;
    };


    // Esplosione di Petali (R10): la foto sboccia e ne esce una raffica di petali a vortice (BURSTS.petali). Qui i petali:
    // tre piani (40% lontani, 46% medi, 14% vicini e sfocati, disegnati per ultimi), due ondate, il polline.
    E.petali = ({ card, avatar, A, burst, G }) => {
        hanamiPetals(); softPetals(); // gli sprite pronti prima del primo fotogramma
        const r = rngOf(11), k = Math.max(.7, G.k), list = [];
        for (let i = 0, n = G.small ? 70 : 120; i < n; i++) {
            const L = r(), layer = L < .4 ? 0 : L < .86 ? 1 : 2, wave2 = r() < .3, vk = [.7, 1, 1.45][layer];
            list.push({ layer, near: layer === 2, k: Math.floor(r() * 3), a: r() * Math.PI * 2, sw: .45 + r() * .5,
                v: (170 + r() * 330) * G.k * vk, s: [4 + r() * 3, 7 + r() * 4, 14 + r() * 8][layer] * k,
                d: wave2 ? .22 + r() * .12 : .06 + r() * .08, life: 1.5 + r() * .8, g: (40 + r() * 40) * G.k * vk, wind: (18 + r() * 30) * G.k,
                r0: r() * 6.3, vr: (r() - .5) * 6, f0: r() * 6.3, vf: (3 + r() * 5) * (r() < .5 ? 1 : -1), ph: r() * 6.3, al: [.7, .95, .85][layer] });
        }
        list.sort((a, b) => a.layer - b.layer);
        const pollen = Array.from({ length: G.small ? 16 : 28 }, () => ({ a: r() * Math.PI * 2, v: (80 + r() * 200) * G.k, d: .08 + r() * .1, life: .5 + r() * .5, s: (2 + r() * 2.5) * k, ph: r() * 6 }));
        G.pe = { list, pollen,
            glow: eclGlow(64, [[0, 'rgba(255,214,226,.8)'], [.3, 'rgba(255,170,196,.35)'], [1, 'rgba(255,150,180,0)']]),
            dot: eclGlow(6, [[0, 'rgba(255,240,190,1)'], [.4, 'rgba(255,214,120,.5)'], [1, 'rgba(255,200,100,0)']]) };
        A(card, [{ opacity: 0, transform: 'scale(.94)' }, { opacity: 1, transform: 'scale(1)' }], { duration: 800, delay: 60, easing: EASE });
        if (avatar) A(avatar, [{ transform: 'scale(.6)' }, { transform: 'scale(1.06)', offset: .55 }, { transform: 'scale(1)' }], { duration: 700, delay: 40, easing: EASE });
        burst('petali');
        return 2700;
    };

    // Gelo Artico (R10): la cristallizzazione. La brina cresce dai bordi a rami e copre la pagina, sotto la card si
    // congela; dalla foto partono le crepe; il ghiaccio si spezza in schegge che rifrangono la luce, volano via e cadono;
    // uno sbuffo di neve. Clic = salta.
    E.cristallo = ({ fx, card, A, burst, G }) => {
        const END = 2600, at = (ms) => Math.min(1, ms / END);
        const r = rngOf(17), W = G.W, H = G.H, maxR = Math.hypot(W, H), TAU = Math.PI * 2;
        // la lastra di brina: azzurrina con la grana, i rami di ghiaccio che partono dai bordi, i punti che brillano
        const tw = Math.max(1, Math.round(W * .5)), th = Math.max(1, Math.round(H * .5));
        const tex = eclSprite(tw, th, (g) => {
            const bg = g.createRadialGradient(tw * .5, th * .45, 0, tw * .5, th * .45, Math.hypot(tw, th) * .6);
            bg.addColorStop(0, 'rgba(210,238,250,.8)'); bg.addColorStop(1, 'rgba(160,210,235,.94)');
            g.fillStyle = bg; g.fillRect(0, 0, tw, th);
            g.lineCap = 'round';
            const branch = (x, y, a, len, w, d) => {
                const x2 = x + Math.cos(a) * len, y2 = y + Math.sin(a) * len;
                g.strokeStyle = `rgba(255,255,255,${.3 + w * .15})`; g.lineWidth = w; g.beginPath(); g.moveTo(x, y); g.lineTo(x2, y2); g.stroke();
                if (d <= 0 || len < 2) return;
                for (let i = 1; i <= 2; i++) { const k = i / 3, bx = x + (x2 - x) * k, by = y + (y2 - y) * k; branch(bx, by, a + Math.PI / 3, len * .4, w * .6, d - 1); branch(bx, by, a - Math.PI / 3, len * .4, w * .6, d - 1); }
                branch(x2, y2, a + (r() - .5) * .4, len * .62, w * .75, d - 1);
            };
            for (let i = 0; i < 26; i++) {
                const side = i % 4, u = r();
                const [x, y, a] = side === 0 ? [u * tw, 0, Math.PI / 2] : side === 1 ? [tw, u * th, Math.PI] : side === 2 ? [u * tw, th, -Math.PI / 2] : [0, u * th, 0];
                branch(x, y, a + (r() - .5) * .9, Math.min(tw, th) * (.12 + r() * .14), 1.8, 3);
            }
            for (let i = 0; i < 260; i++) { g.fillStyle = `rgba(255,255,255,${.2 + r() * .6})`; g.fillRect(r() * tw, r() * th, 1, 1); }
        });
        // le crepe (raggi a zig-zag dalla foto) e le schegge fra un raggio e l'altro, su tre anelli
        const N = 11, rings = [0, maxR * .12, maxR * .3, maxR * 1.1], rays = [];
        for (let i = 0; i < N; i++) {
            const a0 = i / N * TAU + (r() - .5) * .3, pts = [];
            for (let s = 0; s <= 16; s++) { const rr = maxR * 1.1 * s / 16, a = a0 + (r() - .5) * .12; pts.push([G.cx + Math.cos(a) * rr, G.cy + Math.sin(a) * rr]); }
            rays.push(pts);
        }
        const shards = [];
        for (let i = 0; i < N; i++) for (let j = 0; j < rings.length - 1; j++) {
            const A_ = rays[i], B_ = rays[(i + 1) % N], s0 = Math.round(rings[j] / (maxR * 1.1) * 16), s1 = Math.round(rings[j + 1] / (maxR * 1.1) * 16);
            const poly = [...A_.slice(s0, s1 + 1), ...B_.slice(s0, s1 + 1).reverse()];
            const cx = poly.reduce((s, p) => s + p[0], 0) / poly.length, cy = poly.reduce((s, p) => s + p[1], 0) / poly.length;
            const ang = Math.atan2(cy - G.cy, cx - G.cx), v = (140 + r() * 220) * G.k * (j === 0 ? 1.4 : 1);
            shards.push({ poly, cx, cy, vx: Math.cos(ang) * v, vy: Math.sin(ang) * v - 60 * G.k, vr: (r() - .5) * 3 });
        }
        G.ge = { tex, rays, shards };
        // la card si congela sotto la brina (c'e' gia' quando il ghiaccio si spezza)
        A(card, [{ opacity: 0, filter: 'saturate(.3) brightness(1.25)' }, { opacity: 0, offset: at(500), filter: 'saturate(.3) brightness(1.25)' }, { opacity: 1, offset: at(1250), filter: 'saturate(.4) brightness(1.2)' }, { opacity: 1, filter: 'none', offset: at(1900) }, { opacity: 1, filter: 'none' }],
            { duration: END, easing: 'ease-in-out' });
        burst('cristallo');
        return END;
    };


    // Fulmine (R10): il temporale (BURSTS.fulmine). Qui il canale (spostamento del punto medio, 128 tratti dalle nuvole al
    // bordo della foto), i rami e i rametti, le nuvole basse (rumore, scure e accese), le scintille; la card compare
    // esattamente con la scarica, sovraesposta, e trema.
    E.fulmine = ({ card, A, burst, G }) => {
        const END = 1800, at = (ms) => Math.min(1, ms / END), r = rngOf(29), W = G.W, H = G.H, k = Math.max(.7, G.k);
        const x0 = G.cx + (r() - .5) * W * .3, tx = G.cx, ty = G.cy - G.ar * .98;
        const mpd = (ax, ay, bx, by, disp, depth, out) => {
            if (!depth) { out.push([bx, by]); return; }
            const mx = (ax + bx) / 2 + (r() - .5) * disp, my = (ay + by) / 2 + (r() - .5) * disp * .2;
            mpd(ax, ay, mx, my, disp * .55, depth - 1, out); mpd(mx, my, bx, by, disp * .55, depth - 1, out);
        };
        const main = [[x0, -20]]; mpd(x0, -20, tx, ty, Math.max(60, (ty + 20) * .4), 7, main);
        const br = [];
        for (let i = 0; i < 9; i++) {
            const s = .1 + r() * .7, [bx, by] = main[Math.floor(s * (main.length - 1))], side = r() < .5 ? -1 : 1, len = (ty + 20) * (.12 + r() * .25) * (1 - s * .5);
            const a = Math.PI / 2 + side * (.35 + r() * .5), pts = [[bx, by]];
            mpd(bx, by, bx + Math.cos(a) * len, by + Math.sin(a) * len, len * .45, 5, pts); br.push({ s, pts, w: .5 + r() * .25 });
            if (r() < .5) { // un rametto dal ramo
                const [cx2, cy2] = pts[Math.floor(pts.length * (.3 + r() * .4))], l2 = len * .45, a2 = a + side * (.3 + r() * .4), p2 = [[cx2, cy2]];
                mpd(cx2, cy2, cx2 + Math.cos(a2) * l2, cy2 + Math.sin(a2) * l2, l2 * .45, 4, p2); br.push({ s: s + .08, pts: p2, w: .35 });
            }
        }
        const ch = H * (G.small ? .3 : .34), cw = W * 1.15, sw = Math.max(24, Math.round(cw / 5)), sh = Math.max(12, Math.round(ch / 5)), fb = fbmE(41);
        const mk = (lit) => {
            const c = document.createElement('canvas'); c.width = sw; c.height = sh;
            const cg = c.getContext('2d'), img = cg.createImageData(sw, sh), d = img.data;
            for (let y = 0; y < sh; y++) for (let x = 0; x < sw; x++) {
                const n = fb(x / sw * 6, y / sh * 2.4, 5), fall = Math.min(1, Math.max(0, (1 - y / sh) * 1.5)), a = Math.min(1, Math.max(0, (n - .32) * 2.4)) * fall, i = (y * sw + x) * 4;
                if (lit) { const l = Math.pow(a, 1.5); d[i] = 40 + 150 * l; d[i + 1] = 50 + 175 * l; d[i + 2] = 70 + 185 * l; d[i + 3] = l * 255; }
                else { d[i] = 18 + n * 26; d[i + 1] = 21 + n * 30; d[i + 2] = 32 + n * 40; d[i + 3] = a * 250; }
            }
            cg.putImageData(img, 0, 0); return c;
        };
        const sparks = Array.from({ length: G.small ? 22 : 38 }, () => {
            const a = -Math.PI / 2 + (r() - .5) * 2.6, v = (220 + r() * 480) * G.k;
            return { vx: Math.cos(a) * v, vy: Math.sin(a) * v, d: r() * .05, life: .25 + r() * .45, w: (.8 + r() * 1.2) * k, c: r() < .7 ? '#f2f8ff' : '#8fc4ff' };
        });
        G.fu = { main, br, x0, tx, ty, cw, ch, sparks, cloud: mk(false), cloudLit: mk(true),
            glow: eclGlow(64, [[0, 'rgba(235,244,255,1)'], [.2, 'rgba(170,205,255,.5)'], [.6, 'rgba(120,160,255,.1)'], [1, 'rgba(120,160,255,0)']]) };
        const T = 460;
        A(card, [{ opacity: 0, filter: 'brightness(1)' }, { opacity: 0, filter: 'brightness(1)', offset: at(T - 1) }, { opacity: 1, filter: 'brightness(1.6) contrast(1.05)', offset: at(T) }, { opacity: 1, filter: 'brightness(1) contrast(1)', offset: at(T + 380) }, { opacity: 1, filter: 'brightness(1) contrast(1)' }], { duration: END });
        A(card, [{ transform: 'none' }, { transform: 'none', offset: at(T) }, { transform: 'translate(-6px, 3px)', offset: at(T + 40) }, { transform: 'translate(5px, -2px)', offset: at(T + 100) }, { transform: 'translate(-3px, 1px)', offset: at(T + 170) }, { transform: 'translate(1px, 0)', offset: at(T + 250) }, { transform: 'none', offset: at(T + 340) }, { transform: 'none' }], { duration: END });
        burst('fulmine');
        return END;
    };

    // Eclissi (R10): l'eclissi totale vista dalla tua foto. Il Sole si accende al posto della foto, la Luna arriva
    // dall'alto a sinistra e gli dà un morso sempre piu' grande mentre l'ombra scende sulla pagina; il primo
    // anello di luce, le perle di Baily, poi il buio: la corona si apre attorno alla foto, le protuberanze rosa,
    // le stelle e Venere. La Luna scivola ancora: le perle sull'altro bordo, il primo raggio, e da li' la luce
    // torna e scopre la card; la Luna sfuma e al suo posto resta la tua foto. Clic = salta.
    const ECL_DPR = Math.min(1.5, window.devicePixelRatio || 1);
    const EC_NP = [1.3, 4.1, 2.2];
    const EC_NE = (a) => .5 * Math.sin(9 * a + EC_NP[0]) + .3 * Math.sin(17 * a + EC_NP[1]) + .2 * Math.sin(31 * a + EC_NP[2]); // le montagne della Luna
    function eclSprite(w, h, draw) {
        const c = document.createElement('canvas');
        c.width = Math.max(1, Math.ceil(w * ECL_DPR)); c.height = Math.max(1, Math.ceil(h * ECL_DPR));
        const g = c.getContext('2d'); g.scale(ECL_DPR, ECL_DPR); draw(g, w, h);
        return c;
    }
    const eclGlow = (r, stops) => eclSprite(r * 2, r * 2, (g) => {
        const gr = g.createRadialGradient(r, r, 0, r, r, r); stops.forEach(([o, c]) => gr.addColorStop(o, c));
        g.fillStyle = gr; g.fillRect(0, 0, r * 2, r * 2);
    });
    // La corona come nell'effetto profilo: luce di base, pennacchi a elmo sull'equatore, pennacchi dritti sui poli, peluria.
    function eclCoronaE(R, seed, axis) {
        const E = Math.ceil(R * 4.6), wk = Math.max(.7, R / 40), TAU = Math.PI * 2;
        return eclSprite(E * 2, E * 2, (g) => {
            const r = rngOf(seed);
            g.translate(E, E); g.globalCompositeOperation = 'lighter';
            const k = g.createRadialGradient(0, 0, R * .96, 0, 0, R * 3.2);
            k.addColorStop(0, 'rgba(255,250,236,.8)'); k.addColorStop(.06, 'rgba(255,240,206,.42)'); k.addColorStop(.2, 'rgba(255,224,170,.14)');
            k.addColorStop(.5, 'rgba(255,214,150,.04)'); k.addColorStop(1, 'rgba(255,214,150,0)');
            g.fillStyle = k; g.beginPath(); g.arc(0, 0, R * 3.2, 0, TAU); g.fill();
            g.save(); g.rotate(axis); g.scale(1.9, .62);
            const k2 = g.createRadialGradient(0, 0, R * .9, 0, 0, R * 2.3);
            k2.addColorStop(0, 'rgba(255,236,196,.2)'); k2.addColorStop(.4, 'rgba(255,220,160,.06)'); k2.addColorStop(1, 'rgba(255,220,160,0)');
            g.fillStyle = k2; g.beginPath(); g.arc(0, 0, R * 2.3, 0, TAU); g.fill(); g.restore();
            const fade = g.createRadialGradient(0, 0, R, 0, 0, E);
            fade.addColorStop(0, 'rgba(255,248,230,.6)'); fade.addColorStop(.12, 'rgba(255,236,200,.32)'); fade.addColorStop(.4, 'rgba(255,214,150,.1)'); fade.addColorStop(1, 'rgba(255,200,130,0)');
            g.strokeStyle = fade; g.lineCap = 'round';
            for (const [c0, w, len] of [[0, .5, 4.3], [Math.PI, .46, 3.9], [.72, .22, 2.6], [Math.PI + .92, .25, 3], [-.56, .18, 2.2], [Math.PI - .62, .2, 2.5]]) {
                const nF = Math.round(70 * w / .5) + 16, c = c0 + axis;
                for (let i = 0; i < nF; i++) {
                    const u = r() * 2 - 1, uu = Math.sign(u) * Math.pow(Math.abs(u), .8);
                    const L = R * (1 + (len - 1) * (1 - Math.abs(uu) * .55) * (.55 + r() * .45)), wob = r() * TAU;
                    g.lineWidth = (.35 + r() * .7) * wk; g.beginPath();
                    for (let s = 0; s <= 24; s++) {
                        const rr = R + (L - R) * s / 24, q = (rr - R) / R;
                        const a = c + uu * w * (1 + .35 * Math.sin(Math.min(1, q / 1.3) * Math.PI)) * (q > 1.1 ? Math.max(.18, 1 - (q - 1.1) * .55) : 1) + Math.sin(q * 1.7 + wob) * .006;
                        if (s) g.lineTo(Math.cos(a) * rr, Math.sin(a) * rr); else g.moveTo(Math.cos(a) * rr, Math.sin(a) * rr);
                    }
                    g.globalAlpha = .25 + r() * .5; g.stroke();
                }
            }
            for (const pole of [axis + Math.PI / 2, axis - Math.PI / 2]) {
                for (let i = 0; i < 46; i++) {
                    const u = r() * 2 - 1, a0 = pole + u * .75, a1 = a0 + u * .22, L = R * (1.25 + r() * .75 * (1 - Math.abs(u) * .6)), m = (R + L) / 2 * 1.02;
                    g.lineWidth = (.3 + r() * .5) * wk; g.globalAlpha = .2 + r() * .4;
                    g.beginPath(); g.moveTo(Math.cos(a0) * R, Math.sin(a0) * R);
                    g.quadraticCurveTo(Math.cos((a0 + a1) / 2) * m, Math.sin((a0 + a1) / 2) * m, Math.cos(a1) * L, Math.sin(a1) * L); g.stroke();
                }
            }
            for (let i = 0; i < 220; i++) {
                const a = r() * TAU, b = a + (r() - .5) * .04, L = R * (1.08 + r() * .5);
                g.lineWidth = .4 * wk; g.globalAlpha = .15 + r() * .3;
                g.beginPath(); g.moveTo(Math.cos(a) * R, Math.sin(a) * R); g.lineTo(Math.cos(b) * L, Math.sin(b) * L); g.stroke();
            }
            g.globalAlpha = 1;
            const ring = g.createRadialGradient(0, 0, R * .98, 0, 0, R * 1.22);
            ring.addColorStop(0, 'rgba(255,252,240,.9)'); ring.addColorStop(.25, 'rgba(255,244,214,.42)'); ring.addColorStop(1, 'rgba(255,230,180,0)');
            g.fillStyle = ring; g.beginPath(); g.arc(0, 0, R * 1.22, 0, TAU); g.fill();
        });
    }
    function eclPromsE(R) {
        const E = Math.ceil(R * 1.4);
        return eclSprite(E * 2, E * 2, (g) => {
            const r = rngOf(9);
            g.translate(E, E); g.lineCap = 'round';
            [[-2.3, 1], [-.35, 0], [1.2, 1], [2.55, 2]].forEach(([a, kind]) => {
                const h = R * (.11 + r() * .09);
                if (kind === 1) {
                    const d = .07 + r() * .05, f1 = a - d, f2 = a + d, m = R + h * 1.6;
                    for (const [lw, col] of [[R * .05, 'rgba(255,92,118,.55)'], [R * .022, 'rgba(255,178,186,.85)']]) {
                        g.lineWidth = lw; g.strokeStyle = col; g.beginPath(); g.moveTo(Math.cos(f1) * R * .99, Math.sin(f1) * R * .99);
                        g.quadraticCurveTo(Math.cos(a) * m, Math.sin(a) * m, Math.cos(f2) * R * .99, Math.sin(f2) * R * .99); g.stroke();
                    }
                } else {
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
    // La parte del Sole (raggio R) coperta dalla Luna (raggio r) a distanza D: l'area delle due lenti.
    function eclCovered(R, r, D) {
        if (D >= R + r) return 0;
        if (D <= r - R) return 1;
        const a = Math.acos((D * D + R * R - r * r) / (2 * D * R)), b = Math.acos((D * D + r * r - R * R) / (2 * D * r));
        return (R * R * a + r * r * b - .5 * Math.sqrt(Math.max(0, (-D + R + r) * (D + R - r) * (D - R + r) * (D + R + r)))) / (Math.PI * R * R);
    }
    // Dove sta la Luna (in raggi del Sole, lungo la sua strada) al tempo t.
    function eclMoonS(t) {
        const ss = (k) => k * k * (3 - 2 * k);
        if (t < .18) return -2.1;
        if (t < .9) return -2.1 + ss((t - .18) / .72) * 2.02; // la falce si assottiglia
        if (t < 1.25) return -.08 + (t - .9) / .35 * .08; // piano: il primo anello e le perle
        if (t < 1.72) return (t - 1.25) / .47 * .004; // totalita'
        if (t < 2) return .004 + ss((t - 1.72) / .28) * .058; // le perle sull'altro bordo e il primo raggio
        return .062 + (t - 2) * .08;
    }
    E.eclissi = ({ fx, card, A, burst, G }) => {
        const R = Math.max(14, G.ar * 1.02), axis = -.38;
        const len = Math.hypot(1, .42), ux = 1 / len, uy = .42 / len;
        const P = { R, sx: G.cx, sy: G.cy, ux, uy, dpr: ECL_DPR };
        P.corA = eclCoronaE(R, 41, axis); P.corB = eclCoronaE(R, 77, axis); P.prom = eclPromsE(R);
        P.glow = eclGlow(64, [[0, 'rgba(255,248,230,.95)'], [.18, 'rgba(255,232,190,.5)'], [.5, 'rgba(255,214,150,.14)'], [1, 'rgba(255,214,150,0)']]);
        P.core = eclGlow(32, [[0, 'rgba(255,255,255,1)'], [.35, 'rgba(255,246,224,.85)'], [1, 'rgba(255,240,210,0)']]);
        // il primo raggio dell'uscita: sul bordo opposto alla strada della Luna
        P.fx = G.cx - ux * R; P.fy = G.cy - uy * R;
        G.ecl = P;
        const END = 2800, at = (ms) => Math.min(1, ms / END);
        // il cielo dell'eclissi: buio che scende con la falce, il tramonto a 360 gradi in basso, il buco di luce che si
        // apre dal primo raggio quando la luce torna
        const sky = el(fx, 'cosm-ent-umbra is-hole', `--hx:${Math.round(P.fx)}px;--hy:${Math.round(P.fy)}px`);
        A(sky, [{ opacity: 0 }, { opacity: 0, offset: at(180) }, { opacity: .32, offset: at(560) }, { opacity: .7, offset: at(880) }, { opacity: .95, offset: at(1180) },
            { opacity: .95, offset: at(1960) }, { opacity: .7, offset: at(2300) }, { opacity: 0 }], { duration: END, easing: 'ease-in-out' });
        A(sky, [{ '--hole': '0px' }, { '--hole': '0px', offset: at(1940) }, { '--hole': `${Math.round(Math.hypot(G.W, G.H) * 1.1)}px` }], { duration: END, easing: 'cubic-bezier(.5,0,.3,1)', composite: 'add' });
        // l'ombra della Luna che arriva da in alto a sinistra e se ne va in basso a destra
        const front = el(fx, 'cosm-ent-umbra-front');
        A(front, [{ opacity: 0, transform: 'translate(-55%, -24%)' }, { opacity: .85, transform: 'translate(-20%, -9%)', offset: .45 }, { opacity: 0, transform: 'translate(8%, 3%)' }], { duration: 1150, delay: 200, easing: 'cubic-bezier(.45,0,.35,1)' });
        // la card c'e' gia' sotto il buio quando la luce torna, e il buco di luce la scopre
        A(card, [{ opacity: 0 }, { opacity: 0, offset: at(1760) }, { opacity: 1, offset: at(1980) }, { opacity: 1 }], { duration: END, easing: 'ease-out' });
        burst('eclissi');
        return END;
    };


    // Tesoro del Godo (R10): la corsa all'oro. La pagina si fa buia come in un caveau; dalla foto escono le monete a fiotti,
    // volano girando, cadono, rimbalzano sotto la card e si ammucchiano li' (non coprono il nome); un lampo d'oro dalla foto
    // scopre la card; luccichii sul mucchio, poi tutto sfuma. Clic = salta.
    E.oro = ({ fx, card, A, burst, G }) => {
        const END = 2600, at = (ms) => Math.min(1, ms / END), r = rngOf(23);
        const gr = 1500 * Math.max(.7, G.k), floor = Math.min(G.H - 10, G.ky + G.ch / 2 + 16 * G.k), n = G.small ? 46 : 70, coins = [], glints = [];
        for (let i = 0; i < n; i++) {
            const side = i % 2 ? 1 : -1, t0 = .12 + (i / n) * .55 + r() * .05, s = (14 + r() * 12) * Math.max(.7, G.k);
            const vx = side * (60 + r() * 260) * G.k, vy = -(380 + r() * 360) * G.k, x0 = G.cx + (r() - .5) * G.ar, y0 = G.cy;
            // il punto in cui si posa: un mucchio basso centrato sotto la card (piu' alto al centro)
            const u = (r() * 2 - 1), xf = G.kx + u * G.cw * .48, yf = floor - (1 - u * u) * 14 * G.k - r() * 4;
            // quando tocca il mucchio: y0 + vy t + g t^2 / 2 = yf
            const A2 = gr / 2, B = vy, Cc = y0 - yf, t1 = (-B + Math.sqrt(Math.max(0, B * B - 4 * A2 * Cc))) / (2 * A2);
            const vb = (vy + gr * t1) * .3, b1 = 2 * vb / gr;
            const vx1 = (xf - x0) / t1;
            coins.push({ t0, s, x0, y0, vx: vx1, vy, t1, vb, b1, xf, xr: xf + vx1 * .35 * b1, yf, sp: r() * 6, vs: (8 + r() * 8) * side }); // xr: dove resta dopo il rimbalzo
            if (r() < .4) glints.push([xf + vx1 * .35 * b1 + (r() - .5) * s, yf]);
        }
        G.tg = { coins, glints, g: gr, glow: eclGlow(48, [[0, 'rgba(255,250,220,.95)'], [.25, 'rgba(255,214,110,.5)'], [1, 'rgba(242,193,78,0)']]) };
        const vault = el(fx, 'cosm-ent-vault is-hole', `--hx:${Math.round(G.cx)}px;--hy:${Math.round(G.cy)}px`);
        A(vault, [{ opacity: 0 }, { opacity: .9, offset: at(220) }, { opacity: .9, offset: at(900) }, { opacity: .5, offset: at(1500) }, { opacity: 0 }], { duration: END, easing: 'ease-in-out' });
        A(vault, [{ '--hole': '0px' }, { '--hole': '0px', offset: at(880) }, { '--hole': `${Math.round(Math.hypot(G.W, G.H) * 1.1)}px` }], { duration: END, easing: 'cubic-bezier(.5,0,.3,1)', composite: 'add' });
        A(card, [{ opacity: 0 }, { opacity: 0, offset: at(860) }, { opacity: 1, offset: at(1250) }, { opacity: 1 }], { duration: END, easing: 'ease-out' });
        burst('oro');
        return END;
    };


    // Abisso Cosmico (R10): il salto nell'iperspazio. Il buio dello spazio dal primo fotogramma, le stelle diventano scie
    // che corrono verso di te dal punto della foto, il portale si apre sulla foto con il disco che gira e un lampo, la
    // card esce dal centro mentre il buio si apre in cerchio e il disco si allarga oltre la pagina. Clic = salta.
    E.portale = ({ fx, card, A, burst, G }) => {
        const END = 2600, at = (ms) => Math.min(1, ms / END);
        G.ab = { glow: eclGlow(48, [[0, 'rgba(255,255,255,.95)'], [.18, 'rgba(234,255,251,.6)'], [.45, 'rgba(63,224,197,.22)'], [1, 'rgba(63,224,197,0)']]) };
        const space = el(fx, 'cosm-ent-void is-hole', `--hx:${Math.round(G.cx)}px;--hy:${Math.round(G.cy)}px`);
        A(space, [{ opacity: 1 }, { opacity: 1, offset: at(1900) }, { opacity: 0 }], { duration: END, easing: 'ease-in' });
        A(space, [{ '--hole': '0px' }, { '--hole': '0px', offset: at(1300) }, { '--hole': `${Math.round(Math.hypot(G.W, G.H) * 1.1)}px` }], { duration: END, easing: 'cubic-bezier(.55,0,.3,1)', composite: 'add' });
        const cr = `${Math.round(G.acx)}px ${Math.round(G.acy)}px`, big = Math.round(Math.hypot(G.cw, G.ch) * 1.1);
        A(card, [{ clipPath: `circle(0px at ${cr})` }, { clipPath: `circle(0px at ${cr})`, offset: at(1250) }, { clipPath: `circle(${Math.round(G.ar * 1.2)}px at ${cr})`, offset: at(1450) }, { clipPath: `circle(${big}px at ${cr})`, offset: at(2150) }, { clipPath: `circle(${big}px at ${cr})` }],
            { duration: END, easing: 'cubic-bezier(.5,0,.25,1)' });
        burst('portale');
        return END;
    };


    // Prisma (R10): la proiezione olografica. La pagina si spegne, sotto la card si accende la lente del
    // proiettore; un fascio costruisce la card riga per riga dal basso, con i colori sfasati sui bordi
    // (rosso da un lato, azzurro dall'altro); la pellicola cangiante ci passa sopra, poi i colori si
    // riallineano con due piccoli scatti, la proiezione si stabilizza e il buio se ne va.
    E.rifrazione = ({ fx, card, A, burst, G }) => {
        const r = parseFloat(getComputedStyle(card).borderTopLeftRadius) || 16;
        const L = G.kx - G.cw / 2, T = G.ky - G.ch / 2, B = T + G.ch, R = L + G.cw;
        const lensW = Math.min(G.cw * .46, 200), lensY = Math.min(G.H - 12, B + 30);
        G.holo = { L, T, B, R, lensY, lensW };
        const ease = 'cubic-bezier(.45,0,.2,1)', S0 = 380, S1 = 1380, END = 2750, at = (ms) => Math.min(1, ms / END);
        // Il buio dal primo fotogramma (la card non lampeggia), con il buco della card che cresce dal basso insieme al
        // fascio (--cosm-scan: la riga del fascio).
        const svg = `<svg xmlns='http://www.w3.org/2000/svg' width='${G.cw}' height='${G.ch}'><rect width='${G.cw}' height='${G.ch}' rx='${r}' ry='${r}'/></svg>`;
        const hole = `url("data:image/svg+xml,${encodeURIComponent(svg)}") ${L}px ${T}px / ${G.cw}px ${G.ch}px no-repeat`;
        const veil = el(fx, 'cosm-ent-holo-veil');
        const mask = `linear-gradient(#000 0 0), linear-gradient(to bottom, transparent var(--cosm-scan), #000 var(--cosm-scan)), ${hole}`;
        veil.style.webkitMask = mask; veil.style.webkitMaskComposite = 'xor, source-in, source-over';
        veil.style.mask = mask; veil.style.maskComposite = 'exclude, intersect, add';
        A(veil, [{ opacity: 1 }, { opacity: 1, offset: at(2080) }, { opacity: 0 }], { duration: END, easing: 'ease-in-out' });
        A(veil, [{ '--cosm-scan': `${B}px` }, { '--cosm-scan': `${B}px`, offset: at(S0) }, { '--cosm-scan': `${T - 2}px`, offset: at(S1) }, { '--cosm-scan': `${T - 2}px` }], { duration: END, easing: ease });
        // La lente del proiettore sotto la card.
        const lens = el(fx, 'cosm-ent-holo-lens', `left:${G.kx - lensW / 2}px;top:${lensY - 7}px;width:${lensW}px;height:14px`);
        A(lens, [{ opacity: 0, transform: 'scaleX(.12)' }, { opacity: 1, transform: 'scaleX(1)', offset: at(380) }, { opacity: 1, transform: 'scaleX(1)', offset: at(1950) }, { opacity: 0, transform: 'scaleX(.55)', offset: at(2350) }, { opacity: 0, transform: 'scaleX(.55)' }], { duration: END, easing: 'cubic-bezier(.16,1,.3,1)' });
        // Il fascio: dalla lente alla riga che sta costruendo la card.
        const ct = T - 4, conev = el(fx, 'cosm-ent-holo-cone', `left:0;top:${ct}px;width:${G.W}px;height:${Math.max(1, lensY - ct)}px`);
        const poly = (y) => `polygon(${G.kx - lensW / 2}px ${lensY - ct}px, ${G.kx + lensW / 2}px ${lensY - ct}px, ${R + 6}px ${y - ct}px, ${L - 6}px ${y - ct}px)`;
        A(conev, [{ clipPath: poly(B), opacity: 0 }, { clipPath: poly(B), opacity: 1, offset: at(S0) }, { clipPath: poly(T), opacity: 1, offset: at(S1) }, { clipPath: poly(T), opacity: 0, offset: at(S1 + 340) }, { clipPath: poly(T), opacity: 0 }], { duration: END, easing: ease });
        // La riga del fascio: bianca, con il rosso sopra e l'azzurro sotto.
        const scan = el(fx, 'cosm-ent-holo-scan', `left:${L - 8}px;top:0;width:${G.cw + 16}px`);
        const sy = (y) => `translateY(${y - 1}px)`;
        A(scan, [{ transform: sy(B), opacity: 0 }, { transform: sy(B), opacity: 1, offset: at(S0) }, { transform: sy(T), opacity: 1, offset: at(S1) }, { transform: sy(T), opacity: 0, offset: at(S1 + 260) }, { transform: sy(T), opacity: 0 }], { duration: END, easing: ease });
        // Sopra la card: le righe della proiezione, la pellicola che passa, i bordi sfasati.
        const box = `left:${L}px;top:${T}px;width:${G.cw}px;height:${G.ch}px;border-radius:${r}px`;
        const ins = (k) => `inset(${(k * 100).toFixed(2)}% 0 0 0 round ${r}px)`;
        const lines = el(fx, 'cosm-ent-holo-lines', box);
        A(lines, [{ clipPath: ins(1), opacity: 1 }, { clipPath: ins(1), opacity: 1, offset: at(S0) }, { clipPath: ins(0), opacity: 1, offset: at(S1) }, { clipPath: ins(0), opacity: .8, offset: at(1820) }, { clipPath: ins(0), opacity: 0, offset: at(2300) }, { clipPath: ins(0), opacity: 0 }], { duration: END, easing: ease });
        const foil = el(fx, 'cosm-ent-holo-foil', box), band = el(foil, 'cosm-ent-holo-band');
        A(band, [{ transform: 'translateX(-115%) skewX(-16deg)' }, { transform: 'translateX(-115%) skewX(-16deg)', offset: at(1420) }, { transform: 'translateX(165%) skewX(-16deg)', offset: at(2200) }, { transform: 'translateX(165%) skewX(-16deg)' }], { duration: END, easing: 'cubic-bezier(.5,0,.25,1)' });
        const off = (s, px) => `translateX(${(s * px).toFixed(2)}px)`;
        [-1, 1].forEach((s) => {
            const e = el(fx, 'cosm-ent-holo-edge ' + (s < 0 ? 'is-r' : 'is-c'), box);
            A(e, [{ clipPath: ins(1), transform: off(s, 5), opacity: .9 }, { clipPath: ins(1), transform: off(s, 5), opacity: .9, offset: at(S0) }, { clipPath: ins(0), transform: off(s, 4), opacity: .9, offset: at(S1) },
                { clipPath: ins(0), transform: off(s, 3), opacity: .85, offset: at(1720) }, { clipPath: ins(0), transform: off(s, -1.2), opacity: .8, offset: at(1880) }, { clipPath: ins(0), transform: off(s, .6), opacity: .7, offset: at(1990) },
                { clipPath: ins(0), transform: off(s, 0), opacity: .55, offset: at(2110) }, { clipPath: ins(0), transform: off(s, 0), opacity: 0, offset: at(2460) }, { clipPath: ins(0), transform: off(s, 0), opacity: 0 }], { duration: END, easing: ease });
        });
        // La foto: due anelli sfasati che compaiono quando il fascio ci passa e si riallineano con la card.
        const ring = `left:${G.cx - G.ar}px;top:${G.cy - G.ar}px;width:${G.ar * 2}px;height:${G.ar * 2}px`;
        const tA = S0 + Math.max(0, Math.min(1, 1 - (G.cy - T) / G.ch)) * (S1 - S0);
        [-1, 1].forEach((s) => {
            const e = el(fx, 'cosm-ent-holo-orb ' + (s < 0 ? 'is-r' : 'is-c'), ring);
            A(e, [{ opacity: 0, transform: off(s, 4) }, { opacity: 0, transform: off(s, 4), offset: at(tA) }, { opacity: .85, transform: off(s, 3.5), offset: at(tA + 90) }, { opacity: .85, transform: off(s, 2.5), offset: at(1720) },
                { opacity: .6, transform: off(s, -1), offset: at(1880) }, { opacity: .5, transform: off(s, 0), offset: at(2090) }, { opacity: 0, transform: off(s, 0), offset: at(2420) }, { opacity: 0, transform: off(s, 0) }], { duration: END, easing: ease });
        });
        // La card: proiettata (un po' slavata) finche' non si stabilizza, con due piccoli scatti.
        A(card, [{ filter: 'saturate(.55) brightness(1.1)' }, { filter: 'saturate(.55) brightness(1.1)', offset: at(1720) }, { filter: 'saturate(1) brightness(1)', offset: at(2260) }, { filter: 'saturate(1) brightness(1)' }], { duration: END, easing: 'ease-in-out' });
        A(card, [{ transform: 'none' }, { transform: 'none', offset: at(1850) }, { transform: 'translateX(1.5px)', offset: at(1890) }, { transform: 'translateX(-1px)', offset: at(1960) }, { transform: 'none', offset: at(2040) }, { transform: 'none' }], { duration: END });
        // Stabilizzata: un anello di luce perla che si allarga dalla foto.
        const pulse = el(fx, 'cosm-ent-holo-pulse', ring);
        A(pulse, [{ opacity: 0, transform: 'scale(1)' }, { opacity: 0, transform: 'scale(1)', offset: at(2040) }, { opacity: .85, transform: 'scale(1.07)', offset: at(2130) }, { opacity: 0, transform: 'scale(1.6)' }], { duration: END, easing: 'cubic-bezier(.16,1,.3,1)' });
        burst('rifrazione');
        return END;
    };


    // Oro Imperiale: il buio, due rami d'alloro che si chiudono attorno alla foto, un anello d'oro, il riflesso sulla card.
    // Oro Imperiale (R10): il proclama. La pagina si fa scura e calda; ai lati della card due stendardi di velluto
    // rosso si srotolano dall'asta d'oro (con l'alloro ricamato e le nappe), l'alloro cresce foglia dopo foglia
    // attorno alla foto dal fiocco rosso fino alle punte (niente corona), un lampo lo percorre; la card si scopre
    // dalla foto, il sigillo di ceralacca si imprime sotto la foto e fa saltare scaglie d'oro; un riflesso d'oro passa
    // sulla card (dentro la card); gli stendardi si riavvolgono e il buio se ne va. Clic = salta.
    E.proclama = ({ fx, card, A, burst, extras, G }) => {
        const END = 2800, at = (ms) => Math.min(1, ms / END);
        // l'alloro: due rami sul cerchio attorno alla foto, nodi con due foglie (fuori in luce, dentro in ombra)
        const R = G.ar * 1.2, len = Math.max(8, G.ar * .44), P = { R, dpr: ECL_DPR, t0: .6, stem: Math.max(1, G.ar * .045), leaves: [], berries: [], branches: [] };
        const leaf = (c0, c1, c2) => eclSprite(24, 10, (g) => {
            const gr = g.createLinearGradient(0, 0, 0, 10); gr.addColorStop(0, c0); gr.addColorStop(.5, c1); gr.addColorStop(1, c2);
            g.fillStyle = gr; g.beginPath(); g.moveTo(0, 5); g.quadraticCurveTo(10, -1.5, 24, 5); g.quadraticCurveTo(10, 11.5, 0, 5); g.fill();
            g.strokeStyle = 'rgba(90,60,14,.6)'; g.lineWidth = .7; g.beginPath(); g.moveTo(1.5, 5); g.quadraticCurveTo(12, 4.4, 22, 5); g.stroke();
        });
        P.leafL = leaf('#fff1c9', '#e2b863', '#9c7128'); P.leafD = leaf('#d6a84f', '#9c7128', '#5a3f10');
        P.glow = eclGlow(48, [[0, 'rgba(255,250,232,.95)'], [.25, 'rgba(255,226,160,.5)'], [1, 'rgba(255,214,150,0)']]);
        const bz = Math.max(14, G.ar * .62);
        P.bow = eclSprite(bz, bz, (g) => { // il fiocco: due anse e due code di nastro rosso con il filo d'oro
            const c = bz / 2, w = bz * .5;
            const rib = (path) => { g.fillStyle = '#7e1d28'; path(); g.fill(); g.strokeStyle = '#d6a84f'; g.lineWidth = Math.max(.6, bz * .03); path(); g.stroke(); };
            rib(() => { g.beginPath(); g.moveTo(c, c * .55); g.lineTo(c - w * .55, c * 1.75); g.lineTo(c - w * .3, c * 1.6); g.lineTo(c - w * .2, c * 1.85); g.closePath(); });
            rib(() => { g.beginPath(); g.moveTo(c, c * .55); g.lineTo(c + w * .55, c * 1.75); g.lineTo(c + w * .3, c * 1.6); g.lineTo(c + w * .2, c * 1.85); g.closePath(); });
            rib(() => { g.beginPath(); g.ellipse(c - w * .42, c * .55, w * .42, w * .22, -.25, 0, Math.PI * 2); });
            rib(() => { g.beginPath(); g.ellipse(c + w * .42, c * .55, w * .42, w * .22, .25, 0, Math.PI * 2); });
            g.fillStyle = '#a32a36'; g.beginPath(); g.arc(c, c * .55, w * .17, 0, Math.PI * 2); g.fill();
        });
        const N = 9;
        for (const dir of [1, -1]) { // 1 = ramo di sinistra (l'angolo cresce), -1 = di destra
            const a0 = Math.PI / 2 + dir * .14, span = 2.42;
            P.branches.push({ a0, dir, span });
            for (let i = 0; i <= N; i++) {
                const u = i / N, a = a0 + dir * span * u, x = G.cx + Math.cos(a) * R, y = G.cy + Math.sin(a) * R;
                const tan = a + dir * Math.PI / 2, s = len * (1 - .42 * u) / 24, t0 = P.t0 + u * .55;
                if (i === N) { P.leaves.push({ x, y, a: tan, s: s * 1.1, t0, dark: false }); continue; } // la punta
                P.leaves.push({ x, y, a: tan + dir * -.62, s, t0, dark: false }); // fuori
                P.leaves.push({ x, y, a: tan + dir * .62, s: s * .92, t0: t0 + .04, dark: true }); // dentro
                if (i % 3 === 1) P.berries.push([G.cx + Math.cos(a + dir * .08) * R * 1.07, G.cy + Math.sin(a + dir * .08) * R * 1.07, t0 + .08]);
            }
        }
        G.au = P;
        // la sala: scura e calda, con il buco di luce che si apre dalla foto quando la card si scopre
        const hall = el(fx, 'cosm-ent-aula is-hole', `--hx:${Math.round(G.cx)}px;--hy:${Math.round(G.cy)}px`);
        A(hall, [{ opacity: 0 }, { opacity: .92, offset: at(280) }, { opacity: .92, offset: at(1100) }, { opacity: .6, offset: at(2000) }, { opacity: 0 }], { duration: END, easing: 'ease-in-out' });
        A(hall, [{ '--hole': '0px' }, { '--hole': '0px', offset: at(980) }, { '--hole': `${Math.round(Math.hypot(G.W, G.H) * 1.1)}px` }], { duration: END, easing: 'cubic-bezier(.5,0,.3,1)', composite: 'add' });
        // gli stendardi ai lati della card (nelle anteprime strette: sui bordi della card)
        const cL = G.kx - G.cw / 2, cT = G.ky - G.ch / 2, bw = Math.round(Math.max(44, Math.min(150, G.cw * .3))), gap = Math.max(10, G.cw * .05);
        let xs = [cL - gap - bw, cL + G.cw + gap];
        if (xs[0] < 4 || xs[1] + bw > G.W - 4) xs = [cL + 6, cL + G.cw - 6 - bw];
        const top = Math.max(10, cT - 14), bh = Math.round(Math.min(G.ch * 1.02, G.H - top - 30));
        xs.forEach((x, i) => {
            const rod = el(fx, 'cosm-ent-rod', `left:${x - 9}px;top:${top - 7}px;width:${bw + 18}px`);
            const ban = el(fx, 'cosm-ent-banner', `left:${x}px;top:${top}px;width:${bw}px;height:${bh}px`);
            const cloth = el(ban, 'cosm-ent-banner-cloth');
            el(cloth, 'cosm-ent-banner-emblem'); el(ban, 'cosm-ent-tassel l'); el(ban, 'cosm-ent-tassel r');
            const roll = el(fx, 'cosm-ent-banner-roll', `left:${x - 3}px;top:${top - 5}px;width:${bw + 6}px`);
            const d = i * 60;
            A(rod, [{ opacity: 0, transform: 'scaleX(.6)' }, { opacity: 0, offset: at(80 + d) }, { opacity: 1, transform: 'none', offset: at(300 + d) }, { opacity: 1, offset: at(2450) }, { opacity: 0 }], { duration: END, easing: 'ease-out' });
            const shut = 'inset(-8px -14px 100% -14px)', open = 'inset(-8px -14px -34px -14px)';
            A(ban, [{ clipPath: shut }, { clipPath: shut, offset: at(260 + d) }, { clipPath: open, offset: at(960 + d) }, { clipPath: open, offset: at(2120) }, { clipPath: shut, offset: at(2640) }, { clipPath: shut }], { duration: END, easing: 'cubic-bezier(.45,0,.25,1)' });
            A(ban, [{ transform: 'rotate(0deg)' }, { transform: `rotate(${i ? 1.1 : -1.1}deg)`, offset: at(1100) }, { transform: `rotate(${i ? -.6 : .6}deg)`, offset: at(1900) }, { transform: 'rotate(0deg)' }], { duration: END, easing: 'ease-in-out' });
            A(roll, [{ opacity: 0, transform: 'translateY(0)' }, { opacity: 0, offset: at(240 + d) }, { opacity: 1, offset: at(300 + d) }, { opacity: 1, transform: `translateY(${bh}px)`, offset: at(960 + d) }, { opacity: 0, transform: `translateY(${bh + 10}px)`, offset: at(1060 + d) },
                { opacity: 0, transform: `translateY(${bh + 10}px)`, offset: at(2080) }, { opacity: 1, transform: `translateY(${bh}px)`, offset: at(2140) }, { opacity: 1, transform: 'translateY(0)', offset: at(2640) }, { opacity: 0, transform: 'translateY(0)' }], { duration: END, easing: 'cubic-bezier(.45,0,.25,1)' });
        });
        // la card si scopre dalla foto
        A(card, [{ opacity: 0 }, { opacity: 0, offset: at(950) }, { opacity: 1, offset: at(1520) }, { opacity: 1 }], { duration: END, easing: 'ease-out' });
        // il sigillo di ceralacca sotto la foto: cade, si imprime, l'anello della pressione
        const ws = Math.max(16, G.ar * .48), wy = G.cy + G.ar * 1.06;
        const wax = el(fx, 'cosm-ent-wax', `width:${ws}px;height:${ws}px;left:${G.cx - ws / 2}px;top:${wy - ws / 2}px`);
        A(wax, [{ opacity: 0, transform: 'translateY(-60%) scale(1.8) rotate(-16deg)' }, { opacity: 0, transform: 'translateY(-60%) scale(1.8) rotate(-16deg)', offset: at(1430) },
            { opacity: 1, transform: 'translateY(0) scale(1) rotate(0deg)', offset: at(1640) }, { opacity: 1, transform: 'scale(1)', offset: at(2280) }, { opacity: 0, transform: 'scale(1)' }], { duration: END, easing: 'cubic-bezier(.6,0,.4,1)' });
        const ring = el(fx, 'cosm-ent-wax-ring', `width:${ws * 1.3}px;height:${ws * 1.3}px;left:${G.cx - ws * .65}px;top:${wy - ws * .65}px`);
        A(ring, [{ opacity: 0, transform: 'scale(.7)' }, { opacity: 0, transform: 'scale(.7)', offset: at(1630) }, { opacity: .85, transform: 'scale(1)', offset: at(1680) }, { opacity: 0, transform: 'scale(2.3)', offset: at(2150) }, { opacity: 0, transform: 'scale(2.3)' }], { duration: END, easing: 'ease-out' });
        // il riflesso d'oro, dentro la card
        const sb = el(card, 'cosm-ent-sheenbox'); extras.push(sb);
        A(el(sb, 'cosm-ent-sheenband'), [{ transform: 'translateX(-120%)' }, { transform: 'translateX(-120%)', offset: at(1760) }, { transform: 'translateX(120%)', offset: at(2520) }, { transform: 'translateX(120%)' }], { duration: END, easing: 'cubic-bezier(.4,0,.2,1)' });
        burst('proclama');
        return END;
    };


    // Caos Cremisi (R10): la lacerazione vera. Un velo nero di stoffa copre la pagina dal primo fotogramma; sulla foto
    // si accende una crepa rovente che corre fino ai bordi; le due meta' si scostano (i bordi strappati bruciano, le
    // fibre si tendono e si spezzano), da dentro esce la luce cremisi; le due meta' cadono girando, escono braci e fumo,
    // la card resta. Clic = salta.
    const CC_HOT_E = [[255, 246, 214], [255, 190, 96], [255, 122, 47], [227, 18, 47], [90, 8, 16]];
    const ccTempE = (k) => {
        const f = Math.min(.999, Math.max(0, k)) * (CC_HOT_E.length - 1), i = Math.floor(f), u = f - i, a = CC_HOT_E[i], b = CC_HOT_E[i + 1];
        return [Math.round(a[0] + (b[0] - a[0]) * u), Math.round(a[1] + (b[1] - a[1]) * u), Math.round(a[2] + (b[2] - a[2]) * u)];
    };
    E.lacerazione = ({ fx, card, A, burst, G }) => {
        const END = 2700, at = (ms) => Math.min(1, ms / END);
        const sm = (a, b, x) => { const k = Math.min(1, Math.max(0, (x - a) / (b - a))); return k * k * (3 - 2 * k); };
        // lo strappo: dall'alto in basso attraverso la foto, un po' inclinato, con i denti irregolari (piu' fitti sulla foto)
        const top = [G.cx + G.H * .2, -24], bot = [G.cx - G.H * .2, G.H + 24], r = rngOf(7), pts = [top];
        let k = 0;
        while (k < 1) {
            const near = Math.abs(top[1] + (bot[1] - top[1]) * k - G.cy) < G.ar * 2;
            k = Math.min(1, k + (near ? .012 : .022) + r() * (near ? .02 : .045));
            const off = (r() - .5) * (r() < .18 ? 34 : 14) * Math.max(.7, G.k);
            pts.push([top[0] + (bot[0] - top[0]) * k + off, top[1] + (bot[1] - top[1]) * k]);
        }
        const dx = bot[0] - top[0], dy = bot[1] - top[1], dl = Math.hypot(dx, dy), n = [dy / dl, -dx / dl]; // n: verso la meta' di destra
        let ic = 0; pts.forEach(([, y], i) => { if (Math.abs(y - G.cy) < Math.abs(pts[ic][1] - G.cy)) ic = i; });
        // il moto delle due meta': si scostano (0,55–0,9 s), poi cadono girando e svaniscono
        const half = (t, side) => {
            const e = sm(.55, .9, t), f = Math.max(0, t - .9), d = (e * 20 + f * 70) * G.k;
            return { dx: side * n[0] * d, dy: side * n[1] * d + 1400 * G.k * f * f, rot: side * (e * 1.4 + f * 18) * Math.PI / 180, op: 1 - sm(1.25, 1.6, t) };
        };
        const move = (p, h) => { const x = p[0] - G.cx, y = p[1] - G.cy, c = Math.cos(h.rot), s = Math.sin(h.rot); return [G.cx + x * c - y * s + h.dx, G.cy + x * s + y * c + h.dy]; };
        const fibers = [];
        for (let i = 2; i < pts.length - 2; i++) { const m = Math.abs(i - ic) < 14 ? 3 : 1; for (let j = 0; j < m; j++) if (r() < .7) fibers.push({ p: [pts[i][0] + (r() - .5) * 6, pts[i][1] + (r() - .5) * 6], snap: (8 + r() * 34) * G.k, w: .6 + r() * .9 }); }
        const P = { pts, ic, n, half, move, fibers };
        P.glow = eclGlow(32, [[0, 'rgba(255,240,210,1)'], [.3, 'rgba(255,122,47,.55)'], [1, 'rgba(227,18,47,0)']]);
        P.smoke = eclSprite(64, 64, (g) => { const rr = rngOf(5); for (let i = 0; i < 10; i++) { const x = 32 + (rr() - .5) * 26, y = 32 + (rr() - .5) * 26, q = 10 + rr() * 14, gr = g.createRadialGradient(x, y, 0, x, y, q); gr.addColorStop(0, i < 4 ? 'rgba(110,26,24,.3)' : 'rgba(40,24,24,.32)'); gr.addColorStop(1, 'rgba(30,14,14,0)'); g.fillStyle = gr; g.fillRect(0, 0, 64, 64); } });
        G.cc = P;
        // la luce da dentro (sta sotto le due meta': si vede solo nello strappo)
        const rift = el(fx, 'cosm-ent-rift', `--hx:${Math.round(G.cx)}px;--hy:${Math.round(G.cy)}px`);
        A(rift, [{ opacity: 0 }, { opacity: 0, offset: at(520) }, { opacity: 1, offset: at(700) }, { opacity: 1, offset: at(900) }, { opacity: 0, offset: at(1350) }, { opacity: 0 }], { duration: END, easing: 'ease-in-out' });
        // le due meta': stoffa nera con le fibre, il bordo strappato che brucia; il moto e' quello di half() campionato
        const list = pts.map((p) => p.map((v) => v.toFixed(1)).join(',')).join(' ');
        const O = 80; // le meta' sono 80 px piu' grandi della pagina per lato (vedi .cosm-ent-shard): le coordinate si spostano di O
        const poly = (side) => (side < 0 ? [[-O, -O], ...pts, [-O, G.H + O]] : [[G.W + O, -O], ...pts, [G.W + O, G.H + O]]).map((p) => `${(p[0] + O).toFixed(1)}px ${(p[1] + O).toFixed(1)}px`).join(', ');
        for (const side of [-1, 1]) {
            const sh = el(fx, 'cosm-ent-shard', `clip-path: polygon(${poly(side)}); transform-origin: ${(G.cx + O).toFixed(1)}px ${(G.cy + O).toFixed(1)}px`);
            const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
            svg.setAttribute('class', 'cosm-ent-rim'); svg.setAttribute('viewBox', `${-O} ${-O} ${G.W + 2 * O} ${G.H + 2 * O}`); svg.setAttribute('preserveAspectRatio', 'none');
            svg.innerHTML = `<polyline class="g" points="${list}"/><polyline class="o" points="${list}"/><polyline class="c" points="${list}"/>`;
            sh.appendChild(svg);
            const frames = [];
            for (let i = 0; i <= 54; i++) { const t = i / 54 * END / 1000, h = half(t, side); frames.push({ transform: `translate(${h.dx.toFixed(1)}px, ${h.dy.toFixed(1)}px) rotate(${(h.rot * 180 / Math.PI).toFixed(2)}deg)`, opacity: h.op }); }
            A(sh, frames, { duration: END, easing: 'linear' });
            A(svg, [{ opacity: 0 }, { opacity: 0, offset: at(540) }, { opacity: 1, offset: at(640) }, { opacity: 1 }], { duration: END });
        }
        // la card: c'e' gia' quando la luce da dentro si spegne
        A(card, [{ opacity: 0 }, { opacity: 0, offset: at(600) }, { opacity: 1, offset: at(1100) }, { opacity: 1 }], { duration: END, easing: 'ease-out' });
        A(card, [{ transform: 'none' }, { transform: 'none', offset: at(560) }, { transform: 'translate(-3px, 2px)', offset: at(610) }, { transform: 'translate(2px, -1px)', offset: at(680) }, { transform: 'none', offset: at(780) }, { transform: 'none' }], { duration: END });
        burst('lacerazione');
        return END;
    };


    // Sakura (Folata di Hanami): scende la notte e sale la luna, i rami entrano dagli angoli, un fiore si apre
    // attorno alla foto, la folata gira attorno alla card e la card si apre in un cerchio che parte dalla foto.
    E.hanami = ({ fx, card, A, burst, G }) => {
        hanamiPetals(); // gli sprite pronti prima del primo fotogramma: niente scatto all'inizio
        const ease = 'cubic-bezier(.22,1,.36,1)';
        const night = el(fx, 'cosm-ent-night is-hole', `--hx:${Math.round(G.cx)}px;--hy:${Math.round(G.cy)}px`);
        A(night, [{ opacity: 0 }, { opacity: .9, offset: .12 }, { opacity: .9, offset: .55 }, { opacity: 0 }], { duration: 2000, easing: 'ease-in-out' });
        // la luce si apre dalla foto mentre la card compare: la card e' gia' chiara, la notte resta attorno
        A(night, [{ '--hole': '0px' }, { '--hole': '0px', offset: .22 }, { '--hole': `${Math.round(Math.hypot(G.W, G.H))}px` }], { duration: 1700, easing: 'cubic-bezier(.55,0,.25,1)', composite: 'add' });
        const ms = Math.min(G.W, G.H) * .13;
        const moon = el(fx, 'cosm-ent-moonrise', `width:${ms}px;height:${ms}px;left:${G.W * .78 - ms / 2}px;top:${G.H * .16 - ms / 2}px`);
        A(moon, [{ opacity: 0, transform: 'translateY(30px)' }, { opacity: 1, transform: 'none', offset: .3 }, { opacity: 1, offset: .62 }, { opacity: 0 }], { duration: 1900, easing: ease });
        const bw = Math.min(G.W * .6, 560);
        const l = el(fx, 'cosm-ent-branch l', `width:${bw}px;height:${bw * .23}px`), r = el(fx, 'cosm-ent-branch r', `width:${bw}px;height:${bw * .23}px`);
        A(l, [{ transform: 'translate(-30%, -100%) rotate(-5deg)', opacity: 0 }, { transform: 'none', opacity: 1, offset: .3 }, { transform: 'none', opacity: 1, offset: .66 }, { transform: 'translate(-4%, -24%)', opacity: 0 }], { duration: 1900, easing: ease });
        A(r, [{ transform: 'scaleX(-1) translate(-30%, -100%) rotate(-5deg)', opacity: 0 }, { transform: 'scaleX(-1)', opacity: 1, offset: .3 }, { transform: 'scaleX(-1)', opacity: 1, offset: .66 }, { transform: 'scaleX(-1) translate(-4%, -24%)', opacity: 0 }], { duration: 1900, easing: ease });
        const cr = `${Math.round(G.acx)}px ${Math.round(G.acy)}px`;
        A(card, [{ clipPath: `circle(0px at ${cr})`, opacity: 1 }, { clipPath: `circle(${Math.round(G.ar * 1.1)}px at ${cr})`, offset: .35 }, { clipPath: `circle(${Math.round(Math.hypot(G.cw, G.ch))}px at ${cr})` }], { duration: 1300, delay: 360, easing: 'cubic-bezier(.55,0,.25,1)', fill: 'both' });
        burst('hanami');
        // La folata finisce dopo la notte: l'ultimo petalo parte a 0,83 s e vive fino a 2,05 s, quindi
        // l'ingresso dura finche' l'ultimo si e' spento da solo (prima durava 2,1 s e i petali sparivano a meta' volo).
        return 2900;
    };

    // R8: l'ingresso su misura. Il file del pannello compare su un velo scuro tinto del colore scelto,
    // poi il profilo si scopre (dissolvenza, zoom o tendina con un filo del colore). Dura 1-4 s.
    const SM_MEDIA = /^\/(img|vid)\/cosmetici\/[a-z0-9][a-z0-9._-]{0,150}\.(png|apng|gif|webp|jpe?g|svg|mp4|webm)$/;
    E.su_misura = ({ fx, card, A, G, design }) => {
        const d = design || {};
        const src = typeof d.src === 'string' && SM_MEDIA.test(d.src) ? d.src : '';
        const col = Array.isArray(d.c) && /^#[0-9a-f]{6}$/.test(d.c[0]) ? d.c[0] : '#f5f5f7';
        const total = Math.max(1, Math.min(4, Math.round(+d.du || 3))) * 1000;
        const out = Math.min(700, total * .35);
        const at = (total - out) / total;
        const stage = el(fx, 'cosm-ent-sm', `--smc:${col}`);
        if (src) {
            const video = /\.(mp4|webm)$/.test(src);
            const media = document.createElement(video ? 'video' : 'img');
            if (video) { media.muted = true; media.playsInline = true; media.preload = 'auto'; media.setAttribute('disablepictureinpicture', ''); }
            else { media.alt = ''; media.decoding = 'async'; }
            media.src = src;
            stage.appendChild(media);
            if (video) media.play().catch(() => {});
            A(media, [{ opacity: 0, transform: 'scale(.94)' }, { opacity: 1, transform: 'scale(1)' }], { duration: 380, easing: EASE });
        }
        if (d.rv === 'wipe') {
            A(stage, [{ clipPath: 'inset(0 0 0 0)' }, { clipPath: 'inset(0 0 0 0)', offset: at }, { clipPath: 'inset(0 0 0 100%)' }], { duration: total, easing: 'cubic-bezier(.7,0,.2,1)' });
            const line = el(fx, 'cosm-ent-sm-line', `background:${col};color:${col}`);
            A(line, [{ opacity: 0, transform: 'translateX(0)' }, { opacity: 0, transform: 'translateX(0)', offset: at - .001 }, { opacity: 1, transform: 'translateX(0)', offset: at }, { opacity: 1, transform: `translateX(${Math.round(G.W)}px)` }], { duration: total, easing: 'cubic-bezier(.7,0,.2,1)' });
            A(card, [{ transform: 'scale(.985)' }, { transform: 'scale(.985)', offset: at }, { transform: 'scale(1)' }], { duration: total, easing: EASE });
        } else if (d.rv === 'zoom') {
            A(stage, [{ opacity: 1, transform: 'scale(1)' }, { opacity: 1, transform: 'scale(1)', offset: at }, { opacity: 0, transform: 'scale(1.12)' }], { duration: total, easing: 'cubic-bezier(.55,0,.25,1)' });
            A(card, [{ opacity: 0, transform: 'scale(.9)' }, { opacity: 0, transform: 'scale(.9)', offset: at }, { opacity: 1, transform: 'scale(1)' }], { duration: total + 150, easing: EASE });
        } else {
            A(stage, [{ opacity: 1 }, { opacity: 1, offset: at }, { opacity: 0 }], { duration: total, easing: 'ease-in-out' });
            A(card, [{ opacity: 0, filter: 'blur(8px)' }, { opacity: 0, filter: 'blur(8px)', offset: at }, { opacity: 1, filter: 'blur(0px)' }], { duration: total + 150, easing: EASE });
        }
        return total + 150;
    };

    /* ── Motore ───────────────────────────────────────────────────────── */
    function play(name, opts = {}) {
        const card = opts.card;
        if (!card || !E[name]) return null;
        const avatar = opts.avatar || null;
        const host = opts.host || null;
        const lang = opts.lang || document.documentElement.lang || 'it';

        const fx = document.createElement('div');
        fx.className = 'cosm-ent' + (host ? ' is-local' : '');
        fx.setAttribute('aria-hidden', 'true');
        // Sul profilo le regole per i figli di <body> (assets/css/profile.css) rendono ogni
        // elemento absolute con z-index 4, sotto la pagina con la card (z-index 100): saltano
        // solo chi ha position: fixed scritto nel suo style. Cosi' l'ingresso resta davanti.
        if (!host) fx.style.position = 'fixed';
        const tintM = /^\s*(-?\d{1,3})\s*,\s*(\d{1,3})\s*$/.exec(String(opts.tint || '')); // varianti di colore
        if (tintM && (+tintM[1] !== 0 || +tintM[2] !== 100)) fx.style.filter = `hue-rotate(${Math.max(-180, Math.min(180, +tintM[1]))}deg) saturate(${Math.max(20, Math.min(300, +tintM[2]))}%)`;
        (host || document.body).appendChild(fx);
        const canvas = document.createElement('canvas');
        fx.appendChild(canvas);

        const box = fx.getBoundingClientRect();
        const cardBox = card.getBoundingClientRect();
        const av = (avatar || card).getBoundingClientRect();
        const G = {
            W: box.width, H: box.height,
            cx: av.left - box.left + av.width / 2, cy: av.top - box.top + av.height / 2, ar: Math.max(16, av.width / 2),
            kx: cardBox.left - box.left + cardBox.width / 2, ky: cardBox.top - box.top + cardBox.height / 2,
            acx: av.left - cardBox.left + av.width / 2, acy: av.top - cardBox.top + av.height / 2,
            k: Math.min(2, Math.max(.45, box.width / 420)), small: box.width < 420, cw: cardBox.width, ch: cardBox.height,
        };

        const anims = [];
        const extras = [];
        const A = (target, frames, o) => {
            o = Object.assign({ fill: 'both' }, o);
            // Con piu' di due tappe la curva vale per ogni tappa, non per tutta l'animazione.
            if (frames.length > 2 && o.easing) {
                frames = frames.map((f, i) => (i < frames.length - 1 && !f.easing ? Object.assign({ easing: o.easing }, f) : f));
                delete o.easing;
            }
            const a = target.animate(frames, o);
            anims.push(a);
            return a;
        };
        const bursts = [];
        const total = REDUCED
            ? (A(card, [{ opacity: 0 }, { opacity: 1 }], { duration: 200 }), 200)
            : E[name]({ fx, card, avatar, A, G, lang, extras, burst: (k) => bursts.push(k), design: opts.design });

        const dpr = Math.min(1.5, window.devicePixelRatio || 1);
        canvas.width = Math.max(1, Math.round(G.W * dpr)); canvas.height = Math.max(1, Math.round(G.H * dpr));
        const g = canvas.getContext('2d');
        const draw = (t) => { g.setTransform(dpr, 0, 0, dpr, 0, 0); g.clearRect(0, 0, G.W, G.H); bursts.forEach((k) => { g.save(); BURSTS[k](g, t, G); g.restore(); }); };

        let raf = 0, done = false, timer = 0;
        const cleanup = () => {
            if (done) return;
            done = true;
            cancelAnimationFrame(raf); clearTimeout(timer);
            anims.forEach((a) => a.cancel());
            extras.forEach((x) => x.remove());
            fx.remove();
            document.removeEventListener('pointerdown', skip, true);
            document.removeEventListener('keydown', skip, true);
        };
        const skip = () => cleanup();

        if (opts.seek != null) {
            anims.forEach((a) => { a.pause(); a.currentTime = opts.seek * 1000; });
            draw(opts.seek);
            return { cleanup, total };
        }
        const t0 = performance.now();
        // Se i fotogrammi rallentano (telefono lento), le particelle si dimezzano: meglio meno petali che scatti.
        let prev = t0, slowRun = 0;
        const loop = (now) => {
            const t = (now - t0) / 1000;
            if (now - prev > 24) { if (++slowRun >= 3) G.thin = 2; } else slowRun = 0;
            prev = now;
            draw(t);
            // Le ultime particelle si spengono piano prima che il livello sparisca: niente stacco netto alla fine.
            const left = total + 150 - t * 1000;
            if (left < 350) canvas.style.opacity = String(Math.max(0, left / 350));
            if (t * 1000 < total + 200) raf = requestAnimationFrame(loop);
        };
        if (bursts.length) raf = requestAnimationFrame(loop);
        timer = setTimeout(cleanup, total + 250);
        if (!host) {
            document.addEventListener('pointerdown', skip, true);
            document.addEventListener('keydown', skip, true);
        }
        return { cleanup, total };
    }

    /** Una volta per sessione per chiave (es. il profilo che si apre). */
    function once(name, key, opts) {
        const k = 'cripsum.entrata.' + key;
        try { if (sessionStorage.getItem(k)) return null; sessionStorage.setItem(k, '1'); } catch (e) { /* senza storage parte comunque */ }
        const go = () => play(name, opts);
        if (COIN.complete || name !== 'oro') return go();
        COIN.addEventListener('load', go, { once: true });
        return null;
    }

    window.CripsumEntrance = { play, once, names: Object.keys(E), ready: () => (COIN.complete ? Promise.resolve() : new Promise((r) => { COIN.onload = r; COIN.onerror = r; })) };
})();
