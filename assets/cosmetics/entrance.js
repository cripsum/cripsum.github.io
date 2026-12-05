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
        // Prisma: schegge di luce nei colori dello spettro, lungo il ventaglio.
        rifrazione(g, t, G) {
            const r = rngOf(17), cols = ['255,143,168', '255,207,90', '80,214,160', '106,168,255', '210,150,255'];
            g.globalCompositeOperation = 'lighter';
            for (let i = 0; i < 46; i++) {
                const c = cols[i % 5], a = G.beam + (r() - .5) * .9 + (i % 5 - 2) * .08, v = (260 + r() * 420) * G.k, delay = .32 + r() * .12, life = .55 + r() * .35;
                const tt = t - delay; if (tt <= 0 || tt > life) continue;
                const d = v * tt * (1 - tt / life * .45), x = G.cx + Math.cos(a) * (G.ar * .4 + d), y = G.cy + Math.sin(a) * (G.ar * .4 + d);
                g.strokeStyle = `rgba(${c},${(1 - tt / life) * .9})`; g.lineWidth = 1.6;
                g.beginPath(); g.moveTo(x, y); g.lineTo(x - Math.cos(a) * 14, y - Math.sin(a) * 14); g.stroke();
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

    E.eclissi = ({ fx, card, A, G }) => {
        const moon = el(fx, 'cosm-ent-moon', `width:${G.ar * 2.1}px;height:${G.ar * 2.1}px;left:${G.cx - G.ar * 1.05}px;top:${G.cy - G.ar * 1.05}px`);
        A(moon, [{ transform: 'translateX(-260%)' }, { transform: 'translateX(0)', offset: .5 }, { transform: 'translateX(0)', offset: .6 }, { transform: 'translateX(260%)' }], { duration: 1400, easing: 'cubic-bezier(.45,0,.3,1)' });
        const corona = el(fx, 'cosm-ent-corona', `width:${G.ar * 4.4}px;height:${G.ar * 4.4}px;left:${G.cx - G.ar * 2.2}px;top:${G.cy - G.ar * 2.2}px`);
        A(corona, [{ opacity: 0, transform: 'scale(.5)' }, { opacity: 1, transform: 'scale(1)', offset: .35 }, { opacity: 0, transform: 'scale(1.25)' }], { duration: 760, delay: 620, easing: EASE });
        A(el(fx, 'cosm-ent-dark'), [{ opacity: 0 }, { opacity: .75, offset: .45 }, { opacity: .75, offset: .55 }, { opacity: 0 }], { duration: 1400 });
        A(card, [{ opacity: .35 }, { opacity: .35, offset: .5 }, { opacity: 1 }], { duration: 1300 });
        return 1450;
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

    // Prisma: un raggio bianco arriva sulla foto e si apre nei colori, la card compare dietro il ventaglio.
    E.rifrazione = ({ fx, card, A, burst, G }) => {
        const len = Math.hypot(G.cx, G.cy) + 40, ang = Math.atan2(G.cy + 20, G.cx + 20);
        G.beam = ang;
        const beam = el(fx, 'cosm-ent-beam', `width:${len}px;left:${G.cx - len}px;top:${G.cy - 1.5}px;transform-origin:100% 50%;transform:rotate(${ang}rad)`);
        A(beam, [{ transform: `rotate(${ang}rad) scaleX(0)`, opacity: 1 }, { transform: `rotate(${ang}rad) scaleX(1)`, opacity: 1, offset: .45 }, { transform: `rotate(${ang}rad) scaleX(1)`, opacity: 0 }], { duration: 700, easing: 'cubic-bezier(.5,0,.2,1)' });
        const size = Math.max(G.W, G.H) * 1.2;
        const fan = el(fx, 'cosm-ent-fan', `width:${size}px;height:${size}px;left:${G.cx - size / 2}px;top:${G.cy - size / 2}px`);
        const fa = ang + Math.PI / 2; // il ventaglio del conic-gradient punta in alto: lo si gira sulla direzione del raggio
        A(fan, [{ opacity: 0, transform: `rotate(${fa}rad) scale(.2)` }, { opacity: .9, transform: `rotate(${fa}rad) scale(.75)`, offset: .35 }, { opacity: 0, transform: `rotate(${fa + .25}rad) scale(1.1)` }], { duration: 900, delay: 300, easing: EASE });
        A(card, [{ opacity: 0, transform: 'scale(.96)' }, { opacity: 0, offset: .3 }, { opacity: 1, transform: 'none' }], { duration: 1000, easing: EASE });
        burst('rifrazione');
        return 1350;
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
