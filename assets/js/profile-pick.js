/**
 * Anteprima dell'editor: passando sopra a un pezzo del profilo compare una
 * matita, e la matita porta al suo comando. Il resto del pezzo resta vivo
 * (link, schede, lettori), perche' si clicca solo la matita.
 *
 * Il messaggio lo riceve assets/js/profile-editor/editor.js («cripsum:edit»).
 */
(function () {
    'use strict';

    if (window.parent === window || !window.matchMedia('(hover: hover)').matches) return;

    // Le stesse anteprime stanno anche in bio.cripsum.com: la matita serve solo
    // dentro l'editor, che si fa vivo mandando le impostazioni.
    const wait = (event) => {
        if (event.origin !== window.location.origin || event.source !== window.parent || event.data?.type !== 'cripsum:settings') return;
        window.removeEventListener('message', wait);
        start();
    };
    window.addEventListener('message', wait);

    const start = () => {
        // Dal piu' piccolo al piu' grande: vince il primo che contiene il puntatore.
        const PARTS = [
            ['.profile-thought', '[name="card_thought"]'],
            ['.profile-mini-badges', '#grp-cosm-badges'],
            ['.bio-avatar-wrap', '#grp-avatar'],
            ['.profile-display-name', '[name="display_name"]'],
            ['.profile-pronouns', '[name="card_pronouns"]'],
            ['.bio-username', '[name="username"]'],
            ['.bio-tagline', '[name="bio"]'],
            ['.profile-facts', '#grp-facts'],
            ['.profile-tags-container', '#grp-tags'],
            ['.bio-social-icons-row, .bio-social-grid', '#grp-socials'],
            ['[data-views-pill]', '#grp-views'],
            ['[data-audio-player], .profile-floating-audio-btn-container', '#grp-song'],
            ['.profile-discord-left', '#grp-discord'],
            ['.profile-small-meta', '[name="profile_status"]'],
            ['.profile-cover', '#grp-card'],
            ['.profile-smart-hero', '#grp-card'],
        ];
        const en = document.documentElement.lang === 'en';

        const style = document.createElement('style');
        style.textContent = `
            .pick-box { position: fixed; z-index: 99990; pointer-events: none; border: calc(1.5px * var(--pick)) solid rgba(255,255,255,.85); border-radius: calc(10px * var(--pick)); box-shadow: 0 0 0 calc(1px * var(--pick)) rgba(0,0,0,.45); opacity: 0; transition: opacity .12s ease; }
            .pick-box.is-on { opacity: 1; }
            .pick-btn { position: absolute; right: calc(-1.5px * var(--pick)); top: calc(-1.5px * var(--pick)); display: grid; place-items: center; width: calc(28px * var(--pick)); height: calc(28px * var(--pick)); padding: 0; border: 0; border-radius: 0 calc(9px * var(--pick)) 0 calc(9px * var(--pick)); color: #111; background: #fff; font-size: calc(12px * var(--pick)); line-height: 1; cursor: pointer; pointer-events: none; }
            .pick-box.is-on .pick-btn { pointer-events: auto; }
            .pick-btn:hover { background: #e9e9ee; }`;
        document.head.append(style);

        const box = document.createElement('div');
        box.className = 'pick-box';
        // Scritto qui: profile.css sposta tutti i figli di <body> tranne quelli con questo stile.
        box.style.position = 'fixed';
        box.innerHTML = `<button type="button" class="pick-btn" tabindex="-1" title="${en ? 'Edit' : 'Modifica'}" aria-label="${en ? 'Edit' : 'Modifica'}"><i class="fa-solid fa-pen" aria-hidden="true"></i></button>`;
        document.body.append(box);

        let target = null; // { el, message }
        let raf = 0;

        const place = () => {
            raf = 0;
            if (!target || !target.el.isConnected) { box.classList.remove('is-on'); target = null; return; }
            const r = target.el.getBoundingClientRect();
            const frame = window.frameElement?.getBoundingClientRect().width || window.innerWidth;
            const zoom = Math.max(1, window.innerWidth / Math.max(1, frame));
            const air = target.tight ? 6 : 0;
            const left = Math.max(2, r.left - air);
            const top = Math.max(2, r.top - air);
            const right = Math.min(document.documentElement.clientWidth - 2, r.right + air);
            const bottom = Math.min(window.innerHeight - 2, r.bottom + air);
            if (right - left < 8 || bottom - top < 8) { box.classList.remove('is-on'); return; }
            box.style.setProperty('--pick', zoom.toFixed(3));
            box.style.left = `${left}px`;
            box.style.top = `${top}px`;
            box.style.width = `${right - left}px`;
            box.style.height = `${bottom - top}px`;
            box.classList.add('is-on');
        };
        const later = () => { if (!raf) raf = requestAnimationFrame(place); };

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
            for (const [selector, field] of PARTS) {
                const el = from.closest(selector);
                if (!el) continue;
                const message = field.startsWith('section:') ? { section: field.slice(8), nth: 0 } : { field };
                return { el, message, tight: !el.matches('.profile-smart-hero, .profile-cover, [data-audio-player]') };
            }
            return null;
        };

        document.addEventListener('mousemove', (event) => {
            if (!(event.target instanceof Element) || box.contains(event.target)) return;
            const next = find(event.target);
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
            if (target) window.parent.postMessage({ type: 'cripsum:edit', ...target.message }, window.location.origin);
        });
    };
})();
