/*
 * Consenso ai cookie: banner, preferenze, Google Analytics e lettori esterni.
 *
 * Lo carica includes/head-import.php su tutte le pagine (e le due pagine che
 * non lo usano: it/opendata.php e mc/home.html). Le regole e il formato del
 * cookie sono scritti in includes/consent.php.
 *
 * - Necessari: sempre attivi, non passano da qui.
 * - Statistiche: Google Analytics parte solo dopo un «si'».
 * - Contenuti esterni: gli iframe di YouTube, Spotify, Streamable e gli embed
 *   dei profili. Senza permesso al loro posto c'e' il riquadro «Carica»
 *   (.cookie-gate): lo stampa PHP con cripsum_consent_iframe(), o questo file
 *   con cripsumConsent.frame() per i lettori aperti da JS.
 *
 * La X del banner vale «Rifiuta», come chiede il Garante: chiudere senza
 * scegliere non accende niente. La scelta dura 6 mesi, poi il banner torna.
 *
 * Da connesso la scelta vale per l'account: head-import.php mette in
 * window.cripsumConsentAccount quella salvata (se piu' recente del cookie la
 * riscriviamo qui nel cookie), e ogni nuova scelta va a api/cookie_consent.php.
 *
 * Da fuori:
 *   cripsumConsent.get()                 -> { decided, analytics, media }
 *   cripsumConsent.set({ analytics, media })
 *   cripsumConsent.open(pulsante)        -> apre le preferenze
 *   cripsumConsent.frame(iframe, 'youtube') -> l'iframe, o il riquadro al suo posto
 *   [data-consent-open]                  -> qualsiasi pulsante che apre le preferenze
 *   evento 'cripsum:consent' su document, con lo stato in detail
 */
