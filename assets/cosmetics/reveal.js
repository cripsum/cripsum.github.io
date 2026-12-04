/* Shop Godos — lo sblocco dopo l'acquisto (piano § 6.5, tavola 5).
 *
 *   CripsumReveal.play({
 *       rarity: 'mitico', avatar: '/includes/get_pfp.php?id=12', frame: {t, p, r} | null,
 *       name: 'Corona d\'Eclissi', label: 'Mitico', sub: 'Cornice · ora è tua',
 *       pieces: [{ icon: 'fa-regular fa-circle' }, …]   (solo per i Set)
 *       equipLabel, closeLabel, skipLabel, onEquip(), onClose()
 *   })
 *   CripsumReveal.sound()        acceso o spento (ricordato)
 *   CripsumReveal.sound(false)   lo spegne
 *
 * Circa 2,2 s; un clic fuori dai pulsanti salta alla fine; Esc chiude. Il
 * suono e' sintetizzato al momento (Web Audio, nessun file). Con movimento
 * ridotto: dissolvenza.
 */
(function () {
    'use strict';
    if (window.CripsumReveal) return;

    const REDUCED = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const KEY = 'cripsum.shopgodos.suono';
    const COLORS = {
        comune: { css: '#9ca3af', rgb: ['156,163,175', '230,232,236', '255,255,255'], n: 16 },
        raro: { css: '#38bdf8', rgb: ['56,189,248', '186,230,253', '255,255,255'], n: 28 },
        epico: { css: '#c084fc', rgb: ['192,132,252', '226,200,255', '255,255,255'], n: 46, wave: true },
        leggendario: { css: '#fbbf24', rgb: ['255,217,138', '255,246,224', '255,200,120', '255,255,255'], n: 80, wave: true, flash: true },
        mitico: { css: '#f4f1ea', rgb: ['255,255,255', '255,217,226', '255,243,201', '210,247,234', '214,231,255'], n: 120, wave: true, flash: true },
    };
    const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    function sound(value) {
        try {
            if (value === undefined) return localStorage.getItem(KEY) !== '0';
            localStorage.setItem(KEY, value ? '1' : '0');
            return !!value;
        } catch (e) { return value !== false; }
    }

    /* Un accordo breve, diverso per rarita'. */
    function chime(rarity) {
        if (!sound()) return;
        const Ctx = window.AudioContext || window.webkitAudioContext;
        if (!Ctx) return;
        try {
            const ctx = new Ctx();
            const notes = {
                comune: [523.25, 659.25], raro: [523.25, 659.25, 783.99], epico: [587.33, 739.99, 880],
                leggendario: [523.25, 659.25, 783.99, 1046.5], mitico: [440, 554.37, 659.25, 880, 1108.73],
            }[rarity] || [523.25, 659.25];
            const master = ctx.createGain();
            master.gain.value = .16;
            master.connect(ctx.destination);
            const long = rarity === 'leggendario' || rarity === 'mitico';
            if (long) {
                // Coda: un'eco breve.
                const delay = ctx.createDelay(); delay.delayTime.value = .18;
                const fb = ctx.createGain(); fb.gain.value = .32;
                delay.connect(fb); fb.connect(delay); delay.connect(master);
                master._tail = delay;
            }
            notes.forEach((f, i) => {
                const t0 = ctx.currentTime + i * (long ? .085 : .06);
                for (const [type, mult, vol] of [['triangle', 1, .55], ['sine', 2, .12]]) {
                    const o = ctx.createOscillator(); o.type = type; o.frequency.value = f * mult;
                    const g = ctx.createGain();
                    g.gain.setValueAtTime(0, t0); g.gain.linearRampToValueAtTime(vol, t0 + .012); g.gain.exponentialRampToValueAtTime(.0008, t0 + (long ? 1.6 : 1.0));
                    o.connect(g); g.connect(master); if (master._tail) g.connect(master._tail);
                    o.start(t0); o.stop(t0 + (long ? 1.7 : 1.1));
                }
            });
            setTimeout(() => ctx.close(), 2600);
        } catch (e) { /* niente audio: va bene lo stesso */ }
    }

    function burst(canvas, t, spec, W, H, cx, cy, ar) {
        const g = canvas.getContext('2d');
        const dpr = Math.min(1.5, window.devicePixelRatio || 1);
        g.setTransform(dpr, 0, 0, dpr, 0, 0); g.clearRect(0, 0, W, H);
        if (t <= 0) return;
        let s = 7;
        const rnd = () => { s = (s * 1664525 + 1013904223) >>> 0; return s / 4294967296; };
        if (spec.flash) {
            const k = Math.max(0, 1 - Math.abs(t - .05) / .25);
            if (k > 0) { const gr = g.createRadialGradient(cx, cy, 0, cx, cy, Math.max(W, H) * .6); gr.addColorStop(0, `rgba(255,250,235,${.45 * k})`); gr.addColorStop(1, 'rgba(0,0,0,0)'); g.fillStyle = gr; g.fillRect(0, 0, W, H); }
        }
        if (spec.wave && t < .9) { g.strokeStyle = `rgba(${spec.rgb[0]},${(1 - t / .9) * .8})`; g.lineWidth = 2.5 * (1 - t); g.beginPath(); g.arc(cx, cy, ar + t * 260, 0, Math.PI * 2); g.stroke(); }
        g.globalCompositeOperation = 'lighter';
        for (let i = 0; i < spec.n; i++) {
            const a = rnd() * Math.PI * 2, sp = 90 + rnd() * 260, life = .8 + rnd() * 1.1, sz = 1.2 + rnd() * 2.6, c = spec.rgb[Math.floor(rnd() * spec.rgb.length)];
            if (t > life) continue;
            const k = t / life, d = sp * t * (1 - k * .45);
            const x = cx + Math.cos(a) * (ar * .9 + d), y = cy + Math.sin(a) * (ar * .9 + d) + 60 * t * t;
            g.fillStyle = `rgba(${c},${(1 - k) * .95})`; g.beginPath(); g.arc(x, y, sz * (1 - k * .5), 0, Math.PI * 2); g.fill();
            g.strokeStyle = `rgba(${c},${(1 - k) * .4})`; g.lineWidth = sz * .6; g.beginPath(); g.moveTo(x, y); g.lineTo(x - Math.cos(a) * 14 * (1 - k), y - Math.sin(a) * 14 * (1 - k)); g.stroke();
        }
    }

    function play(o) {
        const spec = COLORS[o.rarity] || COLORS.comune;
        const size = Math.min(170, Math.round(window.innerWidth * .38));
        const lod = size > 96 ? 'l' : 'm';
        const frameHtml = o.frame && window.CripsumCosm ? window.CripsumCosm.frame(o.frame, lod) : '';
        const pieces = Array.isArray(o.pieces) ? o.pieces : [];

        const root = document.createElement('div');
        root.className = 'cosm-rv';
        root.setAttribute('role', 'dialog');
        root.setAttribute('aria-modal', 'true');
        root.setAttribute('aria-label', o.name || '');
        root.style.setProperty('--rv', spec.css);
        root.innerHTML = `<canvas aria-hidden="true"></canvas>
            <div class="cosm-rv-in">
                <div class="cosm-rv-stage"><span class="cosm-av cosm-rv-sil" style="--s:${size}px"><img src="${esc(o.avatar)}" alt="">${frameHtml}</span>
                <svg class="cosm-rv-ring" viewBox="0 0 100 100" aria-hidden="true"><circle cx="50" cy="50" r="41.6" pathLength="100" stroke-dasharray="0 100" transform="rotate(-90 50 50)"/></svg></div>
                <div class="cosm-rv-label">${esc(o.label || '')}</div>
                <div class="cosm-rv-name">${esc(o.name || '')}</div>
                ${o.sub ? `<div class="cosm-rv-sub">${esc(o.sub)}</div>` : ''}
                ${pieces.length ? `<div class="cosm-rv-pieces">${pieces.map((p) => `<span class="cosm-rv-piece"><i class="${esc(p.icon || 'fa-solid fa-star')}" aria-hidden="true"></i></span>`).join('')}</div>` : ''}
                <div class="cosm-rv-btns">
                    <button type="button" class="cosm-rv-btn pri" data-rv="equip">${esc(o.equipLabel || 'Equipaggia subito')}</button>
                    <button type="button" class="cosm-rv-btn sec" data-rv="close">${esc(o.closeLabel || 'Continua a guardare')}</button>
                </div>
            </div>
            <div class="cosm-rv-skip">${esc(o.skipLabel || '')}</div>`;
        document.body.appendChild(root);

        const canvas = root.querySelector('canvas');
        const W = window.innerWidth, H = window.innerHeight;
        const dpr = Math.min(1.5, window.devicePixelRatio || 1);
        canvas.width = W * dpr; canvas.height = H * dpr;
        const av = root.querySelector('.cosm-av');
        const ring = root.querySelector('circle');
        const frame = root.querySelector('.cosm-f');
        const textEls = [...root.querySelectorAll('.cosm-rv-label, .cosm-rv-name, .cosm-rv-sub, .cosm-rv-pieces')];
        const btns = root.querySelector('.cosm-rv-btns');
        const skipHint = root.querySelector('.cosm-rv-skip');
        const anims = [];
        const A = (el, frames, opts) => { if (!el) return null; const a = el.animate(frames, Object.assign({ fill: 'both' }, opts)); anims.push(a); return a; };

        const box = av.getBoundingClientRect();
        const cx = box.left + box.width / 2, cy = box.top + box.height / 2, ar = box.width / 2;
        const prevFocus = document.activeElement;
        let raf = 0, closed = false;

        const finish = () => {
            anims.forEach((a) => a.finish());
            av.classList.remove('cosm-rv-sil');
            root.querySelectorAll('.cosm-rv-piece').forEach((p) => p.classList.add('is-on'));
            cancelAnimationFrame(raf);
            burst(canvas, 99, spec, W, H, cx, cy, ar);
            root.querySelector('[data-rv="equip"]').focus();
        };
        const close = (equip) => {
            if (closed) return;
            closed = true;
            cancelAnimationFrame(raf);
            root.remove();
            document.removeEventListener('keydown', onKey, true);
            if (prevFocus && prevFocus.focus) prevFocus.focus();
            if (equip && o.onEquip) o.onEquip(); else if (!equip && o.onClose) o.onClose();
        };
        const onKey = (e) => { if (e.key === 'Escape') { e.preventDefault(); close(false); } };
        document.addEventListener('keydown', onKey, true);
        root.addEventListener('click', (e) => {
            const b = e.target.closest('[data-rv]');
            if (b) { close(b.dataset.rv === 'equip'); return; }
            finish();
        });

        if (REDUCED) {
            skipHint.hidden = true;
            av.classList.remove('cosm-rv-sil');
            A(root.querySelector('.cosm-rv-in'), [{ opacity: 0 }, { opacity: 1 }], { duration: 200 });
            root.querySelectorAll('.cosm-rv-piece').forEach((p) => p.classList.add('is-on'));
            ring.setAttribute('stroke-dasharray', '100 100');
            root.querySelector('[data-rv="equip"]').focus();
            chime(o.rarity);
            return { close };
        }

        // 0–0,15 s fondo; 0,15–0,75 s cerchio; 0,75 s raffica; 0,8–1,1 s il pezzo; 1,0–1,5 s testi; da 1,6 s i pulsanti.
        A(root, [{ opacity: 0 }, { opacity: 1 }], { duration: 150 });
        A(ring, [{ strokeDasharray: '0 100' }, { strokeDasharray: '100 100' }], { duration: 600, delay: 150, easing: 'cubic-bezier(.6,0,.3,1)' });
        A(ring, [{ opacity: 1 }, { opacity: 0 }], { duration: 400, delay: 900, fill: 'forwards' });
        A(av, [{ transform: 'scale(.94)' }, { transform: 'scale(1.04)', offset: .4 }, { transform: 'scale(1)' }], { duration: 650, delay: 720, easing: 'cubic-bezier(.16,1,.3,1)' });
        A(frame, [{ opacity: 0, transform: 'scale(.85)' }, { opacity: 1, transform: 'scale(1)' }], { duration: 420, delay: 760, easing: 'cubic-bezier(.16,1,.3,1)' });
        textEls.forEach((t, i) => A(t, [{ opacity: 0, transform: 'translateY(10px)' }, { opacity: 1, transform: 'none' }], { duration: 450, delay: 1000 + i * 90, easing: 'cubic-bezier(.16,1,.3,1)' }));
        A(btns, [{ opacity: 0, transform: 'translateY(8px)' }, { opacity: 1, transform: 'none' }], { duration: 400, delay: 1600, easing: 'cubic-bezier(.16,1,.3,1)' });
        // A pulsanti comparsi non c'e' piu' niente da saltare.
        A(skipHint, [{ opacity: 1 }, { opacity: 0 }], { duration: 300, delay: 1500 });
        setTimeout(() => { if (!closed) av.classList.remove('cosm-rv-sil'); }, 750);
        root.querySelectorAll('.cosm-rv-piece').forEach((p, i) => setTimeout(() => { if (!closed) p.classList.add('is-on'); }, 850 + i * 150));
        setTimeout(() => { if (!closed) chime(o.rarity); }, 740);
        setTimeout(() => { if (!closed) root.querySelector('[data-rv="equip"]').focus({ preventScroll: true }); }, 1650);

        const t0 = performance.now();
        const loop = (now) => {
            const t = (now - t0) / 1000 - .75;
            burst(canvas, t, spec, W, H, cx, cy, ar);
            if (t < 2.2) raf = requestAnimationFrame(loop);
        };
        raf = requestAnimationFrame(loop);
        return { close, finish };
    }

    window.CripsumReveal = { play, sound, chime };
})();
