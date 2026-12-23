/**
 * Le sezioni del profilo: pannello di dettaglio, personaggi da scegliere,
 * anteprime delle canzoni, video che partono nella loro cornice, conto alla
 * rovescia e testi nascosti dei blocchi.
 *
 * Tutto parte da un solo ascoltatore sul documento: nel layout a schermate
 * profile.js copia le sezioni e ne sposta gli elementi, e cosi' le copie
 * funzionano senza riagganciare niente.
 */
(() => {
    'use strict';

    const en = document.documentElement.lang === 'en';
    const t = (it, other) => (en ? other : it);
    const make = (tag, className, text) => {
        const el = document.createElement(tag);
        if (className) el.className = className;
        if (text !== undefined) el.textContent = text;
        return el;
    };
    const icon = (name) => {
        const i = make('i', name);
        i.setAttribute('aria-hidden', 'true');
        return i;
    };

    // ── Pannello di dettaglio ───────────────────────────────────────────────
    // Un <div> e non un <dialog>: quello sta sopra a tutto, anche al cursore
    // personalizzato del profilo, che sparirebbe.
    let panel = null;
    let opener = null;
    let quiet = [];

    const close = () => {
        if (!panel?.classList.contains('is-open')) return;
        panel.classList.remove('is-open');
        quiet.forEach((el) => { el.inert = false; });
        quiet = [];
        document.documentElement.style.removeProperty('overflow');
        opener?.focus({ preventScroll: true });
        opener = null;
    };

    const picture = (src, iconName, className) => {
        const box = make('span', className || 'pf-im');
        if (src) {
            const img = make('img');
            img.alt = '';
            img.src = src;
            img.addEventListener('error', () => img.remove());
            box.append(img);
        }
        box.append(icon(`${iconName || 'fa-solid fa-image'} pf-im__no`));
        return box;
    };

    const fill = (card, data) => {
        if (data.type === 'photo') {
            const img = make('img', 'pf-panel__photo');
            img.alt = data.name || '';
            img.src = data.image;
            card.append(img);
            return;
        }
        const wide = data.wide || (data.type === 'fav' ? data.image : '');
        if (wide) {
            const band = make('div', `pf-panel__wide${data.wide ? '' : ' is-cover'}`);
            const img = make('img');
            img.alt = '';
            img.src = wide;
            img.addEventListener('error', () => img.remove());
            band.append(img);
            card.append(band);
        }

        const inside = make('div', 'pf-panel__in');
        const art = make('div', 'pf-panel__im');
        if (data.type === 'badge') {
            const medal = make('span', 'pf-medal');
            if (data.color) medal.style.setProperty('--bc', data.color);
            const core = make('span', 'pf-medal__in');
            if (data.image) {
                const img = make('img');
                img.alt = '';
                img.src = data.image;
                img.addEventListener('error', () => img.remove());
                core.append(img);
            }
            core.append(icon(data.icon || 'fa-solid fa-medal'));
            medal.append(core);
            art.append(medal);
        } else {
            art.append(picture(data.image, data.icon));
        }

        const head = make('div', 'pf-panel__hd');
        const name = make('h2', 'pf-n', data.name || '');
        name.id = 'pfPanelName';
        head.append(name);
        if (data.sub) head.append(make('p', 'pf-s', data.sub));
        if (data.rarity) {
            const line = make('p', 'pf-s', data.more ? `${data.more}, ` : '');
            line.append(make('b', '', data.more ? data.rarity.toLowerCase() : data.rarity));
            head.append(line);
        }
        const facts = [data.state, data.rating ? t(`${data.rating} su 10`, `${data.rating} out of 10`) : ''].filter(Boolean);
        if (facts.length) head.append(make('p', 'pf-s', facts.join(', ')));

        const body = make('div', 'pf-panel__bd');
        if (data.review) body.append(make('p', 'pf-panel__rev', data.review));
        if (Array.isArray(data.info) && data.info.length) {
            const list = make('dl', 'pf-panel__info');
            data.info.forEach(([label, value]) => {
                const row = make('div');
                row.append(make('dt', '', label), make('dd', '', value));
                list.append(row);
            });
            body.append(list);
        }
        if (data.url && data.open) {
            const go = make('a', 'pf-panel__go');
            go.href = data.url;
            go.target = '_blank';
            go.rel = 'noopener noreferrer';
            if (data.openIcon) go.append(icon(data.openIcon));
            go.append(document.createTextNode(data.open));
            body.append(go);
        }
        inside.append(art, head, body);
        card.append(inside);
    };

    const open = (button, data) => {
        if (!panel) {
            panel = make('div');
            panel.setAttribute('role', 'dialog');
            panel.setAttribute('aria-modal', 'true');
            panel.setAttribute('aria-labelledby', 'pfPanelName');
            panel.addEventListener('click', (event) => { if (event.target === panel) close(); });
            // Le schermate ascoltano rotella e dita su tutta la pagina.
            ['wheel', 'touchmove'].forEach((type) => panel.addEventListener(type, (event) => event.stopPropagation(), { passive: true }));
            document.body.append(panel);
        }
        panel.className = `pf-panel is-${data.type}`;
        panel.style.setProperty('--rc', data.color || 'var(--text)');
        const card = make('div', 'pf-panel__card');
        const x = make('button', 'pf-panel__x');
        x.type = 'button';
        x.setAttribute('aria-label', t('Chiudi', 'Close'));
        x.append(icon('fa-solid fa-xmark'));
        x.addEventListener('click', close);
        card.append(x);
        fill(card, data);
        dragToClose(card);
        panel.replaceChildren(card);
        panel.scrollTop = 0;

        opener = button;
        quiet = Array.from(document.body.children).filter((el) => el !== panel && !el.inert && !/^(SCRIPT|STYLE|LINK)$/.test(el.tagName));
        quiet.forEach((el) => { el.inert = true; });
        document.documentElement.style.overflow = 'hidden';
        void panel.offsetWidth;
        panel.classList.add('is-open');
        x.focus({ preventScroll: true });
    };

    /** Sul telefono il foglio si trascina giu' per chiuderlo. */
    const dragToClose = (card) => {
        let from = null;
        let dy = 0;
        card.addEventListener('touchstart', (event) => {
            from = card.scrollTop <= 0 && window.innerWidth <= 640 && event.touches.length === 1 ? event.touches[0].clientY : null;
            dy = 0;
        }, { passive: true });
        card.addEventListener('touchmove', (event) => {
            if (from === null) return;
            dy = event.touches[0].clientY - from;
            if (dy < 0 || card.scrollTop > 0) { dy = 0; card.style.removeProperty('transform'); return; }
            card.style.transition = 'none';
            card.style.transform = `translateY(${dy}px)`;
        }, { passive: true });
        const end = () => {
            if (from === null) return;
            from = null;
            card.style.removeProperty('transition');
            card.style.removeProperty('transform');
            if (dy > 90) close();
        };
        card.addEventListener('touchend', end);
        card.addEventListener('touchcancel', end);
    };

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && panel?.classList.contains('is-open')) {
            event.stopPropagation();
            close();
        }
    }, true);

    // ── Video di YouTube nella loro cornice ─────────────────────────────────
    const playVideo = (link) => {
        const address = `${link.dataset.pfVideo}${link.dataset.pfVideo.includes('?') ? '&' : '?'}autoplay=1`;
        if (!window.cripsumConsent?.frame) return false;
        const frame = make('iframe', 'pf-content__play');
        frame.title = link.querySelector('.pf-n')?.textContent.trim() || 'YouTube';
        frame.allow = 'autoplay; encrypted-media; fullscreen; picture-in-picture';
        frame.allowFullscreen = true;
        frame.src = address;
        const box = link.querySelector('.pf-content__im');
        // Il lettore non sta dentro un link: un tocco sui suoi comandi lo aprirebbe.
        const holder = make('div', 'pf-content__im');
        holder.append(window.cripsumConsent.frame(frame, 'youtube'));
        link.before(holder);
        box.remove();
        link.removeAttribute('data-pf-video');
        return true;
    };

    // ── Blocchi liberi ──────────────────────────────────────────────────────
    const tick = () => {
        document.querySelectorAll('[data-pf-count]:not([data-over])').forEach((box) => {
            const left = Math.max(0, Math.floor(Number(box.dataset.pfCount) - Date.now() / 1000));
            const row = box.querySelector('.pb-count__row');
            const done = box.querySelector('.pb-count__done');
            if (left === 0) {
                box.dataset.over = '';
                if (done) { done.hidden = false; row.hidden = true; }
            }
            [Math.floor(left / 86400), Math.floor(left / 3600) % 24, Math.floor(left / 60) % 60, left % 60].forEach((value, i) => {
                const text = i ? String(value).padStart(2, '0') : String(value);
                const el = row.children[i].firstElementChild;
                if (el.textContent !== text) el.textContent = text;
            });
        });
    };
    let ticking = 0;
    const countdowns = () => {
        if (!document.querySelector('[data-pf-count]')) return;
        tick();
        ticking ||= setInterval(() => { if (!document.hidden) tick(); }, 1000);
    };

    // L'HTML del proprietario sta in una cornice senza script: l'altezza si misura da qui.
    const done = new WeakSet();
    const fresh = (selector) => Array.from(document.querySelectorAll(selector)).filter((el) => !done.has(el) && done.add(el));
    const htmlFrames = () => fresh('iframe[data-pf-html]').forEach((frame) => {
        const fit = () => {
            const page = frame.contentDocument;
            if (!page?.body) return;
            const height = Math.min(4000, Math.ceil(Math.max(page.body.getBoundingClientRect().height, page.body.scrollHeight)));
            if (height > 0 && Math.abs(height - frame.offsetHeight) > 1) frame.style.height = `${height}px`;
        };
        const watch = () => {
            fit();
            const body = frame.contentDocument?.body;
            if (body && 'ResizeObserver' in window) new ResizeObserver(fit).observe(body);
        };
        frame.addEventListener('load', watch);
        if (frame.contentDocument?.readyState === 'complete' && frame.contentDocument.body?.childNodes.length) watch();
    });

    // I video in ciclo girano solo finche' si vedono.
    const seen = 'IntersectionObserver' in window ? new IntersectionObserver((entries) => entries.forEach(({ target, isIntersecting }) => {
        if (isIntersecting) target.play().catch(() => {});
        else target.pause();
    })) : null;
    const loops = () => { if (seen) fresh('video[data-pf-loop]').forEach((video) => { video.muted = true; seen.observe(video); }); };

    // ── Clic ────────────────────────────────────────────────────────────────
    document.addEventListener('click', (event) => {
        if (!(event.target instanceof Element)) return;
        // Ctrl, maiuscole o tasto centrale: il link fa il link.
        const plain = event.button === 0 && !event.ctrlKey && !event.metaKey && !event.shiftKey && !event.altKey;

        const spoiler = event.target.closest('[data-pf-spoiler]');
        if (spoiler) { spoiler.classList.toggle('is-shown'); return; }

        const details = event.target.closest('[data-pf-open]');
        if (details && plain) {
            try {
                const data = JSON.parse(details.dataset.pfOpen);
                event.preventDefault();
                open(details, data);
            } catch (_) { /* dati rovinati: resta il link */ }
            return;
        }

        const pick = event.target.closest('[data-pf-pick]');
        if (pick) {
            const box = pick.closest('[data-pf-picker]');
            box.classList.add('is-live');
            box.querySelectorAll('[data-pf-pick]').forEach((el) => el.setAttribute('aria-pressed', String(el === pick)));
            box.querySelectorAll('[data-pf-pick-view]').forEach((el) => { el.hidden = el.dataset.pfPickView !== pick.dataset.pfPick; });
            return;
        }

        const video = event.target.closest('[data-pf-video]');
        if (video && plain && playVideo(video)) { event.preventDefault(); return; }

        const zoom = event.target.closest('[data-pf-zoom]');
        if (zoom && plain) {
            event.preventDefault();
            const img = zoom.querySelector('img');
            if (img) open(zoom, { type: 'photo', name: img.alt, image: img.currentSrc || img.src });
            return;
        }

        const shield = event.target.closest('.pf-embed__shield');
        if (shield) {
            const box = shield.parentElement;
            box.classList.add('is-in-use');
            box.addEventListener('mouseleave', () => box.classList.remove('is-in-use'), { once: true });
        }
    });

    document.addEventListener('keydown', (event) => {
        const spoiler = event.target instanceof Element && event.target.matches('[data-pf-spoiler]') ? event.target : null;
        if (spoiler && (event.key === 'Enter' || event.key === ' ')) { event.preventDefault(); spoiler.classList.toggle('is-shown'); }
    });

    const shields = () => {
        if (document.body.dataset.layoutSnap !== '1') return;
        fresh('[data-pf-embed]').forEach((box) => {
            const shield = make('button', 'pf-embed__shield');
            shield.type = 'button';
            shield.setAttribute('aria-label', t('Usa il lettore', 'Use the player'));
            box.append(shield);
        });
    };

    const refresh = () => {
        countdowns();
        htmlFrames();
        loops();
        shields();
    };
    refresh();
    // Per l'anteprima dell'editor, che aggiunge sezioni a pagina aperta.
    window.CripsumSections = { refresh };
})();
