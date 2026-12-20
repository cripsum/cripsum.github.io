/*
 * Documentazione delle API (includes/api-docs-template.php).
 *
 * Una voce alla volta (l'indirizzo e' il #), ricerca nell'indice, linguaggio
 * uguale in tutta la pagina, «Prova live». Il token resta in una variabile di
 * questa scheda: non si salva, non finisce negli indirizzi ne' negli esempi,
 * dove al suo posto c'e' $CRIPSUM_TOKEN.
 */
(() => {
    'use strict';

    const root = document.querySelector('[data-dx]');
    if (!root) return;

    const $ = (sel, from = root) => from.querySelector(sel);
    const $$ = (sel, from = root) => Array.from(from.querySelectorAll(sel));
    const text = (key) => root.dataset['t' + key[0].toUpperCase() + key.slice(1)] || '';
    const routes = new Map(JSON.parse(document.querySelector('[data-dx-data]').textContent).map((r) => [r.id, r]));
    const sections = $$('[data-dx-section]');
    const esc = (s) => String(s).replace(/[&<>]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;' }[c]));

    let token = '';
    let language = 'curl';
    try { language = localStorage.getItem('cripsum_docs_lang') || 'curl'; } catch (_) { /* memoria chiusa: si parte da cURL */ }

    /* ── Colori ─────────────────────────────────────────────── */

    const WORDS = {
        js: /^(?:const|let|var|await|async|new|if|else|import|from|return|throw|for|of|true|false|null)$/,
        python: /^(?:import|from|if|else|print|as|for|in|return|True|False|None)$/,
        curl: /^(?:curl|echo|printf|openssl|tr)$/,
    };
    WORDS.node = WORDS.js;

    const paint = (code, lang) => {
        if (lang === 'html') return esc(code);
        const words = WORDS[lang] || WORDS.js;
        const comment = lang === 'python' || lang === 'curl' ? '#[^\\n]*' : '\\/\\/[^\\n]*';
        // Commenti, testi, parole, numeri: il resto esce com'e'.
        const rule = new RegExp(`((?:^|(?<=\\s))${comment})|('(?:[^'\\\\\\n]|\\\\.)*'|"(?:[^"\\\\]|\\\\[\\s\\S])*"|\`(?:[^\`\\\\]|\\\\.)*\`)|([A-Za-z_$][\\w$]*)|(\\b\\d+(?:\\.\\d+)?\\b)`, 'gm');
        let out = '';
        let last = 0;
        for (const m of code.matchAll(rule)) {
            out += esc(code.slice(last, m.index));
            const [whole, com, str, word, num] = m;
            if (com) out += `<i class="c-com">${esc(whole)}</i>`;
            else if (str) out += `<i class="c-str">${esc(whole)}</i>`;
            else if (word) out += words.test(word) ? `<i class="c-key">${esc(whole)}</i>` : esc(whole);
            else if (num) out += `<i class="c-num">${esc(whole)}</i>`;
            last = m.index + whole.length;
        }
        return out + esc(code.slice(last));
    };

    const atom = (v) => {
        if (v === null || typeof v === 'boolean') return `<i class="c-key">${v}</i>`;
        if (typeof v === 'number') return `<i class="c-num">${v}</i>`;
        return `<i class="c-str">${esc(JSON.stringify(v))}</i>`;
    };

    // Un valore corto resta su una riga, come lo si scriverebbe a mano.
    const json = (v, pad = '') => {
        if (v === null || typeof v !== 'object') return atom(v);
        const entries = Array.isArray(v) ? v.map((x) => [null, x]) : Object.entries(v);
        const [a, b] = Array.isArray(v) ? ['[', ']'] : ['{', '}'];
        if (!entries.length) return a + b;
        const flat = JSON.stringify(v);
        const short = flat.length <= 46 && !entries.some(([, x]) => x && typeof x === 'object' && Object.keys(x).length > 3);
        const name = (k) => (k === null ? '' : `<b>${esc(JSON.stringify(k))}</b>: `);
        if (short) return `${a} ${entries.map(([k, x]) => name(k) + json(x, pad)).join(', ')} ${b}`;
        const inner = pad + '  ';
        return `${a}\n${entries.map(([k, x]) => inner + name(k) + json(x, inner)).join(',\n')}\n${pad}${b}`;
    };

    const showJson = (pre, raw) => {
        const code = $('code', pre);
        code.dataset.raw = raw;
        if (raw.length > 300000) { code.textContent = raw; return; }
        try { code.innerHTML = json(JSON.parse(raw)); } catch (_) { code.textContent = raw; }
    };

    /* ── Menu a tendina ─────────────────────────────────────── */

    // Si cerca senza badare agli accenti: «citta» trova «città».
    const plain = (value) => value.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();

    /** Anima un [data-dx-select] (lo disegna $dxSelect nel template). */
    const selectMenu = (box) => {
        const input = $('input', box);
        const button = $('.dx-select__btn', box);
        const list = $('.dx-select__menu', box);
        const options = $$('[role="option"]', list);
        let active = 0;

        const light = (index) => {
            active = (index + options.length) % options.length;
            options.forEach((option, i) => option.classList.toggle('is-active', i === active));
            list.setAttribute('aria-activedescendant', options[active].id);
            options[active].scrollIntoView({ block: 'nearest' });
        };
        box.setValue = (value) => {
            const option = options.find((o) => o.dataset.value === value);
            if (!option) return;
            input.value = value;
            options.forEach((o) => o.setAttribute('aria-selected', String(o === option)));
            $('span', button).textContent = option.textContent;
            button.setAttribute('aria-label', `${button.dataset.label}: ${option.textContent}`);
        };
        const choose = (index) => {
            box.setValue(options[index].dataset.value);
            list.hidePopover();
            input.dispatchEvent(new Event('change', { bubbles: true }));
        };

        list.addEventListener('beforetoggle', (event) => {
            if (event.newState !== 'open') return;
            // Sotto il campo, e alto quanto lo spazio che c'e'; sopra se li' ne ha di piu'.
            const r = button.getBoundingClientRect();
            const below = innerHeight - r.bottom - 20;
            const above = r.top - 20;
            const up = below < 240 && above > below;
            list.style.width = `${r.width}px`;
            list.style.left = `${r.left}px`;
            list.style.top = up ? 'auto' : `${r.bottom + 8}px`;
            list.style.bottom = up ? `${innerHeight - r.top + 8}px` : 'auto';
            list.style.maxHeight = `${Math.min(up ? above : below, 440)}px`;
            list.classList.toggle('is-up', up);
        });
        list.addEventListener('toggle', (event) => {
            const open = event.newState === 'open';
            button.setAttribute('aria-expanded', String(open));
            if (open) {
                light(Math.max(0, options.findIndex((o) => o.dataset.value === input.value)));
                list.focus({ preventScroll: true });
            } else if (document.activeElement === list || document.activeElement === document.body) {
                button.focus({ preventScroll: true });
            }
        });
        button.addEventListener('keydown', (event) => {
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
            } else if (event.key.length === 1 && !event.ctrlKey && !event.metaKey) {
                const found = options.findIndex((o) => plain(o.textContent.trim()).startsWith(plain(event.key)));
                if (found >= 0) light(found);
            }
        });
        options.forEach((option, index) => {
            option.addEventListener('mousemove', () => { if (active !== index) light(index); });
            option.addEventListener('click', () => choose(index));
        });
        // Il menu sta fermo sopra la pagina: se questa scorre, si chiude.
        window.addEventListener('scroll', () => { if (list.matches(':popover-open')) list.hidePopover(); }, { passive: true });
    };
    $$('[data-dx-select]').forEach(selectMenu);

    /* ── Richieste ed esempi ────────────────────────────────── */

    /** L'indirizzo scritto nel modulo: { path, missing } */
    const address = (section) => {
        const route = routes.get(section.dataset.dxRoute);
        const form = $('[data-dx-try]', section);
        const query = new URLSearchParams();
        let path = route.path;
        let missing = '';
        Object.entries(route.params).forEach(([name, p]) => {
            const field = form.elements[name];
            const value = field ? field.value.trim() : '';
            if (p.in === 'path') {
                if (!value) missing = missing || name;
                path = path.replace(`{${name}}`, value ? encodeURIComponent(value).replace(/%3A/g, ':').replace(/%40/g, '@') : `{${name}}`);
            } else if (value) query.set(name, value);
        });
        if (root.dataset.lang === 'en') query.set('lang', 'en');
        const tail = query.toString();
        return { path: path + (tail ? '?' + tail : ''), missing, form };
    };

    const snippet = (url, auth, lang) => {
        if (lang === 'curl') return `curl ${/[?&]/.test(url) ? `"${url}"` : url}${auth ? ' \\\n  -H "Authorization: Bearer $CRIPSUM_TOKEN"' : ''}`;
        if (lang === 'python') {
            return `import ${auth ? 'os, ' : ''}requests\n\nres = requests.get(\n    '${url}',\n${auth ? "    headers={'Authorization': f\"Bearer {os.environ['CRIPSUM_TOKEN']}\"},\n" : ''}    timeout=10,\n)\ndata = res.json()['data']`;
        }
        if (lang === 'node') {
            return `${auth ? `const res = await fetch('${url}', {\n  headers: { Authorization: \`Bearer \${process.env.CRIPSUM_TOKEN}\` }\n});` : `const res = await fetch('${url}');`}\nconst { data, error } = await res.json();\n\nif (error) throw new Error(error.code);\nconsole.log(data);`;
        }
        return `${auth ? `const res = await fetch(\n  '${url}',\n  { headers: { Authorization: \`Bearer \${token}\` } }\n);` : `const res = await fetch(\n  '${url}'\n);`}\nconst { data } = await res.json();`;
    };

    const refresh = (section) => {
        const box = $('[data-dx-snippet]', section);
        if (!box) return;
        const route = routes.get(section.dataset.dxRoute);
        const { path } = address(section);
        const pre = $('pre', box);
        const lang = ['curl', 'js', 'python', 'node'].includes(language) ? language : 'curl';
        const code = snippet(root.dataset.base + path, !!route.scope || token !== '', lang);
        pre.dataset.dxCode = lang;
        $('code', pre).innerHTML = paint(code, lang);
    };

    const setLanguage = (lang, save = true) => {
        language = lang;
        if (save) { try { localStorage.setItem('cripsum_docs_lang', lang); } catch (_) { /* niente da fare */ } }
        $$('.dx-code').forEach((box) => {
            const tabs = $$('[data-dx-lang]', box);
            if (!tabs.some((tab) => tab.dataset.dxLang === lang)) return;
            tabs.forEach((tab) => tab.setAttribute('aria-selected', String(tab.dataset.dxLang === lang)));
            if (!box.hasAttribute('data-dx-snippet')) $$('pre', box).forEach((pre) => { pre.hidden = pre.dataset.dxCode !== lang; });
        });
        const current = sections.find((s) => !s.hidden && s.dataset.dxRoute);
        if (current) refresh(current);
    };

    const run = async (section) => {
        const route = routes.get(section.dataset.dxRoute);
        const { path, missing, form } = address(section);
        const result = $('[data-dx-result]', section);
        const say = (html, bad) => { result.innerHTML = html; result.classList.toggle('is-bad', !!bad); };
        if (missing) {
            say(esc(text('missing').replace('%s', missing)), true);
            const field = form.elements[missing];
            (field.type === 'hidden' ? $('button', field.parentElement) : field).focus();
            return;
        }
        if (route.scope && !token) {
            say(esc(text('token')), true);
            $('[data-dx-token]', form).focus();
            return;
        }
        const button = $('.dx-run', form);
        button.disabled = true;
        say(esc(text('running')));
        const start = performance.now();
        try {
            // Dalla stessa pagina, senza cookie: e' la richiesta che farebbe un altro sito.
            const res = await fetch('/api/v1' + path, { credentials: 'omit', cache: 'no-store', headers: token ? { Authorization: 'Bearer ' + token } : {} });
            const raw = await res.text();
            const ms = Math.round(performance.now() - start);
            const size = new TextEncoder().encode(raw).length;
            const left = res.headers.get('X-RateLimit-Remaining');
            const kb = size < 1024 ? `${size} B` : `${(size / 1024).toLocaleString(root.dataset.lang, { maximumFractionDigits: 1 })} kB`;
            say(`<b>${res.status}${res.ok ? ' OK' : ''}</b><span>${ms} ms</span><span>${kb}</span>${left === null ? '' : `<span>${esc(left)} ${esc(text('left'))}</span>`}`, !res.ok);
            const box = $('[data-dx-response]', section);
            showJson($('pre', box), raw);
            $('pre', box).scrollTop = 0;
            $('[data-dx-title]', box).textContent = text('response');
            box.classList.add('is-live');
        } catch (_) {
            say(esc(text('network')), true);
        }
        button.disabled = false;
    };

    /* ── Una voce alla volta ────────────────────────────────── */

    const jump = $('[data-dx-jump]');
    const nav = $('[data-dx-nav]');
    const links = $$('a[href^="#"]', nav);

    const prepare = (section) => {
        if (section.dataset.ready) return;
        section.dataset.ready = '1';
        $$('pre[data-dx-json]', section).forEach((pre) => showJson(pre, $('code', pre).textContent));
        $$('.dx-code:not([data-dx-snippet]) pre[data-dx-code]', section).forEach((pre) => { $('code', pre).innerHTML = paint($('code', pre).textContent, pre.dataset.dxCode); });
        const box = $('[data-dx-response] [data-dx-title]', section);
        if (box) box.textContent = text('example');
    };

    const show = (id, focus) => {
        const section = sections.find((s) => s.id === id) || sections[0];
        sections.forEach((s) => { s.hidden = s !== section; });
        links.forEach((a) => {
            const on = a.getAttribute('href') === '#' + section.id;
            a.toggleAttribute('aria-current', on);
            if (on) {
                a.setAttribute('aria-current', 'page');
                // L'indice scorre da solo fino alla voce, senza muovere la pagina.
                const box = nav.getBoundingClientRect();
                const row = a.getBoundingClientRect();
                if (row.top < box.top + 80 || row.bottom > box.bottom - 24) nav.scrollTop += row.top - box.top - box.height / 3;
            }
        });
        jump.setValue(section.id);
        prepare(section);
        if (section.dataset.dxRoute) refresh(section);
        $$('[data-dx-token]', section).forEach((input) => { input.value = token; });
        document.title = `${$('h2', section).textContent.trim()} · Cripsum™ API`;
        if (focus) {
            window.scrollTo({ top: 0 });
            const title = $('h2', section);
            title.tabIndex = -1;
            title.focus({ preventScroll: true });
        }
    };

    const fromHash = () => decodeURIComponent(location.hash.slice(1));
    window.addEventListener('hashchange', () => { closeNav(); show(fromHash(), true); });
    jump.addEventListener('change', () => { location.hash = $('input', jump).value; });

    /* ── Ricerca ────────────────────────────────────────────── */

    const search = $('[data-dx-search]');
    const clear = $('[data-dx-clear]');
    const filter = () => {
        const words = plain(search.value).trim().split(/\s+/).filter(Boolean);
        let any = false;
        $$('[data-dx-group]', nav).forEach((group) => {
            let shown = 0;
            $$('li', group).forEach((li) => {
                li.hidden = !words.every((w) => plain(li.dataset.dxFindIn).includes(w));
                if (!li.hidden) shown++;
            });
            group.hidden = shown === 0;
            any = any || shown > 0;
        });
        $('[data-dx-none]', nav).hidden = any;
        clear.hidden = search.value === '';
        nav.scrollTop = 0;
    };
    const reset = () => { search.value = ''; filter(); };
    search.addEventListener('input', filter);
    clear.addEventListener('click', () => { reset(); search.focus(); });
    search.addEventListener('keydown', (event) => {
        if (event.key === 'Enter') {
            const found = links.filter((a) => !a.closest('li').hidden);
            // «limiti» apre la voce Limiti, non la prima del gruppo «Errori e limiti».
            const first = found.find((a) => plain(a.textContent.trim()).startsWith(plain(search.value.trim()))) || found[0];
            if (first) { location.hash = first.getAttribute('href'); reset(); closeNav(); }
        }
        if (event.key === 'Escape') { reset(); search.blur(); closeNav(); }
    });
    document.addEventListener('keydown', (event) => {
        if (event.key !== '/' || event.ctrlKey || event.metaKey || event.altKey || /^(?:INPUT|TEXTAREA|SELECT)$/.test(event.target.tagName) || event.target.isContentEditable) return;
        event.preventDefault();
        openNav();
    });

    const find = $('[data-dx-find]');
    const finding = (on) => {
        root.classList.toggle('is-finding', on);
        find.setAttribute('aria-expanded', String(on));
        find.setAttribute('aria-label', on ? find.dataset.close : find.dataset.open);
        $('i', find).className = `fa-solid ${on ? 'fa-xmark' : 'fa-magnifying-glass'}`;
    };
    function openNav() {
        finding(true);
        search.focus();
        search.select();
    }
    function closeNav() {
        if (!root.classList.contains('is-finding')) return;
        finding(false);
        reset();
    }
    find.addEventListener('click', () => { if (root.classList.contains('is-finding')) closeNav(); else openNav(); });

    /* ── Clic ───────────────────────────────────────────────── */

    root.addEventListener('click', async (event) => {
        const tab = event.target.closest('[data-dx-lang]');
        if (tab) { setLanguage(tab.dataset.dxLang); return; }

        const eye = event.target.closest('[data-dx-eye]');
        if (eye) {
            const input = $('input', eye.parentElement);
            const shown = input.type === 'text';
            input.type = shown ? 'password' : 'text';
            eye.setAttribute('aria-pressed', String(!shown));
            $('i', eye).className = `fa-solid ${shown ? 'fa-eye' : 'fa-eye-slash'}`;
            return;
        }

        const copy = event.target.closest('[data-dx-copy]');
        if (copy) {
            const code = $('pre:not([hidden]) code', copy.closest('.dx-code'));
            const value = code.dataset.raw ? (() => { try { return JSON.stringify(JSON.parse(code.dataset.raw), null, 2); } catch (_) { return code.dataset.raw; } })() : code.textContent;
            try {
                await navigator.clipboard.writeText(value);
                $('i', copy).className = 'fa-solid fa-check';
                copy.setAttribute('aria-label', text('copied'));
                setTimeout(() => { $('i', copy).className = 'fa-regular fa-copy'; copy.setAttribute('aria-label', text('copy')); }, 1500);
            } catch (_) {
                const range = document.createRange();
                range.selectNodeContents(code);
                getSelection().removeAllRanges();
                getSelection().addRange(range);
            }
            return;
        }

        // Stessa voce gia' aperta: il # non cambia e hashchange non parte.
        const link = event.target.closest('a[href^="#"]');
        if (link && link.getAttribute('href') === location.hash) { event.preventDefault(); closeNav(); show(fromHash(), true); }
        else if (link) closeNav();
    });

    root.addEventListener('submit', (event) => {
        const form = event.target.closest('[data-dx-try]');
        if (!form) return;
        event.preventDefault();
        run(form.closest('[data-dx-section]'));
    });

    const typed = (event) => {
        if (event.target.matches('[data-dx-token]')) token = event.target.value.trim();
        const form = event.target.closest('[data-dx-try]');
        if (form) refresh(form.closest('[data-dx-section]'));
    };
    root.addEventListener('input', typed);
    root.addEventListener('change', typed);

    root.classList.add('is-js');
    setLanguage(language, false);
    show(fromHash(), false);
})();
