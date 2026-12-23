/**
 * Le visite del profilo: si contano quando la pagina e' stata guardata per
 * qualche secondo, non quando viene aperta. Una scheda in secondo piano o una
 * pagina che il browser prepara in anticipo aspettano di essere viste.
 * I dati arrivano da profile.php (data-profile, data-ticket); chi conta e'
 * api/profile_view.php.
 */
(function () {
    'use strict';

    const me = document.currentScript;
    if (!me || navigator.webdriver) return;
    const { profile, ticket } = me.dataset;
    if (!profile || !ticket) return;

    const LOOK = 2000; // quanto deve restare in vista
    const send = (data) => fetch('/api/profile_view.php', {
        method: 'POST',
        body: new URLSearchParams({ p: profile, t: ticket, ...data }),
        credentials: 'same-origin',
        keepalive: true, // arriva anche se il clic porta via dalla pagina
    });

    // ── La visita ───────────────────────────────────────────────────────────
    let left = LOOK;
    let since = 0;
    let timer = 0;

    const count = async () => {
        document.removeEventListener('visibilitychange', watch);
        const from = new URLSearchParams(window.location.search);
        try {
            const reply = await (await send({ r: document.referrer, f: from.get('ref') || from.get('utm_source') || '' })).json();
            const pill = document.querySelector('.profile-views-count');
            if (reply.counted && reply.views && pill && pill.textContent !== reply.views) pill.textContent = reply.views;
        } catch (_) { /* senza rete la visita si perde e basta */ }
    };

    const watch = () => {
        clearTimeout(timer);
        if (document.visibilityState === 'visible') {
            since = performance.now();
            timer = setTimeout(count, left);
        } else if (since) {
            left = Math.max(0, left - (performance.now() - since));
            since = 0;
        }
    };

    document.addEventListener('visibilitychange', watch);
    if (document.prerendering) document.addEventListener('prerenderingchange', watch, { once: true });
    else watch();

    // ── I link cliccati ─────────────────────────────────────────────────────
    const clicked = (event) => {
        if (event.type === 'auxclick' && event.button !== 1) return;
        const link = event.target.closest?.('.bio-page a[href]');
        if (!link || !/^https?:$/.test(link.protocol)) return;
        send({ l: link.href }).catch(() => {});
    };
    document.addEventListener('click', clicked, true);
    document.addEventListener('auxclick', clicked, true);
})();
