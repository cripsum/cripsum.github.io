/*
 * Cripsum™ — Rewind 2026: motore delle storie.
 *
 * Nato dal prototipo approvato (proposte-home/rewind-bozze). Le slide stanno
 * in rewind-slides.js, le card in rewind-cards.js, l'avvio in rewind.js.
 *
 * Il tempo della storia avanza con requestAnimationFrame e tutte le attese
 * usano l'orologio dei fotogrammi (document.timeline), non setTimeout: cosi'
 * le animazioni CSS, quelle in JavaScript e lo scorrere delle slide restano
 * sincronizzate anche quando il browser rallenta (e nelle riprese, dove il
 * tempo avanza un fotogramma alla volta).
 */
(() => {
    'use strict';

    const RW = window.RW = {};
    const params = new URLSearchParams(location.search);
    RW.params = params;
    RW.rec = params.has('rec');
    RW.lang = window.CRIPSUM_LANG === 'en' ? 'en' : 'it';
    /** Un testo nelle due lingue: L('italiano', 'english'). */
    RW.L = (it, en) => (RW.lang === 'en' ? en : it);
    RW.reduce = params.has('reduce') || matchMedia('(prefers-reduced-motion: reduce)').matches;

    // ── Tempo ──────────────────────────────────────────────────

    const waiters = [];
    RW.now = () => (document.timeline && document.timeline.currentTime != null) ? document.timeline.currentTime : performance.now();
    RW.wait = (ms) => new Promise((resolve) => {
        if (ms <= 0) { resolve(); return; }
        waiters.push({ until: RW.now() + ms, resolve });
    });

    const tickers = new Set();
    RW.onTick = (fn) => { tickers.add(fn); return () => tickers.delete(fn); };

    let last = null;
    const loop = (now) => {
        const dt = last == null ? 16.7 : Math.min(100, now - last);
        last = now;
        for (let i = waiters.length - 1; i >= 0; i--) {
            if (waiters[i].until <= now) {
                const w = waiters.splice(i, 1)[0];
                w.resolve();
            }
        }
        tickers.forEach((fn) => fn(now, dt));
        requestAnimationFrame(loop);
    };
    requestAnimationFrame(loop);

    /** Interpolazione libera a fotogrammi: fn(t) con t da 0 a 1. */
    RW.tween = (dur, fn, { delay = 0, ease = RW.ease.outExpo } = {}) => new Promise((resolve) => {
        let start = null;
        const off = RW.onTick((now) => {
            if (start == null) start = now + delay;
            if (now < start) return;
            const t = Math.min(1, (now - start) / dur);
            fn(ease(t), t);
            if (t >= 1) { off(); resolve(); }
        });
    });

    RW.ease = {
        linear: (t) => t,
        outExpo: (t) => (t >= 1 ? 1 : 1 - Math.pow(2, -10 * t)),
        outCubic: (t) => 1 - Math.pow(1 - t, 3),
        inOutCubic: (t) => (t < .5 ? 4 * t * t * t : 1 - Math.pow(-2 * t + 2, 3) / 2),
        outQuart: (t) => 1 - Math.pow(1 - t, 4),
    };

    // ── Testo ──────────────────────────────────────────────────

    RW.esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    RW.fmt = (n) => String(Math.round(n)).replace(/\B(?=(\d{3})+(?!\d))/g, '.');

    /** Una riga che sale da sotto una maschera. */
    RW.mask = (html, d = 0, cls = '') => `<span class="m ${cls}"><span style="--d:${d}ms">${html}</span></span>`;

    /** Parole che salgono una alla volta. **parola** diventa accento. */
    RW.words = (text, d0 = 0, step = 70) => {
        let i = 0;
        return String(text).split(/(\s+|<br>)/).map((tok) => {
            if (tok === '<br>') return '<br>';
            if (/^\s+$/.test(tok) || tok === '') return tok;
            const strong = /^\*\*(.+)\*\*([.,!?:;]?)$/.exec(tok);
            const inner = strong ? `<strong class="ac">${RW.esc(strong[1])}</strong>${strong[2]}` : RW.esc(tok);
            return `<span class="w"><span style="--d:${d0 + step * i++}ms">${inner}</span></span>`;
        }).join('');
    };

    // ── Contachilometri ────────────────────────────────────────

    /**
     * Cifre su rulli: girano piu' volte e si fermano da sinistra a destra.
     * L'ultima cifra gira di piu' e si ferma per ultima.
     */
    /**
     * Un numero enorme deve stare nella sua riga: 35.096 Godos ci stanno,
     * 1.234.567 no. Si misura il numero (con le cifre piu' larghe, come
     * mentre i rulli girano) e se supera lo spazio il carattere cala.
     */
    RW.fitBig = (el, str) => {
        el.style.fontSize = '';
        const room = el.parentElement ? el.parentElement.clientWidth : 0;
        if (!room) return;
        const probe = document.createElement('span');
        probe.textContent = String(str).replace(/\d/g, '8');
        probe.style.cssText = 'position:absolute;visibility:hidden;white-space:nowrap;font:inherit;letter-spacing:inherit';
        el.appendChild(probe);
        const wide = probe.offsetWidth;
        probe.remove();
        if (wide > room * .98) {
            el.style.fontSize = (parseFloat(getComputedStyle(el).fontSize) * room * .96 / wide) + 'px';
        }
    };

    RW.odometer = (el, value, { dur = 2600, delay = 0 } = {}) => {
        const str = typeof value === 'string' ? value : RW.fmt(value);
        el.classList.add('odo');
        el.textContent = '';
        RW.fitBig(el, str);
        if (RW.reduce) { el.textContent = str; return Promise.resolve(); }

        const digits = [...str].filter((c) => /\d/.test(c)).length;
        let k = 0;
        const anims = [];
        for (const ch of str) {
            if (!/\d/.test(ch)) {
                const sep = document.createElement('span');
                sep.className = 'odo-sep';
                sep.textContent = ch;
                el.appendChild(sep);
                continue;
            }
            const d = Number(ch);
            const cycles = 2 + k;
            const steps = cycles * 10 + d;
            const col = document.createElement('span');
            col.className = 'odo-c';
            const reel = document.createElement('span');
            reel.className = 'odo-r';
            let html = '';
            for (let s = 0; s <= steps; s++) html += `<span>${s % 10}</span>`;
            reel.innerHTML = html;
            col.appendChild(reel);
            el.appendChild(col);
            const share = digits > 1 ? k / (digits - 1) : 1;
            const timing = { duration: dur * (.6 + .4 * share), delay, easing: 'cubic-bezier(.12,.72,.1,1.02)', fill: 'both' };
            const spin = reel.animate([{ transform: 'translateY(0)' }, { transform: `translateY(${-steps * 1.04}em)` }], timing);
            // quando il rullo si ferma, la colonna si stringe sulla sua cifra
            spin.finished.then(() => {
                const probe = document.createElement('span');
                probe.textContent = String(d);
                probe.style.cssText = 'position:absolute;visibility:hidden;white-space:nowrap';
                el.appendChild(probe);
                const target = probe.getBoundingClientRect().width / (el.getBoundingClientRect().width / el.offsetWidth || 1);
                probe.remove();
                const from = col.offsetWidth;
                col.animate([{ width: from + 'px' }, { width: target + 'px' }], { duration: 420, easing: 'cubic-bezier(.16,1,.3,1)', fill: 'forwards' });
            }).catch(() => {});
            anims.push(spin);
            reel.animate([
                { filter: 'blur(0)' },
                { filter: 'blur(.045em)', offset: .12 },
                { filter: 'blur(.03em)', offset: .55 },
                { filter: 'blur(0)' },
            ], timing);
            k++;
        }
        return Promise.all(anims.map((a) => a.finished)).catch(() => {});
    };

    /** Numero che sale in un testo normale. */
    RW.count = (el, to, dur = 2000, { delay = 0, ease = RW.ease.outCubic, fmt = RW.fmt } = {}) => {
        if (RW.reduce) { el.textContent = fmt(to); return Promise.resolve(); }
        el.textContent = fmt(0);
        return RW.tween(dur, (e) => { el.textContent = fmt(to * e); }, { delay, ease });
    };

    // ── Strumenti per le transizioni ───────────────────────────

    RW.frame = null;
    RW.fx = null;
    RW.size = () => ({ w: RW.frame.clientWidth, h: RW.frame.clientHeight });

    /** Coordinate di un elemento rispetto al riquadro della storia. */
    RW.rect = (el) => {
        const f = RW.frame.getBoundingClientRect();
        const r = el.getBoundingClientRect();
        return { x: r.left - f.left, y: r.top - f.top, w: r.width, h: r.height, cx: r.left - f.left + r.width / 2, cy: r.top - f.top + r.height / 2 };
    };

    /**
     * Copia ferma di una slide, cosi' com'e' in questo istante.
     * commitStyles() scrive nello stile in linea il valore attuale di ogni
     * animazione: la copia non riparte da capo.
     */
    RW.freeze = (el) => {
        el.getAnimations({ subtree: true }).forEach((a) => { try { a.commitStyles(); } catch (_) {} });
        const c = el.cloneNode(true);
        c.classList.add('frozen');
        c.removeAttribute('data-entered');
        return c;
    };

    /** Il riquadro sobbalza (timbri, scontri). */
    RW.shake = (power = 1) => {
        if (RW.reduce) return Promise.resolve();
        const p = power * 1.4;
        return RW.frame.querySelector('[data-slides]').animate([
            { transform: 'translate(0,0)' },
            { transform: `translate(${-p}cqw, ${p * .6}cqw) rotate(${-.4 * power}deg)` },
            { transform: `translate(${p * .8}cqw, ${-p * .5}cqw) rotate(${.3 * power}deg)` },
            { transform: `translate(${-p * .4}cqw, ${p * .3}cqw)` },
            { transform: 'translate(0,0)' },
        ], { duration: 420, easing: 'cubic-bezier(.3,.7,.4,1)' }).finished;
    };

    /** Un dito finto che tocca (solo nelle riprese). */
    RW.fakeTap = async (x, y) => {
        const dot = document.createElement('div');
        dot.className = 'fx-tap';
        dot.style.left = x + 'px';
        dot.style.top = y + 'px';
        const ring = dot.cloneNode();
        ring.className = 'fx-tap-ring';
        RW.frame.append(dot, ring);
        dot.animate([{ transform: 'scale(.3)', opacity: 0 }, { transform: 'scale(1)', opacity: 1, offset: .35 }, { transform: 'scale(.82)', opacity: 1, offset: .6 }, { transform: 'scale(.82)', opacity: 0 }], { duration: 700, easing: 'ease-out', fill: 'forwards' });
        ring.animate([{ transform: 'scale(.6)', opacity: 0 }, { transform: 'scale(.8)', opacity: 1, offset: .4 }, { transform: 'scale(2.4)', opacity: 0 }], { duration: 800, easing: 'cubic-bezier(.16,1,.3,1)', fill: 'forwards' });
        await RW.wait(380);
        setTimeout(() => { dot.remove(); ring.remove(); }, 900);
    };

    /** Clicca davvero un elemento, mostrando il dito nelle riprese. */
    RW.autoPress = async (el) => {
        const r = RW.rect(el);
        await RW.fakeTap(r.cx, r.cy);
        el.dispatchEvent(new MouseEvent('click', { bubbles: true, clientX: r.cx + RW.frame.getBoundingClientRect().left, clientY: r.cy + RW.frame.getBoundingClientRect().top }));
    };

    /**
     * Un elemento della slide vecchia vola nella posizione di quello della
     * slide nuova (stesso data-morph). La copia viaggia sopra a tutto.
     */
    RW.morph = (from, to, { dur = 1150, delay = 0 } = {}) => {
        if (!from || !to || RW.reduce) { if (to) to.style.visibility = ''; return Promise.resolve(); }
        const a = RW.rect(from);
        const b = RW.rect(to);
        const ra = getComputedStyle(from).borderRadius;
        const rb = getComputedStyle(to).borderRadius;
        const clone = from.cloneNode(true);
        clone.classList.add('frozen', 'fx-keep');
        Object.assign(clone.style, {
            position: 'absolute', left: a.x + 'px', top: a.y + 'px', width: a.w + 'px', height: a.h + 'px',
            margin: '0', transform: 'none', objectFit: 'cover', zIndex: 8, visibility: 'visible',
        });
        RW.fx.appendChild(clone);
        from.style.visibility = 'hidden';
        to.style.visibility = 'hidden';
        // si animano posizione e misure, non la scala: l'immagine non si deforma
        const anim = clone.animate([
            { left: a.x + 'px', top: a.y + 'px', width: a.w + 'px', height: a.h + 'px', borderRadius: ra, transform: 'rotate(0deg)' },
            { transform: 'rotate(-4deg)', offset: .5 },
            { left: b.x + 'px', top: b.y + 'px', width: b.w + 'px', height: b.h + 'px', borderRadius: rb, transform: 'rotate(0deg)' },
        ], { duration: dur, delay, easing: 'cubic-bezier(.7,0,.2,1)', fill: 'forwards' });
        return anim.finished.then(() => {
            to.style.visibility = '';
            requestAnimationFrame(() => clone.remove());
        }).catch(() => { to.style.visibility = ''; clone.remove(); });
    };

    // ── Transizioni ────────────────────────────────────────────
    //
    // Ognuna riceve { el, prev, origin, go } e chiama go() nell'istante in
    // cui il contenuto della slide nuova deve cominciare a entrare.

    const bgOf = (el) => getComputedStyle(el).backgroundColor;
    const varOf = (el, name) => getComputedStyle(el).getPropertyValue(name).trim();
    const IO = 'cubic-bezier(.76,0,.24,1)';

    const T = RW.transitions = {};

    T.none = async ({ go }) => { go(); };

    T.fade = async ({ el, prev, go }) => {
        el.animate([{ opacity: 0 }, { opacity: 1 }], { duration: 450, easing: 'ease-out' });
        go();
        await RW.wait(450);
    };

    /** Il colore nuovo si allarga a cerchio dal punto toccato. */
    T.flood = async ({ el, prev, origin, go }) => {
        const { w, h } = RW.size();
        // senza un tocco il cerchio parte dal centro esatto del riquadro
        const x = origin ? origin.x : w / 2;
        const y = origin ? origin.y : h / 2;
        const r = Math.hypot(Math.max(x, w - x), Math.max(y, h - y)) + 4;
        const dur = 1150;
        const a = el.animate([
            { clipPath: `circle(0px at ${x}px ${y}px)` },
            { clipPath: `circle(${r}px at ${x}px ${y}px)` },
        ], { duration: dur, easing: 'cubic-bezier(.65,0,.15,1)', fill: 'both' });
        if (prev) {
            prev.animate([
                { transform: 'none', filter: 'brightness(1)' },
                { transform: 'scale(.9)', filter: 'brightness(.45)' },
            ], { duration: dur, easing: 'cubic-bezier(.65,0,.15,1)', fill: 'forwards' });
        }
        await RW.wait(520);
        go();
        await a.finished;
        a.cancel();
    };

    /** Indietro: la slide precedente rientra da sinistra. */
    T.back = async ({ el, prev, go }) => {
        const dur = 900;
        const a = el.animate([{ transform: 'translateX(-100%)' }, { transform: 'none' }], { duration: dur, easing: IO, fill: 'both' });
        if (prev) prev.animate([{ transform: 'none', filter: 'brightness(1)' }, { transform: 'translateX(30%)', filter: 'brightness(.5)' }], { duration: dur, easing: IO, fill: 'forwards' });
        await RW.wait(380);
        go();
        await a.finished;
        a.cancel();
    };

    /** Doppia tendina: righe nel colore d'accento, poi nel colore nuovo. */
    T.shutter = async ({ el, prev, go }) => {
        el.style.visibility = 'hidden';
        const N = 6;
        const ac = varOf(el, '--ac') || '#fff';
        const bg = bgOf(el);
        const bars = [];
        const anims = [];
        for (let i = 0; i < N; i++) {
            for (const [color, lag] of [[ac, 0], [bg, 150]]) {
                const b = document.createElement('div');
                b.className = 'fx-bar fx-bar--h';
                b.style.top = (i * 100 / N) + '%';
                b.style.height = (100 / N + .4) + '%';
                b.style.background = color;
                b.style.transform = 'scaleX(0)';
                RW.fx.appendChild(b);
                bars.push(b);
                anims.push(b.animate([{ transform: 'scaleX(0)' }, { transform: 'scaleX(1)' }], { duration: 720, delay: i * 55 + lag, easing: IO, fill: 'forwards' }));
            }
        }
        await Promise.all(anims.map((a) => a.finished));
        el.style.visibility = '';
        if (prev) prev.style.visibility = 'hidden';
        bars.forEach((b) => b.remove());
        go();
        await RW.wait(60);
    };

    /** Lama: la slide vecchia si taglia in diagonale e le due meta' volano via. */
    T.blade = async ({ el, prev, go }) => {
        if (!prev) { go(); return; }
        const { w, h } = RW.size();
        const ac = varOf(prev, '--ac') || '#fff';
        const a = RW.freeze(prev);
        const b = RW.freeze(prev);
        a.style.clipPath = 'polygon(0 0, 100% 0, 100% 40%, 0 60%)';
        b.style.clipPath = 'polygon(100% 40%, 100% 100%, 0 100%, 0 60%)';
        RW.fx.append(a, b);
        prev.style.visibility = 'hidden';

        const line = document.createElement('div');
        const len = Math.hypot(w, h * .2);
        const ang = Math.atan2(-h * .2, w) * 180 / Math.PI;
        Object.assign(line.style, { position: 'absolute', left: '0px', top: (h * .6) + 'px', width: len + 'px', height: '1cqw', marginTop: '-.5cqw', background: ac, transformOrigin: '0 50%', zIndex: 3 });
        line.style.transform = `rotate(${ang}deg) scaleX(0)`;
        RW.fx.appendChild(line);
        await line.animate([{ transform: `rotate(${ang}deg) scaleX(0)` }, { transform: `rotate(${ang}deg) scaleX(1)` }], { duration: 320, easing: 'cubic-bezier(.5,0,.2,1)', fill: 'forwards' }).finished;

        const dur = 1000;
        line.animate([{ opacity: 1 }, { opacity: 0 }], { duration: 200, fill: 'forwards' });
        a.animate([{ transform: 'none' }, { transform: 'translate(-10cqw, -72%) rotate(-7deg)' }], { duration: dur, easing: IO, fill: 'forwards' });
        const end = b.animate([{ transform: 'none' }, { transform: 'translate(10cqw, 72%) rotate(7deg)' }], { duration: dur, easing: IO, fill: 'forwards' });
        el.animate([{ transform: 'scale(1.14)', filter: 'brightness(.6)' }, { transform: 'none', filter: 'brightness(1)' }], { duration: dur + 200, easing: 'cubic-bezier(.16,1,.3,1)' });
        await RW.wait(420);
        go();
        await end.finished;
    };

    /** Il nastro si riavvolge: strisce che saltano, contatore all'indietro, accensione. */
    T.rewind = async ({ el, prev, go, player }) => {
        el.style.visibility = 'hidden';
        const strips = [];
        if (prev) {
            const N = 9;
            for (let i = 0; i < N; i++) {
                const c = RW.freeze(prev);
                c.style.clipPath = `inset(${(i * 100 / N).toFixed(3)}% 0 ${(100 - (i + 1) * 100 / N).toFixed(3)}% 0)`;
                RW.fx.appendChild(c);
                strips.push(c);
            }
            prev.style.visibility = 'hidden';
        }
        const SCRUB = 1050;
        strips.forEach((c, i) => {
            const dir = i % 2 ? 1 : -1;
            const amp = 1.4 + ((i * 7) % 5) * .7;
            c.animate([
                { transform: 'translate(0, 0)' },
                { transform: `translate(${dir * amp}cqw, -4%)`, offset: .14 },
                { transform: `translate(${-dir * amp * .5}cqw, -4%)`, offset: .24 },
                { transform: `translate(${dir * amp * 1.8}cqw, -13%)`, offset: .4 },
                { transform: `translate(${-dir * amp * 2.4}cqw, -13%)`, offset: .5 },
                { transform: `translate(${dir * amp * 4}cqw, -27%)`, offset: .68 },
                { transform: `translate(${-dir * amp * 3}cqw, -27%)`, offset: .76 },
                { transform: `translate(${dir * amp * 8}cqw, -55%)` },
            ], { duration: SCRUB, easing: 'linear', fill: 'forwards' });
            c.animate([{ filter: 'none' }, { filter: 'contrast(1.5) brightness(1.2)', offset: .5 }, { filter: 'contrast(2.2) brightness(.3)' }], { duration: SCRUB, fill: 'forwards' });
        });

        for (let i = 0; i < 2; i++) {
            const band = document.createElement('div');
            band.className = 'fx-band';
            RW.fx.appendChild(band);
            band.animate([{ top: '-15%' }, { top: '112%' }], { duration: 620, delay: i * 360, easing: 'linear', fill: 'both' });
        }

        const over = document.createElement('div');
        over.className = 'fx-rew';
        over.innerHTML = `
            <svg class="fx-rew__icon" viewBox="0 0 52 32"><path d="M24 2 2 16l22 14zM50 2 28 16l22 14z" fill="currentColor"/></svg>
            <div class="fx-rew__tc">00:00:00</div>
            <div class="fx-rew__lbl">${RW.L('Riavvolgo il tuo anno', 'Rewinding your year')}</div>`;
        RW.fx.appendChild(over);
        const tc = over.querySelector('.fx-rew__tc');
        over.animate([{ opacity: 0 }, { opacity: 0, offset: .3 }, { opacity: 1 }], { duration: 700, easing: 'ease-in', fill: 'forwards' });
        over.querySelector('svg').animate([{ transform: 'translateX(0)' }, { transform: 'translateX(-2cqw)' }, { transform: 'translateX(0)' }], { duration: 260, iterations: 6 });

        // il contatore riavvolge le date dell'anno, dall'ultimo giorno al primo
        const per = (player && player.data && player.data.period) || { start: '01.01.2026', end: '31.12.2026' };
        const parse = (x) => { const [g, m, y] = x.split('.').map(Number); return Date.UTC(y, m - 1, g); };
        const d1 = parse(per.end);
        const d0 = parse(per.start);
        player && player.setRewinding(true);
        RW.tween(SCRUB + 200, (e) => {
            const t = new Date(d1 - (d1 - d0) * e);
            tc.textContent = String(t.getUTCDate()).padStart(2, '0') + '.' + String(t.getUTCMonth() + 1).padStart(2, '0') + '.' + String(t.getUTCFullYear()).slice(2);
        }, { ease: RW.ease.inOutCubic });

        await RW.wait(SCRUB + 120);
        strips.forEach((c) => c.remove());
        RW.fx.querySelectorAll('.fx-band').forEach((b) => b.remove());

        // accensione: una riga che si apre in tutto lo schermo
        el.style.visibility = '';
        const on = el.animate([
            { clipPath: 'inset(49.6% 0 49.6% 0)', filter: 'brightness(3)' },
            { clipPath: 'inset(49.6% 0 49.6% 0)', filter: 'brightness(3)', offset: .25 },
            { clipPath: 'inset(0 0 0 0)', filter: 'brightness(1)' },
        ], { duration: 640, easing: 'cubic-bezier(.8,0,.2,1)', fill: 'both' });
        over.animate([{ opacity: 1 }, { opacity: 0 }], { duration: 300, fill: 'forwards' });
        player && player.setRewinding(false);
        await RW.wait(300);
        go();
        await on.finished;
        on.cancel();
        over.remove();
    };

    /** Censura: tre barre nere, il bollino 18+, poi si apre. */
    T.censor = async ({ el, prev, go }) => {
        el.style.visibility = 'hidden';
        const bars = [];
        const ins = [];
        for (let i = 0; i < 3; i++) {
            const b = document.createElement('div');
            b.className = 'censor';
            b.style.top = (i * 33.34) + '%';
            b.style.height = '33.4%';
            RW.fx.appendChild(b);
            bars.push(b);
            const from = i % 2 ? '100%' : '-100%';
            ins.push(b.animate([{ transform: `translateX(${from})` }, { transform: 'none' }], { duration: 640, delay: i * 110, easing: IO, fill: 'both' }));
        }
        await Promise.all(ins.map((a) => a.finished));
        const stamp = document.createElement('div');
        stamp.className = 'censor-heart';
        stamp.innerHTML = '<svg viewBox="0 0 24 24" width="100%" height="100%"><path d="M12 21s-7.5-4.6-9.6-9.3C.9 8.3 3 4.5 6.7 4.5c2.2 0 3.7 1.3 4.6 2.8h1.4c.9-1.5 2.4-2.8 4.6-2.8 3.7 0 5.8 3.8 4.3 7.2C19.5 16.4 12 21 12 21z" fill="currentColor"/></svg>';
        RW.fx.appendChild(stamp);
        await stamp.animate([
            { transform: 'scale(2.2) rotate(-14deg)', opacity: 0 },
            { transform: 'scale(1) rotate(-6deg)', opacity: 1 },
        ], { duration: 420, easing: 'cubic-bezier(.3,1.5,.5,1)', fill: 'forwards' }).finished;
        RW.shake(1.2);
        await RW.wait(650);
        el.style.visibility = '';
        if (prev) prev.style.visibility = 'hidden';
        stamp.animate([{ opacity: 1, transform: 'scale(1) rotate(-6deg)' }, { opacity: 0, transform: 'scale(.7) rotate(-6deg)' }], { duration: 380, easing: 'ease-in', fill: 'forwards' });
        const outs = bars.map((b, i) => b.animate([{ transform: 'none' }, { transform: `translateX(${i % 2 ? '-100%' : '100%'})` }], { duration: 760, delay: 140 + i * 110, easing: IO, fill: 'forwards' }));
        await RW.wait(420);
        go();
        await Promise.all(outs.map((a) => a.finished));
        bars.forEach((b) => b.remove());
        stamp.remove();
    };

    /** Buio: si spegne, si riaccende sulla slide nuova. */
    T.dip = async ({ el, prev, go }) => {
        el.style.visibility = 'hidden';
        const d = document.createElement('div');
        d.className = 'fx-dip';
        RW.fx.appendChild(d);
        await d.animate([{ opacity: 0 }, { opacity: 1 }], { duration: 650, easing: 'ease-in', fill: 'forwards' }).finished;
        el.style.visibility = '';
        if (prev) prev.style.visibility = 'hidden';
        await RW.wait(250);
        el.animate([{ transform: 'scale(1.08)' }, { transform: 'none' }], { duration: 1400, easing: 'cubic-bezier(.16,1,.3,1)' });
        d.animate([{ opacity: 1 }, { opacity: 0 }], { duration: 900, easing: 'ease-out', fill: 'forwards' });
        await RW.wait(250);
        go();
        await RW.wait(700);
        d.remove();
    };

    /** Spinta verso l'alto: la nuova sale, la vecchia si allontana sotto. */
    T.push = async ({ el, prev, go }) => {
        const dur = 1000;
        const a = el.animate([{ transform: 'translateY(100%)' }, { transform: 'none' }], { duration: dur, easing: IO, fill: 'both' });
        if (prev) prev.animate([{ transform: 'none', filter: 'brightness(1)' }, { transform: 'translateY(-26%) scale(.94)', filter: 'brightness(.4)' }], { duration: dur, easing: IO, fill: 'forwards' });
        await RW.wait(460);
        go();
        await a.finished;
        a.cancel();
    };

    // ── Lettore delle storie ───────────────────────────────────

    const ICONS = {
        play: '<svg viewBox="0 0 24 24"><path d="M6 4l14 8-14 8z" fill="currentColor"/></svg>',
        pause: '<svg viewBox="0 0 24 24"><path d="M5 4h5v16H5zM14 4h5v16h-5z" fill="currentColor"/></svg>',
        rew: '<svg viewBox="0 0 24 24"><path d="M11 5 2 12l9 7zM22 5l-9 7 9 7z" fill="currentColor"/></svg>',
    };

    class Player {
        constructor({ defs, chapters, data }) {
            this.data = data;
            this.chapters = chapters;
            this.defs = defs.filter((d) => !d.when || d.when(data));
            this.slidesEl = document.querySelector('[data-slides]');
            this.hud = document.querySelector('[data-hud]');
            this.shell = document.querySelector('[data-shell]');
            this.tcText = document.querySelector('[data-tc-text]');
            this.tcIcon = document.querySelector('[data-tc-icon]');
            this.tcBox = document.querySelector('[data-tc]');
            this.sideTc = document.querySelector('[data-side-tc]');
            this.i = -1;
            this.el = null;
            this.def = null;
            this.busy = false;
            this.queue = null;
            this.paused = false;
            this.holding = false;
            this.waiting = false;
            this.ready = false;
            this.elapsed = 0;
            this.dur = 8000;
            this.playTime = 0;
            this.rewinding = false;
            this.started = false;
            this.audio = new RW.Audio();
            this.buildBars();
            this.buildSide();
            RW.onTick((now, dt) => this.tick(dt));
            this.setIcon('pause');
        }

        buildBars() {
            const box = document.querySelector('[data-bars]');
            const groups = [];
            this.defs.forEach((d, i) => {
                const g = groups.length && groups[groups.length - 1].ch === d.ch ? groups[groups.length - 1] : (groups.push({ ch: d.ch, idx: [] }), groups[groups.length - 1]);
                g.idx.push(i);
            });
            box.innerHTML = groups.map((g) => `<div class="rw-bars__g" style="flex:${g.idx.length}">${g.idx.map((i) => `<span class="rw-bars__s"><i data-bar="${i}"></i></span>`).join('')}</div>`).join('');
            this.bars = [...box.querySelectorAll('[data-bar]')];
        }

        buildSide() {
            const ol = document.querySelector('[data-side-chapters]');
            const used = [...new Set(this.defs.map((d) => d.ch))];
            ol.innerHTML = this.chapters.filter((c) => used.includes(c.key) && c.num).map((c) => `<li data-side-ch="${c.key}"><span>${RW.esc(c.name)}</span><b>${RW.esc(c.num)}</b></li>`).join('');
        }

        setIcon(kind) {
            this.tcIcon.innerHTML = ICONS[kind];
        }

        setRewinding(on) {
            this.rewinding = on;
            this.tcBox.classList.toggle('is-rew', on);
            this.setIcon(on ? 'rew' : (this.paused ? 'play' : 'pause'));
        }

        theme(def) {
            const css = this.shell.style;
            css.setProperty('--shell-bg', `color-mix(in srgb, ${def.bg} 82%, #000)`);
            css.setProperty('--shell-fg', def.fg);
            this.hud.style.setProperty('--hud', def.fg);
            const chIdx = this.chapters.findIndex((c) => c.key === def.ch);
            document.querySelectorAll('[data-side-ch]').forEach((li) => {
                const k = this.chapters.findIndex((c) => c.key === li.dataset.sideCh);
                li.classList.toggle('is-now', k === chIdx);
                li.classList.toggle('is-done', k < chIdx);
            });
            // un brano per capitolo (la copertina va col capitolo 1): nelle
            // riprese restano i quattro brani fissi del prototipo
            this.audio.chapter(RW.rec ? def.music : (def.ch === 'intro' ? 'c1' : (def.ch || def.music)));
        }

        build(def) {
            const el = document.createElement('section');
            el.className = 's ' + (def.cls || '');
            el.style.setProperty('--bg', def.bg);
            el.style.setProperty('--fg', def.fg);
            el.style.setProperty('--ac', def.ac);
            el.setAttribute('aria-label', def.label || def.id);
            el.dataset.slide = def.id;
            el.innerHTML = def.html(this.data, this);
            this.slidesEl.appendChild(el);
            return el;
        }

        async go(i, opts = {}) {
            if (i < 0 || i >= this.defs.length) return;
            if (this.busy) { this.queue = { i, opts }; return; }
            this.busy = true;
            const def = this.defs[i];
            const prev = this.el;
            const back = i < this.i;
            const el = this.build(def);
            this.i = i;
            this.def = def;
            this.el = el;
            this.elapsed = 0;
            this.dur = def.dur || 8000;
            this.ready = false;
            this.waiting = !!def.wait;
            this.theme(def);
            this.paintBars();
            // pezzi che devono partire insieme alla transizione (es. un ritratto che vola)
            if (def.onBuild) {
                try { def.onBuild(el, this.api(el)); } catch (e) { console.error(e); }
            }
            document.querySelectorAll('.rw-dev button').forEach((b) => b.classList.toggle('is-now', Number(b.dataset.i) === i));

            let name = opts.transition || (back ? 'back' : def.tin) || 'flood';
            if (!prev) name = 'none';
            if (RW.reduce && name !== 'none') name = 'fade';
            const ctx = { el, prev, origin: opts.origin, player: this, go: () => this.enter(el, def) };
            try {
                await (RW.transitions[name] || RW.transitions.flood)(ctx);
            } catch (e) {
                console.error(e);
                this.enter(el, def);
            }
            if (prev) prev.remove();
            RW.fx.querySelectorAll(':scope > :not(.fx-keep)').forEach((n) => n.remove());
            this.busy = false;
            if (this.queue) {
                const q = this.queue;
                this.queue = null;
                this.go(q.i, q.opts);
            }
        }

        enter(el, def) {
            if (el.dataset.entered) return;
            el.dataset.entered = '1';
            el.classList.add('go');
            this.ready = true;
            if (def.enter) {
                // «slide chiusa» e' l'animazione interrotta da chi va avanti: normale
                Promise.resolve(def.enter(el, this.api(el))).catch((e) => { if (!e || e.message !== 'slide chiusa') console.error(e); });
            }
        }

        /** Quello che una slide puo' chiedere al lettore. */
        api(el) {
            const alive = () => this.el === el;
            return {
                data: this.data,
                alive,
                wait: async (ms) => { await RW.wait(ms); if (!alive()) throw new Error('slide chiusa'); },
                next: (opts) => { if (alive()) this.next(opts); },
                answered: () => { if (alive()) this.waiting = false; },
                hold: (on) => { if (alive()) this.waiting = on; },
                player: this,
            };
        }

        next(opts = {}) {
            if (this.i >= this.defs.length - 1) return;
            this.go(this.i + 1, opts);
        }

        prev() {
            if (this.i <= 0) return;
            this.go(this.i - 1);
        }

        togglePause(force) {
            this.paused = force == null ? !this.paused : force;
            document.querySelector('[data-pause]').classList.toggle('is-paused', this.paused);
            this.setIcon(this.paused ? 'play' : 'pause');
            this.audio.pause(this.paused);
        }

        paintBars() {
            this.bars.forEach((b, k) => {
                const v = k < this.i ? 1 : (k > this.i ? 0 : Math.min(1, this.elapsed / this.dur));
                b.style.setProperty('--p', v);
            });
        }

        tick(dt) {
            if (!this.started) return;
            const running = !this.paused && !this.holding;
            if (running) this.playTime += dt;
            if (!this.rewinding) {
                const t = this.playTime;
                const s = Math.floor(t / 1000);
                const f = Math.floor((t % 1000) / 40);
                const hh = String(Math.floor(s / 3600)).padStart(2, '0');
                const mm = String(Math.floor(s / 60) % 60).padStart(2, '0');
                const ss = String(s % 60).padStart(2, '0');
                this.tcText.textContent = `${hh}:${mm}:${ss}:${String(f).padStart(2, '0')}`;
                if (this.sideTc) this.sideTc.textContent = `${mm}:${ss}`;
            }
            if (this.busy || !this.ready || !running || this.waiting || !isFinite(this.dur)) return;
            this.elapsed += dt;
            const bar = this.bars[this.i];
            if (bar) bar.style.setProperty('--p', Math.min(1, this.elapsed / this.dur));
            if (this.elapsed >= this.dur) {
                this.elapsed = 0;
                this.next();
            }
        }
    }
    RW.Player = Player;

    // ── Musica: un brano per capitolo, con dissolvenza ─────────
    //
    // Ogni capitolo ha il suo brano (Player chiede la musica col nome del
    // capitolo). A ogni apertura i capitoli ricevono brani diversi pescati a
    // caso tra i dieci di /audio/rewind, senza ripetizioni: i capitoli sono
    // al massimo sette (copertina e capitolo 1 insieme, GoonLand compreso).

    const TRACKS = 10;

    class Audio {
        constructor() {
            this.tracks = {};
            this.current = null;
            this.muted = RW.rec;
            this.enabled = false;
            // mescolati una volta per apertura (Fisher-Yates); nelle riprese
            // restano quelli del prototipo, per rifare i video uguali
            this.deck = Array.from({ length: TRACKS }, (_, i) => String(i + 1));
            if (!RW.rec) {
                for (let i = this.deck.length - 1; i > 0; i--) {
                    const j = Math.floor(Math.random() * (i + 1));
                    [this.deck[i], this.deck[j]] = [this.deck[j], this.deck[i]];
                }
            }
            this.slots = {};
        }
        /** Il brano assegnato a un posto: il primo libero del mazzo. */
        trackFor(slot) {
            if (RW.rec) return slot;
            if (!this.slots[slot]) this.slots[slot] = this.deck[Object.keys(this.slots).length % this.deck.length];
            return this.slots[slot];
        }
        enable() { this.enabled = true; this.chapter(this.want); }
        chapter(name) {
            this.want = name;
            if (!this.enabled || !name || this.current === name) return;
            const old = this.current ? this.tracks[this.current] : null;
            // nelle riprese l'audio e' spento: il registro serve a rimettere
            // la musica giusta nel video, nello stesso istante
            (window.__musicLog = window.__musicLog || []).push({ name, t: RW.now() });
            let a = this.tracks[name];
            if (!a) {
                a = new window.Audio('/audio/rewind/' + this.trackFor(name) + '.mp3');
                a.loop = true;
                a.volume = 0;
                this.tracks[name] = a;
            }
            this.current = name;
            a.muted = this.muted;
            a.play().catch(() => {});
            RW.tween(1600, (e) => {
                a.volume = .7 * e;
                if (old) old.volume = .7 * (1 - e);
            }, { ease: RW.ease.inOutCubic }).then(() => { if (old) old.pause(); });
        }
        pause(on) {
            const a = this.current && this.tracks[this.current];
            if (!a) return;
            if (on) a.pause(); else a.play().catch(() => {});
        }
        toggleMute() {
            this.muted = !this.muted;
            Object.values(this.tracks).forEach((a) => { a.muted = this.muted; });
            return this.muted;
        }
    }
    RW.Audio = Audio;
})();
