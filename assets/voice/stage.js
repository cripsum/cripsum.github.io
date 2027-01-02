/**
 * Cripsum™ — la chiamata dentro alle chat.
 *
 * Nella chat della chiamata la testata prende un interruttore: Chat, Insieme,
 * Chiamata. La schermata (assets/voice/call.js) sta in un riquadro che copre il
 * pannello sotto alla testata: passando da una vista all'altra cambiano solo il
 * suo posto e chi sta davanti, il riquadro è sempre lo stesso e la chiamata non
 * si accorge di niente.
 *
 * Chi porta la chiamata da una pagina all'altra è assets/voice/voice.js; qui c'è
 * solo quello che si vede. Lo usano private.js e global.js.
 */
window.CripsumStage = (() => {
    'use strict';

    const V = window.CripsumVoice;
    const K = window.ChatKit;
    if (!V || !K || !V.ready) return null;
    const { h, icon, t } = K;
    const P = V.parts;

    K.extend({
        vs_chat: { it: 'Chat', en: 'Chat' },
        vs_both: { it: 'Insieme', en: 'Together' },
        vs_call: { it: 'Chiamata', en: 'Call' },
        vs_views: { it: 'Cosa mostrare', en: 'What to show' },
        vs_grid: { it: 'Griglia', en: 'Grid' },
        vs_big: { it: 'Una in grande', en: 'One large' },
        vs_line: { it: 'Connessione', en: 'Connection' },
        vs_tab: { it: 'Apri in una scheda', en: 'Open in a tab' },
        vs_connecting: { it: 'Mi collego', en: 'Connecting' },
        vs_ringing: { it: 'Sto chiamando', en: 'Calling' },
        vs_ended: { it: 'Chiamata finita', en: 'Call ended' },
        vs_in: { it: 'In chiamata', en: 'In a call' },
        vs_n: { it: '{n} in chiamata', en: '{n} in the call' },
        vs_n_global: { it: '{n} in voce', en: '{n} in voice' },
        vs_deaf_on: { it: 'Disattiva l\'audio', en: 'Deafen' },
        vs_deaf_off: { it: 'Riattiva l\'audio', en: 'Undeafen' },
        vs_write: { it: 'Scrivi', en: 'Write' },
        vs_share_stops: { it: 'La condivisione dello schermo si ferma', en: 'Screen sharing stops' },
        vs_share_page: { it: 'Cambiando pagina la voce continua, lo schermo no. Per girare nel sito mentre lo mostri, apri la chiamata in una scheda.', en: 'If you change page the voice goes on, the screen does not. To browse the site while you share it, open the call in a tab.' },
        vs_share_tab: { it: 'Nella scheda nuova la voce continua. Lo schermo lo devi scegliere di nuovo.', en: 'In the new tab the voice goes on. You have to choose the screen again.' },
        vs_stay: { it: 'Resta qui', en: 'Stay here' },
        vs_go: { it: 'Cambia pagina', en: 'Change page' },
        vs_open: { it: 'Apri la scheda', en: 'Open the tab' }
    });

    const KEY = 'cripsum.voce.vista';
    const EASE = 'cubic-bezier(0.22, 0.8, 0.24, 1)';
    const wide = window.matchMedia('(min-width: 1000px)');  // «Insieme» ha bisogno di spazio per due
    const phone = window.matchMedia('(max-width: 820px)');

    /**
     * o: {
     *   shell, main, head, actions  la pagina, il pannello della conversazione, la sua testata e i suoi tasti
     *   body       chi contiene i pezzi della chat (messaggi, strisce, riga di scrittura)
     *   list       quello che lascia spazio a «Insieme»
     *   status     la riga sotto al nome, che in chiamata diventa «5 in chiamata · 12:04»
     *   who        { icon, title } se in chiamata cambia anche il nome (voce globale)
     *   strip      il posto della striscia sopra ai messaggi
     *   kinds      quali chiamate stanno qui
     *   current()  la conversazione aperta e visibile, { kind, id }
     *   goTo(call) apre la conversazione di quella chiamata
     *   onView(v)  è cambiata la vista: 'chat', 'both', 'call', o '' se la chiamata non è di questa chat
     * }
     */
    return (o) => {
        const tool = (name, key, onClick) => h('button', { type: 'button', class: 'ck-icon-btn', title: t(key), 'aria-label': t(key), onClick }, icon(name));

        // ── I pezzi ────────────────────────────────────────────────────────

        const box = h('div', { class: 'vc-stage' });
        const pill = h('i', { class: 'vc-sw__pill', 'aria-hidden': 'true' });
        const news = h('b', { class: 'vc-sw__n', hidden: true });
        const liveTag = h('b', { class: 'vc-live', hidden: true }, 'LIVE');
        const views = [['chat', 'fa-message', news], ['both', 'fa-table-columns'], ['call', 'fa-phone', liveTag]].map(([name, glyph, extra]) => ({
            name,
            node: h('button', { type: 'button', class: 'vc-sw__b is-' + name, title: t('vs_' + name), onClick: () => show(name) }, icon('fa-solid ' + glyph), h('span', null, t('vs_' + name)), extra || null)
        }));
        const sw = h('div', { class: 'vc-sw', role: 'group', 'aria-label': t('vs_views') }, pill, views.map((v) => v.node));
        const end = () => P.button('vc-ic is-end', V.text.end, () => {
            const sure = V.current();
            if (sure) P.hangUp();
        }, icon('fa-solid fa-phone-slash'));
        const quick = h('div', { class: 'vc-quick' }, P.micButton(), end());
        const gridBtn = tool('fa-solid fa-table-cells-large', 'vs_grid', () => api && api.view('grid'));
        const bigBtn = tool('fa-regular fa-square', 'vs_big', () => api && api.view('big'));
        const lineBtn = tool('fa-solid fa-signal', 'vs_line', () => {
            const at = lineBtn.getBoundingClientRect();
            const room = box.getBoundingClientRect();
            if (api) api.line(Math.max(8, at.right - room.left - 260), 6);
        });
        const tabBtn = tool('fa-solid fa-arrow-up-right-from-square', 'vs_tab', toTab);
        const tools = h('div', { class: 'vc-tools' }, gridBtn, bigBtn, lineBtn, tabBtn);
        const bar = h('div', { class: 'vc-bar', hidden: true }, sw, quick, tools);
        const side = h('div', { class: 'vc-side', hidden: true }, h('strong', null, t('vs_chat')));
        const sub = h('small', { class: 'vc-sub' });
        const who = o.who ? h('div', { class: 'vc-who' }, h('span', { class: 'vc-who__ic' }, icon('fa-solid ' + o.who.icon)), h('div', null, h('strong', null, o.who.title), sub)) : null;

        o.main.append(box);
        o.actions.before(bar);
        o.head.after(side);
        if (who) o.head.prepend(who);
        else o.status.after(sub);
        o.main.classList.add('vc-main');
        o.head.classList.add('vc-head');

        // La striscia sopra ai messaggi: fatta una volta, poi cambiano solo i testi, così un clic non va perso.
        const line = {
            title: P.el('strong'), text: P.el('span'), faces: P.el('span', 'vc-faces'), mic: P.micButton(),
            live: P.el('b', 'vc-live', 'LIVE'), deaf: P.button('vc-ic is-ears', '', () => P.order({ t: 'deaf' }), icon('fa-solid fa-headphones'))
        };
        const lineParts = [P.icon('fa-phone'), P.el('div', 'vc-strip__txt', line.title, line.text), line.live, line.faces, line.mic, line.deaf, end()];

        // ── Cosa si vede ───────────────────────────────────────────────────

        const saved = (() => {
            try {
                return sessionStorage.getItem(KEY) || '';
            } catch (_) {
                return '';
            }
        })();
        let view = ['chat', 'both', 'call'].includes(saved) ? saved : 'chat';
        let last = view === 'chat' ? 'call' : view; // dove riporta la barra piccola
        let call = null;    // la chiamata che sta nel riquadro di questa pagina
        let phase = '';     // start | live | over
        let api = null;     // i comandi della schermata
        let info = { on: false, many: false, big: false };
        let drawn = '';
        let unread = 0;

        const here = () => !!call && P.same(o.current(), call);
        const wanted = () => (!here() ? '' : (view === 'both' && !wide.matches ? 'call' : view));
        const seen = () => drawn === 'both' || drawn === 'call';

        function show(next) {
            view = next || (view === 'chat' ? last : view);
            if (view !== 'chat') last = view;
            try {
                sessionStorage.setItem(KEY, view);
            } catch (_) {
                /* la vista vale finché non si cambia pagina */
            }
            if (!here() && call) o.goTo(call);
            update();
            if (view === 'chat') {
                if (!phone.matches && o.focus) o.focus();
            } else if (drawn === 'call' && box.lastChild && box.lastChild.contentWindow) box.lastChild.contentWindow.focus(); // i tasti M, V, D arrivano lì
        }

        /** Rimette tutto d'accordo: chiamata, conversazione aperta, spazio. Si può chiamare quando si vuole. */
        function update() {
            if (wanted() !== drawn) arrange(wanted());
            else paint();
        }

        // ── Da una vista all'altra ─────────────────────────────────────────
        //
        // I riquadri vanno subito al loro posto e ci arrivano scivolando: si guarda dov'erano prima e
        // dove sono dopo. Il riquadro della chiamata prende la misura nuova una volta sola, e le card
        // dentro partono da dove si vedevano.

        const rect = (node) => node.getBoundingClientRect();
        const shown = (node) => node.offsetParent !== null;
        /** Quanto resta dell'elenco di fianco: tutto, solo le foto, niente. */
        const listIn = (which) => (phone.matches ? '' : ({ both: 'rail', call: 'none' }[which] || 'full'));
        const chatParts = () => [...o.body.children].filter((node) => node !== o.head && node !== box && shown(node));

        let held = [];
        function arrange(to) {
            const from = drawn;
            const calm = K.reducedMotion() || document.hidden || !box.animate;
            const [was, opens] = [seen(), to === 'both' || to === 'call'];
            const glued = [o.head.querySelector('.pc-head__who') || who, sw, tools].filter((node) => node && shown(node)).map((node) => [node, rect(node)]);
            const [mainWas, boxWas, sideWas] = [rect(o.main), rect(box), !!o.list && shown(o.list)];
            box.getAnimations && box.getAnimations().concat(held).forEach((move) => move.cancel());
            held = [];

            drawn = to;
            if (to) o.shell.dataset.vc = to;
            else delete o.shell.dataset.vc;
            bar.hidden = !to;
            side.hidden = to !== 'both';
            if (to === 'both') side.append(o.actions);
            else if (o.actions.parentNode === side) bar.after(o.actions);
            box.classList.toggle('is-open', opens);
            if (opens || !to) box.classList.toggle('is-half', to === 'both');
            paint(); // i testi prima delle misure: la testata cambia altezza con loro
            fit();
            placeholder(to === 'both');
            K.closeMenu();

            const boxNow = rect(box);
            if (api) {
                // I tasti in basso stanno al centro: si spostano di quanto si è spostato il centro.
                if (was && opens) api.shift(boxWas.left - boxNow.left, boxWas.top - boxNow.top, boxWas.left - boxNow.left + (boxWas.width - boxNow.width) / 2);
                api.look(opens);
            }
            if (!calm) {
                const go = (node, frames, duration) => node.animate(frames, { duration, easing: EASE });
                const aside = phone.matches ? 'translate3d(28px, 0, 0)' : 'translate3d(0, 14px, 0)';
                const mainNow = rect(o.main);
                const [left, right] = [mainWas.left - mainNow.left, mainNow.right - mainWas.right]; // di quanto si è allargato il pannello, da una parte e dall'altra
                if (opens && !was) {
                    go(box, [{ opacity: 0, transform: aside }, { opacity: 1, transform: 'none' }], 300);
                    // Sotto, la chat resta dov'era finché il riquadro non la copre.
                    const still = { marginLeft: Math.max(0, left) + 'px', marginRight: Math.max(0, right) + 'px' };
                    if (to === 'call') held = chatParts().map((node) => node.animate([still, still], 300));
                }
                if (!opens && was) {
                    // Il riquadro sfuma con la misura che aveva: se si stringe prima, si vedono saltare le card.
                    const keep = { left: Math.min(0, left) + 'px', right: (from === 'both' ? mainNow.right - boxWas.right : Math.min(0, right)) + 'px' };
                    go(box, [
                        Object.assign({ opacity: 1, visibility: 'visible', transform: 'none' }, keep),
                        Object.assign({ opacity: 0, visibility: 'hidden', transform: to ? aside : 'none' }, keep)
                    ], to ? 220 : 140);
                }
                glued.forEach(([node, old]) => {
                    const dx = shown(node) ? old.left - rect(node).left : 0;
                    if (from && to && Math.abs(dx) > 1) go(node, [{ transform: 'translate3d(' + dx + 'px, 0, 0)' }, { transform: 'none' }], 340);
                });
                if (!from && to) go(bar, [{ opacity: 0 }, { opacity: 1 }], 220);
                if (to === 'both') chatParts().forEach((node) => go(node, [{ opacity: 0, transform: 'translate3d(36px, 0, 0)' }, { opacity: 1, transform: 'none' }], 320));
                else if (from === 'both' && to === 'chat') chatParts().forEach((node) => go(node, [{ opacity: 0 }, { opacity: 1 }], 240));
                // Il pannello si allarga sopra all'elenco, che si stringe (o il contrario).
                const grow = [Math.max(0, left), Math.max(0, right)];
                if (grow[0] > 1 || grow[1] > 1) {
                    const round = ' round ' + getComputedStyle(o.main).borderTopLeftRadius + ')';
                    go(o.main, [{ clipPath: 'inset(0 ' + grow[1] + 'px 0 ' + grow[0] + 'px' + round }, { clipPath: 'inset(0 0 0 0' + round }], 340);
                }
                if (listIn(from) !== listIn(to) && o.list && shown(o.list)) {
                    const from0 = sideWas ? 'none' : 'translate3d(' + (rect(o.list).left < mainNow.left ? -24 : 24) + 'px, 0, 0)';
                    go(o.list, [{ opacity: 0, transform: from0 }, { opacity: 1, transform: 'none' }], 300);
                }
            }
            o.onView(to);
            P.paintMini();
        }

        /** L'altezza della testata, che il riquadro lascia libera. */
        function fit() {
            if (o.head.offsetHeight) o.main.style.setProperty('--vc-head', o.head.offsetHeight + 'px');
        }
        if ('ResizeObserver' in window) new ResizeObserver(fit).observe(o.head);

        /** In una colonna stretta la riga di scrittura ha posto per una parola. */
        function placeholder(short) {
            const field = o.body.querySelector('.ck-composer textarea');
            if (!field) return;
            if (short && !field.dataset.long) {
                field.dataset.long = field.placeholder;
                field.placeholder = t('vs_write');
            } else if (!short && field.dataset.long) {
                field.placeholder = field.dataset.long;
                delete field.dataset.long;
            }
        }

        // ── Testi, tasti e pallino ─────────────────────────────────────────

        /** Il pallino scivola sul tasto scelto. */
        function slide() {
            const on = views.find((v) => v.name === drawn);
            if (!on || !shown(on.node)) return;
            pill.style.width = on.node.offsetWidth + 'px';
            pill.style.transform = 'translate3d(' + on.node.offsetLeft + 'px, 0, 0)';
            if (!pill.dataset.on) requestAnimationFrame(() => (pill.dataset.on = '1')); // la prima volta ci nasce sopra
        }
        if ('ResizeObserver' in window) new ResizeObserver(slide).observe(sw);

        function text() {
            const live = P.same(V.current(), call) ? V.current() : null;
            if (phase === 'over') return [t('vs_ended'), ''];
            if (!live || live.phase === 'start') return [t('vs_connecting'), ''];
            if (live.phase === 'ringing') return [t('vs_ringing'), ''];
            const at = call.kind === 'global' ? live.joined : live.since;
            return [call.kind === 'private' ? t('vs_in') : t(call.kind === 'global' ? 'vs_n_global' : 'vs_n', { n: live.n || 1 }), at ? P.clock(at) : ''];
        }

        function paint() {
            if (!drawn) {
                if (o.strip.dataset.sig === 'stage') {
                    o.strip.dataset.sig = '';
                    o.strip.hidden = true;
                    o.strip.replaceChildren();
                }
                return;
            }
            const live = P.same(V.current(), call) ? V.current() : null;
            const [title, time] = text();
            sub.textContent = title + (time ? ' · ' + time : '');
            views.forEach((v) => v.node.setAttribute('aria-pressed', String(v.name === drawn)));
            slide();
            liveTag.hidden = !(live && live.live && drawn === 'chat');
            news.hidden = !(unread && drawn === 'call');
            news.textContent = unread > 99 ? '99+' : String(unread);
            gridBtn.hidden = bigBtn.hidden = !info.many;
            lineBtn.hidden = !info.on;
            tabBtn.hidden = !live;
            gridBtn.setAttribute('aria-pressed', String(!info.big));
            bigBtn.setAttribute('aria-pressed', String(info.big));
            quick.classList.toggle('is-idle', !live);
            if (live) [quick.firstChild, line.mic].forEach(P.paintMic);

            // La striscia: solo sopra ai messaggi. Nelle altre viste lo dice la testata.
            const note = live && live.note;
            o.strip.dataset.sig = 'stage';
            o.strip.className = 'vc-strip is-in' + (note ? ' has-note' : '');
            o.strip.hidden = drawn !== 'chat';
            if (o.strip.firstChild !== lineParts[0]) o.strip.replaceChildren(...lineParts);
            line.title.textContent = title;
            line.text.textContent = note || time;
            line.text.hidden = !(note || time);
            line.live.hidden = !(live && live.live);
            line.mic.disabled = line.deaf.disabled = !live;
            const ears = t(live && live.deaf ? 'vs_deaf_off' : 'vs_deaf_on');
            line.deaf.title = ears;
            line.deaf.setAttribute('aria-label', ears);
            line.deaf.classList.toggle('is-off', !!(live && live.deaf));
            const people = live && live.n > 1 ? (live.p || []).slice(0, 4) : [];
            const sign = JSON.stringify([people, live && live.n]);
            if (line.sign !== sign) {
                line.sign = sign;
                line.faces.replaceChildren(...people.map((p) => {
                    const face = P.photo(p.i, p.f);
                    face.title = p.n || '';
                    return face;
                }), ...(live && live.n > 4 && call.kind !== 'private' ? [P.el('b', '', '+' + (live.n - people.length))] : []));
            }
        }
        setInterval(() => drawn && phase === 'live' && !document.hidden && paint(), 1000);

        // ── La scheda, e la pagina che si lascia ───────────────────────────

        const sharing = () => {
            const live = V.current();
            return !!(api && call && live && live.share && P.same(live, call));
        };

        async function toTab() {
            if (sharing() && !await K.confirm({ title: t('vs_share_stops'), text: t('vs_share_tab'), cancelLabel: t('vs_stay'), confirmLabel: t('vs_open') })) return;
            V.tab();
        }

        // Chi mostra lo schermo lo perderebbe cambiando pagina: glielo si dice prima.
        document.addEventListener('click', async (event) => {
            if (!sharing() || event.defaultPrevented || event.button || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            const link = event.target.closest && event.target.closest('a[href]');
            if (!link || (link.target && link.target !== '_self') || link.hasAttribute('download')) return;
            const to = new URL(link.href, window.location.href);
            if (!/^https?:$/.test(to.protocol) || (to.hash && to.pathname + to.search === window.location.pathname + window.location.search)) return;
            event.preventDefault();
            if (!await K.confirm({ title: t('vs_share_stops'), text: t('vs_share_page'), cancelLabel: t('vs_stay'), confirmLabel: t('vs_go') })) return;
            if (api) await api.stopShare();
            window.location.href = to.href;
        });

        // I tasti della chiamata (M, V, D, F, la barra spaziatrice) valgono anche con il mouse sulla testata.
        ['keydown', 'keyup'].forEach((type) => window.addEventListener(type, (event) => {
            const inside = drawn === 'call' && box.lastChild && box.lastChild.contentWindow;
            if (!inside || !api || (event.target.closest && event.target.closest('a, button, input, textarea, select, [contenteditable], .ck-dialog, .ck-menu'))) return;
            const { key, code, repeat, ctrlKey, metaKey, altKey, shiftKey } = event;
            const copy = new inside.KeyboardEvent(type, { key, code, repeat, ctrlKey, metaKey, altKey, shiftKey, cancelable: true });
            if (!inside.dispatchEvent(copy)) event.preventDefault();
        }));
        // Un clic qui non arriva dentro al riquadro, e viceversa: i menu aperti di là si chiudono lo stesso.
        document.addEventListener('pointerdown', (event) => api && !lineBtn.contains(event.target) && api.close());
        window.addEventListener('blur', () => setTimeout(() => box.contains(document.activeElement) && K.closeMenu(), 0));

        [wide, phone].forEach((query) => query.addEventListener('change', update));
        V.onChange((live) => {
            if (live && P.same(live, call) && live.dock === 2) phase = live.phase === 'start' ? 'start' : 'live';
            if (!live && !call) view = 'chat';
            update();
        });

        // ── Quello che chiede voice.js ─────────────────────────────────────

        const reset = () => {
            api = null;
            info = { on: false, many: false, big: false };
            phase = 'start';
        };
        const stage = {
            box,
            fits: (which) => o.kinds.includes(which.kind),
            /** Un clic su «Chiama», «Entra» o «Rispondi»: la schermata compare subito. */
            expect(which) {
                reset();
                call = { kind: which.kind, id: Number(which.id) || 0 };
                show('call');
            },
            /** La chiamata arriva qui da un'altra pagina: si vede com'era l'ultima volta. */
            take(which) {
                const on = P.same(which, call);
                reset();
                call = { kind: which.kind, id: Number(which.id) || 0 };
                if (!on) update();
            },
            ready(commands) {
                api = commands;
                box.lastChild.classList.add('is-ready');
                api.look(seen());
            },
            tools(next) {
                info = next;
                paint();
            },
            over() {
                phase = 'over';
                info = { on: false, many: false, big: false };
                paint();
            },
            gone() {
                const ended = !V.current() || !P.same(V.current(), call);
                api = null;
                call = null;
                phase = '';
                if (ended) view = 'chat';
                update();
            },
            show: () => show(),
            seen,
            /** Questa è la chat della chiamata: la barra piccola non serve. */
            showing: () => !!drawn,
            /** Su telefono l'elenco delle chat copre la conversazione. */
            away: () => phone.matches && !o.current() && o.kinds[0] !== 'global',
            owns: (host) => host === o.strip && !!drawn
        };
        V.place(stage);

        // «#chiamata» nell'indirizzo: si arriva qui per entrarci, o per tornarci.
        function arrive() {
            const ask = /^#chiamata(?:=(\d+))?$/.exec(window.location.hash);
            if (!ask) return;
            const params = new URLSearchParams(window.location.search);
            const which = o.kinds.includes('global') ? { kind: 'global', id: 0 }
                : (params.get('g') ? { kind: 'group', id: Number(params.get('g')) } : { kind: 'private', id: Number(params.get('c')) || 0 });
            history.replaceState(history.state, '', window.location.pathname + window.location.search);
            if (which.kind !== 'global' && !which.id) return;
            if (ask[1]) which.call = Number(ask[1]);
            P.sit(which);
        }
        window.addEventListener('hashchange', arrive);
        arrive();

        return {
            update, seen,
            view: () => drawn,
            /** Messaggi arrivati mentre si guardava la chiamata. */
            badge(n) {
                unread = n;
                paint();
            }
        };
    };
})();
