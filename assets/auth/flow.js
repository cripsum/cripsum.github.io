/**
 * Pagine d'accesso (includes/auth/page.php).
 *
 * I moduli si inviano alla loro stessa pagina chiedendo JSON: l'esito arriva
 * senza ricaricare, i campi restano scritti e il fuoco va su quello da
 * sistemare. Le schermate nuove arrivano gia' stampate dal server. Senza
 * questo file i moduli funzionano lo stesso, ricaricando.
 */
(() => {
    'use strict';

    const root = document.querySelector('[data-af]');
    const card = root && root.querySelector('[data-af-card]');
    if (!root || !card) return;

    const config = JSON.parse(root.querySelector('[data-af-copy]').textContent);
    const t = config.t;
    const $ = (selector, from = card) => from.querySelector(selector);
    const $$ = (selector, from = card) => Array.from(from.querySelectorAll(selector));
    const still = () => matchMedia('(prefers-reduced-motion: reduce)').matches;
    const fine = () => matchMedia('(pointer: fine)').matches;
    const fill = (text, ...values) => values.reduce((out, value) => out.replace('%s', () => value), text);

    // ── Messaggi sotto i campi ──────────────────────────────────────────

    const fieldOf = (element) => element.closest('[data-field]');

    /** tone: 'bad', 'ok' o '' (il suggerimento di partenza). */
    const say = (field, text, tone = '') => {
        if (!field) return;
        const msg = $('[data-af-msg]', field);
        const control = $('input', field);
        field.classList.toggle('is-bad', tone === 'bad');
        if (control) {
            if (tone === 'bad') control.setAttribute('aria-invalid', 'true');
            else control.removeAttribute('aria-invalid');
        }
        if (!msg) return;
        if (tone) msg.dataset.tone = tone;
        else delete msg.dataset.tone;
        const value = text ?? msg.dataset.hint ?? '';
        if (msg.textContent !== value) msg.textContent = value;
    };

    const clear = (field) => say(field, null);

    // ── Regole dei campi ────────────────────────────────────────────────

    const usernameOk = (name) => /^[A-Za-z0-9_]{3,20}$/.test(name) && !name.startsWith('_') && !name.endsWith('_');
    const emailOk = (email) => email.length <= 190 && /^[^\s@]+@[^\s@]+\.[^\s@.]{2,}$/.test(email);
    const length = (password) => Array.from(password).length;

    /** Il messaggio d'errore di un campo, o '' se va bene. Non chiede niente al server. */
    const problem = (input) => {
        const value = input.type === 'password' ? input.value : input.value.trim();
        if (input.type === 'checkbox') return input.required && !input.checked ? t.f_terms : '';
        if (value === '') return input.required ? t.f_required : '';
        if (input.hasAttribute('data-af-username') && !usernameOk(value)) return t.f_username_invalid;
        if (input.hasAttribute('data-af-email') && !emailOk(value)) return t.f_email_invalid;
        if (input.hasAttribute('data-af-new')) {
            if (length(value) < 8) return t.f_pw_min;
            if (length(value) > 128) return t.f_pw_max;
        }
        if (input.dataset.afRepeat) {
            const first = input.form.elements[input.dataset.afRepeat];
            if (first && first.value !== value) return t.f_pw_nomatch;
        }
        return '';
    };

    // ── Username: si puo' prendere? ─────────────────────────────────────

    const names = new Map();
    let nameTimer = 0;
    let nameAbort = null;

    const showName = (input, state) => {
        const field = fieldOf(input);
        const mark = $('[data-af-mark]', field);
        const preview = $('[data-af-preview]', field);
        const value = input.value.trim();
        const ok = state === 'free' || state === 'checking';

        if (preview) {
            preview.hidden = !ok;
            $('b', preview).textContent = value.toLowerCase();
        }
        if (mark) {
            mark.dataset.state = state === 'free' ? 'free' : ok || state === '' ? '' : 'bad';
            mark.innerHTML = state === 'free' ? '<i class="fa-solid fa-check"></i>'
                : state === 'checking' ? '<i class="fa-solid fa-circle-notch fa-spin"></i>'
                : state === '' ? '' : '<i class="fa-solid fa-xmark"></i>';
        }
        if (state === 'free') say(field, t.f_username_free, 'ok');
        else if (state === 'taken') say(field, t.f_username_taken, 'bad');
        else if (state === 'reserved') say(field, t.f_username_reserved, 'bad');
        else if (state === 'invalid') say(field, t.f_username_invalid, 'bad');
        else clear(field);
    };

    const checkName = (input, now = false) => {
        const name = input.value.trim().toLowerCase();
        clearTimeout(nameTimer);
        if (nameAbort) nameAbort.abort();

        if (name === '') return showName(input, '');
        if (!usernameOk(name)) {
            // Mentre si scrive, un nome ancora corto non e' un errore.
            const typing = !now && /^[a-z0-9][a-z0-9_]*$/.test(name) && (name.length < 3 || name.endsWith('_')) && name.length <= 20;
            return showName(input, typing ? '' : 'invalid');
        }
        if (names.has(name)) return showName(input, names.get(name));

        showName(input, 'checking');
        nameTimer = setTimeout(async () => {
            nameAbort = new AbortController();
            try {
                const response = await fetch(`${config.nameCheck}?nome=${encodeURIComponent(name)}`, {
                    credentials: 'same-origin', headers: { Accept: 'application/json' }, signal: nameAbort.signal,
                });
                const data = await response.json();
                if (input.value.trim().toLowerCase() !== name) return;
                if (!data.ok) return showName(input, '');
                names.set(name, data.state);
                showName(input, data.state);
            } catch (error) {
                // Senza risposta si resta neutri: decide il server all'invio.
                if (error.name !== 'AbortError') showName(input, '');
            }
        }, now ? 0 : 350);
    };

    // ── Email: refusi dei domini comuni ─────────────────────────────────

    const domains = ['gmail.com', 'hotmail.com', 'hotmail.it', 'outlook.com', 'outlook.it', 'live.com', 'live.it', 'yahoo.com', 'yahoo.it', 'icloud.com', 'libero.it', 'virgilio.it', 'tiscali.it', 'alice.it', 'proton.me', 'protonmail.com'];
    // Domini veri che somigliano a quelli sopra: non sono refusi.
    const real = new Set([...domains, 'gmx.com', 'gmx.it', 'mail.com', 'email.com', 'email.it', 'me.com', 'mac.com', 'msn.com', 'live.co.uk', 'ymail.com', 'googlemail.com', 'live.fr', 'yahoo.fr', 'yahoo.es', 'yahoo.de', 'hotmail.fr', 'hotmail.es', 'tim.it']);

    /** Quante lettere cambiare per passare da a a b (due vicine scambiate contano uno). */
    const distance = (a, b) => {
        const rows = Array.from({ length: a.length + 1 }, (_, i) => [i, ...Array(b.length).fill(0)]);
        for (let j = 0; j <= b.length; j += 1) rows[0][j] = j;
        for (let i = 1; i <= a.length; i += 1) {
            for (let j = 1; j <= b.length; j += 1) {
                rows[i][j] = Math.min(rows[i - 1][j] + 1, rows[i][j - 1] + 1, rows[i - 1][j - 1] + (a[i - 1] === b[j - 1] ? 0 : 1));
                if (i > 1 && j > 1 && a[i - 1] === b[j - 2] && a[i - 2] === b[j - 1]) rows[i][j] = Math.min(rows[i][j], rows[i - 2][j - 2] + 1);
            }
        }
        return rows[a.length][b.length];
    };

    const suggestEmail = (email) => {
        const at = email.lastIndexOf('@');
        const domain = email.slice(at + 1).toLowerCase();
        if (at < 1 || domain.length < 4 || real.has(domain)) return '';
        let best = '';
        let bestCost = 3;
        for (const candidate of domains) {
            const cost = distance(domain, candidate);
            if (cost < bestCost && cost <= (candidate.length > 8 ? 2 : 1)) {
                best = candidate;
                bestCost = cost;
            }
        }
        return best ? email.slice(0, at + 1) + best : '';
    };

    const checkEmail = (input) => {
        const field = fieldOf(input);
        const email = input.value.trim();
        const taken = $('[data-af-taken]', field);
        if (taken) taken.hidden = true;
        if (email === '') return clear(field);
        if (!emailOk(email)) return say(field, t.f_email_invalid, 'bad');
        clear(field);

        const better = suggestEmail(email);
        if (!better) return;
        const msg = $('[data-af-msg]', field);
        const [before, after] = t.f_email_typo.split('%s');
        const button = document.createElement('button');
        button.type = 'button';
        button.textContent = better;
        button.dataset.afUse = better;
        msg.replaceChildren(before, button, after);
    };

    // ── Password nuova ──────────────────────────────────────────────────

    const checkPassword = (input) => {
        const field = fieldOf(input);
        const size = length(input.value);
        const strength = window.cripsumPasswordStrength;
        const paint = (rule, state) => {
            rule.classList.toggle('is-ok', state === 'ok');
            rule.classList.toggle('is-bad', state === 'bad');
            $('i', rule).className = state === 'ok' ? 'fa-solid fa-check' : state === 'bad' ? 'fa-solid fa-xmark' : 'fa-regular fa-circle';
        };
        const min = $('[data-rule="min"]', field);
        const max = $('[data-rule="max"]', field);
        if (min) paint(min, size >= 8 ? 'ok' : '');
        if (max) {
            max.hidden = size <= 128;
            paint(max, size > 128 ? 'bad' : 'ok');
        }

        const box = $('[data-af-strength]', field);
        if (box && strength) {
            box.hidden = size === 0;
            const level = strength.level(input.value);
            $$('.af-strength__bar i', box).forEach((bar, index) => bar.classList.toggle('is-on', size > 0 && index <= level));
            $('[data-af-strength-text]', box).textContent = size ? fill(t.strength, strength.label(level, config.lang).toLowerCase()) : '';
        }
        if (field.classList.contains('is-bad') && !problem(input)) clear(field);

        const repeat = $(`[data-af-repeat="${input.name}"]`, input.form);
        if (repeat && repeat.value) checkRepeat(repeat);
    };

    const checkRepeat = (input, done = false) => {
        const first = input.form.elements[input.dataset.afRepeat];
        const field = fieldOf(input);
        if (!input.value) return clear(field);
        if (first.value === input.value) return say(field, t.f_pw_match, 'ok');
        // Finche' e' l'inizio di quella giusta si sta ancora scrivendo.
        const typing = !done && first.value.startsWith(input.value);
        say(field, typing ? t.f_pw_notyet : t.f_pw_nomatch, typing ? '' : 'bad');
        if (typing) $('[data-af-msg]', field).textContent = t.f_pw_notyet;
    };

    // ── reCAPTCHA, solo quando serve ────────────────────────────────────

    let captchaId = null;
    let captchaLoading = false;

    const renderCaptcha = () => {
        const box = $('[data-af-captcha]');
        if (!box || box.childElementCount || !window.grecaptcha || !window.grecaptcha.render) return;
        captchaId = window.grecaptcha.render(box, {
            sitekey: box.dataset.sitekey,
            theme: 'dark',
            size: box.clientWidth < 304 ? 'compact' : 'normal',
            callback: () => clear(box.closest('[data-field]')),
        });
    };

    const loadCaptcha = () => {
        const box = $('[data-af-captcha]');
        if (!box || !box.dataset.sitekey || box.closest('[hidden]')) return;
        if (window.grecaptcha && window.grecaptcha.render) return renderCaptcha();
        if (captchaLoading) return;
        captchaLoading = true;
        window.afCaptchaReady = renderCaptcha;
        const script = document.createElement('script');
        script.src = `https://www.google.com/recaptcha/api.js?onload=afCaptchaReady&render=explicit&hl=${config.lang}`;
        script.async = true;
        script.onerror = () => {
            captchaLoading = false;
            say($('[data-af-captcha-field]'), t.f_captcha_blocked, 'bad');
        };
        document.head.append(script);
    };

    const captchaAnswer = () => {
        try {
            return captchaId === null ? '' : window.grecaptcha.getResponse(captchaId);
        } catch (_) {
            return '';
        }
    };

    const resetCaptcha = () => {
        try {
            if (captchaId !== null) window.grecaptcha.reset(captchaId);
        } catch (_) { /* il riquadro non c'e' piu' */ }
    };

    // ── Accedi / Registrati ─────────────────────────────────────────────

    const tabOfPath = () => (/\/registrati(\.php)?\/?$/.test(location.pathname) ? 'register' : 'login');

    /** Porta la card dall'altezza di prima a quella di adesso. */
    const grow = (before) => {
        const after = card.offsetHeight;
        if (still() || before === after || !card.animate) return;
        card.style.overflow = 'hidden';
        const animation = card.animate([{ height: `${before}px` }, { height: `${after}px` }], { duration: 420, easing: 'cubic-bezier(0.16, 1, 0.3, 1)' });
        animation.onfinish = animation.oncancel = () => { card.style.overflow = ''; };
    };

    const showTab = (tab, push) => {
        const bar = $('[data-af-switch]');
        if (!bar || bar.dataset.tab === tab) return;
        const before = card.offsetHeight;
        const loginId = $('#af-login-id');
        const email = $('#af-email');

        // Quello che si e' gia' scritto passa dall'altra parte.
        if (tab === 'register' && !email.value && loginId.value.includes('@')) {
            email.value = loginId.value.trim();
            checkEmail(email);
        }
        if (tab === 'login' && !loginId.value && email.value) loginId.value = email.value.trim();

        bar.dataset.tab = tab;
        $$('a', bar).forEach((link) => {
            if (link.dataset.afTab === tab) link.setAttribute('aria-current', 'page');
            else link.removeAttribute('aria-current');
        });
        $$('[data-af-panel]').forEach((panel) => { panel.hidden = panel.dataset.afPanel !== tab; });
        document.title = config.titles[tab];

        const slug = tab === 'register' ? 'registrati' : 'accedi';
        const other = tab === 'register' ? 'accedi' : 'registrati';
        if (push) history.pushState({ afTab: tab }, '', `/${config.lang}/${slug}`);
        // Il cambio lingua della navbar deve portare alla scheda che si vede.
        const alt = config.lang === 'en' ? 'it' : 'en';
        document.querySelectorAll(`a[href^="/${alt}/${other}"]`).forEach((link) => { link.href = `/${alt}/${slug}`; });

        grow(before);
        if (tab === 'register') loadCaptcha();
        if (fine()) {
            const first = $(`[data-af-panel="${tab}"] .af-control`);
            if (first) first.focus({ preventScroll: true });
        }
    };

    addEventListener('popstate', () => {
        if ($('[data-af-switch]') && /\/(accedi|registrati)(\.php)?\/?$/.test(location.pathname)) showTab(tabOfPath(), false);
        else location.reload();
    });

    // ── Attesa prima di reinviare ───────────────────────────────────────

    const clocks = new WeakMap();

    const startWait = (button, seconds) => {
        clearInterval(clocks.get(button));
        const label = $('span', button);
        const until = Date.now() + seconds * 1000;
        const tick = () => {
            const left = Math.max(0, Math.ceil((until - Date.now()) / 1000));
            button.disabled = left > 0;
            label.textContent = left > 0
                ? fill(t.wait_label, button.dataset.label, `${Math.floor(left / 60)}:${String(left % 60).padStart(2, '0')}`)
                : button.dataset.label;
            if (left <= 0) clearInterval(clocks.get(button));
        };
        tick();
        if (seconds > 0) clocks.set(button, setInterval(tick, 500));
    };

    // ── Le sei caselle ──────────────────────────────────────────────────

    const paintOtp = (input) => {
        const box = input.closest('[data-af-otp-box]');
        const focused = document.activeElement === input;
        const start = input.selectionStart ?? input.value.length;
        const end = input.selectionEnd ?? start;
        $$('.af-otp__cells i', box).forEach((cell, index) => {
            cell.textContent = input.value[index] || '';
            const here = end > start ? index >= start && index < end : index === Math.min(start, 5);
            cell.classList.toggle('is-here', focused && here);
        });
    };

    const setupOtp = (input) => {
        const box = input.closest('[data-af-otp-box]');
        box.classList.add('is-ready');
        let sent = '';

        const clean = () => {
            // Si incolla anche «123 456» o «Codice: 123456». Senza maxlength, se no il browser taglia prima.
            const digits = input.value.replace(/\D/g, '').slice(0, 6);
            if (digits !== input.value) {
                const at = input.value.slice(0, input.selectionStart ?? 6).replace(/\D/g, '').length;
                input.value = digits;
                input.setSelectionRange(Math.min(at, digits.length), Math.min(at, digits.length));
            }
            if (digits.length < 6) sent = '';
            clear(fieldOf(input));
            paintOtp(input);
            if (digits.length === 6 && digits !== sent) {
                sent = digits;
                input.form.requestSubmit();
            }
        };

        input.removeAttribute('maxlength');
        input.addEventListener('input', clean);
        // Scrivendo sopra una cifra la si sostituisce, invece di spingerla avanti.
        input.addEventListener('beforeinput', (event) => {
            if (event.inputType !== 'insertText' || !/^\d$/.test(event.data || '') || input.selectionStart !== input.selectionEnd) return;
            if (input.selectionStart < input.value.length) input.setSelectionRange(input.selectionStart, input.selectionStart + 1);
        });
        // Il clic sceglie la casella: il testo vero, invisibile, non e' allineato.
        input.addEventListener('pointerup', (event) => {
            const bounds = box.getBoundingClientRect();
            const cell = Math.min(input.value.length, Math.max(0, Math.floor((event.clientX - bounds.left) / (bounds.width / 6))));
            input.setSelectionRange(cell, cell);
            paintOtp(input);
        });
        ['keyup', 'select', 'focus', 'blur'].forEach((name) => input.addEventListener(name, () => paintOtp(input)));
        document.addEventListener('selectionchange', () => {
            if (document.activeElement === input) paintOtp(input);
        });
        paintOtp(input);
    };

    // ── Invio ───────────────────────────────────────────────────────────

    const notice = (form, html) => {
        const slot = $('[data-af-notice]', form.closest('[data-af-panel], [data-af-pane]') || card);
        if (!slot) return;
        const before = card.offsetHeight;
        slot.innerHTML = html;
        $$('[data-af-wait]', slot).forEach((button) => startWait(button, Number(button.dataset.afWait)));
        updateGoogle();
        grow(before);
        if (html) slot.scrollIntoView({ block: 'nearest', behavior: still() ? 'auto' : 'smooth' });
    };

    const simpleNotice = (title, text) => {
        const box = document.createElement('div');
        box.className = 'af-notice af-notice--error';
        box.innerHTML = '<i class="fa-solid fa-circle-xmark" aria-hidden="true"></i><div class="af-notice__body"><strong></strong><p></p></div>';
        $('strong', box).textContent = title;
        $('p', box).textContent = text;
        return box.outerHTML;
    };

    const setCsrf = (token) => {
        if (!token) return;
        document.querySelectorAll('input[name="csrf_token"]').forEach((input) => { input.value = token; });
        const meta = document.querySelector('meta[name="csrf-token"]');
        if (meta) meta.content = token;
    };

    const post = async (form, again = true) => {
        const abort = new AbortController();
        const timer = setTimeout(() => abort.abort(), 25000);
        try {
            const response = await fetch(form.getAttribute('action'), {
                method: 'POST', body: new FormData(form), credentials: 'same-origin',
                headers: { Accept: 'application/json', 'X-Requested-With': 'fetch' }, signal: abort.signal,
            });
            // Una pagina d'errore al posto del JSON (server occupato, manutenzione).
            const data = await response.json().catch(() => { throw Object.assign(new Error('risposta'), { server: true }); });
            setCsrf(data.csrf);
            // La sessione era scaduta: col gettone nuovo si riprova una volta, da soli.
            if (data.code === 'csrf' && again) return post(form, false);
            return data;
        } finally {
            clearTimeout(timer);
        }
    };

    const busy = (form, on) => {
        form.dataset.busy = on ? '1' : '';
        const button = $('[data-af-submit]', form);
        if (button) {
            button.classList.toggle('is-busy', on);
            button.setAttribute('aria-busy', String(on));
        }
    };

    const showErrors = (form, errors) => {
        let first = null;
        Object.entries(errors).forEach(([name, text]) => {
            const field = $(`[data-field="${name}"]`, form);
            if (!field) return;
            say(field, text, 'bad');
            const control = $('input', field) || field;
            if (!first) first = control;
            const taken = $('[data-af-taken]', field);
            if (taken) taken.hidden = text !== t.f_email_taken && form.dataset.lastCode !== 'email_taken';
        });
        if (!first) return;
        if (first.tagName !== 'INPUT') {
            first.scrollIntoView({ block: 'center', behavior: still() ? 'auto' : 'smooth' });
            return;
        }
        first.focus();
        if (first.type === 'password' || first.matches('[data-af-otp]')) first.select();
    };

    /** Mette una schermata nuova al posto di questa. */
    const swap = (data) => {
        const before = card.offsetHeight;
        captchaId = null;
        card.innerHTML = data.html;
        card.dataset.screen = data.screen;
        if (data.title) document.title = data.title;
        if (data.url) history.replaceState({}, '', data.url);
        setup();
        grow(before);
        scrollTo({ top: 0, behavior: still() ? 'auto' : 'smooth' });
        if (!focusFirst()) {
            const title = $('[data-af-title]');
            if (title) title.focus({ preventScroll: true });
        }
    };

    /** L'esito di un invio. true se la pagina sta andando altrove. */
    const apply = (form, data) => {
        form.dataset.lastCode = data.code || '';
        if (data.redirect) {
            location.assign(data.redirect);
            return true;
        }
        if (data.html) {
            swap(data);
            return false;
        }

        const silent = !data.ok && !data.notice && !data.note && !Object.keys(data.fields || {}).length;
        notice(form, silent ? simpleNotice(t.n_error_t, t.n_error) : data.notice || '');
        showErrors(form, data.fields || {});
        if (data.note) {
            const msg = $(':scope > [data-af-msg]', form);
            if (msg) msg.textContent = data.note;
        }
        if (data.captcha) {
            const field = $('[data-af-captcha-field]', form);
            if (field) field.hidden = true;
        } else if (data.code !== 'fields') {
            resetCaptcha();
        }
        return false;
    };

    const submitForm = async (form) => {
        if (form.dataset.busy === '1') return;

        const errors = {};
        Array.from(form.elements).forEach((input) => {
            if (input.tagName !== 'INPUT' || input.type === 'hidden' || !fieldOf(input)) return;
            const text = problem(input);
            if (text) errors[input.name] = text;
            else if (input.hasAttribute('data-af-username') && ['taken', 'reserved'].includes(names.get(input.value.trim().toLowerCase()))) {
                errors[input.name] = t[`f_username_${names.get(input.value.trim().toLowerCase())}`];
            }
        });
        const captcha = $('[data-af-captcha-field]', form);
        if (captcha && !captcha.hidden && !captchaAnswer()) errors.captcha = window.grecaptcha ? t.f_captcha : t.f_captcha_blocked;
        if (Object.keys(errors).length) {
            notice(form, '');
            form.dataset.lastCode = 'fields';
            showErrors(form, errors);
            return;
        }

        busy(form, true);
        let leaving = false;
        try {
            leaving = apply(form, await post(form));
        } catch (error) {
            notice(form, error.server ? simpleNotice(t.n_error_t, t.n_error) : simpleNotice(t.n_network_t, t.n_network));
        } finally {
            // Se si sta andando altrove il pulsante resta in attesa.
            if (!leaving) busy(form, false);
        }
    };

    const submitResend = async (form) => {
        const button = $('[data-af-wait]', form);
        const msg = $('[data-af-msg]', form);
        if (button.disabled) return;
        button.disabled = true;
        button.classList.add('is-busy');
        try {
            const data = await post(form);
            if (data.redirect) return location.assign(data.redirect);
            // Non c'e' piu' niente in attesa (sessione persa): si chiede l'email.
            if (data.code === 'gone') return swap(data);
            msg.textContent = data.note || (data.ok || data.notice ? '' : t.n_error);
            if (data.ok) msg.dataset.tone = 'ok';
            else delete msg.dataset.tone;
            if (data.notice) notice(form, data.notice);
            startWait(button, Math.min(3600, Number(data.wait) || 0));
        } catch (error) {
            msg.textContent = error.server ? t.n_error : t.n_network;
            startWait(button, 0);
        } finally {
            button.classList.remove('is-busy');
        }
    };

    // ── Google e «Resta connesso» ───────────────────────────────────────

    const updateGoogle = () => {
        const remember = $('[data-af-remember]');
        $$('[data-af-google]').forEach((link) => {
            link.href = `/${config.lang}/google_login${remember && !remember.checked ? '?resta=0' : ''}`;
        });
    };

    // ── Eventi ──────────────────────────────────────────────────────────

    card.addEventListener('submit', (event) => {
        const form = event.target;
        if (form.matches('[data-af-form]')) {
            event.preventDefault();
            submitForm(form);
        } else if (form.matches('[data-af-resend]')) {
            event.preventDefault();
            submitResend(form);
        }
    });

    card.addEventListener('click', (event) => {
        const eye = event.target.closest('[data-af-eye]');
        if (eye) {
            const input = $('input', eye.parentElement);
            const show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            eye.setAttribute('aria-pressed', String(show));
            eye.setAttribute('aria-label', show ? t.hide_password : t.show_password);
            $('i', eye).className = `fa-solid ${show ? 'fa-eye-slash' : 'fa-eye'}`;
            return;
        }

        const use = event.target.closest('[data-af-use]');
        if (use) {
            const input = $('input', use.closest('[data-field]'));
            input.value = use.dataset.afUse;
            checkEmail(input);
            input.focus();
            return;
        }

        // Ctrl/Cmd/clic centrale aprono il link come sempre.
        if (event.metaKey || event.ctrlKey || event.shiftKey || event.button !== 0) return;

        const tab = event.target.closest('[data-af-tab]');
        if (tab) {
            event.preventDefault();
            showTab(tab.dataset.afTab, true);
            return;
        }

        const pane = event.target.closest('[data-af-pane-to]');
        if (pane) {
            event.preventDefault();
            const before = card.offsetHeight;
            $$('[data-af-pane]').forEach((panel) => { panel.hidden = panel.dataset.afPane !== pane.dataset.afPaneTo; });
            grow(before);
            focusFirst();
        }
    });

    card.addEventListener('input', (event) => {
        const input = event.target;
        if (input.matches('[data-af-username]')) checkName(input);
        else if (input.matches('[data-af-new]')) checkPassword(input);
        else if (input.matches('[data-af-repeat]')) checkRepeat(input);
        else if (input.matches('[data-af-email]')) {
            // Un errore gia' in vista si aggiorna subito, il resto aspetta che si esca dal campo.
            if (fieldOf(input).classList.contains('is-bad')) checkEmail(input);
        } else if (!input.matches('[data-af-otp]') && fieldOf(input)) clear(fieldOf(input));
    });

    card.addEventListener('change', (event) => {
        if (event.target.matches('[data-af-remember]')) updateGoogle();
        if (event.target.type === 'checkbox' && fieldOf(event.target)) clear(fieldOf(event.target));
    });

    // Un messaggio che compare sposta quello che sta sotto: se si sta cliccando
    // un pulsante, si aspetta che il clic sia finito.
    let pressed = false;
    const released = [];
    addEventListener('pointerdown', () => { pressed = true; }, true);
    ['pointerup', 'pointercancel'].forEach((name) => addEventListener(name, () => {
        pressed = false;
        setTimeout(() => released.splice(0).forEach((run) => run()), 0);
    }, true));

    card.addEventListener('focusout', (event) => {
        const input = event.target;
        if (!input.matches('input') || !input.value) return;
        const check = () => {
            if (!input.isConnected || document.activeElement === input) return;
            if (input.matches('[data-af-username]')) checkName(input, true);
            else if (input.matches('[data-af-email]')) checkEmail(input);
            else if (input.matches('[data-af-new]') && problem(input)) say(fieldOf(input), problem(input), 'bad');
            else if (input.matches('[data-af-repeat]')) checkRepeat(input, true);
        };
        if (pressed) released.push(check);
        else setTimeout(check, 0);
    });

    // Tornando sulla scheda dopo aver aperto il link: se e' verificata si entra.
    let lastCheck = 0;
    document.addEventListener('visibilitychange', async () => {
        const form = $('[data-af-check]');
        if (document.visibilityState !== 'visible' || !form || Date.now() - lastCheck < 4000) return;
        lastCheck = Date.now();
        try {
            const data = await post(form);
            if (data.ok && data.html) swap(data);
            else if (data.redirect) location.assign(data.redirect);
        } catch (_) { /* si riprova al prossimo ritorno */ }
    });

    // Tornando indietro con la pagina tenuta in memoria: pulsanti e link di nuovo a posto.
    addEventListener('pageshow', (event) => {
        if (event.persisted) $$('[data-af-form]').forEach((form) => busy(form, false));
        updateGoogle();
    });

    // ── Avvio ───────────────────────────────────────────────────────────

    /** Il fuoco sul primo campo. Sul telefono no: aprirebbe la tastiera sopra la pagina. */
    const focusFirst = () => {
        const target = $$('[data-af-focus]').find((input) => !input.closest('[hidden]'));
        const bad = $$('.is-bad input').find((input) => !input.closest('[hidden]'));
        if (bad) {
            bad.focus();
            return true;
        }
        if (!target || (target.dataset.afFocus !== 'always' && !fine()) || target.value) return false;
        target.focus({ preventScroll: true });
        return true;
    };

    const setup = () => {
        $$('[data-af-form], [data-af-resend]').forEach((form) => { form.noValidate = true; });
        $$('[data-af-wait]').forEach((button) => startWait(button, Number(button.dataset.afWait)));
        $$('[data-af-otp]').forEach(setupOtp);
        $$('[data-af-new]').forEach((input) => { if (input.value) checkPassword(input); });
        $$('[data-af-username]').forEach((input) => { if (input.value && !fieldOf(input).classList.contains('is-bad')) checkName(input, true); });
        updateGoogle();
        loadCaptcha();
    };

    setup();
    focusFirst();
})();
