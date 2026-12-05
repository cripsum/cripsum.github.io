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

    /* Particelle al tempo t, sempre uguali (seme fisso). G: geometria nel riquadro dell'entrata. */
    const BURSTS = {
        petali(g, t, G) {
            const r = rngOf(11), n = G.small ? 40 : 64;
            for (let i = 0; i < n; i++) {
                const a = r() * Math.PI * 2, v = (160 + r() * 300) * G.k, rot0 = r() * 6, vr = (r() - .5) * 9, s = (5 + r() * 6) * Math.max(.7, G.k), delay = r() * .12, life = 1.1 + r() * .5;
                const tt = t - delay; if (tt <= 0 || tt > life) continue;
                const d = v * (1 - Math.exp(-2.6 * tt)) / 2.6;
                const x = G.cx + Math.cos(a) * (G.ar * .6 + d) + Math.sin(tt * 3 + i) * 8, y = G.cy + Math.sin(a) * (G.ar * .6 + d) + 90 * G.k * tt * tt;
                g.save(); g.translate(x, y); g.rotate(rot0 + vr * tt); g.scale(1, Math.cos(tt * 5 + i));
                g.globalAlpha = Math.min(1, (life - tt) * 2.5) * .95;
                const gr = g.createLinearGradient(0, -s, 0, s); gr.addColorStop(0, '#ffe8ee'); gr.addColorStop(1, '#ff9fb6');
                g.fillStyle = gr; petal(g, s); g.restore();
            }
        },
        oro(g, t, G) {
            if (!COIN.complete || !COIN.naturalWidth) return;
            const r = rngOf(23), n = G.small ? 46 : 70;
            for (let i = 0; i < n; i++) {
                const x = r() * G.W, y0 = -40 - r() * G.H * .9, v0 = (260 + r() * 260) * Math.max(1, G.H / 500), s = (16 + r() * 14) * Math.max(.8, G.k), ph = r() * 6, delay = r() * .25;
                const tt = t - delay; if (tt <= 0) continue;
                const y = y0 + v0 * tt + 700 * Math.max(1, G.H / 500) * tt * tt;
                if (y > G.H + 30) continue;
                g.save(); g.translate(x, y); g.scale(Math.cos(ph + tt * 9), 1); g.globalAlpha = .96; g.drawImage(COIN, -s / 2, -s / 2, s, s); g.restore();
            }
        },
        fulmine(g, t, G) {
            const r = rngOf(5);
            g.globalCompositeOperation = 'lighter';
            for (let i = 0; i < 26; i++) {
                const a = r() * Math.PI * 2, v = (220 + r() * 380) * G.k, delay = .14 + r() * .05, life = .35 + r() * .35;
                const tt = t - delay; if (tt <= 0 || tt > life) continue;
                const d = v * tt * (1 - tt / life * .5), x = G.cx + Math.cos(a) * (G.ar + d), y = G.cy + Math.sin(a) * (G.ar + d);
                g.strokeStyle = `rgba(214,236,255,${1 - tt / life})`; g.lineWidth = 2;
                g.beginPath(); g.moveTo(x, y); g.lineTo(x - Math.cos(a) * 12, y - Math.sin(a) * 12); g.stroke();
            }
        },
        portale(g, t, G) {
            const r = rngOf(9);
            g.globalCompositeOperation = 'lighter';
            for (let i = 0; i < 40; i++) {
                const a0 = r() * Math.PI * 2, R0 = Math.max(G.W, G.H) * (.45 + r() * .3), w = 3 + r() * 3, life = .7 + r() * .3;
                if (t > life) continue;
                const k = t / life, rad = R0 * (1 - k * k), a = a0 + w * t;
                g.fillStyle = `rgba(245,245,247,${Math.sin(k * Math.PI) * .9})`;
                g.beginPath(); g.arc(G.cx + Math.cos(a) * rad, G.cy + Math.sin(a) * rad, 1.6, 0, Math.PI * 2); g.fill();
            }
        },
        cristallo(g, t, G) {
            if (t < .74) return;
            const r = rngOf(31);
            g.globalCompositeOperation = 'lighter';
            for (let i = 0; i < 30; i++) {
                const a = r() * Math.PI * 2, v = (120 + r() * 260) * G.k, life = .45 + r() * .3, tt = t - .74;
                if (tt > life) continue;
                const x = G.kx + Math.cos(a) * (40 + v * tt), y = G.ky + Math.sin(a) * (40 + v * tt) + 200 * tt * tt;
                g.fillStyle = `rgba(234,252,255,${1 - tt / life})`;
                g.save(); g.translate(x, y); g.rotate(a); g.fillRect(-3, -1, 6, 2); g.restore();
            }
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
        proclama(g, t, G) {
            const r = rngOf(29);
            for (let i = 0; i < 36; i++) {
                const a = r() * Math.PI * 2, v = (40 + r() * 90) * G.k, delay = .5 + r() * .2, life = .9 + r() * .4;
                const tt = t - delay; if (tt <= 0 || tt > life) continue;
                const x = G.cx + Math.cos(a) * (G.ar * 1.3 + v * tt), y = G.cy + Math.sin(a) * (G.ar * 1.3 + v * tt) - 20 * tt;
                const s = (2 + r() * 2.5) * Math.max(.8, G.k);
                g.save(); g.translate(x, y); g.rotate(a + tt * 3); g.globalAlpha = Math.sin(Math.min(1, tt / life) * Math.PI);
                g.fillStyle = r() < .5 ? '#ffe7ad' : '#d6a84f'; g.fillRect(-s / 2, -s / 2, s, s); g.restore();
            }
        },
        // Caos Cremisi: braci che escono dallo strappo e salgono.
        lacerazione(g, t, G) {
            const r = rngOf(41);
            g.globalCompositeOperation = 'lighter';
            for (let i = 0; i < 70; i++) {
                const k = r(), px = G.tear[0][0] + (G.tear[1][0] - G.tear[0][0]) * k, py = G.tear[0][1] + (G.tear[1][1] - G.tear[0][1]) * k;
                const a = (r() < .5 ? -1 : 1) * (.3 + r() * .9) + G.tearNormal, v = (120 + r() * 260) * G.k, delay = .4 + r() * .15, life = .6 + r() * .6;
                const tt = t - delay; if (tt <= 0 || tt > life) continue;
                const x = px + Math.cos(a) * v * tt, y = py + Math.sin(a) * v * tt - 140 * G.k * tt * tt;
                const hot = r() < .4;
                g.fillStyle = hot ? `rgba(255,200,140,${1 - tt / life})` : `rgba(227,18,47,${(1 - tt / life) * .9})`;
                g.beginPath(); g.arc(x, y, hot ? 1.6 : 2.2, 0, Math.PI * 2); g.fill();
            }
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

    // Dissolvenza (R6): prima solo una dissolvenza. Ora il buio copre la pagina e una luce si apre dalla foto
    // verso fuori; la card esce dal buio mettendosi a fuoco e il contenuto sale piano, uno dopo l'altro.
    E.dissolvenza = ({ fx, card, A, G }) => {
        const dark = el(fx, 'cosm-ent-dark is-hole', `--hx:${Math.round(G.cx)}px;--hy:${Math.round(G.cy)}px`);
        A(dark, [{ opacity: .94 }, { opacity: .94, offset: .45 }, { opacity: 0 }], { duration: 1500, easing: 'ease-in-out' });
        A(dark, [{ '--hole': '0px' }, { '--hole': '0px', offset: .12 }, { '--hole': `${Math.round(Math.hypot(G.W, G.H))}px` }], { duration: 1400, easing: 'cubic-bezier(.55,0,.25,1)', composite: 'add' });
        const gs = G.ar * 5;
        const glint = el(fx, 'cosm-ent-glint', `width:${gs}px;height:${gs}px;left:${G.cx - gs / 2}px;top:${G.cy - gs / 2}px`);
        A(glint, [{ opacity: 0, transform: 'scale(.3)' }, { opacity: 1, transform: 'scale(1)', offset: .35 }, { opacity: 0, transform: 'scale(1.5)' }], { duration: 1000, easing: 'ease-out' });
        A(card, [{ opacity: 0, filter: 'blur(12px)', transform: 'scale(.985)' }, { opacity: 1, filter: 'blur(0px)', transform: 'none' }], { duration: 900, delay: 120, easing: EASE });
        [...card.children].filter((ch) => !ch.classList.contains('cosm-k-l')).forEach((ch, i) => A(ch, [{ opacity: 0, transform: 'translateY(10px)' }, { opacity: 1, transform: 'none' }], { duration: 650, delay: 260 + Math.min(i, 8) * 80, easing: EASE }));
        return 1500;
    };

    E.sipario = ({ fx, card, A }) => {
        const l = el(fx, 'cosm-ent-curtain l'), r = el(fx, 'cosm-ent-curtain r'), line = el(fx, 'cosm-ent-seam');
        A(line, [{ opacity: 0, transform: 'scaleY(.2)' }, { opacity: 1, transform: 'scaleY(1)', offset: .3 }, { opacity: 0, transform: 'scaleY(1)' }], { duration: 520 });
        A(l, [{ transform: 'translateX(0)' }, { transform: 'translateX(-102%)' }], { duration: 950, delay: 180, easing: 'cubic-bezier(.7,0,.2,1)' });
        A(r, [{ transform: 'translateX(0)' }, { transform: 'translateX(102%)' }], { duration: 950, delay: 180, easing: 'cubic-bezier(.7,0,.2,1)' });
        A(card, [{ transform: 'scale(.97)' }, { transform: 'scale(1)' }], { duration: 900, delay: 300, easing: EASE });
        return 1250;
    };

    E.avvio = ({ fx, card, A, lang }) => {
        const term = el(fx, 'cosm-ent-term');
        const lines = lang === 'en'
            ? ['> boot cripsum.profile', '> load avatar ......... ok', '> load name ........... ok', '> render_']
            : ['> boot cripsum.profile', '> carica foto ......... ok', '> carica nome ......... ok', '> render_'];
        lines.forEach((txt, i) => { const ln = el(term, 'cosm-ent-line'); ln.textContent = txt; A(ln, [{ clipPath: 'inset(0 100% 0 0)' }, { clipPath: 'inset(0 0 0 0)' }], { duration: 160, delay: 40 + i * 120, easing: 'steps(12)' }); });
        A(term, [{ opacity: 1 }, { opacity: 1, offset: .55 }, { opacity: 0 }], { duration: 900 });
        A(card, [{ clipPath: 'inset(0 0 100% 0)' }, { clipPath: 'inset(0 0 0% 0)' }], { duration: 420, delay: 520, easing: 'steps(14)' });
        A(card, [{ transform: 'none' }, { transform: 'translateX(4px)', offset: .2 }, { transform: 'translateX(-3px)', offset: .4 }, { transform: 'translateX(2px)', offset: .6 }, { transform: 'none' }], { duration: 300, delay: 900 });
        A(el(fx, 'cosm-ent-scan'), [{ transform: 'translateY(-10%)' }, { transform: 'translateY(1100%)' }], { duration: 420, delay: 520, easing: 'steps(14)' });
        A(el(fx, 'cosm-ent-ghost'), [{ opacity: 0 }, { opacity: .8, transform: 'translateX(-5px)', offset: .3 }, { opacity: .5, transform: 'translateX(4px)', offset: .6 }, { opacity: 0 }], { duration: 320, delay: 900 });
        return 1300;
    };

    E.petali = ({ card, avatar, A, burst }) => {
        A(card, [{ opacity: 0, transform: 'scale(.92)' }, { opacity: 1, transform: 'scale(1)' }], { duration: 700, easing: EASE });
        if (avatar) A(avatar, [{ transform: 'scale(.6)' }, { transform: 'scale(1.06)', offset: .55 }, { transform: 'scale(1)' }], { duration: 650, easing: EASE });
        burst('petali');
        return 1500;
    };

    E.cristallo = ({ fx, A, burst }) => {
        const frost = el(fx, 'cosm-ent-frost');
        A(frost, [{ opacity: 0, transform: 'scale(1.06)' }, { opacity: 1, transform: 'scale(1)', offset: .45 }, { opacity: 1 }], { duration: 740, easing: EASE, fill: 'forwards' });
        A(frost, [{ opacity: 1 }, { opacity: 0 }], { duration: 10, delay: 740, fill: 'forwards' });
        const cracks = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        cracks.setAttribute('viewBox', '0 0 100 100'); cracks.setAttribute('preserveAspectRatio', 'none'); cracks.setAttribute('class', 'cosm-ent-cracks');
        cracks.innerHTML = '<path d="M50 50 L18 8 M50 50 L88 14 M50 50 L96 62 M50 50 L64 98 M50 50 L10 80 M50 50 L2 40 M30 26 L40 14 M70 30 L84 34 M74 62 L86 82 M28 66 L16 62"/>';
        fx.appendChild(cracks);
        cracks.querySelectorAll('path').forEach((p) => A(p, [{ strokeDashoffset: 300 }, { strokeDashoffset: 0 }], { duration: 220, delay: 520, easing: 'ease-out' }));
        A(cracks, [{ opacity: 1 }, { opacity: 1, offset: .6 }, { opacity: 0 }], { duration: 760, fill: 'forwards' });
        ['0% 0%, 18% 8%, 50% 50%, 2% 40%', '18% 8%, 88% 14%, 50% 50%', '88% 14%, 100% 0%, 100% 62%, 96% 62%, 50% 50%', '96% 62%, 100% 100%, 64% 98%, 50% 50%',
            '64% 98%, 0% 100%, 10% 80%, 50% 50%', '10% 80%, 0% 100%, 0% 40%, 2% 40%, 50% 50%', '0% 0%, 18% 8%, 50% 0%, 88% 14%, 100% 0%', '0% 40%, 2% 40%, 0% 0%'].forEach((poly, i, all) => {
            const sh = el(fx, 'cosm-ent-frost', `clip-path: polygon(${poly})`);
            const a = (i / all.length) * Math.PI * 2 + .4;
            A(sh, [{ opacity: 0 }, { opacity: 1, transform: 'none', offset: .01 }, { opacity: 0, transform: `translate(${Math.cos(a) * 70}px, ${Math.sin(a) * 70 + 40}px) rotate(${(i % 2 ? 1 : -1) * 18}deg) scale(.9)` }], { duration: 560, delay: 740, easing: 'cubic-bezier(.3,.2,.4,1)' });
        });
        burst('cristallo');
        return 1400;
    };

    E.fulmine = ({ fx, card, A, burst, G }) => {
        A(el(fx, 'cosm-ent-dark'), [{ opacity: 1 }, { opacity: 1, offset: .35 }, { opacity: 0 }], { duration: 520 });
        const bolt = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        bolt.setAttribute('class', 'cosm-ent-bolt');
        bolt.setAttribute('viewBox', `0 0 ${G.W} ${G.H}`);
        const pts = [[G.cx + 30, -10], [G.cx - 10, G.cy * .35], [G.cx + 22, G.cy * .45], [G.cx - 18, G.cy * .78], [G.cx + 8, G.cy * .82], [G.cx, G.cy - G.ar * .9]];
        const list = pts.map((p) => p.join(',')).join(' ');
        bolt.innerHTML = `<polyline class="glow" points="${list}"/><polyline points="${list}"/>`;
        fx.appendChild(bolt);
        bolt.querySelectorAll('polyline').forEach((p) => A(p, [{ strokeDashoffset: 2000 }, { strokeDashoffset: 0 }], { duration: 90, delay: 110, easing: 'linear' }));
        A(bolt, [{ opacity: 1 }, { opacity: 1, offset: .5 }, { opacity: 0 }], { duration: 420, delay: 110 });
        A(el(fx, 'cosm-ent-flash'), [{ opacity: 0 }, { opacity: .85, offset: .1 }, { opacity: 0 }], { duration: 380, delay: 190 });
        A(card, [{ opacity: 0 }, { opacity: 1 }], { duration: 10, delay: 200, fill: 'backwards' });
        A(card, [{ transform: 'none' }, { transform: 'translate(-5px, 2px)', offset: .15 }, { transform: 'translate(4px, -2px)', offset: .35 }, { transform: 'translate(-2px, 1px)', offset: .6 }, { transform: 'none' }], { duration: 380, delay: 200 });
        burst('fulmine');
        return 1100;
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


    E.oro = ({ card, A, burst, extras }) => {
        A(card, [{ opacity: 0, transform: 'translateY(10px)' }, { opacity: 0, offset: .25 }, { opacity: 1, transform: 'none' }], { duration: 900, easing: EASE });
        const sheen = el(card, 'cosm-ent-sheen');
        extras.push(sheen);
        A(sheen, [{ transform: 'translateX(-120%)' }, { transform: 'translateX(120%)' }], { duration: 650, delay: 820, easing: 'cubic-bezier(.4,0,.2,1)' });
        burst('oro');
        return 1500;
    };

    E.portale = ({ fx, card, A, burst, G }) => {
        const cr = `${Math.round(G.acx)}px ${Math.round(G.acy)}px`;
        A(card, [{ clipPath: `circle(0px at ${cr})` }, { clipPath: `circle(${Math.round(G.ar * 1.4)}px at ${cr})`, offset: .45 }, { clipPath: `circle(150% at ${cr})` }], { duration: 1000, easing: 'cubic-bezier(.6,0,.2,1)' });
        const size = Math.min(G.W, G.H) * .64;
        const ring = el(fx, 'cosm-ent-ring', `width:${size}px;height:${size}px;left:${G.cx}px;top:${G.cy}px`);
        A(ring, [{ transform: 'translate(-50%,-50%) scale(0)', opacity: 1 }, { transform: 'translate(-50%,-50%) scale(.6)', opacity: 1, offset: .45 }, { transform: 'translate(-50%,-50%) scale(3.2)', opacity: 0 }], { duration: 1200, easing: 'cubic-bezier(.6,0,.2,1)' });
        burst('portale');
        return 1300;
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
    E.proclama = ({ fx, card, A, burst, extras, G }) => {
        A(el(fx, 'cosm-ent-dark'), [{ opacity: .85 }, { opacity: .85, offset: .45 }, { opacity: 0 }], { duration: 1300 });
        const w = G.ar * 3.3;
        const box = `width:${w}px;height:${w}px;left:${G.cx - w / 2}px;top:${G.cy - w / 2}px`;
        const l = el(fx, 'cosm-ent-wreath l', box), r = el(fx, 'cosm-ent-wreath r', box);
        A(l, [{ opacity: 0, transform: 'rotate(-70deg) scale(.9)' }, { opacity: 1, transform: 'rotate(0deg) scale(1)', offset: .4 }, { opacity: 1, offset: .75 }, { opacity: 0, transform: 'scale(1.06)' }], { duration: 1450, easing: EASE });
        A(r, [{ opacity: 0, transform: 'rotate(70deg) scale(.9)' }, { opacity: 1, transform: 'rotate(0deg) scale(1)', offset: .4 }, { opacity: 1, offset: .75 }, { opacity: 0, transform: 'scale(1.06)' }], { duration: 1450, easing: EASE });
        const ring = el(fx, 'cosm-ent-goldring', `width:${G.ar * 2.4}px;height:${G.ar * 2.4}px;left:${G.cx - G.ar * 1.2}px;top:${G.cy - G.ar * 1.2}px`);
        A(ring, [{ opacity: 0, transform: 'scale(.8)' }, { opacity: 1, transform: 'scale(1)', offset: .3 }, { opacity: 0, transform: 'scale(1.9)' }], { duration: 800, delay: 520, easing: EASE });
        A(card, [{ opacity: .2 }, { opacity: .2, offset: .35 }, { opacity: 1 }], { duration: 1150, easing: EASE });
        const sheen = el(card, 'cosm-ent-sheen');
        extras.push(sheen);
        A(sheen, [{ transform: 'translateX(-120%)' }, { transform: 'translateX(120%)' }], { duration: 700, delay: 950, easing: 'cubic-bezier(.4,0,.2,1)' });
        burst('proclama');
        return 1700;
    };

    // Caos Cremisi: il buio si strappa lungo una linea frastagliata che passa sulla foto, le due meta' si aprono, escono le braci.
    E.lacerazione = ({ fx, card, A, burst, G }) => {
        const top = [G.cx + G.H * .28, -10], bot = [G.cx - G.H * .28, G.H + 10];
        G.tear = [top, bot];
        G.tearNormal = Math.atan2(bot[1] - top[1], bot[0] - top[0]) - Math.PI / 2;
        const r = rngOf(7), pts = [];
        // Uno strappo vero: tratti di lunghezza diversa, rientranze irregolari, ogni tanto un dente piu' lungo.
        let k = 0;
        pts.push([top[0], top[1]]);
        while (k < 1) { k = Math.min(1, k + .025 + r() * .06); const off = (r() - .5) * (r() < .2 ? 46 : 22); pts.push([top[0] + (bot[0] - top[0]) * k + off, top[1] + (bot[1] - top[1]) * k]); }
        const poly = (side) => (side < 0 ? [[-20, -20], ...pts, [-20, G.H + 20]] : [[G.W + 20, -20], ...pts, [G.W + 20, G.H + 20]]).map((p) => `${p[0].toFixed(0)}px ${p[1].toFixed(0)}px`).join(', ');
        const a = el(fx, 'cosm-ent-half', `clip-path: polygon(${poly(-1)})`), b = el(fx, 'cosm-ent-half', `clip-path: polygon(${poly(1)})`);
        const nx = Math.cos(G.tearNormal) * 90 * G.k, ny = Math.sin(G.tearNormal) * 90 * G.k;
        A(a, [{ transform: 'none', opacity: 1 }, { transform: 'none', opacity: 1, offset: .4 }, { transform: `translate(${-nx}px, ${-ny}px) rotate(-3deg)`, opacity: 0 }], { duration: 1050, easing: 'cubic-bezier(.5,0,.3,1)' });
        A(b, [{ transform: 'none', opacity: 1 }, { transform: 'none', opacity: 1, offset: .4 }, { transform: `translate(${nx}px, ${ny}px) rotate(3deg)`, opacity: 0 }], { duration: 1050, easing: 'cubic-bezier(.5,0,.3,1)' });
        const crack = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        crack.setAttribute('class', 'cosm-ent-crack');
        crack.setAttribute('viewBox', `0 0 ${G.W} ${G.H}`);
        const list = pts.map((p) => p.map((v) => v.toFixed(0)).join(',')).join(' ');
        crack.innerHTML = `<polyline class="w" points="${list}"/><polyline class="c" points="${list}"/><polyline class="h" points="${list}"/>`;
        fx.appendChild(crack);
        crack.querySelectorAll('polyline').forEach((p) => A(p, [{ strokeDashoffset: 3000 }, { strokeDashoffset: 0 }], { duration: 360, easing: 'cubic-bezier(.6,0,.4,1)' }));
        A(crack, [{ opacity: 1 }, { opacity: 1, offset: .45 }, { opacity: 0 }], { duration: 900 });
        A(card, [{ transform: 'none' }, { transform: 'translate(-4px, 2px)', offset: .2 }, { transform: 'translate(3px, -2px)', offset: .45 }, { transform: 'none' }], { duration: 340, delay: 420 });
        burst('lacerazione');
        return 1400;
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
    const SM_MEDIA = /^\/(img|vid)\/cosmetici\/[a-z0-9][a-z0-9._-]{0,150}\.(png|gif|webp|jpe?g|svg|mp4|webm)$/;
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
