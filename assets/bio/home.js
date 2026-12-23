/*
 * L'ingresso di bio.cripsum.com (includes/bio_home.php): le pagine vere
 * che si danno il cambio sul computer e sul telefono, la scheda da provare, i
 * numeri che salgono, la comparsa allo scorrimento. Il nome lo controlla
 * bio.js. Senza JavaScript resta tutto leggibile.
 */
(() => {
    'use strict';

    const $ = (selector, root = document) => root.querySelector(selector);
    const $$ = (selector, root = document) => Array.from(root.querySelectorAll(selector));
    const still = matchMedia('(prefers-reduced-motion: reduce)').matches;
    const lang = document.documentElement.lang === 'en' ? 'en-US' : 'it-IT';

    // ── Le pagine vere ────────────────────────────────────────────────
    // Ogni pochi secondi l'indirizzo cancella il nome, ne scrive un altro e la
    // pagina nuova si apre a cerchio sopra la vecchia. Aspetta se ci si passa
    // sopra o non si vede; chi sceglie una pagina a mano ferma il giro.
    const stage = $('[data-bo-stage]');
    if (stage) {
        const STAY = 6500;
        const word = $('[data-bo-word]', stage);
        const faces = $$('[data-bo-page]', stage);
        const open = $('[data-bo-open]', stage);
        const auto = $('[data-bo-auto]', stage);
        const wide = $('[data-bo-screen]', stage);
        const phone = $('.bh-phone', stage);
        const big = matchMedia('(min-width: 961px)');
        const wait = (ms) => new Promise((done) => { setTimeout(done, ms); });

        const fit = () => wide.style.setProperty('--s', String(wide.clientWidth / Number(wide.dataset.boScreen)));
        fit();
        if ('ResizeObserver' in window) new ResizeObserver(fit).observe(wide);

        // La schermata «clicca per entrare» qui non serve (come in bio.js).
        const skipEnter = (frame) => {
            try {
                const doc = frame.contentDocument;
                doc?.getElementById('clickToEnterOverlay')?.remove();
                doc?.documentElement.classList.remove('click-to-enter-active');
                doc?.body?.classList.remove('click-to-enter-active');
            } catch (_) { /* resta com'e' */ }
        };
        // replace: le pagine che passano non riempiono la cronologia.
        const load = (frame, page) => new Promise((done) => {
            const end = () => {
                clearTimeout(limit);
                frame.removeEventListener('load', end);
                skipEnter(frame);
                done();
            };
            const limit = setTimeout(end, 12000);
            frame.addEventListener('load', end);
            frame.contentWindow.location.replace(`/${page}?preview_mode=1`);
        });

        // Due pagine per schermo: `front` si vede, `back` si prepara dietro.
        const screens = [wide, $('[data-bh-screen]', stage)].map((el) => {
            const front = $('iframe', el);
            const back = front.cloneNode(false);
            back.removeAttribute('src');
            back.className = '';
            el.append(back);
            return { el, front, back, page: '', ready: null, busy: Promise.resolve() };
        });
        // Il computer solo dove si vede: sul telefono non si scarica.
        const active = () => (big.matches ? screens : screens.slice(1));

        let at = faces[0];
        const fill = () => {
            if (!big.matches || screens[0].filled) return;
            screens[0].filled = true;
            wide.classList.add('is-loading');
            load(screens[0].front, at.dataset.boPage).then(() => wide.classList.remove('is-loading'));
        };
        fill();
        big.addEventListener('change', fill);

        const prepare = (page) => Promise.all(active().map((screen) => {
            if (screen.page !== page) {
                screen.page = page;
                screen.ready = screen.busy.then(() => (screen.page === page ? load(screen.back, page) : null));
            }
            return screen.ready;
        }));

        const show = (screen, delay) => {
            const { front: old, back: next, el } = screen;
            screen.front = next;
            screen.back = old;
            screen.page = '';
            old.className = 'is-old';
            next.className = 'is-front';
            let shown = Promise.resolve();
            if (!still && el.clientWidth) {
                const timing = { duration: 1050, delay, easing: 'cubic-bezier(.62, 0, .1, 1)', fill: 'both' };
                const reach = Math.ceil(Math.hypot(next.offsetWidth / 2, next.offsetHeight + 40));
                const moves = [
                    next.animate([{ clipPath: 'circle(0px at 50% 0)', translate: '0 -36px' }, { clipPath: `circle(${reach}px at 50% 0)`, translate: '0 0' }], timing),
                    old.animate([{ opacity: 1, translate: '0 0' }, { opacity: 0.2, translate: '0 44px' }], timing),
                ];
                shown = Promise.all(moves.map((move) => move.finished)).then(() => moves.forEach((move) => move.cancel()));
            }
            // La vecchia si svuota: due profili pieni di effetti pesano.
            screen.busy = shown.then(() => {
                old.className = '';
                old.contentWindow.location.replace('about:blank');
            });
            return screen.busy;
        };

        const write = async (text, alive) => {
            if (still) { word.textContent = text; return; }
            while (word.textContent && alive()) {
                word.textContent = word.textContent.slice(0, -1);
                await wait(42);
            }
            await wait(200);
            for (let n = 1; n <= text.length && alive(); n += 1) {
                word.textContent = text.slice(0, n);
                await wait(60 + Math.random() * 70);
            }
        };

        // ── Il tempo che passa: un anello attorno alla foto ──
        const ring = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        ring.setAttribute('class', 'bo-ring');
        ring.setAttribute('viewBox', '0 0 40 40');
        ring.setAttribute('aria-hidden', 'true');
        ring.innerHTML = '<circle cx="20" cy="20" r="19" pathLength="1"/>';
        const slow = navigator.connection && (navigator.connection.saveData || /2g|3g/.test(navigator.connection.effectiveType || ''));
        const turns = Boolean(auto) && !still && !slow && 'IntersectionObserver' in window;
        const hold = new Set(['vista']);
        let clocks = [];
        const tick = () => clocks.forEach((clock) => (hold.size ? clock.pause() : clock.play()));
        const pause = (why, on) => {
            if (on) hold.add(why); else hold.delete(why);
            tick();
        };
        const after = () => faces[(faces.indexOf(at) + 1) % faces.length];
        const plan = () => {
            clocks.forEach((clock) => clock.cancel());
            clocks = [];
            if (!turns) return;
            at.append(ring);
            const line = ring.firstChild.animate([{ strokeDashoffset: 1 }, { strokeDashoffset: 0 }], { duration: STAY, fill: 'forwards' });
            line.onfinish = () => change(after());
            // La pagina dopo si scarica a meta' strada: al cambio e' gia' pronta.
            const half = ring.firstChild.animate([], { duration: STAY * 0.4 });
            half.onfinish = () => prepare(after().dataset.boPage);
            clocks = [line, half];
            tick();
        };

        let turn = 0;
        const change = async (face) => {
            const mine = ++turn;
            const alive = () => mine === turn;
            const page = face.dataset.boPage;
            clocks.forEach((clock) => clock.cancel());
            clocks = [];
            ring.remove();
            at = face;
            faces.forEach((other) => {
                other.classList.toggle('is-on', other === face);
                other.setAttribute('aria-pressed', other === face ? 'true' : 'false');
            });
            open.href = `/${page}`;
            const ready = prepare(page);
            stage.classList.remove('is-waiting');
            stage.classList.add('is-writing');
            await write(decodeURIComponent(page), alive);
            if (!alive()) return;
            stage.classList.add('is-waiting');
            await ready;
            if (!alive()) return;
            stage.classList.remove('is-writing', 'is-waiting');
            // Il telefono segue il computer di un soffio.
            if (!still) phone.animate([{ translate: '0 0' }, { translate: '0 -10px', offset: 0.35 }, { translate: '0 0' }], { duration: 1100, delay: 90, easing: 'cubic-bezier(.3, 0, .2, 1)' });
            await Promise.all(active().map((screen, index) => show(screen, index * 130)));
            if (alive()) plan();
        };

        const paint = () => {
            const off = hold.has('mano');
            auto.firstElementChild.className = `fa-solid ${off ? 'fa-play' : 'fa-pause'}`;
            auto.setAttribute('aria-label', off ? auto.dataset.go : auto.dataset.stop);
            auto.title = off ? auto.dataset.go : auto.dataset.stop;
        };
        faces.forEach((face) => face.addEventListener('click', () => {
            if (turns) { pause('mano', true); paint(); }
            if (face !== at) change(face);
        }));

        if (turns) {
            auto.hidden = false;
            paint();
            auto.addEventListener('click', () => { pause('mano', !hold.has('mano')); paint(); });
            const view = $('.bo-stage__view', stage);
            view.addEventListener('pointerenter', (event) => { if (event.pointerType === 'mouse') pause('sopra', true); });
            view.addEventListener('pointerleave', () => pause('sopra', false));
            document.addEventListener('visibilitychange', () => pause('scheda', document.hidden));
            new IntersectionObserver(([entry]) => pause('vista', !entry.isIntersecting), { threshold: 0.35 }).observe(view);
            plan();
        }
    }

    // ── La scheda da provare ──────────────────────────────────────────
    const lab = $('[data-bo-try]');
    if (lab) {
        const demo = $('[data-bo-demo]', lab);
        const canvas = $('canvas', demo);
        const input = $('[data-bo-name]', lab);
        const nameOut = $('[data-bo-out="name"]', demo);
        const urlOut = $('[data-bo-out="url"]', demo);
        const take = $('[data-bo-take]', demo);
        const blank = urlOut.textContent;
        let typing = 0;

        const paintName = (text) => {
            clearInterval(typing);
            if (demo.dataset.name !== 'macchina' || still) { nameOut.textContent = text; return; }
            let n = 0;
            nameOut.textContent = '\u200b';
            typing = setInterval(() => {
                n += 1;
                nameOut.textContent = text.slice(0, n) || '\u200b';
                if (n >= text.length) clearInterval(typing);
            }, 90);
        };
        const current = () => input.value.trim() || blank;

        input.addEventListener('input', () => {
            // Il nome si vede com'e' scritto, l'indirizzo con le sue regole.
            const slug = input.value.trim().replace(/[^a-zA-Z0-9_]/g, '').slice(0, 20);
            clearInterval(typing);
            nameOut.textContent = current();
            urlOut.textContent = slug || blank;
            take.hidden = slug.length < 3;
            take.href = `/prendi?nome=${encodeURIComponent(slug)}`;
            $('b', take).textContent = `${take.dataset.host}/${slug}`;
        });

        $$('[data-bo-set]', lab).forEach((btn) => btn.addEventListener('click', () => {
            const { boSet: key, value } = btn.dataset;
            $$(`[data-bo-set="${key}"]`, lab).forEach((other) => {
                other.setAttribute('aria-pressed', other === btn ? 'true' : 'false');
                other.classList.toggle('is-active', other === btn && other.classList.contains('nx-tab'));
            });
            if (key === 'color') demo.style.setProperty('--c', value);
            else demo.dataset[key] = value;
            if (key === 'name') paintName(current());
            if (key === 'bg') sky.start();
        }));

        const play = $('[data-bo-play]', demo);
        play.addEventListener('click', () => {
            const on = demo.classList.toggle('is-playing');
            play.setAttribute('aria-pressed', on ? 'true' : 'false');
            const icon = play.querySelector(':scope > i');
            icon.classList.toggle('fa-play', !on);
            icon.classList.toggle('fa-pause', on);
        });

        // Neve, stelle, pioggia: pochi punti, fermi quando non si vedono.
        const sky = (() => {
            const ctx = canvas.getContext('2d');
            let dots = [];
            let frame = 0;
            let seen = false;
            let w = 0;
            let h = 0;

            const size = () => {
                const ratio = Math.min(2, devicePixelRatio || 1);
                w = canvas.clientWidth;
                h = canvas.clientHeight;
                canvas.width = w * ratio;
                canvas.height = h * ratio;
                ctx.setTransform(ratio, 0, 0, ratio, 0, 0);
            };
            const fill = () => {
                const kind = demo.dataset.bg;
                const count = kind === 'niente' ? 0 : Math.round(w * h / (kind === 'pioggia' ? 5200 : 6500));
                dots = Array.from({ length: count }, () => ({ x: Math.random() * w, y: Math.random() * h, z: 0.35 + Math.random() * 0.65, p: Math.random() * 6.28 }));
            };
            const draw = (time) => {
                const kind = demo.dataset.bg;
                ctx.clearRect(0, 0, w, h);
                ctx.fillStyle = ctx.strokeStyle = '#fff';
                for (const d of dots) {
                    if (kind === 'stelle') {
                        ctx.globalAlpha = d.z * (0.45 + 0.4 * Math.sin(time / 900 + d.p));
                        ctx.beginPath(); ctx.arc(d.x, d.y, d.z * 1.5, 0, 6.29); ctx.fill();
                    } else if (kind === 'pioggia') {
                        d.y += d.z * 9; d.x -= d.z * 1.2;
                        ctx.globalAlpha = d.z * 0.32;
                        ctx.lineWidth = 1;
                        ctx.beginPath(); ctx.moveTo(d.x, d.y); ctx.lineTo(d.x + 1.8, d.y - 14 * d.z); ctx.stroke();
                    } else {
                        d.y += d.z * 0.9; d.x += Math.sin(time / 1400 + d.p) * 0.3;
                        ctx.globalAlpha = d.z * 0.7;
                        ctx.beginPath(); ctx.arc(d.x, d.y, d.z * 2.1, 0, 6.29); ctx.fill();
                    }
                    if (d.y > h + 14) { d.y = -14; d.x = Math.random() * w; }
                    if (d.x < -4) d.x = w + 4;
                }
                ctx.globalAlpha = 1;
            };
            const loop = (time) => {
                draw(time);
                frame = dots.length && seen && !still ? requestAnimationFrame(loop) : 0;
            };
            const start = () => {
                cancelAnimationFrame(frame);
                size();
                fill();
                loop(performance.now());
            };

            if ('ResizeObserver' in window) new ResizeObserver(start).observe(demo);
            else start();
            if ('IntersectionObserver' in window) {
                new IntersectionObserver(([entry]) => {
                    seen = entry.isIntersecting;
                    cancelAnimationFrame(frame);
                    if (seen) loop(performance.now());
                }).observe(demo);
            }

            return { start };
        })();
    }

    // ── «Comincia» porta al campo del nome in fondo ───────────────────
    $$('[data-bo-focus]').forEach((link) => link.addEventListener('click', (event) => {
        const target = $(link.getAttribute('href'));
        const field = target && $('[data-bh-claim-input]', target);
        if (!field) return;
        event.preventDefault();
        target.scrollIntoView({ behavior: still ? 'auto' : 'smooth', block: 'center' });
        field.focus({ preventScroll: true });
    }));

    // ── Il contatore dell'esempio dei blocchi ─────────────────────────
    const clock = $('[data-bo-clock]');
    if (clock && !still) {
        const parts = $$('u', clock);
        let left = 12 * 86400 + 7 * 3600 + 45 * 60 + 20;
        setInterval(() => {
            left -= 1;
            [Math.floor(left / 86400), Math.floor(left / 3600) % 24, Math.floor(left / 60) % 60, left % 60]
                .forEach((n, i) => { parts[i].textContent = String(n).padStart(2, '0'); });
        }, 1000);
    }

    // ── Comparsa e numeri ─────────────────────────────────────────────
    if (still || !('IntersectionObserver' in window)) return;
    const number = new Intl.NumberFormat(lang, { useGrouping: 'always' });
    const count = (el) => {
        const end = Number(el.dataset.boCount);
        const from = performance.now();
        const step = (now) => {
            const k = Math.min(1, (now - from) / 1100);
            el.textContent = number.format(Math.round(end * (1 - (1 - k) ** 4)));
            if (k < 1) requestAnimationFrame(step);
        };
        requestAnimationFrame(step);
    };

    const items = $$('[data-bo-reveal]');
    // Quello che si vede gia' all'apertura resta dov'e'.
    items.filter((item) => item.getBoundingClientRect().top > innerHeight * 0.95).forEach((item) => item.classList.add('bo-wait'));
    const observer = new IntersectionObserver((entries) => entries.filter((entry) => entry.isIntersecting).forEach((entry, index) => {
        observer.unobserve(entry.target);
        entry.target.style.setProperty('--d', String(index));
        entry.target.classList.add('bo-in');
        entry.target.classList.remove('bo-wait');
        $$('[data-bo-count]', entry.target).forEach(count);
    }), { threshold: 0.12 });
    items.forEach((item) => observer.observe(item));
})();
