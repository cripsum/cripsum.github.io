/*
 * Impostazioni (includes/settings/page.php).
 *
 * L'indirizzo comanda: #devices apre Dispositivi, #email apre Account e va al
 * riquadro dell'email. Su PC cambia la sezione accanto al menu; sul telefono
 * si passa dall'elenco alla sezione e ritorno, e il tasto indietro funziona.
 * Alcune schede (data-st-lazy) si chiedono ad api/settings.php la prima volta.
 *
 * Ogni salvataggio passa da api/settings.php senza ricaricare: interruttori
 * (data-st-save), pulsanti (data-st-do) e moduli dentro una finestra
 * (data-st-open e <template data-st-dialog>). L'HTML lo scrive rows.php.
 *
 * Quando una scheda caricata dopo e' in pagina parte l'evento
 * «settings:section»: lo ascolta assets/wallet/wallet.js.
 */
(() => {
    'use strict';

    const root = document.querySelector('[data-st]');
    if (!root) return;

    const html = document.documentElement;
    const config = JSON.parse(document.querySelector('[data-st-config]').textContent);
    const T = config.text;
    const $ = (sel, from = root) => from.querySelector(sel);
    const $$ = (sel, from = root) => [...from.querySelectorAll(sel)];
    const el = (tag, className, text) => {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (text) node.textContent = text;
        return node;
    };
    const icon = (name) => {
        const i = el('i', name);
        i.setAttribute('aria-hidden', 'true');
        return i;
    };

    const narrow = matchMedia('(max-width: 900px)');
    const calm = matchMedia('(prefers-reduced-motion: reduce)');
    const sections = new Map($$('[data-st-sec]').map((s) => [s.dataset.stSec, s]));
    const items = new Map($$('[data-st-go]').map((a) => [a.dataset.stGo, a]));
    const pill = $('[data-st-pill]');

    /* ── Avviso breve ───────────────────────────────────────── */

    const toast = el('div', 'st-toast');
    toast.popover = 'manual';
    document.body.append(toast);
    let toastTimer = 0;

    function say(message, bad = false) {
        if (!message) return;
        clearTimeout(toastTimer);
        toast.classList.remove('is-on');
        toast.classList.toggle('is-bad', bad);
        toast.setAttribute('role', bad ? 'alert' : 'status');
        toast.replaceChildren(icon('fa-solid ' + (bad ? 'fa-circle-exclamation' : 'fa-circle-check')), el('span', '', message));
        if (toast.showPopover) {
            // Riaperto ogni volta, cosi' sta sopra anche a una finestra aperta dopo.
            if (toast.matches(':popover-open')) toast.hidePopover();
            toast.showPopover();
        }
        void toast.offsetWidth;
        toast.classList.add('is-on');
        toastTimer = setTimeout(() => toast.classList.remove('is-on'), bad ? 6000 : Math.max(2600, message.length * 60));
    }

    /* ── Finestre ───────────────────────────────────────────── */

    /**
     * Apre una finestra con quei nodi: al centro su PC, dal basso sul
     * telefono. Con `sticky` si chiude solo dal suo pulsante. Restituisce
     * { box, close, done }; done si risolve quando e' chiusa.
     */
    function sheet(nodes, { sticky = false, focus = null } = {}) {
        const box = el('dialog', 'st-dialog');
        const grab = el('div', 'st-dialog__grab');
        box.append(grab, ...nodes);
        document.body.append(box);
        const heading = $('h2', box);
        heading.id = 'st-dialog-title';
        heading.tabIndex = -1;
        box.setAttribute('aria-labelledby', heading.id);
        box.classList.toggle('is-sticky', sticky);

        const close = () => box.close();
        const done = new Promise((resolve) => {
            box.addEventListener('close', () => {
                heading.removeAttribute('id');
                view?.removeEventListener('resize', fit);
                resolve();
                setTimeout(() => box.remove(), 450);
            }, { once: true });
        });

        // Fuori dalla finestra si chiude, ma solo se anche il dito e' partito
        // da fuori: chi seleziona del testo e sbuca oltre il bordo non la perde.
        let outside = false;
        const isOut = (event) => {
            const r = box.getBoundingClientRect();
            return event.target === box && (event.clientX < r.left || event.clientX > r.right || event.clientY < r.top || event.clientY > r.bottom);
        };
        // Con un menu a tendina aperto, il tocco fuori chiude solo quello.
        box.addEventListener('pointerdown', (event) => { outside = isOut(event) && !$('.st-select__menu:popover-open', box); });
        box.addEventListener('click', (event) => {
            if (event.target.closest('[data-st-close]') || (!sticky && outside && isOut(event))) close();
        });
        box.addEventListener('cancel', (event) => { if (sticky) event.preventDefault(); });

        // Sul telefono si trascina giu' per chiuderla, dalla maniglia o dal titolo.
        if (!sticky) {
            [grab, heading].forEach((handle) => {
                let from = null;
                handle.addEventListener('pointerdown', (event) => {
                    if (!narrow.matches) return;
                    from = event.clientY;
                    box.classList.add('is-dragging');
                    handle.setPointerCapture(event.pointerId);
                });
                handle.addEventListener('pointermove', (event) => {
                    if (from !== null) box.style.transform = `translateY(${Math.max(0, event.clientY - from)}px)`;
                });
                const drop = (event) => {
                    if (from === null) return;
                    const far = event.clientY - from > 90;
                    from = null;
                    box.classList.remove('is-dragging');
                    box.style.transform = '';
                    if (far && event.type === 'pointerup') close();
                };
                handle.addEventListener('pointerup', drop);
                handle.addEventListener('pointercancel', drop);
            });
        }

        // La tastiera del telefono non deve coprire i campi.
        const view = window.visualViewport;
        function fit() {
            const hidden = narrow.matches ? Math.max(0, innerHeight - view.height - view.offsetTop) : 0;
            box.style.marginBottom = hidden ? `${hidden}px` : '';
            box.style.maxHeight = hidden ? `${view.height - 16}px` : '';
        }
        view?.addEventListener('resize', fit);

        box.showModal();
        // Sul telefono il fuoco su un campo aprirebbe subito la tastiera.
        const first = focus || (narrow.matches ? null : $('input:not([hidden]):not(:disabled)', box)) || heading;
        first.focus({ preventScroll: true });
        return { box, close, done };
    }

    const button = (className, label) => {
        const node = el('button', 'nx-btn ' + className, label);
        node.type = 'button';
        return node;
    };

    async function confirm({ title, text = '', ok = '', danger = false }) {
        const acts = el('div', 'st-dialog__acts');
        const no = button('nx-btn--outline', T.cancel);
        const yes = button(danger ? 'nx-btn--danger' : 'nx-btn--primary', ok || T.confirm);
        no.dataset.stClose = '';
        acts.append(no, yes);
        let answer = false;
        const dialog = sheet([el('h2', '', title), ...(text ? [el('p', '', text)] : []), acts], { focus: danger ? no : yes });
        yes.addEventListener('click', () => {
            answer = true;
            dialog.close();
        });
        await dialog.done;
        return answer;
    }

    /** La conferma scritta negli attributi data-st-ask-… di un elemento; true se non la chiede. */
    const asks = ({ dataset: d }) => (d.stAsk ? confirm({ title: d.stAsk, text: d.stAskText, ok: d.stAskOk, danger: 'stAskDanger' in d }) : Promise.resolve(true));


    /* ── Schede caricate alla prima apertura ────────────────── */

    const loading = new Map();

    function load(id) {
        const body = $('[data-st-body]', sections.get(id));
        if (!body.hasAttribute('data-st-lazy')) return Promise.resolve();
        if (loading.has(id)) return loading.get(id);

        const waiting = fetch(`/api/settings.php?section=${id}&lang=${config.lang}`, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
            .then((res) => res.json())
            .then((data) => {
                if (!data.ok) throw new Error(data.message);
                body.innerHTML = data.html;
                body.removeAttribute('data-st-lazy');
                body.removeAttribute('aria-busy');
                body.classList.add('is-in');
                document.dispatchEvent(new CustomEvent('settings:section', { detail: { id, body } }));
            })
            .catch(() => {
                const box = el('div', 'st-card st-failed');
                const again = el('button', 'nx-btn nx-btn--soft nx-btn--sm', T.retry);
                again.type = 'button';
                again.addEventListener('click', () => {
                    again.disabled = true;
                    load(id);
                });
                box.append(el('p', '', T.load_error), again);
                body.replaceChildren(box);
            })
            .finally(() => loading.delete(id));
        loading.set(id, waiting);
        return waiting;
    }

    /* ── Navigazione ────────────────────────────────────────── */

    const baseTitle = document.title;
    let current = null; // la sezione aperta
    let shown = null; // l'ancora gia' mostrata
    let listScroll = 0;
    let moves = 0;
    let shownOnce = false;
    history.scrollRestoration = 'manual';

    /** Da un'ancora a { id, spot }; null se non porta da nessuna parte. */
    function resolve(anchor) {
        if (sections.has(anchor)) return { id: anchor, spot: '' };
        const known = Object.hasOwn(config.anchors, anchor) ? config.anchors[anchor] : null;
        return known ? { id: known[0], spot: known[1] } : null;
    }

    const jump = (y) => scrollTo({ top: y, behavior: 'instant' });

    /** Il riquadro sotto la barra del sito; il primo della sezione lascia vedere il titolo. */
    function jumpTo(target) {
        if (target.previousElementSibling) jump(target.getBoundingClientRect().top + scrollY - 112);
    }

    function placePill(still) {
        const item = items.get(current);
        if (!item || narrow.matches || !item.offsetParent) return;
        pill.classList.toggle('is-still', !!still || !pill.classList.contains('is-on'));
        pill.style.height = `${item.offsetHeight}px`;
        pill.style.transform = `translateY(${item.getBoundingClientRect().top - pill.parentElement.getBoundingClientRect().top}px)`;
        pill.classList.add('is-on');
    }

    /** Mette in pagina una sezione, o l'elenco se id e' vuoto. */
    function paint(id) {
        if (!id) {
            root.dataset.view = 'list';
            return;
        }
        const changed = current !== null && id !== current;
        root.dataset.view = 'section';
        current = id;
        sections.forEach((section, key) => {
            section.hidden = key !== id;
            section.classList.toggle('is-in', key === id && changed);
        });
        items.forEach((item, key) => {
            if (key === id) item.setAttribute('aria-current', 'page');
            else item.removeAttribute('aria-current');
        });
        placePill();
        // Su una finestra bassa il menu scorre da solo: la voce aperta si deve vedere.
        const nav = $('[data-st-nav]');
        const item = items.get(id).getBoundingClientRect();
        const box = nav.getBoundingClientRect();
        if (item.height && item.bottom > box.bottom - 12) nav.scrollTop += item.bottom - box.bottom + 24;
        else if (item.height && item.top < box.top + 12) nav.scrollTop -= box.top - item.top + 24;
    }

    /** Porta al riquadro chiesto e lo accende. */
    async function spotlight(id, spot) {
        if (!spot) return;
        await load(id);
        const target = document.getElementById('settings-' + spot);
        if (!target || current !== id) return;
        jumpTo(target);
        target.classList.remove('is-hit');
        void target.offsetWidth;
        target.classList.add('is-hit');
        target.addEventListener('animationend', () => target.classList.remove('is-hit'), { once: true });
    }

    function show(target, { animate = true, light = true } = {}) {
        const toList = !target;
        const wasList = root.dataset.view === 'list';
        const crossing = narrow.matches && wasList !== toList && shownOnce;
        shownOnce = true;
        if (wasList && !toList) listScroll = scrollY;

        const swap = () => {
            paint(target ? target.id : '');
            jump(toList ? listScroll : 0);
        };

        if (crossing && animate && !calm.matches && document.startViewTransition) {
            const top = () => $(root.dataset.view === 'list' ? '[data-st-nav]' : '[data-st-main]').getBoundingClientRect().top;
            const mine = ++moves;
            html.dataset.stMove = toList ? 'out' : 'in';
            document.startViewTransition(() => {
                const before = top();
                swap();
                html.style.setProperty('--st-dy', `${before - top()}px`);
            }).finished.catch(() => {}).then(() => {
                if (mine !== moves) return;
                delete html.dataset.stMove;
                html.style.removeProperty('--st-dy');
            });
        } else {
            swap();
        }

        document.title = target ? config.title.replace('%s', $('.st-item__label', items.get(target.id)).textContent) : baseTitle;
        if (target) {
            load(target.id);
            if (light) spotlight(target.id, target.spot);
        }
        // Chi usa la tastiera o uno screen reader riparte dal punto giusto.
        if (crossing) {
            setTimeout(() => {
                const place = toList ? items.get(current) : $('h2', sections.get(target.id));
                place?.focus({ preventScroll: true });
            }, 60);
        }
    }

    function route(options = {}) {
        const anchor = location.hash.slice(1);
        const target = resolve(anchor);
        const key = target ? anchor : '';
        if (key === shown && !options.force) return;
        shown = key;
        document.querySelectorAll('.st-dialog[open]:not(.is-sticky)').forEach((box) => box.close());
        show(target || (narrow.matches ? null : { id: 'account', spot: '' }), options);
    }

    function open(anchor) {
        if (location.hash !== '#' + anchor) history.pushState({ st: 1 }, '', '#' + anchor);
        route({ force: true });
    }

    // Se il telefono anima gia' il gesto «indietro», non si anima due volte.
    addEventListener('popstate', (event) => route({ animate: !event.hasUAVisualTransition }));
    addEventListener('hashchange', () => route());
    narrow.addEventListener('change', () => route({ force: true, animate: false, light: false }));
    addEventListener('resize', () => placePill(true));

    root.addEventListener('click', (event) => {
        if (event.metaKey || event.ctrlKey || event.shiftKey || event.button) return;
        const go = event.target.closest('[data-st-go], [data-st-to]');
        if (go) {
            event.preventDefault();
            const anchor = go.dataset.stGo || go.dataset.stTo;
            if (go.dataset.stTo) clearSearch();
            open(anchor);
            return;
        }
        if (event.target.closest('[data-st-back]')) {
            event.preventDefault();
            // Se si e' arrivati dall'elenco si torna indietro davvero; da un
            // link diretto l'elenco prende il posto di questa pagina.
            if (history.state && history.state.st) {
                history.back();
            } else {
                history.replaceState(null, '', location.pathname + location.search);
                route();
            }
        }
    });

    // La scheda parte gia' quando il dito o il mouse ci va sopra.
    const ahead = (event) => {
        const item = event.target.closest('[data-st-go]');
        if (item) load(item.dataset.stGo);
    };
    root.addEventListener('pointerdown', ahead);
    root.addEventListener('mouseover', ahead);

    /* ── Ricerca ────────────────────────────────────────────── */

    const field = $('[data-st-search]');
    const menu = $('[data-st-menu]');
    const results = $('[data-st-results]');
    const plain = (text) => text.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');

    function find(words) {
        return config.search
            .map((item) => {
                const label = plain(item.label);
                const all = `${label} ${plain(item.in)} ${item.words}`.split(/\s+/);
                if (!words.every((w) => label.includes(w) || all.some((word) => word.startsWith(w)))) return null;
                return { item, rank: label.startsWith(words[0]) ? 0 : (label.includes(words[0]) ? 1 : 2) };
            })
            .filter(Boolean)
            .sort((a, b) => a.rank - b.rank)
            .slice(0, 8)
            .map((hit) => hit.item);
    }

    function search() {
        const words = plain(field.value).split(/\s+/).filter(Boolean);
        menu.hidden = words.length > 0;
        results.hidden = !words.length;
        if (!words.length) {
            results.replaceChildren();
            placePill(true);
            return;
        }
        const found = find(words);
        if (!found.length) {
            results.replaceChildren(el('p', '', T.no_results));
            return;
        }
        results.replaceChildren(...found.map((item) => {
            const link = el('a', 'st-result');
            link.href = '#' + item.to;
            link.dataset.stTo = item.to;
            const text = el('span');
            text.append(el('b', '', item.label));
            if (item.in) text.append(el('small', '', item.in));
            link.append(icon(item.icon), text);
            return link;
        }));
    }

    function clearSearch() {
        field.value = '';
        search();
    }

    field.addEventListener('input', search);
    field.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && field.value) {
            event.preventDefault();
            event.stopPropagation();
            clearSearch();
        } else if (event.key === 'Enter') {
            $('.st-result', results)?.click();
        } else if (event.key === 'ArrowDown') {
            event.preventDefault();
            $('.st-result', results)?.focus();
        }
    });
    results.addEventListener('keydown', (event) => {
        if (event.key !== 'ArrowDown' && event.key !== 'ArrowUp') return;
        event.preventDefault();
        const next = event.key === 'ArrowDown' ? event.target.nextElementSibling : (event.target.previousElementSibling || field);
        next?.focus();
    });

    /* ── Salvataggi ─────────────────────────────────────────── */

    /**
     * Manda un'azione: un oggetto di campi o un FormData. Risponde sempre
     * { ok, message, … }, anche senza rete.
     */
    async function send(fields, url = '/api/settings.php') {
        const body = fields instanceof FormData ? fields : new FormData();
        if (body !== fields) Object.entries(fields).forEach(([name, value]) => body.set(name, value));
        body.set('lang', config.lang);
        body.set('csrf_token', config.csrf);
        try {
            // keepalive: chi tocca un interruttore e cambia subito pagina non lo perde.
            const res = await fetch(url, { method: 'POST', body, keepalive: true, credentials: 'same-origin', headers: { Accept: 'application/json' } });
            return await res.json();
        } catch (_) {
            return { ok: false, message: T.m_network };
        }
    }

    function setValue(id, text) {
        const node = $(`[data-st-value="${id}"]`);
        if (node) node.textContent = text;
    }

    /** Mette in pagina una scheda aggiornata e quello che il menu dice accanto alle voci. */
    function renew(id, data) {
        if (data.html === undefined) return;
        const body = $('[data-st-body]', sections.get(id));
        body.classList.remove('is-in');
        body.innerHTML = data.html;
        Object.entries(data.values || {}).forEach(([key, text]) => setValue(key, text));
        document.dispatchEvent(new CustomEvent('settings:section', { detail: { id, body } }));
    }

    /** Un avviso del menu che quell'azione ha risolto. */
    function dropNotice(action) {
        const name = { update_password: 'password', cancel_account_deletion: 'deletion' }[action];
        if (name) $(`[data-st-notice="${name}"]`)?.remove();
    }

    async function refresh(id) {
        try {
            const res = await fetch(`/api/settings.php?section=${id}&lang=${config.lang}`, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
            const data = await res.json();
            if (data.ok) renew(id, data);
        } catch (_) { /* la scheda resta com'era */ }
    }

    /** Mette in attesa un pulsante; restituisce come rimetterlo a posto. */
    function wait(node) {
        if (!node) return () => {};
        const before = [...node.childNodes];
        const label = node.textContent.trim();
        node.style.minWidth = `${node.offsetWidth}px`;
        node.setAttribute('aria-busy', 'true');
        node.disabled = true;
        node.replaceChildren(icon('fa-solid fa-circle-notch fa-spin'), el('span', '', label));
        return () => {
            node.style.minWidth = '';
            node.removeAttribute('aria-busy');
            node.disabled = false;
            node.replaceChildren(...before);
        };
    }

    /* Interruttori: si salvano da soli, e se non va tornano com'erano. */

    async function saveSwitch(input) {
        // Un tocco mentre salva non parte due volte: alla fine si manda l'ultimo stato.
        if (input.dataset.stBusy) return;
        input.dataset.stBusy = '1';
        let saved = !input.checked;
        let wanted;
        let data;
        do {
            wanted = input.checked;
            data = await send({ ...JSON.parse(input.dataset.stSave), ...(wanted ? { [input.name]: '1' } : {}) }, input.dataset.stUrl);
            if (data.ok) saved = wanted;
        } while (data.ok && input.checked !== wanted);
        delete input.dataset.stBusy;
        input.checked = saved;

        if (data.ok && input.dataset.stMaster) {
            $$(`[data-st-channel="${input.dataset.stMaster}"]`).forEach((other) => { other.disabled = !saved; });
        }
        say(data.message, !data.ok);
    }

    root.addEventListener('change', async (event) => {
        const input = event.target;
        if (!input.matches('[data-st-save]')) return;
        if (input.checked && !(await asks(input))) {
            input.checked = false;
            return;
        }
        saveSwitch(input);
    });

    /* Pulsanti che fanno subito una cosa: scollega, sblocca, spegni tutto. */

    async function act(node) {
        if (!(await asks(node))) return;
        const id = current;
        const item = 'stRemove' in node.dataset ? node.closest('[data-st-item]') : null;
        const fields = { ...JSON.parse(node.dataset.stDo), ...(item ? {} : { section: id }) };
        // Una riga intera resta com'e' e si spegne un attimo; un pulsante gira.
        const isRow = node.classList.contains('st-row');
        const free = isRow ? () => node.removeAttribute('aria-busy') : wait(node);
        if (isRow) node.setAttribute('aria-busy', 'true');
        const data = await send(fields, node.dataset.stUrl);
        say(data.message, !data.ok);
        if (!data.ok) {
            free();
            return;
        }
        dropNotice(fields.action);
        if (!item) {
            node.closest('dialog')?.close();
            renew(id, data);
            showOnce(data);
            return;
        }

        // La riga si richiude su se stessa.
        const list = item.parentElement;
        item.classList.add('is-gone');
        item.inert = true;
        setTimeout(() => {
            item.remove();
            const left = list.querySelectorAll('[data-st-item]').length;
            if (node.dataset.stRemove === 'blocked') {
                refresh('privacy');
                if (!left) list.closest('dialog')?.close();
                return;
            }
            setValue(id, String(left));
            const others = $('[data-st-others]', sections.get(id));
            if (others && left < 2) others.remove();
        }, calm.matches ? 0 : 380);
    }

    /* Moduli, dentro una finestra. */

    function clearErrors(form) {
        $$('.is-wrong', form).forEach((field) => field.classList.remove('is-wrong', 'is-shaking'));
        $$('.st-error', form).forEach((note) => note.remove());
        $$('[aria-invalid]', form).forEach((input) => {
            input.removeAttribute('aria-invalid');
            input.removeAttribute('aria-describedby');
        });
        const general = $('.st-form-error', form);
        if (general) general.hidden = true;
    }

    function showError(form, message, name = '') {
        const input = name ? form.elements[name] : null;
        if (!(input instanceof HTMLElement)) {
            const general = $('.st-form-error', form);
            if (general) {
                general.textContent = message;
                general.hidden = false;
            } else {
                say(message, true);
            }
            return;
        }
        const field = input.closest('label') || input.parentElement;
        const note = el('span', 'st-error', message);
        note.id = 'st-error-' + name;
        note.setAttribute('role', 'alert');
        field.append(note);
        field.classList.add('is-wrong', 'is-shaking');
        input.setAttribute('aria-invalid', 'true');
        input.setAttribute('aria-describedby', note.id);
        input.addEventListener('input', () => clearErrors(form), { once: true });
        input.focus();
    }

    /** Quello che si vede gia' qui: non si spreca uno dei tentativi contati dal server. */
    function precheck(form) {
        const fields = form.elements;
        const empty = [...fields].find((input) => input.required && (input.type === 'checkbox' ? !input.checked : !input.value.trim()));
        if (empty) return [empty.type === 'checkbox' ? T.required_check : T.required, empty.name];
        if (fields.email?.validity.typeMismatch) return [T.m_email_invalid, 'email'];
        if (fields.password && fields.password.value.length < 8) return [T.password_hint, 'password'];
        if (fields.password && fields.confirm_password && fields.password.value !== fields.confirm_password.value) return [T.m_pw_match, 'confirm_password'];
        return null;
    }

    function strengthBar(input) {
        const tool = window.cripsumPasswordStrength;
        if (!tool) return;
        const box = el('span', 'password-strength');
        const meter = el('span', 'password-strength__meter');
        meter.append(el('span', 'password-strength__bar'));
        const text = el('span', 'password-strength__text');
        box.append(meter, text);
        box.hidden = true;
        input.closest('.st-field').append(box);
        input.addEventListener('input', () => {
            const level = tool.level(input.value);
            box.hidden = !input.value;
            box.dataset.level = level;
            text.textContent = tool.label(level, config.lang);
        });
    }

    /**
     * Menu a tendina. Aprire, chiudere con Esc e chiudere toccando fuori li fa
     * il browser (popover); qui posizione, frecce, lettere e scelta.
     */
    function selectMenu(field) {
        const trigger = $('.st-select', field);
        const list = $('.st-select__menu', field);
        const value = $('input[type="hidden"]', field);
        const options = $$('[role="option"]', list);
        let active = 0;

        const light = (index) => {
            active = (index + options.length) % options.length;
            options.forEach((option, i) => option.classList.toggle('is-active', i === active));
            list.setAttribute('aria-activedescendant', options[active].id);
            options[active].scrollIntoView({ block: 'nearest' });
        };
        const choose = (index) => {
            value.value = options[index].dataset.value;
            $('span', trigger).textContent = options[index].textContent;
            options.forEach((option, i) => option.setAttribute('aria-selected', String(i === index)));
            list.hidePopover();
        };

        list.addEventListener('beforetoggle', (event) => {
            if (event.newState !== 'open') return;
            // Sotto il campo; sopra se sotto non ci sta.
            const r = trigger.getBoundingClientRect();
            const tall = options.length * 44 + 14;
            const up = r.bottom + 8 + tall > innerHeight && r.top > tall + 8;
            list.style.width = `${r.width}px`;
            list.style.left = `${r.left}px`;
            list.style.top = up ? 'auto' : `${r.bottom + 8}px`;
            list.style.bottom = up ? `${innerHeight - r.top + 8}px` : 'auto';
            list.classList.toggle('is-up', up);
        });
        list.addEventListener('toggle', (event) => {
            const open = event.newState === 'open';
            trigger.setAttribute('aria-expanded', String(open));
            if (open) {
                light(Math.max(0, options.findIndex((option) => option.dataset.value === value.value)));
                list.focus({ preventScroll: true });
            } else if (document.activeElement === list || document.activeElement === document.body) {
                trigger.focus({ preventScroll: true });
            }
        });
        trigger.addEventListener('keydown', (event) => {
            if (event.key !== 'ArrowDown' && event.key !== 'ArrowUp') return;
            event.preventDefault();
            list.showPopover();
        });
        list.addEventListener('keydown', (event) => {
            const go = { ArrowDown: active + 1, ArrowUp: active - 1, Home: 0, End: options.length - 1 }[event.key];
            if (go !== undefined) {
                event.preventDefault();
                light(go);
            } else if (event.key === 'Enter' || event.key === ' ') {
                event.preventDefault();
                choose(active);
            } else if (event.key === 'Tab') {
                list.hidePopover();
            } else if (event.key.length === 1) {
                const found = options.findIndex((option) => plain(option.textContent.trim()).startsWith(plain(event.key)));
                if (found >= 0) light(found);
            }
        });
        options.forEach((option, index) => {
            option.addEventListener('mousemove', () => { if (active !== index) light(index); });
            option.addEventListener('click', () => choose(index));
        });
        // Il menu sta sopra tutto: se la finestra scorre sotto, si chiude.
        field.closest('dialog').addEventListener('scroll', () => { if (list.matches(':popover-open')) list.hidePopover(); });
    }

    /** Apre la finestra <template data-st-dialog="nome"> della sezione aperta. `setup` la prepara prima. */
    function openDialog(name, setup = () => {}, options = {}) {
        const id = current;
        const template = $(`template[data-st-dialog="${name}"]`, sections.get(id));
        if (!template) return;
        const nodes = [...template.content.cloneNode(true).children];
        nodes.forEach((node) => setup(node));
        const dialog = sheet(nodes, options);
        dialog.done.then(() => {
            // La riga che l'ha aperta puo' essere stata ridisegnata.
            if (document.activeElement === document.body) $(`[data-st-open="${name}"]`, sections.get(id))?.focus({ preventScroll: true });
        });

        $$('[data-st-strength]', dialog.box).forEach(strengthBar);
        $$('[data-st-select]', dialog.box).forEach(selectMenu);
        const form = $('form[data-st-action]', dialog.box);
        form?.addEventListener('submit', async (event) => {
            event.preventDefault();
            const submit = $('button[type="submit"]', form);
            if (submit.disabled) return;
            clearErrors(form);
            const early = precheck(form);
            if (early) {
                showError(form, ...early);
                return;
            }
            const free = wait(submit);
            const body = new FormData(form);
            body.set('action', form.dataset.stAction);
            body.set('section', id);
            const data = await send(body, form.dataset.stUrl);
            if (data.redirect) {
                location.assign(data.redirect);
                return;
            }
            free();
            if (!data.ok) {
                showError(form, data.message, data.field);
                return;
            }
            dialog.close();
            dropNotice(form.dataset.stAction);
            renew(id, data);
            if (data.codes?.length) showCodes(data.codes);
            else if (!showOnce(data)) say(data.message);
        });
    }

    /* Verifica in due passaggi: QR, codice, codici di riserva. */

    let qrScript = null;

    /** Il QR si disegna qui: il segreto non passa da nessun servizio esterno. */
    function loadQr() {
        return qrScript ??= new Promise((resolve) => {
            const script = document.createElement('script');
            script.src = 'https://cdn.jsdelivr.net/npm/qrcode-generator@1.4.4/qrcode.js';
            script.integrity = 'sha384-8FWZA6BGMXhsfO+BLtrJK0We6gg5o1JyO8xQm6peWDEUs17ACA5ziE/NIAkl9z2k';
            script.crossOrigin = 'anonymous';
            script.onload = () => resolve(true);
            script.onerror = () => {
                qrScript = null;
                resolve(false);
            };
            document.head.append(script);
        });
    }

    async function startTwofa(node) {
        const row = node || $('[data-st-open="twofa-on"]');
        row?.setAttribute('aria-busy', 'true');
        const [data, ready] = await Promise.all([send({ action: 'start_2fa_setup' }), loadQr()]);
        row?.removeAttribute('aria-busy');
        if (!data.ok) {
            say(data.message, true);
            return;
        }
        openDialog('twofa-code', (part) => {
            const secret = $('[data-st-secret]', part);
            if (!secret) return;
            secret.textContent = data.setup.secret.replace(/(.{4})(?=.)/g, '$1 ');
            $('[data-st-otp]', part).href = data.setup.uri;
            const img = $('[data-st-qr]', part);
            if (ready) {
                const qr = window.qrcode(0, 'M');
                qr.addData(data.setup.uri);
                qr.make();
                img.src = qr.createDataURL(5, 10);
            } else {
                // Senza QR resta la chiave da scrivere a mano.
                img.remove();
            }
            const code = part.elements.twofa_code;
            code.addEventListener('input', () => { if (/^\d{6}$/.test(code.value.trim())) part.requestSubmit(); });
        });
    }

    /** I codici di riserva: si vedono solo adesso, quindi la finestra non si chiude per sbaglio. */
    function showCodes(codes) {
        const grid = el('div', 'st-codes');
        grid.append(...codes.map((code) => el('code', '', code)));
        const tools = el('div', 'st-codes__tools');
        const copy = button('nx-btn--outline nx-btn--sm', T.copy);
        const save = button('nx-btn--outline nx-btn--sm', T.download);
        tools.append(copy, save);
        copy.addEventListener('click', () => copyText(codes.join('\n'), copy));
        save.addEventListener('click', () => {
            const link = el('a');
            link.href = URL.createObjectURL(new Blob([`Cripsum™ - ${location.host}\n\n${codes.join('\n')}\n`], { type: 'text/plain' }));
            link.download = T.codes_file;
            link.click();
            setTimeout(() => URL.revokeObjectURL(link.href), 1000);
        });
        const acts = el('div', 'st-dialog__acts');
        const done = button('nx-btn--primary', T.codes_done);
        done.dataset.stClose = '';
        acts.append(done);
        sheet([el('h2', '', T.codes_show), el('p', '', T.codes_show_p), grid, tools, acts], { sticky: true, focus: copy });
    }

    /** Chiavi e segreti delle API appena creati: come i codici, si vedono solo adesso. */
    function showOnce(data) {
        const kind = data.key ? 'key' : (data.secret ? 'secret' : (data.client_id ? 'client' : ''));
        if (!kind) return false;
        openDialog('once-' + kind, (part) => {
            [...part.querySelectorAll('[data-st-fill]')].forEach((code) => { code.textContent = data[code.dataset.stFill] || ''; });
        }, { sticky: kind !== 'client' });
        return true;
    }

    async function copyText(text, node) {
        try {
            await navigator.clipboard.writeText(text);
            const label = node.textContent;
            node.textContent = T.copied;
            setTimeout(() => { node.textContent = label; }, 1600);
        } catch (_) {
            say(T.copy_failed, true);
        }
    }

    /* ── Clic ───────────────────────────────────────────────── */

    // Su tutto il documento: le finestre stanno fuori da .st.
    document.addEventListener('click', (event) => {
        const on = (sel) => event.target.closest?.(sel);
        let node;
        if ((node = on('[data-st-open]'))) {
            if (node.dataset.stOpen === 'twofa-on') startTwofa(node);
            else openDialog(node.dataset.stOpen);
        } else if ((node = on('[data-st-do]'))) {
            act(node);
        } else if ((node = on('[data-st-expand]'))) {
            const open = node.getAttribute('aria-expanded') !== 'true';
            node.setAttribute('aria-expanded', String(open));
            document.getElementById(node.getAttribute('aria-controls')).inert = !open;
        } else if ((node = on('[data-st-reveal]'))) {
            const input = $('input', node.parentElement);
            const reveal = input.type === 'password';
            input.type = reveal ? 'text' : 'password';
            node.setAttribute('aria-label', reveal ? T.password_hide : T.password_show);
            node.replaceChildren(icon('fa-solid ' + (reveal ? 'fa-eye-slash' : 'fa-eye')));
        } else if ((node = on('[data-st-copy]'))) {
            copyText($('code', node.closest('.st-copybox, .st-qr')).textContent.replace(/\s/g, ''), node);
        }
    });

    // Tornando qui col tasto indietro il browser puo' ridare la pagina com'era
    // prima delle ultime modifiche.
    addEventListener('pageshow', (event) => { if (event.persisted) location.reload(); });

    /* ── Partenza ───────────────────────────────────────────── */

    function start() {
        const flash = config.flash;
        // Dopo un salvataggio si torna al riquadro, ma senza accenderlo.
        route({ force: true, animate: false, light: !flash });
        if (flash) {
            const spot = resolve(location.hash.slice(1))?.spot;
            const target = spot && document.getElementById('settings-' + spot);
            if (target) jumpTo(target);
            say(flash.message, !flash.ok);
            // Moduli inviati da una pagina aperta prima del rifacimento.
            if (flash.codes?.length) showCodes(flash.codes);
            else if (flash.ok && flash.action === 'start_2fa_setup') startTwofa();
        }
        document.fonts?.ready.then(() => placePill(true));
    }

    // Dopo gli altri script con defer: le schede che arrivano li trovano pronti.
    if (document.readyState === 'complete') start();
    else document.addEventListener('DOMContentLoaded', start);
})();
