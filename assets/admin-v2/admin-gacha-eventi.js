/*
 * Pannello admin: eventi live delle lootbox («admin abuse»).
 *
 * In alto gli eventi in corso (conto alla rovescia, pull e drop rari che
 * salgono, «Ferma subito»), poi i lanci rapidi, i programmati e lo
 * storico. «Evento personalizzato» apre il modulo completo con l'anteprima
 * della striscia e delle probabilita' prima -> dopo, calcolate dal server
 * con la stessa funzione del motore delle pull.
 *
 * API in /api/admin/gacha_events.php. Usa gli strumenti di admin.js
 * (window.CripsumAdmin) e si registra come sezione «gacha-eventi».
 */
(() => {
    'use strict';

    const A = window.CripsumAdmin;
    if (!A) return;

    const { api, openModal, closeModal, confirmBox, showToast, setLoading, emptyState, thumb } = A;
    const e = A.escapeHtml;
    const $ = (sel, root = document) => root.querySelector(sel);
    const $$ = (sel, root = document) => Array.from(root.querySelectorAll(sel));

    const EP = 'gacha_events.php';
    const get = (params) => api(`${EP}?${new URLSearchParams(params)}`);
    const post = (action, body = {}) => api(EP, { method: 'POST', body: { action, ...body } });
    const num = (value) => Number(value || 0).toLocaleString('it-IT');
    const pct = (value) => {
        const n = Number(value || 0);
        return `${n.toLocaleString('it-IT', { maximumFractionDigits: n >= 1 ? 2 : n >= 0.01 ? 3 : 4 })}%`;
    };

    const RARITIES = [
        ['comune', 'Comune', '#9ca3af'], ['raro', 'Raro', '#38bdf8'], ['epico', 'Epico', '#c084fc'],
        ['leggendario', 'Leggendario', '#fbbf24'], ['speciale', 'Speciale', '#e5e5e5'],
        ['segreto', 'Segreto', '#a855f7'], ['theone', 'The One', '#60a5fa'],
    ];
    const RARITY = Object.fromEntries(RARITIES.map(([k, l, c]) => [k, { label: l, color: c }]));
    const THEMES = {
        chaos_red: { label: 'Chaos red', color: '#ff3b30', ink: '#ffffff' },
        glitch_purple: { label: 'Glitch purple', color: '#b26bff', ink: '#14061f' },
        gold_fever: { label: 'Gold fever', color: '#ffc53d', ink: '#1d1400' },
        neon_cyan: { label: 'Neon cyan', color: '#22e5ff', ink: '#00262c' },
    };
    const STATUS = {
        in_corso: '<span class="admin-badge admin-badge--danger">In corso</span>',
        programmato: '<span class="admin-badge admin-badge--warning">Programmato</span>',
        concluso: '<span class="admin-badge">Concluso</span>',
        fermato: '<span class="admin-badge admin-badge--danger">Fermato</span>',
        annullato: '<span class="admin-badge">Annullato</span>',
    };
    const DURATIONS = [[5, '5 min'], [15, '15 min'], [30, '30 min'], [60, '1 h'], [180, '3 h'], [1440, '1 giorno']];

    let cache = null;
    let meta = null;
    let refreshTimer = null;

    /* ── Utilita' ─────────────────────────────────────────────────────── */

    const fmtDate = (iso) => new Date(iso).toLocaleString('it-IT', { weekday: 'short', day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
    const fmtTime = (iso) => new Date(iso).toLocaleTimeString('it-IT', { hour: '2-digit', minute: '2-digit' });
    const fmtLeft = (ms) => {
        const s = Math.max(0, Math.ceil(ms / 1000));
        const h = Math.floor(s / 3600);
        const m = Math.floor((s % 3600) / 60);
        const pad = (n) => String(n).padStart(2, '0');
        if (s >= 86400) return `${Math.floor(s / 86400)}g ${Math.floor((s % 86400) / 3600)}h`;
        return h > 0 ? `${h}:${pad(m)}:${pad(s % 60)}` : `${pad(m)}:${pad(s % 60)}`;
    };
    const fmtDuration = (seconds) => {
        const m = Math.round(seconds / 60);
        if (m < 60) return `${m} min`;
        if (m % 1440 === 0) return `${m / 1440} g`;
        return m % 60 ? `${Math.floor(m / 60)} h ${m % 60} min` : `${m / 60} h`;
    };
    const toLocalInput = (date) => {
        const d = new Date(date);
        const pad = (n) => String(n).padStart(2, '0');
        return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
    };

    const pillHtml = (p) => {
        const lead = p.img ? `<img src="${e(p.img)}" alt="">` : p.dot ? `<span class="gev-rd" style="--rc:${e(p.dot)}"></span>` : p.icon ? `<i class="fa-solid ${e(p.icon)}"></i>` : '';
        if (p.em === undefined || p.em === null) return `<span class="gev-pill">${lead}${e(p.text)}</span>`;
        return p.first ? `<span class="gev-pill">${lead}<b>${e(p.em)}</b> ${e(p.text)}</span>` : `<span class="gev-pill">${lead}${e(p.text)} <b>${e(p.em)}</b></span>`;
    };
    const pillsHtml = (pills, max = 99) => {
        const list = pills || [];
        const shown = list.slice(0, max).map(pillHtml).join('');
        return `<div class="gev-pills">${shown}${list.length > max ? `<span class="gev-pill gev-pill--more">+${list.length - max}</span>` : ''}</div>`;
    };
    const scopeText = (ev) => {
        if (ev.scope === 'banner') return `Solo su «${e(ev.banner_name || ev.target_banner)}»`;
        if (ev.scope === 'user') return `Benedizione per @${e(ev.target_username || '?')}${ev.target_banner ? ` · ${e(ev.banner_name || ev.target_banner)}` : ''}`;
        return 'Tutti i banner';
    };
    const mark = (ev, size = 56) => ev.img
        ? `<img class="gev-mark" src="${e(ev.img)}" alt="" style="--s:${size}px">`
        : `<span class="gev-mark gev-mark--live" style="--s:${size}px" aria-label="LIVE"><span class="gev-dot"></span></span>`;

    const sectionActive = () => $('[data-section-panel="gacha-eventi"]')?.classList.contains('is-active');
    const setNavDot = (on) => $$('[data-nav-live]').forEach((el) => { el.hidden = !on; });

    /* ── Elenco ───────────────────────────────────────────────────────── */

    const load = async (quiet = false) => {
        const box = $('[data-gacha-admin="eventi"]');
        if (!box) return;
        if (!quiet) setLoading(box);
        let data;
        try {
            data = await get({ action: 'list' });
        } catch (error) {
            if (!quiet) box.innerHTML = emptyState('fa-solid fa-triangle-exclamation', 'Errore eventi', error.message);
            return;
        }
        if (data.ready === false) {
            box.innerHTML = `<p class="shop-admin-note"><i class="fa-solid fa-circle-info"></i> ${e(data.message)}</p>`;
            $('#createGachaEventBtn')?.setAttribute('disabled', 'disabled');
            return;
        }
        cache = data;
        setNavDot((data.live || []).length > 0);
        render(box);
    };

    const liveCard = (ev) => `
        <div class="gev-live" style="--ev:${e(ev.color)};--ev-ink:${e(ev.ink)}" data-ev="${Number(ev.id)}">
            ${mark(ev, 64)}
            <div class="gev-live__text">
                <div class="gev-live__name">${e(ev.name)}</div>
                <div class="admin-row-sub">${scopeText(ev)} · lanciato da ${e(ev.created_by || '—')} alle ${e(fmtTime(ev.starts_at))}${ev.discord ? ' · Discord' : ''}</div>
                ${pillsHtml(ev.pills, 5)}
            </div>
            <div class="gev-live__stats">
                <span><b>${num(ev.stats.pulls)}</b><small>pull</small></span>
                <span><b>${num(ev.stats.rare)}</b><small>drop rari</small></span>
                <span><b>${num(ev.stats.players)}</b><small>giocatori</small></span>
                <span class="gev-live__cd"><b data-ev-left="${e(ev.ends_at)}">${e(fmtLeft(new Date(ev.ends_at) - Date.now()))}</b><small>alla fine</small></span>
            </div>
            <button type="button" class="gev-stop" data-ev-stop="${Number(ev.id)}"><i class="fa-solid fa-hand"></i> Ferma subito</button>
        </div>`;

    const presetCard = (p) => `
        <div class="gev-preset" style="--ev:${e(p.color)};--ev-ink:${e(p.ink)}">
            <div class="gev-preset__top"><b>${e(p.name)}</b><span>${e(fmtDuration(p.minutes * 60))}</span></div>
            <p>${e(p.summary)}</p>
            <button type="button" class="gev-preset__go" data-preset="${e(p.key)}"><i class="fa-solid fa-bolt"></i> Lancia</button>
        </div>`;

    const row = (ev, kind) => `
        <tr style="--ev:${e(ev.color)}">
            <td data-label="Evento"><div class="gev-row-name"><i class="gev-sw"></i><div><div class="admin-row-title">${e(ev.name)}</div><div class="admin-row-sub">${scopeText(ev)}</div></div></div></td>
            <td data-label="Quando" class="admin-nowrap">${e(fmtDate(ev.starts_at))}<div class="admin-row-sub">${e(fmtDuration(ev.duration))}${kind === 'history' ? ` · fino alle ${e(fmtTime(ev.ends_at))}` : ''}</div></td>
            <td data-label="Chi" class="admin-nowrap">${e(ev.created_by || '—')}</td>
            ${kind === 'history' ? `
            <td data-label="Pull" class="admin-nowrap"><b>${num(ev.stats.pulls)}</b></td>
            <td data-label="Drop rari" class="admin-nowrap"><b>${num(ev.stats.rare)}</b></td>
            <td data-label="Giocatori" class="admin-nowrap">${num(ev.stats.players)}</td>
            <td data-label="Risparmiati" class="admin-nowrap">${ev.stats.saved ? `${num(ev.stats.saved)} Godos` : '—'}</td>
            <td data-label="Stato" class="admin-nowrap">${STATUS[ev.status] || e(ev.status)}${ev.stopped_by && ev.status !== 'concluso' ? `<div class="admin-row-sub">da ${e(ev.stopped_by)}</div>` : ''}</td>
            <td data-label="Azioni"><div class="admin-row-actions"><button class="admin-btn admin-btn--small" data-ev-rerun="${Number(ev.id)}"><i class="fa-solid fa-rotate-right"></i> Rilancia</button></div></td>`
            : `
            <td data-label="Buff">${pillsHtml(ev.pills, 3)}</td>
            <td data-label="Azioni"><div class="admin-row-actions">
                <button class="admin-btn admin-btn--small" data-ev-start="${Number(ev.id)}"><i class="fa-solid fa-play"></i> Avvia ora</button>
                <button class="admin-btn admin-btn--small admin-btn--danger" data-ev-cancel="${Number(ev.id)}"><i class="fa-solid fa-xmark"></i> Annulla</button>
            </div></td>`}
        </tr>`;

    const render = (box) => {
        const live = cache.live || [];
        const scheduled = cache.scheduled || [];
        const history = cache.history || [];
        box.innerHTML = `
            <div class="gev">
                <div class="shop-admin-subtitle"><strong>In corso</strong><small>${live.length ? 'Si aggiorna da solo ogni 15 secondi.' : 'Nessun evento live adesso.'}</small></div>
                ${live.length ? `<div class="gev-lives">${live.map(liveCard).join('')}</div>` : ''}

                <div class="shop-admin-subtitle"><strong>Lancio rapido</strong><small>Un clic apre una conferma breve: subito o a un'ora, per tutti, un banner o un utente, Discord sì o no.</small></div>
                <div class="gev-presets">${(cache.presets || []).map(presetCard).join('')}</div>

                ${scheduled.length ? `<div class="shop-admin-subtitle"><strong>Programmati</strong><small>Partono da soli all'ora scelta.</small></div>
                <div class="admin-table-wrap"><table class="admin-table gev-table"><thead><tr><th>Evento</th><th>Quando</th><th>Chi</th><th>Buff</th><th style="text-align:right">Azioni</th></tr></thead>
                <tbody>${scheduled.map((ev) => row(ev, 'scheduled')).join('')}</tbody></table></div>` : ''}

                <div class="shop-admin-subtitle"><strong>Storico</strong><small>Drop rari = Segreto o The One usciti durante l'evento.</small></div>
                ${history.length ? `<div class="admin-table-wrap"><table class="admin-table gev-table"><thead><tr><th>Evento</th><th>Quando</th><th>Chi</th><th>Pull</th><th>Drop rari</th><th>Giocatori</th><th>Risparmiati</th><th>Stato</th><th style="text-align:right"></th></tr></thead>
                <tbody>${history.map((ev) => row(ev, 'history')).join('')}</tbody></table></div>` : emptyState('fa-solid fa-tower-broadcast', 'Nessun evento ancora', 'Lancia il primo da qui sopra.')}
            </div>`;

        $$('[data-ev-stop]', box).forEach((b) => b.addEventListener('click', () => {
            const ev = live.find((x) => Number(x.id) === Number(b.dataset.evStop));
            confirmBox('Fermare subito l\'evento?', `<p class="admin-muted">«${e(ev?.name || '')}» finisce adesso: prezzi e probabilità tornano normali nelle lootbox. Le statistiche restano nello storico.</p>`, async () => {
                const res = await post('stop', { id: Number(b.dataset.evStop) });
                showToast(res.message);
                load(true);
            });
        }));
        $$('[data-ev-cancel]', box).forEach((b) => b.addEventListener('click', () => {
            const ev = scheduled.find((x) => Number(x.id) === Number(b.dataset.evCancel));
            confirmBox('Annullare l\'evento programmato?', `<p class="admin-muted">«${e(ev?.name || '')}» non partirà. Resta nello storico come annullato.</p>`, async () => {
                const res = await post('cancel', { id: Number(b.dataset.evCancel) });
                showToast(res.message);
                load(true);
            });
        }));
        $$('[data-ev-start]', box).forEach((b) => b.addEventListener('click', async () => {
            try {
                const res = await post('start_now', { id: Number(b.dataset.evStart) });
                showToast(res.message);
                load(true);
            } catch (error) {
                showToast(error.message, true);
            }
        }));
        $$('[data-ev-rerun]', box).forEach((b) => b.addEventListener('click', () => {
            const ev = history.find((x) => Number(x.id) === Number(b.dataset.evRerun));
            if (ev) openForm(ev);
        }));
        $$('[data-preset]', box).forEach((b) => b.addEventListener('click', () => {
            const preset = (cache.presets || []).find((p) => p.key === b.dataset.preset);
            if (preset) openPreset(preset);
        }));
        tick();
    };

    const tick = () => {
        let ended = false;
        $$('[data-ev-left]').forEach((el) => {
            const left = new Date(el.dataset.evLeft) - Date.now();
            el.textContent = fmtLeft(left);
            if (left <= 0) ended = true;
        });
        if (ended && !refreshTimer) {
            refreshTimer = setTimeout(() => { refreshTimer = null; load(true); }, 1500);
        }
    };

    /* ── Campi in comune: quando, per chi, Discord, immagine ──────────── */

    const uploadImage = async (file) => {
        const fd = new FormData();
        fd.append('file', file);
        fd.append('type', 'image');
        fd.append('folder', 'gacha');
        const res = await api('upload_media.php', { method: 'POST', body: fd });
        A.trackUpload?.(res.url);
        return res.filename || res.url;
    };

    const launchFields = (v = {}) => {
        const banners = cache?.banners || [];
        const startAt = v.starts_at ? toLocalInput(v.starts_at) : toLocalInput(Date.now() + 3600 * 1000);
        return `
            <div class="admin-field admin-field--full">
                <label>Immagine (al posto del simbolo LIVE nella striscia)</label>
                <div class="shop-admin-media">
                    <span class="shop-admin-media__preview" data-image-preview>${thumb(v.image ? (/^(https?:)?\//.test(v.image) ? v.image : `/img/${v.image}`) : '', 'fa-solid fa-image')}</span>
                    <div class="admin-input-group">
                        <input name="image" value="${e(v.image || '')}" placeholder="Facoltativa: carica un'immagine" data-image-input>
                        <label class="admin-btn shop-admin-upload" title="Carica"><i class="fa-solid fa-upload"></i><input type="file" accept="image/jpeg,image/png,image/gif,image/webp,image/svg+xml,.svg" data-upload-image hidden></label>
                    </div>
                </div>
                <small class="shop-admin-help">Quadrata o quasi: si vede a sinistra nella striscia, nel riquadro sulle altre pagine e nell'embed Discord. Senza immagine resta solo il punto LIVE.</small>
            </div>
            <div class="admin-field">
                <label>Per chi</label>
                <div class="gev-seg" data-seg="scope">
                    ${[['all', 'Tutti'], ['banner', 'Un banner'], ['user', 'Un utente']].map(([k, l]) => `<button type="button" data-val="${k}" class="${(v.scope || 'all') === k ? 'is-on' : ''}">${l}</button>`).join('')}
                </div>
                <input type="hidden" name="scope" value="${e(v.scope || 'all')}">
            </div>
            <div class="admin-field">
                <label>Inizio</label>
                <div class="gev-seg" data-seg="start_mode">
                    <button type="button" data-val="now" class="${v.start_mode === 'at' ? '' : 'is-on'}">Ora</button>
                    <button type="button" data-val="at" class="${v.start_mode === 'at' ? 'is-on' : ''}">Programma…</button>
                </div>
                <input type="hidden" name="start_mode" value="${v.start_mode === 'at' ? 'at' : 'now'}">
            </div>
            <div class="admin-field" data-show="scope:banner,user">
                <label for="gev-banner">Banner</label>
                <select id="gev-banner" name="target_banner">
                    <option value="">${(v.scope || 'all') === 'user' ? 'Tutti i banner' : '— scegli —'}</option>
                    ${banners.map((b) => `<option value="${e(b.key)}" ${String(v.target_banner ?? '') === String(b.key) ? 'selected' : ''}>${e(b.nome)}${b.stato !== 'attivo' ? ' (non ancora attivo)' : ''}</option>`).join('')}
                </select>
            </div>
            <div class="admin-field gev-usersearch" data-show="scope:user">
                <label for="gev-user">Utente (Benedizione)</label>
                <input id="gev-user" name="target_user" value="${e(v.target_username || '')}" placeholder="Cerca per username" autocomplete="off" data-user-search>
                <div class="gacha-admin-results" data-user-results hidden></div>
            </div>
            <div class="admin-field" data-show="start_mode:at">
                <label for="gev-start">Parte il</label>
                <input id="gev-start" type="datetime-local" name="starts_at" value="${e(startAt)}">
            </div>
            <div class="admin-field" data-show="scope:all,banner">
                <label>Discord</label>
                <label class="gev-check"><input type="checkbox" name="discord" value="1" ${v.discord ? 'checked' : ''}> <span>Annuncia nel canale #gacha quando parte</span></label>
            </div>
            <p class="shop-admin-help admin-field--full" data-show="scope:user"><i class="fa-solid fa-envelope"></i> La Benedizione la vede solo quell'utente: striscia «Per te» nella lootbox e un messaggio nella sua Posta. Niente Discord.</p>`;
    };

    const bindLaunchFields = (form, onChange) => {
        const sync = () => {
            const values = Object.fromEntries(new FormData(form).entries());
            $$('[data-show]', form).forEach((el) => {
                const [name, list] = el.dataset.show.split(':');
                el.hidden = !list.split(',').includes(String(values[name] ?? ''));
            });
            const bannerSel = form.elements.target_banner;
            if (bannerSel?.options[0]) bannerSel.options[0].textContent = values.scope === 'user' ? 'Tutti i banner' : '— scegli —';
        };
        $$('[data-seg]', form).forEach((seg) => seg.addEventListener('click', (ev) => {
            const btn = ev.target.closest('[data-val]');
            if (!btn) return;
            $$('[data-val]', seg).forEach((b) => b.classList.toggle('is-on', b === btn));
            form.elements[seg.dataset.seg].value = btn.dataset.val;
            sync();
            onChange?.();
        }));

        // Immagine.
        const imgInput = $('[data-image-input]', form);
        const preview = $('[data-image-preview]', form);
        const showImg = () => {
            const v = imgInput.value.trim();
            preview.innerHTML = thumb(v ? (/^(https?:)?\//.test(v) ? v : `/img/${v}`) : '', 'fa-solid fa-image');
            onChange?.();
        };
        imgInput.addEventListener('input', showImg);
        $('[data-upload-image]', form).addEventListener('change', async (ev) => {
            const file = ev.target.files?.[0];
            if (!file) return;
            try {
                showToast('Caricamento immagine...');
                imgInput.value = await uploadImage(file);
                showImg();
                showToast('Immagine caricata.');
            } catch (error) {
                showToast(error.message, true);
            } finally {
                ev.target.value = '';
            }
        });

        // Utente della Benedizione.
        const search = $('[data-user-search]', form);
        const results = $('[data-user-results]', form);
        let timer = null;
        search.addEventListener('input', () => {
            clearTimeout(timer);
            const q = search.value.trim().replace(/^@/, '');
            if (q.length < 2) { results.hidden = true; return; }
            timer = setTimeout(async () => {
                try {
                    const res = await get({ action: 'users', q });
                    const users = res.users || [];
                    results.innerHTML = users.length ? users.map((u) => `<button type="button" class="gev-user" data-user="${e(u.username)}">@${e(u.username)} <small>#${Number(u.id)}</small></button>`).join('') : '<p class="admin-muted" style="padding:.6rem">Nessun utente.</p>';
                    results.hidden = false;
                } catch (_) {
                    results.hidden = true;
                }
            }, 250);
        });
        results.addEventListener('click', (ev) => {
            const b = ev.target.closest('[data-user]');
            if (!b) return;
            search.value = b.dataset.user;
            results.hidden = true;
            onChange?.();
        });
        search.addEventListener('keydown', (ev) => { if (ev.key === 'Enter') ev.preventDefault(); });
        sync();
        return sync;
    };

    /* ── Lancio rapido ───────────────────────────────────────────────── */

    const openPreset = (p) => {
        openModal(`Lancia «${p.name}»`, `${fmtDuration(p.minutes * 60)} · ${THEMES[p.theme]?.label || p.theme}`, `
            <form class="admin-form-grid shop-admin-form" data-preset-form novalidate>
                <div class="admin-field admin-field--full">
                    <div class="gev-strip" style="--ev:${e(p.color)};--ev-ink:${e(p.ink)}" data-strip></div>
                </div>
                ${launchFields({ scope: 'all', discord: true })}
            </form>`,
            '<button class="admin-btn" data-admin-close="1">Annulla</button><button class="admin-btn admin-btn--primary" data-preset-go><i class="fa-solid fa-bolt"></i> Lancia</button>');

        const form = $('#adminModalBody [data-preset-form]');
        const drawStrip = () => {
            const img = form.elements.image.value.trim();
            $('[data-strip]', form).innerHTML = stripHtml({
                name: p.name, message: p.message, theme: p.theme, img: img ? (/^(https?:)?\//.test(img) ? img : `/img/${img}`) : null,
                pills: null, summary: p.summary, seconds: p.minutes * 60,
            });
        };
        bindLaunchFields(form, drawStrip);
        drawStrip();
        $('[data-preset-go]').addEventListener('click', async (ev) => {
            const btn = ev.currentTarget;
            const v = Object.fromEntries(new FormData(form).entries());
            btn.disabled = true;
            try {
                const res = await post('create', {
                    preset: p.key, name: p.name, name_en: p.name_en, message: p.message, message_en: p.message_en,
                    theme: p.theme, buffs: p.buffs, end_mode: 'minutes', minutes: p.minutes,
                    image: v.image, scope: v.scope, target_banner: v.target_banner, target_user: v.target_user,
                    start_mode: v.start_mode, starts_at: v.starts_at, discord: form.elements.discord.checked ? 1 : 0,
                });
                A.markModalClean?.();
                closeModal();
                showToast(res.message);
                load(true);
            } catch (error) {
                showToast(error.message, true);
            } finally {
                btn.disabled = false;
            }
        });
    };

    /** La striscia come la vedra' la lootbox (in piccolo). */
    const stripHtml = (s) => {
        const theme = THEMES[s.theme] || THEMES.chaos_red;
        return `
            <div class="gev-strip__card${s.img ? ' has-img' : ''}" style="--ev:${theme.color};--ev-ink:${theme.ink}">
                ${s.img ? `<img src="${e(s.img)}" alt="" onerror="this.remove()">` : ''}
                <div class="gev-strip__main">
                    <div class="gev-strip__head"><span class="gev-live-tag"><span class="gev-dot"></span>LIVE</span><b>${e(s.name || 'Nome dell\'evento')}</b></div>
                    ${s.message ? `<small>${e(s.message)}</small>` : ''}
                    ${s.pills ? pillsHtml(s.pills, 8) : `<small class="gev-strip__sum">${e(s.summary || '')}</small>`}
                </div>
                <div class="gev-strip__time"><small>Dura</small><b>${e(fmtLeft(s.seconds * 1000))}</b></div>
            </div>`;
    };

    /* ── Evento personalizzato ───────────────────────────────────────── */

    const loadMeta = async () => {
        if (meta) return meta;
        try {
            meta = await api('gacha_banners.php?action=characters');
        } catch (_) {
            meta = { characters: [], categories: [] };
        }
        meta.byId = new Map((meta.characters || []).map((c) => [Number(c.id), c]));
        return meta;
    };

    const formHtml = (v, m) => {
        const b = v.buffs || {};
        const rar = b.rarita || {};
        const excl = b.escludi || [];
        const cost = b.costo || {};
        const pity = b.pity || {};
        const theme = v.theme || 'chaos_red';
        const cat = b.rateup?.categoria || null;
        const minutes = v.duration ? Math.round(v.duration / 60) : 15;
        return `
        <div class="gacha-admin-editor gev-editor">
            <form class="admin-form-grid shop-admin-form" data-event-form novalidate>
                <div class="shop-admin-subtitle admin-field--full"><strong>Testi</strong></div>
                <div class="admin-field"><label for="gev-name">Nome *</label><input id="gev-name" name="name" maxlength="80" value="${e(v.name || '')}" required></div>
                <div class="admin-field"><label for="gev-name-en">Nome (EN)</label><input id="gev-name-en" name="name_en" maxlength="80" value="${e(v.name_en || '')}" placeholder="Facoltativo"></div>
                <div class="admin-field admin-field--full"><label for="gev-msg">Messaggio</label><textarea id="gev-msg" name="message" maxlength="280" rows="2">${e(v.message || '')}</textarea></div>
                <div class="admin-field admin-field--full"><label for="gev-msg-en">Messaggio (EN)</label><textarea id="gev-msg-en" name="message_en" maxlength="280" rows="2" placeholder="Facoltativo">${e(v.message_en || '')}</textarea></div>

                <div class="shop-admin-subtitle admin-field--full"><strong>Aspetto</strong></div>
                <div class="admin-field admin-field--full">
                    <label>Tema</label>
                    <div class="gev-themes">${Object.entries(THEMES).map(([k, t]) => `<button type="button" class="gev-theme gev-theme--${k}${k === theme ? ' is-on' : ''}" data-theme="${k}" style="--ev:${t.color}"><i></i>${e(t.label)}</button>`).join('')}</div>
                    <input type="hidden" name="theme" value="${e(theme)}">
                </div>
                ${launchFields(v)}

                <div class="shop-admin-subtitle admin-field--full"><strong>Durata</strong></div>
                <div class="admin-field admin-field--full">
                    <div class="gev-chips" data-minutes>${DURATIONS.map(([n, l]) => `<button type="button" data-min="${n}" class="${n === minutes ? 'is-on' : ''}">${l}</button>`).join('')}<button type="button" data-min="custom" class="${DURATIONS.some(([n]) => n === minutes) ? '' : 'is-on'}">Altro…</button></div>
                    <input type="hidden" name="end_mode" value="minutes">
                    <div class="gev-custom" data-custom-min ${DURATIONS.some(([n]) => n === minutes) ? 'hidden' : ''}><input type="number" name="minutes" min="1" max="20160" value="${minutes}"> <span class="admin-muted">minuti (max 14 giorni)</span></div>
                </div>

                <div class="shop-admin-subtitle admin-field--full"><strong>Probabilità</strong><small>Moltiplicatori sui pesi delle rarità (1 = invariata). Le rarità che restano si ridividono il 100%.</small></div>
                <div class="admin-field admin-field--full">
                    <div class="gev-mults">${RARITIES.map(([k, l, c]) => `
                        <label class="gev-mult" style="--rc:${c}"><small><i></i>${e(l)}</small><span>×<input type="number" step="0.1" min="0.1" max="100" value="${e(rar[k] ?? 1)}" data-mult="${k}" aria-label="Moltiplicatore ${e(l)}"></span></label>`).join('')}
                    </div>
                </div>
                <div class="admin-field"><label class="gev-check"><input type="checkbox" data-excl="comune" ${excl.includes('comune') ? 'checked' : ''}> <span>No Comuni</span></label></div>
                <div class="admin-field"><label class="gev-check"><input type="checkbox" data-excl="raro" ${excl.includes('raro') ? 'checked' : ''}> <span>No Rari</span></label></div>

                <div class="shop-admin-subtitle admin-field--full"><strong>Rate-up</strong><small>Moltiplica il peso dentro la sua rarità. Vale solo sui banner che hanno già quel personaggio nel pool. Per farlo uscire più spesso alza anche la sua rarità.</small></div>
                <div class="admin-field admin-field--full gacha-admin-pool">
                    <div class="gacha-admin-picker">
                        <input type="search" placeholder="Cerca un personaggio..." autocomplete="off" data-char-search>
                        <div class="gacha-admin-results" data-char-results hidden></div>
                    </div>
                    <div data-char-list></div>
                </div>
                <div class="admin-field"><label for="gev-cat">Categoria</label><select id="gev-cat" name="cat_nome"><option value="">— nessuna —</option>${(m.categories || []).map((c) => `<option value="${e(c)}" ${cat?.nome === c ? 'selected' : ''}>${e(c)}</option>`).join('')}</select></div>
                <div class="admin-field"><label for="gev-cat-x">Categoria ×</label><input id="gev-cat-x" type="number" name="cat_x" min="1" max="20" step="0.5" value="${e(cat?.x ?? 3)}"></div>

                <div class="shop-admin-subtitle admin-field--full"><strong>Costo</strong><small>Prima le pull gratis del giorno del banner, poi quelle dell'evento, poi le pagate a prezzo scontato. Limiti e banner Premium restano.</small></div>
                <div class="admin-field"><label for="gev-sconto">Sconto %</label><input id="gev-sconto" type="number" name="sconto" min="0" max="100" value="${e(cost.sconto ?? 0)}"></div>
                <div class="admin-field"><label for="gev-fisso">Costo fisso (Godos)</label><input id="gev-fisso" type="number" name="fisso" min="0" max="100000" value="${e(cost.fisso ?? '')}" placeholder="Vuoto = niente"><small class="shop-admin-help">Vale se è più basso del costo del banner.</small></div>
                <div class="admin-field"><label for="gev-gratis">Pull gratis a testa</label><input id="gev-gratis" type="number" name="gratis" min="0" max="100" value="${e(cost.gratis ?? 0)}"></div>
                <div class="admin-field"><label for="gev-cash">Cashback % (sui Godos)</label><input id="gev-cash" type="number" name="cashback" min="0" max="100" value="${e(b.cashback ?? 0)}"></div>

                <div class="shop-admin-subtitle admin-field--full"><strong>Pity e premi</strong></div>
                <div class="admin-field"><label for="gev-passo">Pity × (ogni pull conta)</label><select id="gev-passo" name="passo">${[1, 2, 3, 4, 5].map((n) => `<option value="${n}" ${Number(pity.passo || 1) === n ? 'selected' : ''}>${n === 1 ? '1 (normale)' : `${n}`}</option>`).join('')}</select></div>
                <div class="admin-field"><label for="gev-frag">Frammenti × sui doppioni</label><select id="gev-frag" name="frammenti">${[1, 2, 3, 5, 10].map((n) => `<option value="${n}" ${Number(b.frammenti || 1) === n ? 'selected' : ''}>${n === 1 ? '1 (normale)' : `${n}`}</option>`).join('')}</select></div>
                <div class="admin-field admin-field--full"><label class="gev-check"><input type="checkbox" name="garantito_5050" value="1" ${pity.garantito_5050 ? 'checked' : ''}> <span>50/50 garantito: nella fascia del pity esce sempre il rate-up (il garantito già accumulato non si consuma)</span></label></div>
            </form>

            <aside class="gacha-admin-preview gev-preview" aria-live="polite">
                <strong>Anteprima</strong>
                <div class="gev-strip" data-strip></div>
                <div class="admin-field">
                    <label for="gev-pv-banner">Probabilità sul banner</label>
                    <select id="gev-pv-banner" data-preview-banner>${(cache?.banners || []).map((bn) => `<option value="${e(bn.key)}">${e(bn.nome)}</option>`).join('')}</select>
                </div>
                <div data-preview-body><p class="admin-muted">Calcolo...</p></div>
            </aside>
        </div>`;
    };

    const openForm = async (prefill = null) => {
        const m = await loadMeta();
        if (!cache) await load(true);
        const v = prefill ? {
            ...prefill,
            image: prefill.image || '',
            start_mode: 'now',
            target_username: prefill.target_username || '',
        } : { theme: 'chaos_red', scope: 'all', duration: 900, buffs: {}, discord: true };

        let chars = (v.buffs?.rateup?.personaggi || []).map((p) => ({ id: Number(p.id), x: Number(p.x) }));

        openModal(prefill ? `Rilancia «${prefill.name}»` : 'Evento personalizzato', 'Buff temporanei sulle lootbox', formHtml(v, m),
            '<button class="admin-btn" data-admin-close="1">Annulla</button><button class="admin-btn admin-btn--primary" data-event-save><i class="fa-solid fa-bolt"></i> Lancia</button>');

        const body = $('#adminModalBody');
        const form = $('[data-event-form]', body);
        const strip = $('[data-strip]', body);
        const previewBody = $('[data-preview-body]', body);
        const previewBanner = $('[data-preview-banner]', body);
        const saveBtn = $('[data-event-save]');

        const readBuffs = () => {
            const f = form.elements;
            const rarita = {};
            $$('[data-mult]', form).forEach((input) => {
                const x = Number(input.value);
                if (x > 0 && Math.abs(x - 1) > 1e-6) rarita[input.dataset.mult] = x;
            });
            return {
                rarita,
                escludi: $$('[data-excl]', form).filter((c) => c.checked).map((c) => c.dataset.excl),
                rateup: {
                    personaggi: chars.filter((c) => c.x > 1),
                    categoria: f.cat_nome.value ? { nome: f.cat_nome.value, x: Number(f.cat_x.value || 1) } : null,
                },
                costo: { sconto: Number(f.sconto.value || 0), fisso: f.fisso.value === '' ? null : Number(f.fisso.value), gratis: Number(f.gratis.value || 0) },
                pity: { passo: Number(f.passo.value || 1), garantito_5050: f.garantito_5050.checked },
                frammenti: Number(f.frammenti.value || 1),
                cashback: Number(f.cashback.value || 0),
            };
        };
        const readPayload = () => {
            const values = Object.fromEntries(new FormData(form).entries());
            return {
                name: values.name, name_en: values.name_en, message: values.message, message_en: values.message_en,
                image: values.image, theme: values.theme, scope: values.scope, target_banner: values.target_banner,
                target_user: values.target_user, start_mode: values.start_mode, starts_at: values.starts_at,
                end_mode: 'minutes', minutes: Number(values.minutes || 15),
                discord: form.elements.discord.checked ? 1 : 0,
                buffs: readBuffs(),
            };
        };

        // Rate-up personaggi.
        const charList = $('[data-char-list]', body);
        const renderChars = () => {
            charList.innerHTML = chars.length ? `<table class="admin-table gacha-admin-links"><tbody>${chars.map((c) => {
                const ch = m.byId.get(c.id) || { nome: `#${c.id}`, rarita: 'comune' };
                return `<tr data-char="${c.id}">
                    <td>${thumb(ch.img, 'fa-solid fa-user')}</td>
                    <td><div class="admin-row-title">${e(ch.nome)}</div><div class="admin-row-sub"><span class="gev-rd" style="--rc:${RARITY[ch.rarita]?.color || '#fff'}"></span> ${e(RARITY[ch.rarita]?.label || ch.rarita)}${ch.categoria ? ` · ${e(ch.categoria)}` : ''}</div></td>
                    <td>×<input type="number" min="1" max="20" step="0.5" value="${c.x}" class="gacha-admin-num" data-char-x aria-label="Moltiplicatore"></td>
                    <td><button type="button" class="admin-btn admin-btn--small admin-btn--danger" data-char-remove title="Togli"><i class="fa-solid fa-xmark"></i></button></td>
                </tr>`;
            }).join('')}</tbody></table>` : '<p class="admin-muted gacha-admin-empty">Nessun personaggio in rate-up.</p>';
            $$('[data-char]', charList).forEach((rowEl) => {
                const id = Number(rowEl.dataset.char);
                $('[data-char-x]', rowEl).addEventListener('input', (ev) => { chars.find((c) => c.id === id).x = Number(ev.target.value || 1); changed(); });
                $('[data-char-remove]', rowEl).addEventListener('click', () => { chars = chars.filter((c) => c.id !== id); renderChars(); changed(); });
            });
        };
        const charSearch = $('[data-char-search]', body);
        const charResults = $('[data-char-results]', body);
        charSearch.addEventListener('input', () => {
            const q = charSearch.value.trim().toLowerCase();
            if (!q) { charResults.hidden = true; return; }
            const found = (m.characters || []).filter((c) => !chars.some((x) => x.id === Number(c.id)) && `${c.nome} ${c.categoria || ''} ${c.rarita}`.toLowerCase().includes(q)).slice(0, 10);
            charResults.innerHTML = found.length ? found.map((c) => `
                <div class="gacha-admin-result">${thumb(c.img, 'fa-solid fa-user')}
                    <span><b>${e(c.nome)}</b><small>${e(RARITY[c.rarita]?.label || c.rarita)}${c.categoria ? ` · ${e(c.categoria)}` : ''}</small></span>
                    <button type="button" class="admin-btn admin-btn--small" data-add-char="${Number(c.id)}">Rate-up ×5</button>
                </div>`).join('') : '<p class="admin-muted" style="padding:.6rem">Nessun risultato.</p>';
            charResults.hidden = false;
        });
        charResults.addEventListener('click', (ev) => {
            const btn = ev.target.closest('[data-add-char]');
            if (!btn) return;
            chars.push({ id: Number(btn.dataset.addChar), x: 5 });
            charSearch.value = '';
            charResults.hidden = true;
            renderChars();
            changed();
        });
        charSearch.addEventListener('keydown', (ev) => { if (ev.key === 'Enter') ev.preventDefault(); });

        // Tema.
        $$('[data-theme]', form).forEach((btn) => btn.addEventListener('click', () => {
            $$('[data-theme]', form).forEach((b) => b.classList.toggle('is-on', b === btn));
            form.elements.theme.value = btn.dataset.theme;
            changed();
        }));

        // Durata.
        $('[data-minutes]', form).addEventListener('click', (ev) => {
            const btn = ev.target.closest('[data-min]');
            if (!btn) return;
            $$('[data-min]', form).forEach((b) => b.classList.toggle('is-on', b === btn));
            const custom = btn.dataset.min === 'custom';
            $('[data-custom-min]', form).hidden = !custom;
            if (!custom) form.elements.minutes.value = btn.dataset.min;
            changed();
        });

        // Anteprima: striscia subito, probabilita' dal server.
        let previewTimer = null;
        let previewSeq = 0;
        const drawStrip = (pills) => {
            const values = Object.fromEntries(new FormData(form).entries());
            const img = String(values.image || '').trim();
            strip.innerHTML = stripHtml({
                name: values.name, message: values.message, theme: values.theme,
                img: img ? (/^(https?:)?\//.test(img) ? img : `/img/${img}`) : null,
                pills: pills || [], seconds: Number(values.minutes || 15) * 60,
            });
        };
        let lastPills = [];
        const refreshPreview = () => {
            clearTimeout(previewTimer);
            previewTimer = setTimeout(async () => {
                const seq = ++previewSeq;
                try {
                    const res = await post('preview', { banner: previewBanner.value, buffs: readBuffs() });
                    if (seq !== previewSeq) return;
                    const p = res.preview;
                    lastPills = p.pills || [];
                    drawStrip(lastPills);
                    const max = Math.max(...p.rarita.map((r) => Math.max(r.prima, r.dopo)), 1);
                    previewBody.innerHTML = `
                        ${p.vuoto ? '<p class="gacha-admin-error"><i class="fa-solid fa-triangle-exclamation"></i> Nessun buff acceso: l\'evento non cambierebbe niente.</p>' : ''}
                        <div class="gev-bars">${p.rarita.map((r) => {
                            const up = Math.abs(r.dopo - r.prima) > 1e-9;
                            return `<div class="gev-bar${r.escluso ? ' is-off' : ''}" style="--rc:${RARITY[r.rarita]?.color || '#fff'}">
                                <span><i></i>${e(RARITY[r.rarita]?.label || r.rarita)}</span>
                                <span class="gev-bar__track"><em style="width:${Math.max(1, r.prima / max * 100)}%"></em><b style="width:${r.escluso ? 0 : Math.max(1, r.dopo / max * 100)}%"></b></span>
                                <span class="gev-bar__val">${up ? `<s>${pct(r.prima)}</s> → <strong>${pct(r.dopo)}</strong>` : pct(r.dopo)}</span>
                            </div>`;
                        }).join('')}</div>
                        <div class="gev-facts">
                            <span>Costo pull</span><b>${p.costo.dopo < p.costo.prima ? `<s>${num(p.costo.prima)}</s> ${num(p.costo.dopo)}` : num(p.costo.dopo)} Godos</b>
                            ${p.segreto_ogni.prima ? `<span>Segreto o meglio, in media</span><b>${p.segreto_ogni.dopo !== p.segreto_ogni.prima ? `<s>1 su ${num(p.segreto_ogni.prima)}</s> ` : ''}1 su ${num(p.segreto_ogni.dopo)}</b>` : ''}
                            <span>Pull garantita (hard pity)</span><b>${p.hard.dopo !== p.hard.prima ? `<s>${p.hard.prima}ª</s> ` : ''}${p.hard.dopo}ª</b>
                        </div>`;
                } catch (error) {
                    if (seq === previewSeq) previewBody.innerHTML = `<p class="gacha-admin-error"><i class="fa-solid fa-triangle-exclamation"></i> ${e(error.message)}</p>`;
                }
            }, 300);
        };
        const changed = () => {
            drawStrip(lastPills);
            refreshPreview();
        };

        bindLaunchFields(form, changed);
        form.addEventListener('input', changed);
        form.addEventListener('change', changed);
        previewBanner.addEventListener('change', refreshPreview);

        saveBtn.addEventListener('click', async () => {
            if (!form.elements.name.value.trim()) {
                showToast('Dai un nome all\'evento.', true);
                form.elements.name.focus();
                return;
            }
            saveBtn.disabled = true;
            try {
                const res = await post('create', readPayload());
                A.markModalClean?.();
                closeModal();
                showToast(res.message);
                load(true);
            } catch (error) {
                showToast(error.message, true);
            } finally {
                saveBtn.disabled = false;
            }
        });

        renderChars();
        drawStrip([]);
        refreshPreview();
    };

    /* ── Avvio ───────────────────────────────────────────────────────── */

    document.addEventListener('DOMContentLoaded', () => {
        $('#createGachaEventBtn')?.addEventListener('click', () => openForm());
    });

    // Contatori e aggiornamento automatico solo con la sezione aperta.
    setInterval(() => {
        if (sectionActive()) tick();
    }, 1000);
    setInterval(() => {
        if (sectionActive() && document.visibilityState === 'visible' && !document.querySelector('.modal.show')) load(true);
    }, 15000);

    A.registerSection('gacha-eventi', () => load());
})();
