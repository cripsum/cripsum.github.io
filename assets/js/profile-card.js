/**
 * La card principale del profilo: ora locale e bio animata.
 * `CripsumProfileCard.init()` si puo' chiamare quante volte si vuole: guarda
 * cosa c'e' in pagina e avvia solo quello che non e' gia' partito (l'anteprima
 * dell'editor cambia la card senza ricaricare).
 */
(function () {
    'use strict';

    const en = document.documentElement.lang === 'en';
    const still = window.matchMedia?.('(prefers-reduced-motion: reduce)');

    // ── Ora locale ──────────────────────────────────────────────────────────
    const parts = (zone) => {
        const out = {};
        new Intl.DateTimeFormat('en-GB', { timeZone: zone, hour: '2-digit', minute: '2-digit', day: '2-digit', month: '2-digit', year: 'numeric', hourCycle: 'h23' })
            .formatToParts(new Date()).forEach((p) => { out[p.type] = Number(p.value); });
        return out;
    };

    /** Quante ore avanti (o indietro) rispetto a chi guarda. */
    const distance = (there) => {
        const here = new Date();
        const theirs = Date.UTC(there.year, there.month - 1, there.day, there.hour, there.minute);
        const mine = Date.UTC(here.getFullYear(), here.getMonth(), here.getDate(), here.getHours(), here.getMinutes());
        const hours = Math.round((theirs - mine) / 1800000) / 2;
        if (!hours) return en ? 'same time as you' : 'la tua stessa ora';
        const n = Math.abs(hours).toLocaleString(en ? 'en' : 'it');
        if (en) return `${n}h ${hours > 0 ? 'ahead of' : 'behind'} you`;
        const unit = Math.abs(hours) === 1 ? 'ora' : 'ore';
        return `${n} ${unit} ${hours > 0 ? 'avanti' : 'indietro'} rispetto a te`;
    };

    const clocks = () => {
        document.querySelectorAll('[data-local-time]').forEach((el) => {
            let there;
            try { there = parts(el.dataset.localTime); } catch (_) { return; }
            const text = String(there.hour).padStart(2, '0') + ':' + String(there.minute).padStart(2, '0');
            const time = el.querySelector('time');
            if (time && time.textContent !== text) time.textContent = text;
            const icon = el.querySelector('i');
            const day = there.hour >= 7 && there.hour < 19;
            if (icon) {
                icon.classList.toggle('fa-sun', day);
                icon.classList.toggle('fa-moon', !day);
            }
            // Il suggerimento lo gestisce profile.js: mentre e' aperto il testo sta altrove.
            const label = `${en ? 'Local time in' : 'Ora locale di'} ${el.dataset.city}, ${distance(there)}`;
            if (el.dataset.tooltip !== undefined) el.dataset.tooltip = label;
            else if (el.hasAttribute('title')) el.title = label;
        });
    };

    const nextMinute = () => {
        window.setTimeout(() => {
            clocks();
            nextMinute();
        }, 60000 - (Date.now() % 60000) + 40);
    };

    // ── Bio animata ─────────────────────────────────────────────────────────
    const running = new WeakMap();
    const pause = (job, ms) => new Promise((done) => {
        const tick = () => {
            if (job.stopped) return;
            // A scheda nascosta si aspetta: tornando si riprende da dove si era.
            if (document.hidden) { job.timer = window.setTimeout(tick, 400); return; }
            done();
        };
        job.timer = window.setTimeout(tick, ms);
    });

    /** Prepara una riga: ogni testo diventa «scritto» + «ancora da scrivere». */
    const prepare = (line) => {
        const walker = document.createTreeWalker(line, NodeFilter.SHOW_TEXT);
        const nodes = [];
        while (walker.nextNode()) nodes.push(walker.currentNode);
        const pieces = nodes.map((node) => {
            const chars = Array.from(node.nodeValue);
            const ghost = document.createElement('span');
            ghost.className = 'bio-ghost';
            node.after(ghost);
            return { node, ghost, chars };
        });
        const caret = document.createElement('span');
        caret.className = 'bio-caret';
        const total = pieces.reduce((sum, p) => sum + p.chars.length, 0);
        const show = (count) => {
            let left = count;
            let last = pieces[0];
            pieces.forEach((p) => {
                const n = Math.max(0, Math.min(p.chars.length, left));
                left -= n;
                p.node.nodeValue = p.chars.slice(0, n).join('');
                p.ghost.textContent = p.chars.slice(n).join('');
                if (n > 0) last = p;
            });
            if (last) last.node.after(caret);
        };
        show(0);
        return { total, show, caret };
    };

    const typewriter = async (box, lines, job) => {
        const ready = lines.map(prepare);
        for (let i = 0; !job.stopped; i = (i + 1) % lines.length) {
            lines.forEach((line, n) => line.classList.toggle('is-on', n === i));
            const { total, show, caret } = ready[i];
            caret.classList.add('is-busy');
            for (let n = 1; n <= total; n++) {
                show(n);
                await pause(job, 34 + Math.random() * 46);
            }
            caret.classList.remove('is-busy');
            if (lines.length === 1) return;
            await pause(job, 2400);
            caret.classList.add('is-busy');
            for (let n = total - 1; n >= 0; n--) {
                show(n);
                await pause(job, 15);
            }
            await pause(job, 260);
        }
    };

    const rotate = async (box, lines, job) => {
        if (lines.length < 2) return;
        for (let i = 0; !job.stopped; i = (i + 1) % lines.length) {
            lines.forEach((line, n) => {
                line.classList.toggle('is-out', line.classList.contains('is-on') && n !== i);
                line.classList.toggle('is-on', n === i);
            });
            // Il tempo per leggerla: piu' e' lunga, piu' resta.
            await pause(job, Math.min(7000, 2200 + lines[i].textContent.length * 45));
        }
    };

    const bios = () => {
        document.querySelectorAll('.bio-tagline[data-bio-anim]').forEach((box) => {
            if (running.has(box)) return;
            const lines = Array.from(box.querySelectorAll('.bio-line'));
            if (!lines.length) return;
            const job = { stopped: false, timer: 0 };
            running.set(box, job);
            const type = box.dataset.bioAnim === 'type' && !still?.matches;
            const start = () => (type ? typewriter : rotate)(box, lines, job);
            // Con «clicca per entrare» si comincia a scrivere quando si entra.
            const gate = document.getElementById('clickToEnterOverlay');
            if (type && gate && document.body.classList.contains('click-to-enter-active')) gate.addEventListener('click', () => window.setTimeout(start, 500), { once: true });
            else start();
        });
    };

    const stop = (box) => {
        const job = running.get(box);
        if (!job) return;
        job.stopped = true;
        window.clearTimeout(job.timer);
        running.delete(box);
    };

    /** Un'immagine che non c'e' piu' non lascia il buco: la card torna senza copertina. */
    const cover = () => {
        const img = document.querySelector('.bio-hero > .profile-cover img');
        if (!img) return;
        const gone = () => {
            const hero = img.closest('.bio-hero');
            hero?.classList.remove('has-cover');
            // Gli angoli stavano sull'immagine: senza, prendono una riga sopra la foto.
            const one = hero?.dataset.cardFormat === 'center' ? ' :is(.profile-mini-badges, .bio-social-icons-row, .cosm-titlerow)' : '';
            if (hero?.querySelector(`:scope > .pc-top${one}`) || hero?.querySelector('.pc-corner + .pc-corner') && hero.querySelector('.profile-thought')) hero.dataset.bar = '';
            img.parentElement?.remove();
        };
        if (img.complete && !img.naturalWidth) gone();
        else img.addEventListener('error', gone, { once: true });
    };

    const init = () => {
        clocks();
        bios();
        cover();
    };

    // ── Anteprima dell'editor: i testi mentre si scrivono ───────────────────
    /** Come profile_card_bio_html() in includes/profile_card.php. */
    const linkify = (parent, text) => {
        text.split(/(https?:\/\/[^\s<>"']+)/iu).forEach((part, i) => {
            if (i % 2 === 0) { if (part) parent.append(part); return; }
            const url = part.replace(/[.,;:!?)]+$/, '');
            const a = document.createElement('a');
            a.href = url;
            a.target = '_blank';
            a.rel = 'noopener noreferrer nofollow ugc';
            const label = url.replace(/^https?:\/\/(www\.)?/i, '').replace(/\/+$/, '');
            a.textContent = label.length > 38 ? label.slice(0, 37) + '…' : label;
            parent.append(a, part.slice(url.length));
        });
    };

    let lastBio = null;
    const setBio = (text, mode) => {
        const value = String(text || '').replace(/\r/g, '');
        const key = mode + '\n' + value;
        const old = document.querySelector('.bio-hero .bio-tagline');
        if (lastBio === null && old) {
            const squash = (s) => s.replace(/\s+/g, '');
            const shown = old.querySelector('.profile-sr') || old;
            if ((old.dataset.bioAnim || 'still') === mode && squash(shown.textContent) === squash(value)) lastBio = key;
        }
        if (key === lastBio) return;
        lastBio = key;

        const lines = mode === 'still' ? [] : value.split('\n').map((l) => l.trim()).filter(Boolean).slice(0, 12);
        const next = document.createElement(lines.length ? 'div' : 'p');
        next.className = 'bio-tagline';
        next.dataset.part = 'bio';
        if (old?.dataset.align) next.dataset.align = old.dataset.align;
        if (lines.length) {
            next.dataset.bioAnim = mode;
            const all = document.createElement('p');
            all.className = 'profile-sr';
            all.textContent = lines.join(' ');
            next.append(all);
            lines.forEach((line, i) => {
                const el = document.createElement('span');
                el.className = 'bio-line' + (i === 0 ? ' is-on' : '');
                el.setAttribute('aria-hidden', 'true');
                linkify(el, line);
                next.append(el);
            });
        } else {
            value.split('\n').forEach((line, i) => {
                if (i) next.append(document.createElement('br'));
                linkify(next, line);
            });
        }
        if (old) stop(old);
        if (value.trim() === '') { old?.remove(); return; }
        if (old) {
            old.replaceWith(next);
            window.CripsumProfileLive?.swapped(old, next);
        }
        else {
            const hero = document.querySelector('.bio-hero');
            hero?.querySelector(':scope > .bio-name-block')?.after(next);
            if (hero?.dataset.cardOrder) arrange(hero.dataset.cardOrder);
        }
        bios();
    };

    /**
     * L'ordine dei pezzi e quelli spenti, subito: lo stesso arriva poco dopo dal
     * server. Un pezzo riacceso lo porta il server, qui non c'e' piu'. Quelli
     * negli angoli o accanto al nome non seguono l'ordine; due sulla stessa riga
     * si spostano insieme.
     */
    const arrange = (order, off) => {
        const hero = document.querySelector('.bio-hero');
        if (!hero || !order) return;
        hero.dataset.cardOrder = order;
        let last = hero.querySelector(':scope > .bio-name-block');
        const moved = new Set();
        order.split(',').forEach((part) => {
            const name = CSS.escape(part);
            const el = hero.querySelector(`:scope > [data-part="${name}"], :scope > .pc-pair:has(> [data-part="${name}"])`);
            if (!el || !last || moved.has(el)) return;
            moved.add(el);
            if (last.nextElementSibling !== el) {
                // moveBefore non ferma la musica; dove manca si sposta come sempre.
                const audio = el.querySelector('audio');
                const playing = audio && !audio.paused;
                if (hero.moveBefore) hero.moveBefore(el, last.nextSibling);
                else last.after(el);
                if (playing && audio.paused) audio.play().catch(() => {});
            }
            last = el;
        });
        if (off === undefined) return;
        const hidden = String(off).split(',');
        const show = (el, part) => { if (el) el.classList.toggle('is-off', hidden.includes(part)); };
        hero.querySelectorAll('[data-part]').forEach((el) => { if (el.dataset.part !== 'player' && el.dataset.part !== 'meta') show(el, el.dataset.part); });
        show(hero.querySelector('.profile-name-row > .profile-mini-badges'), 'badges');
        const views = hero.querySelector('[data-views-pill]');
        show(views?.closest('.profile-hero-actions-top') || views, 'views');
        const cover = hero.querySelector(':scope > .profile-cover');
        if (cover) {
            show(cover, 'cover');
            hero.classList.toggle('has-cover', !hidden.includes('cover'));
        }
    };

    const setUsername = (name, pronouns) => {
        const el = document.querySelector('.bio-hero .bio-username');
        if (!el) return;
        const text = '@' + name;
        if (el.firstChild?.nodeType === 3) { if (el.firstChild.nodeValue !== text) el.firstChild.nodeValue = text; }
        else el.prepend(text);
        // Fra i dati li porta il server.
        if (pronouns === undefined || document.querySelector('.bio-hero .profile-fact--pronouns')) return;
        let span = el.querySelector('.profile-pronouns');
        if (!pronouns) { span?.remove(); return; }
        if (!span) {
            span = document.createElement('span');
            span.className = 'profile-pronouns';
            el.append(span);
        }
        if (span.textContent !== pronouns) span.textContent = pronouns;
    };

    const setThought = (text) => {
        const wrap = document.querySelector('.bio-hero .bio-avatar-wrap');
        if (!wrap || text === undefined) return;
        let bubble = wrap.querySelector('.profile-thought');
        const value = text.trim().replace(/\s+/g, ' ');
        if (!value) { bubble?.remove(); return; }
        if (!bubble) {
            bubble = document.createElement('div');
            bubble.className = 'profile-thought';
            bubble.setAttribute('role', 'note');
            bubble.append(document.createElement('span'));
            wrap.append(bubble);
        }
        if (bubble.firstElementChild.textContent !== value) bubble.firstElementChild.textContent = value;
    };

    window.CripsumProfileCard = { init, stop, setBio, setUsername, setThought, arrange };

    const boot = () => { init(); nextMinute(); };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
    else boot();
})();
