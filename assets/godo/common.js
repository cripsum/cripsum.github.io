/* GODO! — i pezzi comuni di lobby e tavolo (window.GODO).
 *
 *   GODO.C            configurazione della pagina (includes/godo/texts.php)
 *   GODO.t(k, ...a)   testo nella lingua della pagina (%s e %d in ordine)
 *   GODO.api(ep, body, query)  POST con JSON e CSRF se c'e' body, altrimenti GET
 *   GODO.card(c)      indirizzo del disegno di una carta
 *   GODO.prefs        preferenze salvate nel browser (daltonici, volume, muto, qualita', sottofondo, musica)
 *   GODO.toast(msg, err)
 *   GODO.el(html)     un elemento da una stringa
 *
 * Niente librerie: lobby e tavolo lo caricano per primo.
 */
(function () {
    'use strict';
    if (window.GODO) return;
    const cfgEl = document.getElementById('gdp-config') || document.getElementById('gdt-config');
    const C = cfgEl ? JSON.parse(cfgEl.textContent) : { t: {}, lang: 'it', urls: {} };
    const T = C.t || {};

    function t(key, ...args) {
        let s = T[key] !== undefined ? T[key] : key;
        for (const a of args) s = s.replace(/%[sd]/, String(a));
        return s;
    }
    const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    function el(html) {
        const tpl = document.createElement('template');
        tpl.innerHTML = String(html).trim();
        return tpl.content.firstElementChild;
    }

    class ApiError extends Error {
        constructor(json, status) {
            super((json && json.error) || 'Errore');
            this.code = (json && json.code) || 'NET';
            this.status = status;
            this.json = json || {};
        }
    }

    async function api(ep, body, query) {
        const qs = query ? '?' + new URLSearchParams(query).toString() : '';
        const opts = { method: body ? 'POST' : 'GET', credentials: 'same-origin', headers: { 'X-Cripsum-Lang': C.lang, Accept: 'application/json' } };
        if (body) {
            opts.headers['Content-Type'] = 'application/json';
            opts.headers['X-CSRF-Token'] = C.csrf || '';
            opts.body = JSON.stringify(body);
        }
        let res;
        try {
            res = await fetch((C.api || '/api/godo/') + ep + '.php' + qs, opts);
        } catch (e) {
            throw new ApiError({ error: t('conn_lost'), code: 'NET' }, 0);
        }
        let json = null;
        try {
            json = await res.json();
        } catch (e) {
            json = null;
        }
        if (!res.ok || !json || !json.ok) throw new ApiError(json, res.status);
        return json;
    }

    /** Il timbro del tempo reale (zero database). */
    async function stamp(query) {
        const res = await fetch('/api/godo/rt.php?' + new URLSearchParams(query).toString(), { credentials: 'same-origin', headers: { Accept: 'application/json' } });
        if (!res.ok) throw new ApiError({ code: 'NET' }, res.status);
        return res.json();
    }

    const card = (c) => (C.urls.cards || '/assets/godo/cards/') + (c ? c.c + '-' + c.v : 'back') + '.svg';

    // ── Preferenze ───────────────────────────────────────────────────────
    const PKEY = 'godo:prefs';
    // q: auto|alta|media|bassa (qualita' grafica del tavolo), amb: il sottofondo della stanza, mus: la musica della
    // stanza (accesi tutti e due; la stanza la sceglie l'host nelle regole, per tutti).
    const prefs = Object.assign({ cb: false, vol: 0.6, mute: false, sort: 'color', q: 'auto', amb: true, mus: true }, (() => {
        try { return JSON.parse(localStorage.getItem(PKEY) || '{}'); } catch (e) { return {}; }
    })());
    function savePrefs() {
        try { localStorage.setItem(PKEY, JSON.stringify(prefs)); } catch (e) { /* privato */ }
        document.documentElement.classList.toggle('godo-cb', !!prefs.cb);
    }
    document.documentElement.classList.toggle('godo-cb', !!prefs.cb);

    const reduced = () => window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches;

    // ── Avvisi ───────────────────────────────────────────────────────────
    let toastTimer = 0;
    function toast(msg, err) {
        let box = document.getElementById('godo-toast');
        if (!box) {
            box = document.createElement('div');
            box.id = 'godo-toast';
            box.setAttribute('role', 'status');
            document.body.appendChild(box);
        }
        box.textContent = msg;
        box.className = 'godo-toast' + (err ? ' godo-toast-err' : '');
        box.hidden = false;
        clearTimeout(toastTimer);
        toastTimer = setTimeout(() => { box.hidden = true; }, err ? 4200 : 2600);
        const say = document.getElementById('gdp-say') || document.getElementById('gdt-say');
        if (say) say.textContent = msg;
    }

    /** La foto (con cornice se c'e' il look) e il nome (con stile e badge). */
    function avatarHtml(url, size, cosm, alt) {
        if (window.CripsumCosm && cosm && cosm.f) return window.CripsumCosm.avatar(url, size, cosm.f, { alt: alt || '' });
        return `<img class="godo-av" src="${esc(url)}" width="${size}" height="${size}" alt="${esc(alt || '')}" loading="lazy">`;
    }
    function nameHtml(name, cosm, lite) {
        let out = window.CripsumCosm && cosm && cosm.n ? window.CripsumCosm.name(name, cosm.n, { lite: !!lite }) : `<span class="godo-nm">${esc(name)}</span>`;
        if (window.CripsumCosm && cosm && cosm.b) out += window.CripsumCosm.badges(cosm.b, C.lang);
        return out;
    }

    const fmt = (n) => Number(n || 0).toLocaleString(C.lang === 'en' ? 'en-US' : 'it-IT', { useGrouping: true }).replace(/^(\d)(\d{3})$/, C.lang === 'en' ? '$1,$2' : '$1.$2');

    // ── Le regole di una stanza: preset, regole della casa, carte Caos ────
    // Lo stesso modulo nella lobby («Crea una stanza») e al tavolo
    // («Impostazioni stanza» dell'host). Cambiando una regola il preset
    // diventa «Personalizzata», come sul server (godo_rules_preset).
    const RULE_ORDER = ['mode', 'stack', 'draw', 'sevenZero', 'jumpIn', 'multi', 'challenge', 'mercy', 'finish', 'call', 'hand', 'format', 'end', 'timer'];
    const FLAGS = ['jumpIn', 'multi', 'challenge', 'finish'];
    const clone = (o) => JSON.parse(JSON.stringify(o));

    function detectPreset(rules) {
        for (const [p, pr] of Object.entries(C.presets || {})) {
            let same = true;
            for (const [k, v] of Object.entries(pr)) {
                if (k === 'format' || k === 'end' || k === 'timer' || k === 'scene') continue;
                if (JSON.stringify(rules[k]) !== JSON.stringify(v)) { same = false; break; }
            }
            if (same) return p;
        }
        return 'custom';
    }

    function seg(name, options, value, extra = '') {
        return `<div class="gdp-mseg" role="radiogroup" data-rule="${name}" ${extra}>` + options.map(([v, label, disabled]) =>
            `<button type="button" role="radio" aria-checked="${String(v) === String(value)}" class="${String(v) === String(value) ? 'gdp-on' : ''}" data-v="${esc(v)}"${disabled ? ' disabled' : ''}>${esc(label)}</button>`).join('') + '</div>';
    }

    function ruleOptions(key) {
        const L = C.labels || {};
        if (FLAGS.includes(key)) return key === 'finish' ? [[1, t('allowed')], [0, t('forbidden')]] : [[1, t('on')], [0, t('off')]];
        return ((C.choices || {})[key] || []).map((v) => [v, (L[key] && L[key][v] !== undefined ? L[key][v] : String(v))]);
    }

    /**
     * Il modulo delle regole dentro root. model: {vis, max, preset, rules, open, chaosOpen, minMax}.
     * opts: {title, submitLabel, onSubmit(model, btn), submitClass}. Restituisce {render, model}.
     */
    function rulesForm(root, model, opts = {}) {
        const L = C.labels || {};
        function render() {
            const r = model.rules;
            const visOpts = [['public', t('v_public')], ['friends', t('v_friends')], ['private', t('v_private')]];
            const presetOpts = Object.keys(C.presets).map((p) => [p, L.preset[p]]).concat([['custom', L.preset.custom]]);
            let rules = '';
            for (const key of RULE_ORDER) {
                let o = ruleOptions(key);
                if (key === 'timer') o = o.map(([v, l]) => [v, l, v === 0 && model.vis !== 'private']);
                if (key === 'challenge' && r.mode === 'ruthless') o = o.map(([v, l]) => [v, l, true]);
                const sub = key === 'mode' ? `<span class="gdp-rsub">${esc(r.mode === 'ruthless' ? t('mode_ruthless_sub') : t('mode_classic_sub'))}</span>`
                    : key === 'end' ? `<span class="gdp-rsub">${esc((r.end || 'all') === 'first' ? t('end_first_sub') : t('end_all_sub'))}</span>`
                    : key === 'timer' && model.vis !== 'private' ? `<span class="gdp-rsub">${esc(t('timer_private'))}</span>` : '';
                rules += `<div class="gdp-rule"><span class="gdp-rname">${esc(t('r_' + key))}${sub}</span>${seg(key, o, r[key])}</div>`;
            }
            const chaos = Object.entries(C.chaos).map(([k, info]) => {
                const n = Number(r.chaos[k] || 0);
                return `<div class="gdp-chaos${n ? ' gdp-chaos-on' : ''}" data-chaos="${k}" tabindex="0" data-tip="${esc(info.desc)}">
                    <img src="${esc(card({ c: 'k', v: k }))}" alt="" width="60" height="90">
                    <span class="gdp-chaos-n">${esc(info.name)}</span>
                    ${seg('chaos:' + k, [[0, '0×'], [1, '1×'], [2, '2×']], n)}
                </div>`;
            }).join('');
            const minMax = Math.max(2, model.minMax || 2);
            root.innerHTML = `${opts.title ? `<h2 class="gdp-h2">${esc(opts.title)}</h2>` : ''}
                <div class="gdp-field"><span class="gdp-lab">${esc(t('visibility'))}</span>${seg('vis', visOpts, model.vis)}
                    <p class="gdp-mut">${esc(t('v_' + model.vis + '_sub'))}</p></div>
                <div class="gdp-field gdp-field-row"><span class="gdp-lab">${esc(t('players'))}</span>
                    <div class="gdp-step"><button type="button" data-max="-1" aria-label="−"${model.max <= minMax ? ' disabled' : ''}>−</button><strong>${model.max}</strong><button type="button" data-max="1" aria-label="+"${model.max >= 8 ? ' disabled' : ''}>+</button></div></div>
                <div class="gdp-field"><span class="gdp-lab">${esc(t('preset'))}</span>${seg('preset', presetOpts, model.preset)}</div>
                ${(C.choices || {}).scene ? `<div class="gdp-field"><span class="gdp-lab">${esc(t('room_pick'))}</span>${seg('scene', ruleOptions('scene'), r.scene || 'auto')}
                    <p class="gdp-mut">${esc((r.scene || 'auto') === 'auto' ? t('room_auto_hint') : t('room_fixed_hint'))}</p></div>` : ''}
                <details class="gdp-house" ${model.open ? 'open' : ''}><summary><span>${esc(t('house'))}</span><span class="gdp-mut">${esc(t('house_sub'))}</span></summary>
                    <div class="gdp-rules">${rules}</div></details>
                <details class="gdp-house" ${model.chaosOpen ? 'open' : ''} data-chaos-box><summary><span>${esc(t('chaos'))}</span><span class="gdp-mut">${esc(t('chaos_sub'))}</span></summary>
                    <div class="gdp-chaos-grid">${chaos}</div></details>
                ${opts.submitLabel ? `<button type="button" class="gdp-btn ${opts.submitClass || 'gdp-btn-o'} gdp-btn-big" data-submit>${esc(opts.submitLabel)}</button>` : ''}`;
        }
        root.addEventListener('toggle', (e) => {
            if (e.target.matches('details.gdp-house')) {
                if (e.target.hasAttribute('data-chaos-box')) model.chaosOpen = e.target.open;
                else model.open = e.target.open;
            }
        }, true);
        root.addEventListener('click', (e) => {
            const stepBtn = e.target.closest('[data-max]');
            if (stepBtn) {
                model.max = Math.max(Math.max(2, model.minMax || 2), Math.min(8, model.max + Number(stepBtn.dataset.max)));
                render();
                return;
            }
            const submit = e.target.closest('[data-submit]');
            if (submit) {
                if (opts.onSubmit) opts.onSubmit(model, submit);
                return;
            }
            const b = e.target.closest('.gdp-mseg button[data-v]');
            if (!b || b.disabled || !root.contains(b)) return;
            const name = b.parentElement.dataset.rule;
            let v = b.dataset.v;
            if (name === 'vis') {
                model.vis = v;
                if (v !== 'private' && model.rules.timer === 0) model.rules.timer = 15;
            } else if (name === 'preset') {
                if (v !== 'custom') {
                    const keep = { format: model.rules.format, end: model.rules.end || 'all', timer: model.rules.timer, scene: model.rules.scene || 'auto' };
                    model.rules = Object.assign(clone(C.presets[v]), keep);
                }
                model.preset = v;
            } else if (name === 'scene') {
                // La stanza del tavolo non e' una regola di gioco: niente «Personalizzata», niente regole aperte.
                model.rules.scene = v;
            } else if (name.startsWith('chaos:')) {
                model.rules.chaos[name.slice(6)] = Number(v);
                model.preset = detectPreset(model.rules);
                model.chaosOpen = true;
            } else {
                const sample = ((C.choices || {})[name] || [0])[0];
                if (FLAGS.includes(name) || typeof sample === 'number') v = Number(v);
                model.rules[name] = v;
                if (name === 'mode' && v === 'ruthless') model.rules.challenge = 0;
                model.preset = detectPreset(model.rules);
                model.open = true;
            }
            render();
            if (opts.onChange) opts.onChange(model);
        });
        render();
        return { render, model };
    }

    /** I suggerimenti (data-tip) al passaggio del mouse e al fuoco da tastiera, in un solo riquadro. */
    function tips(tip) {
        if (!tip) return;
        function show(target) {
            const text = target && target.dataset.tip;
            if (!text) { tip.hidden = true; return; }
            tip.textContent = text;
            tip.hidden = false;
            const r = target.getBoundingClientRect();
            const w = Math.min(280, window.innerWidth - 24);
            tip.style.maxWidth = w + 'px';
            tip.style.left = Math.max(12, Math.min(window.innerWidth - w - 12, r.left + r.width / 2 - w / 2)) + 'px';
            const fixed = getComputedStyle(tip).position === 'fixed';
            tip.style.top = (r.top + (fixed ? 0 : window.scrollY) - tip.offsetHeight - 10) + 'px';
        }
        document.addEventListener('mouseover', (e) => { const x = e.target.closest && e.target.closest('[data-tip]'); if (x) show(x); else tip.hidden = true; });
        document.addEventListener('focusin', (e) => { const x = e.target.closest && e.target.closest('[data-tip]'); if (x) show(x); });
        document.addEventListener('focusout', () => { tip.hidden = true; });
    }

    window.GODO = { C, t, esc, el, api, stamp, ApiError, card, prefs, savePrefs, reduced, toast, avatarHtml, nameHtml, fmt, rulesForm, detectPreset, seg, tips, clone };
})();
