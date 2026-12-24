/**
 * Anteprima dell'editor: si lavora direttamente sul profilo.
 *
 * Cliccando (o toccando) un pezzo della card si sceglie, e compare la barra: su,
 * giu', posto e aspetto, impostazioni, nascondi. I comandi li esegue l'editor, qui
 * si disegnano soltanto: cosa si puo' fare lo dice lui. Foto, nome e sezioni
 * hanno invece la matita, passandoci sopra col mouse: porta al loro comando.
 *
 * I pezzi restano vivi: i pulsanti funzionano subito, i link dal secondo tocco,
 * quando il pezzo e' gia' scelto.
 *
 * I messaggi: «cripsum:edit» lo riceve assets/js/profile-editor/editor.js,
 * «cripsum:part» va e viene con assets/js/profile-editor/card-parts.js.
 */
(function () {
    'use strict';

    if (window.parent === window) return;

    // Le stesse anteprime stanno anche in bio.cripsum.com: tutto questo serve solo
    // dentro l'editor, che si fa vivo mandando le impostazioni o rispondendo a «hello».
    const wait = (event) => {
        if (event.origin !== window.location.origin || event.source !== window.parent || !['cripsum:settings', 'cripsum:part'].includes(event.data?.type)) return;
        window.removeEventListener('message', wait);
        start();
    };
    window.addEventListener('message', wait);
    window.parent.postMessage({ type: 'cripsum:part', act: 'hello', part: '' }, window.location.origin);

    const start = () => {
        // Dal piu' piccolo al piu' grande: vince il primo che contiene il puntatore.
        // Il terzo valore e' il nome del pezzo nella «Disposizione»: chi ce l'ha si sceglie.
        const PARTS = [
            ['.profile-thought', '[name="card_thought"]', 'thought'],
            ['.profile-mini-badges', '#grp-cosm-badges', 'badges'],
            ['.cosm-titlerow', '#grp-cosm-title', 'title'],
            ['.bio-avatar-wrap', '#grp-avatar'],
            ['.profile-display-name', '[name="display_name"]'],
            ['.profile-pronouns, .profile-fact--pronouns', '[name="card_pronouns"]', 'pronouns'],
            ['.bio-username', '[name="username"]'],
            ['.bio-tagline', '[name="bio"]', 'bio'],
            ['.profile-facts', '#grp-facts', 'facts'],
            ['.profile-tags-container', '#grp-tags', 'tags'],
            ['.bio-social-icons-row, .bio-social-grid', '#grp-socials', 'socials'],
            ['[data-views-pill]', '#grp-views', 'views'],
            ['[data-audio-player]', '#grp-song', 'player'],
            ['.profile-floating-audio-btn-container', '#grp-song'],
            ['.profile-discord-left[data-part="server"]', '#grp-discord', 'server'],
            ['.profile-discord-left', '#grp-discord', 'discord'],
            ['.profile-small-meta', '[name="profile_status"]', 'meta'],
            ['.profile-cover', '#grp-card', 'cover'],
            ['.profile-smart-hero', '#grp-card'],
        ];
        const HERO = '.profile-smart-hero';
        const chosenParts = PARTS.filter(([, , part]) => part);
        const en = document.documentElement.lang === 'en';
        const say = (it, english) => (en ? english : it);
        const mouse = window.matchMedia('(hover: hover)').matches;

        const style = document.createElement('style');
        style.textContent = `
            ${HERO} :is(${chosenParts.map(([selector]) => selector).join(', ')}) { cursor: pointer; scroll-margin: 16px; }
            .pick-box { position: fixed; z-index: 99990; pointer-events: none; border: calc(1.5px * var(--pick)) solid rgba(255,255,255,.85); border-radius: calc(10px * var(--pick)); box-shadow: 0 0 0 calc(1px * var(--pick)) rgba(0,0,0,.45); opacity: 0; transition: opacity .12s ease; }
            .pick-box.is-on { opacity: 1; }
            .pick-box.is-chosen { border-color: #fff; border-width: calc(2px * var(--pick)); box-shadow: 0 0 0 calc(1.5px * var(--pick)) rgba(0,0,0,.7); }
            .pick-btn { position: absolute; right: calc(-1.5px * var(--pick)); top: calc(-1.5px * var(--pick)); display: grid; place-items: center; width: calc(28px * var(--pick)); height: calc(28px * var(--pick)); padding: 0; border: 0; border-radius: 0 calc(9px * var(--pick)) 0 calc(9px * var(--pick)); color: #111; background: #fff; font-size: calc(12px * var(--pick)); line-height: 1; cursor: pointer; pointer-events: none; }
            .pick-box.is-on .pick-btn { pointer-events: auto; }
            .pick-btn[hidden] { display: none; }
            .pick-btn:hover { background: #e9e9ee; }
            .pick-bar { position: fixed; z-index: 99991; display: flex; gap: calc(2px * var(--pick)); padding: calc(4px * var(--pick)); border: calc(1px * var(--pick)) solid rgba(255,255,255,.14); border-radius: calc(11px * var(--pick)); background: #12161f; box-shadow: 0 calc(8px * var(--pick)) calc(22px * var(--pick)) rgba(0,0,0,.45); }
            .pick-bar[hidden] { display: none; }
            .pick-bar button { display: grid; place-items: center; width: calc(34px * var(--pick)); height: calc(32px * var(--pick)); margin: 0; padding: 0; border: 0; border-radius: calc(8px * var(--pick)); color: #eceff6; background: none; font-size: calc(14px * var(--pick)); line-height: 1; cursor: pointer; }
            .pick-bar button[hidden] { display: none; }
            .pick-bar button:hover { background: rgba(255,255,255,.1); }
            .pick-bar button:focus-visible { outline: calc(2px * var(--pick)) solid #fff; outline-offset: calc(-2px * var(--pick)); }
            .pick-bar button[aria-pressed="true"] { color: #111; background: #fff; }
            .pick-bar button:disabled { opacity: .3; background: none; cursor: default; }
            @media (pointer: coarse) { .pick-bar button { width: calc(42px * var(--pick)); height: calc(40px * var(--pick)); font-size: calc(15px * var(--pick)); } }`;
        document.head.append(style);

        /** Scritto qui: profile.css sposta tutti i figli di <body> tranne quelli con questo stile. */
        const layer = (html) => {
            const el = document.createElement('div');
            el.style.position = 'fixed';
            el.innerHTML = html;
            document.body.append(el);
            return el;
        };
        const edit = say('Modifica', 'Edit');
        const box = layer(`<button type="button" class="pick-btn" tabindex="-1" title="${edit}" aria-label="${edit}"><i class="fa-solid fa-pen" aria-hidden="true"></i></button>`);
        box.className = 'pick-box';
        const mark = layer('');
        mark.className = 'pick-box is-chosen';
        const TOOLS = [
            ['up', say('Sposta su', 'Move up'), 'fa-arrow-up'],
            ['down', say('Sposta giù', 'Move down'), 'fa-arrow-down'],
            ['place', say('Posto e aspetto', 'Place and look'), 'fa-table-cells-large'],
            ['edit', say('Impostazioni', 'Settings'), 'fa-sliders'],
            ['eye', say('Nascondi', 'Hide'), 'fa-eye-slash'],
        ];
        const bar = layer(TOOLS.map(([act, label, icon]) => `<button type="button" data-act="${act}" title="${label}" aria-label="${label}"><i class="fa-solid ${icon}" aria-hidden="true"></i></button>`).join(''));
        bar.className = 'pick-bar';
        bar.hidden = true;
        bar.setAttribute('role', 'toolbar');
        const tool = Object.fromEntries([...bar.children].map((btn) => [btn.dataset.act, btn]));

        const post = (message) => window.parent.postMessage(message, window.location.origin);
        const ask = (act, part) => post({ type: 'cripsum:part', act, part });

        // ── Riquadri ────────────────────────────────────────────────────────────
        /** L'anteprima «computer» e' rimpicciolita: i comandi restano della stessa misura. */
        const zoom = () => Math.max(1, window.innerWidth / Math.max(1, window.frameElement?.getBoundingClientRect().width || window.innerWidth));

        /** Mette il riquadro intorno all'elemento; null se non si vede. */
        const frame = (el, node, tight) => {
            const r = node.getBoundingClientRect();
            const air = tight ? 6 : 0;
            const left = Math.max(2, r.left - air);
            const top = Math.max(2, r.top - air);
            const right = Math.min(document.documentElement.clientWidth - 2, r.right + air);
            const bottom = Math.min(window.innerHeight - 2, r.bottom + air);
            if (right - left < 8 || bottom - top < 8) { el.classList.remove('is-on'); return null; }
            el.style.setProperty('--pick', zoom().toFixed(3));
            el.style.left = `${left}px`;
            el.style.top = `${top}px`;
            el.style.width = `${right - left}px`;
            el.style.height = `${bottom - top}px`;
            el.classList.add('is-on');
            return { left, top, right, bottom };
        };

        let target = null; // sotto il mouse: { el, message, part, tight }
        let raf = 0;
        const place = () => {
            raf = 0;
            if (!target || !target.el.isConnected || (target.part && target.part === chosen)) { box.classList.remove('is-on'); if (!target?.el.isConnected) target = null; return; }
            // Un pezzo che si sceglie si clicca: la matita coprirebbe quelli piccoli.
            box.firstElementChild.hidden = ready && !!target.part;
            frame(box, target.el, target.tight);
        };
        const later = () => { if (!raf) raf = requestAnimationFrame(place); };

        const tight = (el) => !el.matches(`${HERO}, .profile-cover, [data-audio-player]`);
        const find = (from) => {
            const section = from.closest('[data-section-type]');
            if (section) {
                const key = section.dataset.sectionType;
                const twins = [...document.querySelectorAll(`[data-section-type="${CSS.escape(key)}"]`)];
                const list = section.querySelector('[data-section-items]');
                const item = list ? [...list.children].find((el) => el.contains(from)) : null;
                const message = { section: key, nth: twins.indexOf(section) };
                // Un blocco libero o un elemento di una lista: si va dritti a lui.
                if (item && list.children.length > 1) {
                    message.item = [...list.children].indexOf(item);
                    message.items = list.children.length;
                    return { el: item, message };
                }
                if (item) { message.item = 0; message.items = 1; }
                return { el: section, message };
            }
            for (const [selector, field, part] of PARTS) {
                const el = from.closest(selector);
                if (el) return { el, message: { field }, part: el.closest(HERO) ? part : undefined, tight: tight(el) };
            }
            return null;
        };

        // ── Il pezzo scelto ─────────────────────────────────────────────────────
        let ready = false; // l'editor ha risposto: i pezzi si possono scegliere
        let chosen = '';
        let tools = null;
        let running = false;
        let still = false;

        const partEl = (part) => {
            const selector = chosenParts.find(([, , key]) => key === part)?.[0];
            const el = selector && document.querySelector(HERO)?.querySelector(part === 'discord' ? '.profile-discord-left:not([data-part="server"])' : selector);
            return el?.getClientRects().length ? el : null;
        };

        /** Segue il pezzo finche' e' scelto: si sposta con la card, con lo scorrimento e a ogni modifica. */
        const follow = () => {
            if (!chosen) { running = false; return; }
            const el = partEl(chosen);
            const at = el && frame(mark, el, tight(el));
            if (!at) mark.classList.remove('is-on');
            const shown = !bar.hidden;
            bar.hidden = !at || !tools;
            // Mentre si preme su o giu' la barra resta sotto il mouse, anche se il pezzo si sposta.
            if (!bar.hidden && !(shown && still && bar.matches(':hover'))) {
                still = false;
                const pick = zoom();
                bar.style.setProperty('--pick', pick.toFixed(3));
                const { offsetWidth: w, offsetHeight: h } = bar;
                const gap = 8 * pick;
                const edge = 6 * pick;
                const under = at.bottom + gap + h <= window.innerHeight - edge;
                const over = at.top - gap - h >= edge;
                // A destra del pezzo; sotto uno piu' stretto della barra, al centro.
                const left = Math.max(at.right - w, (at.left + at.right - w) / 2);
                bar.style.left = `${Math.max(edge, Math.min(document.documentElement.clientWidth - edge - w, left))}px`;
                bar.style.top = `${under ? at.bottom + gap : over ? at.top - gap - h : window.innerHeight - edge - h}px`;
            }
            requestAnimationFrame(follow);
        };

        /** Sul telefono l'editor apre un foglio in basso: il pezzo deve restare in vista. */
        const show = () => { if (chosen && !tools) partEl(chosen)?.scrollIntoView({ block: 'nearest' }); };

        window.addEventListener('message', (event) => {
            if (event.origin !== window.location.origin || event.source !== window.parent || event.data?.type !== 'cripsum:part') return;
            ready = true;
            const before = chosen;
            chosen = chosenParts.some(([, , part]) => part === event.data.part) ? event.data.part : '';
            tools = chosen ? event.data.tools : null;
            if (tools) {
                // null: qui non c'entra; false: non si puo' adesso.
                ['up', 'down'].forEach((act) => { tool[act].hidden = tools[act] === null; tool[act].disabled = !tools[act]; });
                tool.place.hidden = !tools.place;
                tool.edit.hidden = !tools.edit;
                tool.place.setAttribute('aria-pressed', String(!!tools.open));
                tool.eye.firstElementChild.className = `fa-solid ${tools.locked ? 'fa-crown' : 'fa-eye-slash'}`;
                bar.setAttribute('aria-label', tools.label);
            }
            if (!chosen) { mark.classList.remove('is-on'); bar.hidden = true; }
            else if (!running) { running = true; follow(); }
            if (chosen !== before) { later(); requestAnimationFrame(show); }
        });
        window.addEventListener('resize', show);

        document.addEventListener('click', (event) => {
            if (!ready || !(event.target instanceof Element) || box.contains(event.target) || bar.contains(event.target)) return;
            const part = find(event.target)?.part || '';
            if (part === chosen) return;
            if (part && event.target.closest('a[href]')) { event.preventDefault(); event.stopPropagation(); }
            ask('pick', part);
        }, true);

        bar.addEventListener('click', (event) => {
            event.stopPropagation();
            const act = event.target.closest('button')?.dataset.act;
            still = mouse && (act === 'up' || act === 'down');
            if (act === 'edit') post({ type: 'cripsum:edit', field: chosenParts.find(([, , part]) => part === chosen)[1] });
            else if (act) ask(act, chosen);
        });

        document.addEventListener('keydown', (event) => {
            if (event.key !== 'Escape' || !chosen) return;
            event.preventDefault();
            ask('pick', '');
        });

        // ── La matita, solo col mouse ───────────────────────────────────────────
        if (mouse) {
            document.addEventListener('mousemove', (event) => {
                if (!(event.target instanceof Element) || box.contains(event.target)) return;
                const next = bar.contains(event.target) ? null : find(event.target);
                if (next?.el === target?.el) { if (next) target = next; return; }
                target = next;
                later();
            }, { passive: true });
            document.addEventListener('mouseleave', () => { target = null; later(); });
            window.addEventListener('scroll', later, { passive: true, capture: true });
            window.addEventListener('resize', later);

            box.firstElementChild.addEventListener('click', (event) => {
                event.preventDefault();
                event.stopPropagation();
                if (target) post({ type: 'cripsum:edit', ...target.message });
            });
        }

        ask('hello', '');
    };
})();