(() => {
    'use strict';

    if (window.cripsumConsent) return;

    const VERSION = 1; // uguale a CRIPSUM_CONSENT_VERSION in includes/consent.php
    const NAME = 'cripsum_consent';
    const MAX_AGE = 182 * 24 * 60 * 60;
    const GA_ID = 'G-T0CTM2SBJJ';
    const LEGACY_KEY = 'cripsum.analytics';
    const EASE = 'cubic-bezier(0.16, 1, 0.3, 1)';

    const en = (document.documentElement.lang || '').toLowerCase().startsWith('en');
    const reduced = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const inFrame = (() => {
        try {
            return window.top !== window.self;
        } catch (_) {
            return true;
        }
    })();

    // La Cookie policy sta su cripsum.com: da bio.cripsum.com serve l'indirizzo intero.
    const policyUrl = (() => {
        const path = en ? '/en/cookie' : '/it/cookie';
        const host = location.hostname;
        return host.startsWith('bio.') ? `${location.protocol}//${host.slice(4)}${path}` : path;
    })();

    const T = en ? {
        intro: 'We use cookies to play videos and music from YouTube, Spotify and Streamable, and to understand how the site is used with Google Analytics. No ads.',
        policy: 'Cookie Policy',
        reject: 'Reject',
        accept: 'Accept',
        customize: 'Customize',
        title: 'Cookie preferences',
        necessary: 'Necessary',
        necessaryWhat: 'Sign-in, language, security and payments',
        always: 'Always on',
        analytics: 'Statistics',
        analyticsWhat: 'Google Analytics, to count visits',
        media: 'External content',
        mediaWhat: 'Videos and music from YouTube, Spotify, Streamable',
        save: 'Save choices',
        acceptAll: 'Accept all',
        closeReject: 'Reject and close',
        close: 'Close',
        region: 'Cookies',
        load: 'Load',
        loadAlways: 'Always load',
        mayCookies: (name) => `${name} may save its own cookies.`,
        external: 'External content',
        thisSite: 'This site',
    } : {
        intro: 'Usiamo i cookie per riprodurre video e musica di YouTube, Spotify e Streamable e per capire, con Google Analytics, come viene usato il sito. Niente pubblicità.',
        policy: 'Cookie policy',
        reject: 'Rifiuta',
        accept: 'Accetta',
        customize: 'Personalizza',
        title: 'Preferenze cookie',
        necessary: 'Necessari',
        necessaryWhat: 'Accesso, lingua, sicurezza e pagamenti',
        always: 'Sempre attivi',
        analytics: 'Statistiche',
        analyticsWhat: 'Google Analytics, per contare le visite',
        media: 'Contenuti esterni',
        mediaWhat: 'Video e musica di YouTube, Spotify, Streamable',
        save: 'Salva le scelte',
        acceptAll: 'Accetta tutti',
        closeReject: 'Rifiuta e chiudi',
        close: 'Chiudi',
        region: 'Cookie',
        load: 'Carica',
        loadAlways: 'Carica sempre',
        mayCookies: (name) => `${name} può salvare i suoi cookie.`,
        external: 'Contenuto esterno',
        thisSite: 'Questo sito',
    };

    // Uguali a cripsum_consent_service() in includes/consent.php.
    const SERVICES = {
        youtube: { name: 'YouTube', label: en ? 'YouTube video' : 'Video di YouTube', icon: 'fa-brands fa-youtube' },
        spotify: { name: 'Spotify', label: en ? 'Spotify player' : 'Lettore di Spotify', icon: 'fa-brands fa-spotify' },
        streamable: { name: 'Streamable', label: en ? 'Streamable video' : 'Video di Streamable', icon: 'fa-solid fa-film' },
    };

    /* ── Stato ───────────────────────────────────────────────── */

    const now = () => Math.floor(Date.now() / 1000);

    const read = () => {
        const match = document.cookie.match(/(?:^|;\s*)cripsum_consent=([^;]*)/);
        if (match) {
            const parts = decodeURIComponent(match[1]).split('.');
            const time = Number(parts[3]) || 0;
            if (parts.length >= 4 && Number(parts[0]) === VERSION && time > now() - MAX_AGE) {
                return { decided: true, analytics: parts[1] === '1', media: parts[2] === '1', time };
            }
        }
        return { decided: false, analytics: false, media: false, time: 0 };
    };

    // Il cookie scade 6 mesi dopo la scelta, non dopo l'ultima scrittura.
    const write = (next) => {
        const host = location.hostname;
        const domain = /(^|\.)cripsum\.com$/.test(host) ? '; domain=.cripsum.com' : '';
        const secure = location.protocol === 'https:' ? '; Secure' : '';
        const value = [VERSION, next.analytics ? 1 : 0, next.media ? 1 : 0, next.time].join('.');
        const maxAge = Math.max(1, MAX_AGE - (now() - next.time));
        document.cookie = `${NAME}=${value}; path=/; max-age=${maxAge}; SameSite=Lax${domain}${secure}`;
    };

    let state = read();

    // La scelta dell'account, se e' piu' recente di quella di questo browser:
    // fatta su un altro dispositivo, o qui prima di cancellare i cookie.
    const account = window.cripsumConsentAccount || null;
    const saved = account && account.state;
    if (saved && Number(saved.time) > state.time && Number(saved.time) > now() - MAX_AGE) {
        state = { decided: true, analytics: Boolean(saved.analytics), media: Boolean(saved.media), time: Number(saved.time) };
        write(state);
    }

    // Da connesso: la scelta va anche nell'account. Il server risponde con la
    // sua ora, che rimettiamo nel cookie: tutti i dispositivi usano lo stesso orologio.
    const saveToAccount = (next) => {
        if (!account) return;
        const token = document.querySelector('meta[name="csrf-token"]')?.content || '';
        fetch('/api/cookie_consent.php', {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': token },
            body: JSON.stringify({ analytics: next.analytics, media: next.media }),
        })
            .then((response) => (response.ok ? response.json() : null))
            .then((data) => {
                const time = Number(data && data.ok && data.time);
                if (!time || state.analytics !== next.analytics || state.media !== next.media) return;
                state = { ...state, time };
                write(state);
            })
            .catch(() => {});
    };

    /* ── Google Analytics ────────────────────────────────────── */

    window.dataLayer = window.dataLayer || [];
    window.gtag = window.gtag || function gtag() {
        window.dataLayer.push(arguments);
    };

    let gaLoaded = false;

    const gaStart = () => {
        window[`ga-disable-${GA_ID}`] = false;
        if (gaLoaded) return;
        gaLoaded = true;
        const script = document.createElement('script');
        script.async = true;
        script.src = `https://www.googletagmanager.com/gtag/js?id=${GA_ID}`;
        document.head.appendChild(script);
        window.gtag('js', new Date());
        window.gtag('config', GA_ID, {
            allow_google_signals: false,
            allow_ad_personalization_signals: false,
        });
    };

    const gaStop = () => {
        window[`ga-disable-${GA_ID}`] = true;
        const host = location.hostname;
        const domains = ['', host, `.${host}`, `.${host.split('.').slice(-2).join('.')}`];
        document.cookie.split('; ').forEach((part) => {
            const name = part.split('=')[0];
            if (name !== '_ga' && !name.startsWith('_ga_') && name !== '_gid') return;
            domains.forEach((domain) => {
                document.cookie = `${name}=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/${domain ? `; domain=${domain}` : ''}`;
            });
        });
    };

    if (state.analytics) gaStart();
    else window[`ga-disable-${GA_ID}`] = true;

    /* ── Lettori esterni ─────────────────────────────────────── */

    const serviceInfo = (service, src) => {
        if (SERVICES[service]) return SERVICES[service];
        let host = '';
        try {
            host = new URL(src, location.href).hostname.replace(/^www\./i, '');
        } catch (_) {}
        return { name: host || T.thisSite, label: T.external, icon: 'fa-solid fa-up-right-from-square' };
    };

    const el = (tag, attrs = {}, text = '') => {
        const node = document.createElement(tag);
        Object.entries(attrs).forEach(([key, value]) => node.setAttribute(key, value));
        if (text) node.textContent = text;
        return node;
    };

    // Il riquadro «Carica» con l'iframe chiuso in un <template>, come lo stampa PHP.
    const makeGate = (iframe) => {
        const service = iframe.getAttribute('data-consent-service') || '';
        const src = iframe.getAttribute('src') || '';
        const info = serviceInfo(service, src);
        const gate = el('div', { class: 'cookie-gate', 'data-consent-gate': '' });
        const height = parseInt(iframe.getAttribute('height') || '', 10);
        if (height > 0 && String(iframe.getAttribute('height')).trim().endsWith('%') === false) gate.style.height = `${height}px`;

        const template = document.createElement('template');
        template.content.appendChild(iframe);
        const inner = el('div', { class: 'cookie-gate__in' });
        inner.append(
            el('i', { class: `${info.icon} cookie-gate__icon`, 'aria-hidden': 'true' }),
            el('p', { class: 'cookie-gate__name' }, info.label),
            el('p', { class: 'cookie-gate__note' }, T.mayCookies(info.name)),
        );
        const actions = el('div', { class: 'cookie-gate__actions' });
        actions.append(
            el('button', { type: 'button', class: 'cookie-gate__btn', 'data-consent-load': '' }, T.load),
            el('button', { type: 'button', class: 'cookie-gate__btn cookie-gate__btn--quiet', 'data-consent-always': '' }, T.loadAlways),
        );
        inner.append(actions);
        gate.append(template, inner);
        return gate;
    };

    const openGate = (gate, animate) => {
        const template = gate.querySelector('template');
        if (!template) return;
        const content = template.content.cloneNode(true);
        const iframe = content.querySelector('iframe');
        gate.replaceWith(content);
        if (animate && iframe && !reduced()) {
            iframe.animate([{ opacity: 0 }, { opacity: 1 }], { duration: 480, easing: EASE });
        }
    };

    const openAllGates = () => document.querySelectorAll('[data-consent-gate]').forEach((gate) => openGate(gate, true));

    // Permesso ritirato: i lettori gia' aperti tornano riquadri.
    const closeAllFrames = () => {
        document.querySelectorAll('iframe[data-consent="media"]').forEach((iframe) => {
            const placeholder = document.createComment('');
            iframe.replaceWith(placeholder);
            placeholder.replaceWith(makeGate(iframe));
        });
    };

    const frame = (iframe, service = '') => {
        iframe.setAttribute('data-consent', 'media');
        iframe.setAttribute('data-consent-service', String(service).toLowerCase());
        return state.media ? iframe : makeGate(iframe);
    };

    /* ── Salvare una scelta ──────────────────────────────────── */

    const set = (next) => {
        const before = state;
        state = { decided: true, analytics: Boolean(next.analytics), media: Boolean(next.media), time: now() };
        write(state);
        saveToAccount(state);
        try {
            localStorage.removeItem(LEGACY_KEY);
        } catch (_) {}

        if (state.analytics) gaStart();
        else if (before.analytics || gaLoaded) gaStop();
        else window[`ga-disable-${GA_ID}`] = true;

        if (state.media && !before.media) openAllGates();
        if (!state.media && before.media) closeAllFrames();

        const detail = { ...state };
        document.dispatchEvent(new CustomEvent('cripsum:consent', { detail }));
        document.dispatchEvent(new CustomEvent('cripsum:analytics', { detail: { enabled: state.analytics } }));
    };

    /* ── Banner e preferenze ─────────────────────────────────── */

    let card = null;
    let mode = 'first'; // 'first' = mai scelto; 'manage' = aperto da un pulsante
    let opener = null;
    let busy = false;

    const X_ICON = '<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>';

    const switchRow = (key, name, what) => `
        <li>
            <button type="button" class="cookie-row cookie-row--switch" role="switch" aria-checked="false" data-cookie-switch="${key}">
                <span class="cookie-row__txt"><span class="cookie-row__name">${name}</span><span class="cookie-row__what">${what}</span></span>
                <span class="cookie-switch" aria-hidden="true"></span>
            </button>
        </li>`;

    const build = () => {
        const node = document.createElement('section');
        node.className = 'cookie-card';
        node.setAttribute('role', 'dialog');
        node.setAttribute('aria-modal', 'false');
        node.setAttribute('aria-label', T.region);
        node.innerHTML = `
            <button type="button" class="cookie-x" data-cookie="close">${X_ICON}</button>
            <div class="cookie-vp">
                <div class="cookie-view" data-cookie-view="intro">
                    <p class="cookie-text" data-cookie-in>${T.intro} <a class="cookie-link" href="${policyUrl}">${T.policy}</a></p>
                    <div class="cookie-actions" data-cookie-in>
                        <button type="button" class="cookie-btn" data-cookie="reject">${T.reject}</button>
                        <button type="button" class="cookie-btn" data-cookie="accept">${T.accept}</button>
                    </div>
                    <button type="button" class="cookie-more" data-cookie="prefs" data-cookie-in>${T.customize}</button>
                </div>
                <div class="cookie-view" data-cookie-view="prefs" hidden>
                    <p class="cookie-title" data-cookie-in>${T.title}</p>
                    <ul class="cookie-list" data-cookie-in>
                        <li>
                            <div class="cookie-row">
                                <span class="cookie-row__txt"><span class="cookie-row__name">${T.necessary}</span><span class="cookie-row__what">${T.necessaryWhat}</span></span>
                                <span class="cookie-row__fixed">${T.always}</span>
                            </div>
                        </li>
                        ${switchRow('analytics', T.analytics, T.analyticsWhat)}
                        ${switchRow('media', T.media, T.mediaWhat)}
                    </ul>
                    <div class="cookie-actions" data-cookie-in>
                        <button type="button" class="cookie-btn" data-cookie="save">${T.save}</button>
                        <button type="button" class="cookie-btn" data-cookie="accept">${T.acceptAll}</button>
                    </div>
                    <a class="cookie-link cookie-link--foot" href="${policyUrl}" data-cookie-in>${T.policy}</a>
                </div>
            </div>`;
        node.addEventListener('click', onCardClick);
        node.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && mode === 'manage') {
                event.preventDefault();
                hide();
            }
        });
        return node;
    };

    const switches = () => card ? [...card.querySelectorAll('[data-cookie-switch]')] : [];

    const syncSwitches = (values) => {
        switches().forEach((button) => button.setAttribute('aria-checked', String(Boolean(values[button.dataset.cookieSwitch]))));
    };

    const setCloseLabel = () => {
        const x = card.querySelector('.cookie-x');
        x.setAttribute('aria-label', mode === 'first' ? T.closeReject : T.close);
        x.title = mode === 'first' ? T.closeReject : T.close;
    };

    const stagger = (root, delay) => {
        if (reduced()) return;
        root.querySelectorAll('[data-cookie-in]').forEach((item, index) => {
            item.animate(
                [{ opacity: 0, transform: 'translateY(10px)' }, { opacity: 1, transform: 'none' }],
                { duration: 560, delay: delay + index * 60, easing: EASE, fill: 'backwards' },
            );
        });
    };

    const show = (view) => {
        card = build();
        setCloseLabel();
        syncSwitches(mode === 'manage' ? state : { analytics: false, media: false });
        if (view === 'prefs') {
            card.querySelector('[data-cookie-view="intro"]').hidden = true;
            card.querySelector('[data-cookie-view="prefs"]').hidden = false;
        }
        document.body.appendChild(card);

        if (reduced()) {
            card.animate([{ opacity: 0 }, { opacity: 1 }], { duration: 200 });
        } else {
            card.animate(
                [{ opacity: 0, transform: 'translateY(28px) scale(0.97)' }, { opacity: 1, transform: 'none' }],
                { duration: 720, easing: EASE },
            );
            stagger(card.querySelector('.cookie-view:not([hidden])'), 140);
        }
    };

    const hide = () => {
        if (!card || busy) return;
        busy = true;
        const node = card;
        const back = opener;
        const done = () => {
            node.remove();
            if (card === node) card = null;
            busy = false;
            if (back && document.contains(back)) back.focus({ preventScroll: true });
        };
        // Il fuoco esce dal riquadro prima che sparisca.
        if (node.contains(document.activeElement)) document.activeElement.blur();
        const motion = reduced()
            ? [{ opacity: 1 }, { opacity: 0 }]
            : [{ opacity: 1, transform: 'none' }, { opacity: 0, transform: 'translateY(22px) scale(0.98)' }];
        node.style.pointerEvents = 'none';
        node.animate(motion, { duration: reduced() ? 150 : 320, easing: 'cubic-bezier(0.4, 0, 1, 1)', fill: 'forwards' }).finished.then(done, done);
        opener = null;
    };

    // Da una vista all'altra: il riquadro cambia altezza piano, le viste si danno il cambio.
    const toView = (name) => {
        const viewport = card.querySelector('.cookie-vp');
        const from = card.querySelector('.cookie-view:not([hidden])');
        const to = card.querySelector(`[data-cookie-view="${name}"]`);
        if (!from || from === to) return;

        const start = viewport.offsetHeight;
        from.classList.add('is-leaving');
        to.hidden = false;
        const end = viewport.offsetHeight;
        const finish = () => {
            from.hidden = true;
            from.classList.remove('is-leaving');
            from.getAnimations().forEach((animation) => animation.cancel());
            viewport.classList.remove('is-moving');
        };

        if (reduced()) {
            finish();
            return;
        }

        viewport.classList.add('is-moving');
        viewport.animate([{ height: `${start}px` }, { height: `${end}px` }], { duration: 520, easing: EASE });
        from.animate(
            [{ opacity: 1, transform: 'none' }, { opacity: 0, transform: 'translateY(-8px)' }],
            { duration: 200, easing: 'cubic-bezier(0.4, 0, 1, 1)', fill: 'forwards' },
        );
        stagger(to, 140);
        window.setTimeout(finish, 520);
    };

    const decide = (next, delay = 0) => {
        set(next);
        if (delay && !reduced()) window.setTimeout(hide, delay);
        else hide();
    };

    function onCardClick(event) {
        const switchButton = event.target.closest('[data-cookie-switch]');
        if (switchButton) {
            switchButton.setAttribute('aria-checked', String(switchButton.getAttribute('aria-checked') !== 'true'));
            return;
        }

        const action = event.target.closest('[data-cookie]')?.dataset.cookie;
        if (!action || busy) return;

        if (action === 'prefs') {
            toView('prefs');
            card.querySelector('[data-cookie-switch]')?.focus({ preventScroll: true });
        } else if (action === 'reject') {
            decide({ analytics: false, media: false });
        } else if (action === 'accept') {
            // Nelle preferenze gli interruttori si accendono prima che il riquadro se ne vada.
            const inPrefs = !card.querySelector('[data-cookie-view="prefs"]').hidden;
            if (inPrefs) syncSwitches({ analytics: true, media: true });
            decide({ analytics: true, media: true }, inPrefs ? 360 : 0);
        } else if (action === 'save') {
            const values = {};
            switches().forEach((button) => {
                values[button.dataset.cookieSwitch] = button.getAttribute('aria-checked') === 'true';
            });
            decide(values);
        } else if (action === 'close') {
            if (mode === 'first') decide({ analytics: false, media: false });
            else hide();
        }
    }

    const open = (button = null) => {
        opener = button;
        if (card && !busy) {
            // Il banner e' gia' aperto: si passa alle preferenze.
            toView('prefs');
            card.querySelector('[data-cookie-switch]')?.focus({ preventScroll: true });
            return;
        }
        if (busy) return;
        mode = state.decided ? 'manage' : 'first';
        show('prefs');
        card.querySelector('[data-cookie-switch]')?.focus({ preventScroll: true });
    };

    /* ── Avvio ───────────────────────────────────────────────── */

    document.addEventListener('click', (event) => {
        const gateLoad = event.target.closest('[data-consent-load]');
        if (gateLoad) {
            const gate = gateLoad.closest('[data-consent-gate]');
            if (gate) openGate(gate, true);
            return;
        }
        if (event.target.closest('[data-consent-always]')) {
            set({ analytics: state.analytics, media: true });
            if (card && mode === 'first') hide();
            return;
        }
        const opening = event.target.closest('[data-consent-open]');
        if (opening) {
            event.preventDefault();
            open(opening);
        }
    });

    const firstShow = () => {
        if (state.decided || inFrame || card) return;
        mode = 'first';
        show('intro');
    };

    // Dopo il caricamento, con un attimo di respiro: non entra insieme alla pagina.
    const whenReady = () => {
        let fired = false;
        const go = () => {
            if (fired) return;
            fired = true;
            window.setTimeout(firstShow, 450);
        };
        if (document.readyState === 'complete') go();
        else {
            window.addEventListener('load', go, { once: true });
            window.setTimeout(go, 2500);
        }
    };

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', whenReady, { once: true });
    else whenReady();

    window.cripsumConsent = {
        get: () => ({ ...state }),
        set,
        open,
        frame,
    };

    // Il vecchio nome, per chi lo chiama ancora.
    window.cripsumAnalytics = {
        enabled: () => state.analytics,
        set: (on) => set({ analytics: on, media: state.media }),
    };
})();
