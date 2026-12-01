/* Impostazioni, Sviluppatori. La pagina e' includes/settings_developers.php, le azioni api/developers.php. */
(() => {
    'use strict';

    const root = document.querySelector('[data-dev]');
    if (!root) return;

    const $ = (sel, from = root) => from.querySelector(sel);
    const panel = $('[data-dev-panel]');
    const message = $('[data-dev-msg]');
    const dialog = (name) => $(`[data-dev-dialog="${name}"]`);

    const say = (text, bad = false) => {
        message.textContent = text;
        message.classList.toggle('is-bad', bad);
        message.hidden = !text;
    };

    const send = async (action, fields = {}) => {
        const body = fields instanceof FormData ? fields : new FormData();
        if (!(fields instanceof FormData)) Object.entries(fields).forEach(([k, v]) => body.set(k, v));
        body.set('action', action);
        body.set('csrf_token', root.dataset.csrf);
        body.set('lang', root.dataset.lang);
        try {
            const res = await fetch('/api/developers.php', { method: 'POST', body, credentials: 'same-origin', headers: { Accept: 'application/json' } });
            const data = await res.json();
            if (data.html) panel.innerHTML = data.html;
            return data;
        } catch (_) {
            return { ok: false, message: root.dataset.error };
        }
    };

    const open = (box) => {
        const error = $('[data-dev-error]', box);
        if (error) error.hidden = true;
        box.showModal();
        const first = box.querySelector('input:not([type="hidden"]):not(:disabled), select, textarea');
        if (first) first.focus();
    };

    /* ── Si vede una volta sola ─────────────────────────────── */

    const row = (label, value, copy) => {
        const wrap = document.createElement('div');
        wrap.className = 'dev-value';
        if (label) {
            const span = document.createElement('span');
            span.className = 'dev-value__label';
            span.textContent = label;
            wrap.append(span);
        }
        const code = document.createElement('code');
        code.textContent = value;
        const button = document.createElement('button');
        button.type = 'button';
        button.setAttribute('aria-label', copy);
        button.innerHTML = '<i class="fa-regular fa-copy" aria-hidden="true"></i>';
        button.addEventListener('click', async () => {
            try {
                await navigator.clipboard.writeText(value);
            } catch (_) {
                const range = document.createRange();
                range.selectNodeContents(code);
                getSelection().removeAllRanges();
                getSelection().addRange(range);
                document.execCommand('copy');
            }
            button.innerHTML = '<i class="fa-solid fa-check" aria-hidden="true"></i>';
            button.setAttribute('aria-label', root.dataset.copied);
            setTimeout(() => { button.innerHTML = '<i class="fa-regular fa-copy" aria-hidden="true"></i>'; button.setAttribute('aria-label', copy); }, 1600);
        });
        const box = document.createElement('div');
        box.className = 'dev-value__box';
        box.append(code, button);
        wrap.append(box);
        return wrap;
    };

    const showOnce = (data) => {
        const box = dialog('once');
        const values = $('[data-dev-values]', box);
        const kind = data.key ? 'key' : (data.secret ? 'secret' : 'client');
        values.textContent = '';
        if (data.key) values.append(row('', data.key, values.dataset.copy));
        if (data.client_id) values.append(row(values.dataset.client, data.client_id, values.dataset.copy));
        if (data.secret) values.append(row(values.dataset.secret, data.secret, values.dataset.copy));
        box.querySelectorAll('[data-dev-text]').forEach((el) => { el.textContent = el.dataset[kind]; el.hidden = !el.dataset[kind]; });
        box.showModal();
    };

    // Chiusa la finestra, il segreto non resta nella pagina.
    dialog('once').addEventListener('close', () => { $('[data-dev-values]', dialog('once')).textContent = ''; });

    /* ── Clic ───────────────────────────────────────────────── */

    root.addEventListener('click', async (event) => {
        const close = event.target.closest('[data-dev-close]');
        if (close) { close.closest('dialog').close(); return; }

        // Un clic fuori chiude, ma non la finestra col segreto: si perderebbe.
        if (event.target instanceof HTMLDialogElement && event.target !== dialog('once')) { event.target.close(); return; }

        const opener = event.target.closest('[data-dev-open]');
        if (opener) {
            say('');
            const box = dialog(opener.dataset.devOpen);
            const form = $('form', box);
            form.reset();
            if (opener.dataset.devOpen === 'app') fillApp(box, opener.dataset.app ? JSON.parse(opener.dataset.app) : null);
            open(box);
            return;
        }

        const act = event.target.closest('[data-dev-act], [data-dev-app]');
        if (!act) return;
        const inApp = act.hasAttribute('data-dev-app');
        if (act.dataset.ask && !window.confirm(act.dataset.ask)) return;
        const id = inApp ? $('[name="id"]', dialog('app')).value : act.dataset.id;
        act.disabled = true;
        const data = await send(inApp ? act.dataset.devApp : act.dataset.devAct, { id });
        act.disabled = false;
        if (inApp) dialog('app').close();
        say(data.message || '', !data.ok);
        if (data.ok && data.secret) showOnce(data);
    });

    const fillApp = (box, app) => {
        const form = $('form', box);
        const kind = app ? 'edit' : 'new';
        box.querySelectorAll('[data-new][data-edit]').forEach((el) => { el.textContent = el.dataset[kind]; });
        form.dataset.devForm = app ? 'app_update' : 'app_create';
        form.elements.id.value = app ? app.id : '';
        $('[data-dev-type]', box).hidden = !!app;
        $('[data-dev-more]', box).hidden = !app;
        $('[data-dev-app="app_secret"]', box).hidden = !app || app.type !== 'confidential';
        if (app) ['name', 'description', 'homepage', 'redirect_uris'].forEach((k) => { form.elements[k].value = app[k] || ''; });
    };

    /* ── Moduli ─────────────────────────────────────────────── */

    root.addEventListener('submit', async (event) => {
        const form = event.target.closest('[data-dev-form]');
        if (!form) return;
        event.preventDefault();
        const box = form.closest('dialog');
        const error = $('[data-dev-error]', form);
        const button = form.querySelector('button[type="submit"]');
        button.disabled = true;
        const data = await send(form.dataset.devForm, new FormData(form));
        button.disabled = false;
        form.querySelectorAll('input[type="password"], [name="confirm_code"]').forEach((i) => { i.value = ''; });
        if (!data.ok) {
            error.textContent = data.message || root.dataset.error;
            error.hidden = false;
            error.scrollIntoView({ block: 'nearest' });
            return;
        }
        box.close();
        say(data.message || '');
        if (data.key || data.client_id) showOnce(data);
    });

    root.addEventListener('change', async (event) => {
        const box = event.target.closest('[data-dev-privacy]');
        if (!box) return;
        const wanted = box.checked;
        box.disabled = true;
        const data = await send('privacy', { on: wanted ? '1' : '0' });
        if (!data.ok) {
            box.checked = !wanted;
            box.disabled = false;
        }
        say(data.message || '', !data.ok);
        const fresh = $('[data-dev-privacy]');
        if (fresh) fresh.focus();
    });
})();
