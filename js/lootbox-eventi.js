/**
 * Eventi live della lootbox.
 *
 * Disegna la striscia in cima al palco (immagine dell'evento, nome,
 * messaggio dell'admin, pillole dei buff, conto alla rovescia con l'ora del
 * server, barra che si svuota), mette i prezzi dell'evento sui pulsanti,
 * l'etichetta LIVE sulle carte dei banner toccati e il passo del pity, e
 * dopo la pull mostra cosa ha dato l'evento (risparmio, frammenti, cashback).
 *
 * Gli eventi arrivano con la pagina (GACHA_INIT.eventi) e poi da
 * /api/gacha/eventi.php quando il tempo reale (assets/rt/rt.js, timbro `ge`)
 * dice che qualcosa e' cambiato, quando arriva una Benedizione e quando un
 * evento finisce. Prezzi e probabilita' veri li decide sempre il server:
 * qui si mostrano e basta.
 *
 * Stili in css/lootbox-eventi.css. La modale delle probabilita' la disegna
 * js/lootbox-ui.js; gacha.js chiama LootboxEvents.afterPull().
 */
(function () {
    'use strict';

    const INIT = window.GACHA_INIT || {};
    const EN = INIT.lang === 'en';
    const LOCALE = EN ? 'en-GB' : 'it-IT';
    const root = document.querySelector('[data-live-root]');
    if (!root) return;

    const T = EN ? {
        live: 'LIVE', for_you: 'FOR YOU', ends_in: 'Ends in', last_minute: 'Last minute', at: (t) => `at ${t}`,
        over: (n) => `${n} has ended`, over_stats: (p, r) => `${p} pulls · ${r} rare drops`, thanks: 'Prices are back to normal.',
        go: 'Go to the banner', prev: 'Previous event', next: 'Next event', toggle: 'Show the event details',
        or: 'or', free: 'Free', left: (n) => `${n} left`, gift: 'GIFT', free_n: (n) => `${n} free`,
        saved: (n) => `${n} Godos saved`, frags: (n) => `+${n} fragments`, cashback: (n) => `cashback +${n} Godos`,
        free_used: (n) => `${n} free pull${n === 1 ? '' : 's'}`,
    } : {
        live: 'LIVE', for_you: 'PER TE', ends_in: 'Finisce tra', last_minute: 'Ultimo minuto', at: (t) => `alle ${t}`,
        over: (n) => `${n} è finito`, over_stats: (p, r) => `${p} pull · ${r} drop rari`, thanks: 'I prezzi tornano normali.',
        go: 'Vai al banner', prev: 'Evento precedente', next: 'Evento successivo', toggle: 'Mostra i dettagli dell\'evento',
        or: 'o', free: 'Gratis', left: (n) => `ne ${n === 1 ? 'resta' : 'restano'} ${n}`, gift: 'REGALO', free_n: (n) => `${n} gratis`,
        saved: (n) => `${n} Godos risparmiati`, frags: (n) => `+${n} frammenti`, cashback: (n) => `cashback +${n} Godos`,
        free_used: (n) => `${n} pull gratis`,
    };

    const $ = (sel, scope = document) => scope.querySelector(sel);
    const $$ = (sel, scope = document) => [...scope.querySelectorAll(sel)];
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[c]));
    // Come $gFmt di lootbox.php: «1.000» anche a quattro cifre (toLocaleString
    // in italiano scriverebbe «1000» e i prezzi cambierebbero aspetto).
    const num = (n) => String(Math.round(Number(n) || 0)).replace(/\B(?=(\d{3})+(?!\d))/g, EN ? ',' : '.');
    const reduced = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const GODOS = '<img src="/img/godos.png" alt="Godos">';
    const SHARDS = '<img src="/img/godoshards.png" alt="Shards">';

    let data = normalize(INIT.eventi);
    let offset = 0;            // ora del server - ora del browser, in ms
    let index = 0;             // evento mostrato quando ce n'e' piu' d'uno
    let hover = false;
    let rotateAt = 0;
    let finishing = null;      // id dell'evento che sta chiudendo
    let pendingNote = null;
    let refreshTimer = null;
    const seen = new Set(data.eventi.map((e) => Number(e.id)));
    const animated = new Set();  // eventi gia' entrati con il loro movimento

    function normalize(raw) {
        const d = raw && typeof raw === 'object' ? raw : {};
        return {
            eventi: Array.isArray(d.eventi) ? d.eventi : [],
            prezzi: d.prezzi && typeof d.prezzi === 'object' ? d.prezzi : {},
            ora: Number(d.ora) || Math.floor(Date.now() / 1000),
        };
    }

    function syncClock(serverSeconds) {
        offset = Number(serverSeconds) * 1000 - Date.now();
    }
    const now = () => Date.now() + offset;

    /* ── Tempo ──────────────────────────────────────────────────────── */

    function fmtLeft(ms) {
        const s = Math.max(0, Math.ceil(ms / 1000));
        const d = Math.floor(s / 86400);
        const h = Math.floor((s % 86400) / 3600);
        const m = Math.floor((s % 3600) / 60);
        const sec = s % 60;
        const pad = (n) => String(n).padStart(2, '0');
        if (d > 0) return `${d}${EN ? 'd' : 'g'} ${h}h`;
        if (h > 0) return `${h}:${pad(m)}:${pad(sec)}`;
        return `${pad(m)}:${pad(sec)}`;
    }
    const clock = (iso) => new Date(iso).toLocaleTimeString(LOCALE, { hour: '2-digit', minute: '2-digit' });
    const endMs = (ev) => Number(ev.fine_ts) * 1000;

    /** Gli eventi da mostrare: la Benedizione prima, poi quelli che finiscono prima. */
    function visible() {
        const t = now();
        return data.eventi
            .filter((ev) => endMs(ev) > t || Number(ev.id) === finishing)
            .sort((a, b) => (b.per_te - a.per_te) || (endMs(a) - endMs(b)));
    }

    /* ── Striscia ───────────────────────────────────────────────────── */

    function pillHtml(p) {
        const lead = p.img ? `<img src="${esc(p.img)}" alt="" onerror="this.remove()">`
            : p.dot ? `<span class="lbe-rd" style="--rc:${esc(p.dot)}"></span>`
            : p.icon ? `<i class="fa-solid ${esc(p.icon)}" aria-hidden="true"></i>` : '';
        if (p.em === undefined || p.em === null) return `<li class="lbe-pill">${lead}${esc(p.text)}</li>`;
        return p.first
            ? `<li class="lbe-pill">${lead}<b>${esc(p.em)}</b> ${esc(p.text)}</li>`
            : `<li class="lbe-pill">${lead}${esc(p.text)} <b>${esc(p.em)}</b></li>`;
    }

    function eventHtml(ev, i, total, isNew) {
        const left = endMs(ev) - now();
        const share = Math.max(0, Math.min(1, left / (Number(ev.durata) * 1000 || 1)));
        const pager = total > 1
            ? `<span class="lbe-pager"><button type="button" data-lbe-prev aria-label="${esc(T.prev)}"><i class="fa-solid fa-chevron-left"></i></button>${i + 1} / ${total}<button type="button" data-lbe-next aria-label="${esc(T.next)}"><i class="fa-solid fa-chevron-right"></i></button></span>`
            : '';
        const active = document.querySelector('.lb-view.is-active')?.dataset.bannerId ?? '';
        const go = ev.banner && String(ev.banner) !== String(active) && document.getElementById(`banner-view-${ev.banner}`)
            ? `<button type="button" class="lbe-go" data-lbe-go="${esc(ev.banner)}">${esc(T.go)} <i class="fa-solid fa-arrow-right"></i></button>`
            : '';
        return `
            <div class="lbe-ev lbe-theme--${esc(ev.tema)}${ev.img ? ' has-img' : ''}${isNew ? ' is-new' : ''}" data-lbe-ev="${Number(ev.id)}" role="status">
                ${ev.img ? `<img class="lbe-img" src="${esc(ev.img)}" alt="" onerror="this.closest('.lbe-ev').classList.remove('has-img');this.remove()">` : ''}
                <div class="lbe-head">
                    <span class="lbe-live"><span class="lbe-dot"></span><span>${esc(ev.per_te ? T.for_you : T.live)}</span></span>
                    <b class="lbe-name" data-text="${esc(ev.nome)}" data-lbe-name>${esc(ev.nome)}</b>
                    <span class="lbe-msg" title="${esc(ev.messaggio)}" data-lbe-msg>${esc(ev.messaggio)}</span>
                    ${go}${pager}
                </div>
                <ul class="lbe-pills">${(ev.pills || []).map(pillHtml).join('')}</ul>
                <div class="lbe-time"><small data-lbe-label>${esc(left <= 60000 ? T.last_minute : T.ends_in)}</small><b data-lbe-cd>${esc(fmtLeft(left))}</b><em>${esc(T.at(clock(ev.fine)))}</em></div>
                <button type="button" class="lbe-toggle" data-lbe-toggle aria-expanded="false" aria-label="${esc(T.toggle)}"><i class="fa-solid fa-chevron-down"></i></button>
                <span class="lbe-bar" aria-hidden="true"><i data-lbe-bar style="transform:scaleX(${share.toFixed(4)})"></i></span>
            </div>`;
    }

    function render() {
        const list = visible();
        if (!list.length) {
            root.innerHTML = '';
            measure();
            return;
        }
        if (index >= list.length) index = 0;
        const ev = list[index];
        const isNew = !animated.has(Number(ev.id)) && !reduced();
        animated.add(Number(ev.id));
        root.innerHTML = eventHtml(ev, index, list.length, isNew);
        rotateAt = Date.now() + 9000;
        tick();
        measure();
    }

    /** Altezza della striscia: il palco scende di quanto serve. */
    function measure() {
        const h = root.firstElementChild ? Math.ceil(root.getBoundingClientRect().height) + 8 : 0;
        document.body.classList.toggle('has-live', h > 0);
        document.body.style.setProperty('--live-h', `${h}px`);
    }

    function tick() {
        const card = root.querySelector('[data-lbe-ev]');
        if (!card) {
            if (visible().length) render();
            return;
        }
        // L'evento mostrato si cerca fra tutti, non fra quelli ancora in
        // corso: allo scadere deve passare dalla chiusura, non sparire.
        const ev = data.eventi.find((e) => Number(e.id) === Number(card.dataset.lbeEv));
        if (!ev) {
            render();
            return;
        }
        if (Number(ev.id) === finishing) return;

        const left = endMs(ev) - now();
        if (left <= 0) {
            finish(ev);
            return;
        }
        const list = visible();
        const cd = card.querySelector('[data-lbe-cd]');
        const text = fmtLeft(left);
        if (cd && cd.textContent !== text) cd.textContent = text;
        const ending = left <= 60000;
        card.classList.toggle('is-ending', ending);
        const label = card.querySelector('[data-lbe-label]');
        if (label) label.textContent = ending ? T.last_minute : T.ends_in;
        const bar = card.querySelector('[data-lbe-bar]');
        if (bar) bar.style.transform = `scaleX(${Math.max(0, Math.min(1, left / (Number(ev.durata) * 1000 || 1))).toFixed(4)})`;

        // Piu' eventi insieme: girano da soli, ma non sotto il mouse.
        if (list.length > 1 && !hover && Date.now() >= rotateAt && !card.classList.contains('is-open')) {
            index = (index + 1) % list.length;
            render();
        }
    }

    /** Fine di un evento: una riga per qualche secondo, poi via e prezzi aggiornati. */
    async function finish(ev) {
        finishing = Number(ev.id);
        const card = root.querySelector(`[data-lbe-ev="${finishing}"]`);
        if (card) {
            card.classList.remove('is-ending', 'is-open');
            card.classList.add('is-over');
            const name = card.querySelector('[data-lbe-name]');
            if (name) name.textContent = T.over(ev.nome);
            const msg = card.querySelector('[data-lbe-msg]');
            if (msg) msg.textContent = T.thanks;
            measure();
        }
        const fresh = await load(finishing);
        if (card && fresh?.finito && Number(fresh.finito.id) === finishing) {
            const msg = card.querySelector('[data-lbe-msg]');
            if (msg) msg.textContent = `${T.over_stats(num(fresh.finito.pulls), num(fresh.finito.rari))} · ${T.thanks}`;
        }
        setTimeout(() => {
            const el = root.querySelector(`[data-lbe-ev="${finishing}"]`);
            const done = () => {
                finishing = null;
                if (fresh) apply(fresh);
                else render();
            };
            if (el && !reduced()) {
                el.classList.add('is-leaving');
                setTimeout(done, 450);
            } else {
                done();
            }
        }, 4000);
    }

    /* ── Prezzi, pity e carte dei banner ────────────────────────────── */

    function priceHtml(base, cost, shards) {
        if (cost <= 0) return `<span class="lbe-new">${esc(T.free)}</span>`;
        if (cost < base) return `<s>${num(base)}</s> <span class="lbe-new">${num(cost)}</span> ${GODOS} ${esc(T.or)} ${num(shards)} ${SHARDS}`;
        return `${num(base)} ${GODOS} ${esc(T.or)} ${num(shards)} ${SHARDS}`;
    }

    function setFlag(btn, text) {
        let flag = btn.querySelector('[data-lbe-flag]');
        if (!text) {
            flag?.remove();
            return;
        }
        if (!flag) {
            flag = document.createElement('span');
            flag.className = 'lbe-flag';
            flag.dataset.lbeFlag = '';
            btn.prepend(flag);
        }
        flag.textContent = text;
    }

    function applyPrices() {
        const gps = Math.max(1, Number(INIT.godosPerShard) || 100);
        $$('.lb-view[data-banner-id]').forEach((view) => {
            const key = view.dataset.bannerId;
            const p = data.prezzi[key] || null;
            const base = Number(view.dataset.costoBase ?? view.dataset.costo) || 0;
            if (view.dataset.costoBase === undefined) view.dataset.costoBase = String(base);

            const cost = p ? Number(p.costo) : base;
            const freeEvent = p ? Math.max(0, Number(p.gratis) || 0) : 0;
            const bannerFree = Number(view.dataset.gratis || 0);
            view.dataset.costo = String(cost);
            view.dataset.gratisEvento = String(freeEvent);
            if (p) {
                view.style.setProperty('--ev', p.colore);
                view.style.setProperty('--ev-ink', p.inchiostro);
            } else {
                view.style.removeProperty('--ev');
                view.style.removeProperty('--ev-ink');
            }
            if (base <= 0) return;

            const one = view.querySelector('[data-lbe-price="1"]');
            const ten = view.querySelector('[data-lbe-price="10"]');
            const btnOne = one?.closest('.lb-pull');
            const btnTen = ten?.closest('.lb-pull');
            if (one) {
                if (freeEvent > 0 && bannerFree <= 0) {
                    one.innerHTML = `<span class="lbe-new">${esc(T.free)}</span> · ${esc(T.left(freeEvent))}`;
                    one.closest('[data-cost-paid]')?.removeAttribute('hidden');
                } else {
                    one.innerHTML = priceHtml(base, cost, cost > 0 ? Math.ceil(cost / gps) : 0);
                }
            }
            if (btnOne) setFlag(btnOne, freeEvent > 0 && bannerFree <= 0 ? T.gift : '');
            if (ten) {
                const paid = p ? Math.max(0, 10 - Math.min(10, bannerFree + freeEvent)) : 10;
                const total = cost * paid;
                const html = priceHtml(base * 10, total, total > 0 ? Math.ceil(total / gps) : 0);
                ten.innerHTML = freeEvent > 0 && total > 0 ? `${html} · ${esc(T.free_n(Math.min(10, freeEvent)))}` : html;
            }
            if (btnTen) setFlag(btnTen, p && Number(p.sconto) > 0 ? `−${Number(p.sconto)}%` : '');

            // Passo del pity accanto al contatore.
            const count = view.querySelector('.lb-pity__count');
            let chip = count?.querySelector('[data-lbe-pity]');
            if (p && Number(p.passo) > 1 && count) {
                if (!chip) {
                    chip = document.createElement('span');
                    chip.className = 'lbe-pity';
                    chip.dataset.lbePity = '';
                    count.appendChild(chip);
                }
                chip.innerHTML = `<i class="fa-solid fa-forward-fast" aria-hidden="true"></i>×${Number(p.passo)}`;
            } else {
                chip?.remove();
            }
        });
    }

    /** Etichetta LIVE sulle carte dei banner che hanno un evento solo loro. */
    function applyCards() {
        $$('[data-lbe-card]').forEach((el) => el.remove());
        const byBanner = new Map();
        data.eventi.forEach((ev) => {
            if (ev.banner && endMs(ev) > now()) byBanner.set(String(ev.banner), ev);
        });
        byBanner.forEach((ev, key) => {
            const price = data.prezzi[key];
            $$(`[data-banner-select="${CSS.escape(key)}"]`).forEach((card) => {
                const tag = document.createElement('span');
                tag.className = `lbe-cardtag lbe-theme--${ev.tema}`;
                tag.dataset.lbeCard = '';
                tag.innerHTML = `<span class="lbe-dot"></span>${esc(T.live)}${price && Number(price.sconto) > 0 ? ` −${Number(price.sconto)}%` : ''}`;
                card.appendChild(tag);
            });
        });
    }

    /* ── Dati dal server ────────────────────────────────────────────── */

    async function load(finito = null) {
        try {
            const qs = new URLSearchParams({ lang: INIT.lang || 'it' });
            if (finito) qs.set('finito', String(finito));
            const resp = await fetch(`/api/gacha/eventi.php?${qs}`, { credentials: 'same-origin', cache: 'no-store' });
            const json = await resp.json();
            if (!json.ok) return null;
            return json;
        } catch (_) {
            return null;
        }
    }

    function apply(fresh) {
        const before = new Set(data.eventi.map((e) => Number(e.id)));
        data = normalize(fresh);
        syncClock(data.ora);
        // Un evento appena arrivato si mostra per primo.
        const arrived = data.eventi.find((e) => !before.has(Number(e.id)) && !seen.has(Number(e.id)));
        data.eventi.forEach((e) => seen.add(Number(e.id)));
        if (arrived) {
            const idx = visible().findIndex((e) => Number(e.id) === Number(arrived.id));
            index = Math.max(0, idx);
        }
        render();
        applyPrices();
        applyCards();
    }

    /** Ricarica gli eventi, con un attimo di scarto (piu' avvisi insieme fanno una richiesta). */
    function refreshSoon(delay = 400) {
        clearTimeout(refreshTimer);
        refreshTimer = setTimeout(async () => {
            if (finishing) return refreshSoon(1500);
            const fresh = await load();
            if (fresh) apply(fresh);
        }, delay + Math.random() * 600);
    }

    /* ── Dopo una pull ──────────────────────────────────────────────── */

    /** Chiamata da gacha.js con il blocco `evento` della risposta. */
    function afterPull(evento) {
        if (!evento) return;
        const ids = (evento.ids || []).map(Number);
        Object.values(data.prezzi).forEach((p) => {
            if ((p.eventi || []).some((id) => ids.includes(Number(id)))) p.gratis = Number(evento.gratis_rimaste) || 0;
        });
        data.eventi.forEach((ev) => {
            if (ids.includes(Number(ev.id)) && ev.gratis > 0) ev.gratis_rimaste = Number(evento.gratis_rimaste) || 0;
        });
        applyPrices();

        const parts = [];
        if (Number(evento.risparmiati) > 0) parts.push(T.saved(num(evento.risparmiati)));
        if (Number(evento.gratis_evento) > 0) parts.push(T.free_used(Number(evento.gratis_evento)));
        if (Number(evento.frammenti_bonus) > 0) parts.push(T.frags(num(evento.frammenti_bonus)));
        if (Number(evento.cashback) > 0) parts.push(T.cashback(num(evento.cashback)));
        if (!parts.length) return;
        const ev = data.eventi.find((e) => ids.includes(Number(e.id)));
        pendingNote = { title: (evento.nomi || []).join(' · '), text: parts.join(' · '), ev };
        if (!document.getElementById('gacha-overlay')?.classList.contains('is-visible')) showNote();
    }

    function showNote() {
        if (!pendingNote) return;
        const { title, text, ev } = pendingNote;
        pendingNote = null;
        document.querySelector('.lbe-note')?.remove();
        const note = document.createElement('div');
        note.className = `lbe-note${ev ? ` lbe-theme--${ev.tema}` : ' lbe-theme--chaos_red'}`;
        note.setAttribute('role', 'status');
        note.innerHTML = `<span class="lbe-note__ic">${ev?.img ? `<img src="${esc(ev.img)}" alt="">` : '<i class="fa-solid fa-bolt"></i>'}</span><span><b>${esc(title)}</b><span>${esc(text)}</span></span>`;
        document.body.appendChild(note);
        setTimeout(() => {
            note.classList.add('is-out');
            setTimeout(() => note.remove(), 320);
        }, 4500);
    }

    /* ── Avvio ──────────────────────────────────────────────────────── */

    function init() {
        syncClock(data.ora);
        render();
        applyPrices();
        applyCards();

        root.addEventListener('mouseenter', () => { hover = true; });
        root.addEventListener('mouseleave', () => { hover = false; rotateAt = Date.now() + 4000; });
        root.addEventListener('click', (e) => {
            const list = visible();
            if (e.target.closest('[data-lbe-prev]')) {
                index = (index - 1 + list.length) % list.length;
                render();
            } else if (e.target.closest('[data-lbe-next]')) {
                index = (index + 1) % list.length;
                render();
            } else if (e.target.closest('[data-lbe-go]')) {
                const key = e.target.closest('[data-lbe-go]').dataset.lbeGo;
                document.querySelector(`.lb-rail [data-banner-select="${CSS.escape(key)}"], [data-banner-select="${CSS.escape(key)}"]`)?.click();
                setTimeout(render, 50);
            } else if (e.target.closest('[data-lbe-toggle]')) {
                const card = root.querySelector('.lbe-ev');
                const open = !card.classList.contains('is-open');
                card.classList.toggle('is-open', open);
                e.target.closest('[data-lbe-toggle]').setAttribute('aria-expanded', open ? 'true' : 'false');
                measure();
            }
        });
        if (window.ResizeObserver) new ResizeObserver(measure).observe(root);
        window.addEventListener('resize', measure, { passive: true });
        setInterval(tick, 1000);

        // Tempo reale: eventi lanciati, fermati o appena partiti; Benedizioni.
        const rt = window.CripsumRT;
        if (rt) {
            rt.onGacha?.(() => refreshSoon());
            rt.onUser?.((event) => { if (event && event.t === 'gev') refreshSoon(100); });
        }
        // Senza tempo reale (o con i timbri spenti) si controlla piano.
        setInterval(() => {
            if (!rt || rt.isOff?.()) refreshSoon(0);
        }, 60000);
        // A scheda nascosta i timer rallentano: al ritorno si rimette in pari.
        document.addEventListener('visibilitychange', () => {
            if (document.visibilityState === 'visible') refreshSoon(0);
        });
        // Il riquadro dell'evento aspetta che si chiuda l'overlay della pull.
        document.addEventListener('gacha:closed', () => setTimeout(showNote, 250));
        // Cambiando banner il tasto «Vai al banner» compare o sparisce.
        document.addEventListener('click', (e) => {
            if (e.target.closest('[data-banner-select]')) setTimeout(render, 700);
        });
    }

    window.LootboxEvents = {
        afterPull,
        refresh: () => refreshSoon(0),
        state: () => data,
        rerender: render,
    };

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
    else init();
})();
